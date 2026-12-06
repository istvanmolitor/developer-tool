<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Reads the Claude Code account identity and usage/limit utilisation for the
 * account the headless `claude -p` runs authenticate as. The runs use a config
 * directory pointed at by CLAUDE_CONFIG_DIR / HOME (see {@see ClaudePromptRunner});
 * that directory holds a `.claude.json` with the logged-in account (`oauthAccount`)
 * and the OAuth token.
 *
 * The usage windows come from Claude's OAuth usage endpoint, memoised for a short
 * while so repeated page loads never hammer the (rate-limited) endpoint. The CLI
 * also caches utilisation on disk for some plans (`cachedUsageUtilization`); that
 * is used as a fallback when the live call is unavailable (e.g. token expired).
 */
class ClaudeAccountStatus
{
    private const USAGE_ENDPOINT = 'https://api.anthropic.com/api/oauth/usage';

    /** Seconds the live usage response is cached, to stay well clear of the rate limit. */
    private const USAGE_TTL = 90;

    /**
     * Build the account + usage snapshot for the UI.
     *
     * @return array<string, mixed>
     */
    public function get(): array
    {
        // Claude Code reads its config from CLAUDE_CONFIG_DIR when set (the host's
        // `claude-dh` alias uses exactly this to switch accounts); otherwise from
        // $HOME/.claude. We mirror that resolution so the page always reflects the
        // same account the headless `claude -p` runs actually authenticate as.
        [$source, $configPath, $credentialsPath] = $this->paths();

        $config = $this->readJson($configPath);
        $credentials = $this->readJson($credentialsPath);

        $account = is_array($config['oauthAccount'] ?? null) ? $config['oauthAccount'] : null;
        $oauth = is_array($credentials['claudeAiOauth'] ?? null) ? $credentials['claudeAiOauth'] : null;

        [$utilization, $fetchedAt] = $this->utilization($oauth, $config);

        return [
            'home' => $source,
            // The config can exist but be unreadable (a run or another tool may
            // rewrite it root-owned 0600); distinguish that from "no account" so
            // the UI explains the permission problem instead of claiming logout.
            'config_readable' => $this->readable($configPath),
            'logged_in' => $account !== null,
            'account' => $account ? $this->account($account, $oauth) : null,
            'windows' => $this->windows($utilization),
            'breakdown' => $this->breakdown($utilization),
            'fetched_at' => $fetchedAt,
            // Why the usage may be blank: the token the page reads is no longer
            // usable. "token_expired" is the soft case (the next run refreshes it);
            // "needs_relogin" is the hard case (the token is gone / was wiped by a
            // failed refresh, so a fresh login is required). Both are false for a
            // not-logged-in account, which has its own banner.
            'token_expired' => $account !== null && $this->tokenExpired($oauth),
            'needs_relogin' => $account !== null && $this->needsRelogin($oauth),
            'token_expires_at' => $this->millisToIso($oauth['expiresAt'] ?? null),
        ];
    }

    /**
     * Whether the access token the page reads cannot currently fetch live usage:
     * it is missing, wiped (expiresAt 0), or its expiry is in the past. The CLI
     * refreshes an expired token on its next run, so this alone is often transient.
     *
     * @param  array<string, mixed>|null  $oauth
     */
    private function tokenExpired(?array $oauth): bool
    {
        if (! is_array($oauth)) {
            return true;
        }

        $token = $oauth['accessToken'] ?? null;
        if (! is_string($token) || $token === '') {
            return true;
        }

        $expiresAt = $oauth['expiresAt'] ?? null;
        if (! is_numeric($expiresAt) || (int) $expiresAt <= 0) {
            return true;
        }

        return ((int) $expiresAt) / 1000 < CarbonImmutable::now()->getTimestamp();
    }

    /**
     * Whether a fresh `claude` login is required: the account is logged in (there is
     * an oauthAccount), but there is no usable access token to refresh from. A failed
     * refresh wipes the accessToken to empty (and expiresAt to 0), so an empty token
     * next to a logged-in account is the reliable "the session died" signal — distinct
     * from a merely-expired-but-still-present token the next run can refresh.
     *
     * @param  array<string, mixed>|null  $oauth
     */
    private function needsRelogin(?array $oauth): bool
    {
        if (! is_array($oauth)) {
            return true;
        }

        $token = $oauth['accessToken'] ?? null;

        return ! is_string($token) || $token === '';
    }

    /**
     * Whether the config file is actually readable. True when it is absent (that is
     * "not logged in", a different state), false only when it exists but can't be read.
     */
    private function readable(string $path): bool
    {
        return ! is_file($path) || is_readable($path);
    }

    /**
     * Resolve the usage utilisation block and when it was measured: the live OAuth
     * usage endpoint first (memoised), then the CLI's on-disk cache as a fallback.
     *
     * @param  array<string, mixed>|null  $oauth
     * @param  array<string, mixed>  $config
     * @return array{0: array<string, mixed>|null, 1: string|null}
     */
    private function utilization(?array $oauth, array $config): array
    {
        $live = $this->liveUtilization($oauth);

        if ($live !== null && isset($live['five_hour'])) {
            return [$live, CarbonImmutable::now()->toIso8601String()];
        }

        // Fallback: the CLI nests the limits under `cachedUsageUtilization.utilization`,
        // with the fetch timestamp on the outer object.
        $cached = is_array($config['cachedUsageUtilization'] ?? null) ? $config['cachedUsageUtilization'] : [];

        return [
            $cached['utilization'] ?? null,
            $this->millisToIso($cached['fetchedAtMs'] ?? null),
        ];
    }

    /**
     * Fetch the account's usage utilisation from Claude's OAuth usage endpoint,
     * memoised per token for {@see self::USAGE_TTL} seconds. Returns null (also
     * cached) on any failure so a flaky or rate-limited endpoint never blocks the
     * page nor gets hammered. The successful response's top level matches the CLI's
     * on-disk `utilization` block (five_hour, seven_day, limits, seven_day_breakdown).
     *
     * @param  array<string, mixed>|null  $oauth
     * @return array<string, mixed>|null
     */
    private function liveUtilization(?array $oauth): ?array
    {
        $token = $oauth['accessToken'] ?? null;

        if (! is_string($token) || $token === '') {
            return null;
        }

        // An expired token would just 401; the CLI refreshes it on its next run.
        $expiresAt = $oauth['expiresAt'] ?? null;
        if (is_numeric($expiresAt) && ((int) $expiresAt) / 1000 < CarbonImmutable::now()->getTimestamp()) {
            return null;
        }

        $cached = Cache::remember(
            'claude-usage:'.sha1($token),
            CarbonImmutable::now()->addSeconds(self::USAGE_TTL),
            function () use ($token): array {
                try {
                    $response = Http::withHeaders([
                        'Authorization' => 'Bearer '.$token,
                        'anthropic-beta' => 'oauth-2025-04-20',
                    ])->timeout(10)->get(self::USAGE_ENDPOINT);

                    if ($response->successful() && is_array($response->json())) {
                        return $response->json();
                    }
                } catch (\Throwable) {
                    // fall through to the empty sentinel
                }

                // Empty array is a cacheable "no data" sentinel (null is not reliably
                // cacheable across stores and would re-hit the endpoint every load).
                return [];
            }
        );

        return $cached === [] ? null : $cached;
    }

    /**
     * The logged-in Claude account identity.
     *
     * @param  array<string, mixed>  $account
     * @param  array<string, mixed>|null  $oauth
     * @return array<string, mixed>
     */
    private function account(array $account, ?array $oauth): array
    {
        return [
            'email' => $account['emailAddress'] ?? null,
            'name' => $account['displayName'] ?? $account['fullName'] ?? null,
            'plan' => $this->planLabel($account, $oauth),
            'organization' => $account['organizationName'] ?? null,
            'role' => $account['organizationRole'] ?? null,
            'extra_usage_enabled' => (bool) ($account['hasExtraUsageEnabled'] ?? false),
        ];
    }

    /**
     * A human-readable subscription label (e.g. "Claude Pro").
     *
     * @param  array<string, mixed>  $account
     * @param  array<string, mixed>|null  $oauth
     */
    private function planLabel(array $account, ?array $oauth): ?string
    {
        $raw = $account['organizationType']
            ?? $oauth['subscriptionType']
            ?? null;

        if (! is_string($raw) || $raw === '') {
            return null;
        }

        // "claude_pro" / "pro" / "max" -> "Claude Pro" / "Claude Max".
        $tier = ucfirst(str_replace('claude_', '', $raw));

        return "Claude {$tier}";
    }

    /**
     * The usage windows (5-hour session + 7-day weekly) with how much is used
     * and how much is left. Returns an empty list when nothing is cached yet.
     *
     * @return list<array<string, mixed>>
     */
    private function windows(mixed $utilization): array
    {
        if (! is_array($utilization)) {
            return [];
        }

        $definitions = [
            ['key' => 'five_hour', 'label' => '5 órás keret', 'description' => 'Session ablak'],
            ['key' => 'seven_day', 'label' => 'Heti keret', 'description' => '7 napos ablak'],
        ];

        $windows = [];

        foreach ($definitions as $definition) {
            $window = $utilization[$definition['key']] ?? null;

            if (! is_array($window) || ! isset($window['utilization'])) {
                continue;
            }

            $used = (int) round((float) $window['utilization']);
            $used = max(0, min(100, $used));

            $windows[] = [
                'key' => $definition['key'],
                'label' => $definition['label'],
                'description' => $definition['description'],
                'used_percent' => $used,
                'remaining_percent' => 100 - $used,
                'severity' => $this->severity($used),
                'resets_at' => $this->toIso($window['resets_at'] ?? null),
                'locked_reason' => $window['locked_reason'] ?? null,
            ];
        }

        return $windows;
    }

    /**
     * The per-surface breakdown of the weekly window (Claude Code, Chats, ...).
     *
     * @return list<array<string, mixed>>
     */
    private function breakdown(mixed $utilization): array
    {
        $rows = $utilization['seven_day_breakdown']['rows'] ?? null;

        if (! is_array($rows)) {
            return [];
        }

        return array_values(array_map(fn (array $row): array => [
            'label' => $row['display_name'] ?? $row['key'] ?? '—',
            'percent_of_limit' => (int) round((float) ($row['percent_of_limit'] ?? 0)),
            'share_percent' => (int) round((float) ($row['percent'] ?? 0)),
        ], array_filter($rows, 'is_array')));
    }

    private function severity(int $used): string
    {
        return match (true) {
            $used >= 90 => 'critical',
            $used >= 75 => 'warning',
            default => 'normal',
        };
    }

    /**
     * Resolve where the `claude` CLI keeps its config, matching Claude Code's own
     * resolution so the page reads the same files the runs authenticate from.
     *
     * With CLAUDE_CONFIG_DIR the config lives directly in that dir
     * ($dir/.claude.json, $dir/.credentials.json); otherwise it is the classic
     * $HOME/.claude.json + $HOME/.claude/.credentials.json layout.
     *
     * @return array{0: string, 1: string, 2: string} [source label, config json path, credentials path]
     */
    private function paths(): array
    {
        $configDir = $this->configDir();

        if ($configDir !== null) {
            return [$configDir, $configDir.'/.claude.json', $configDir.'/.credentials.json'];
        }

        $home = $this->home();

        return [$home, $home.'/.claude.json', $home.'/.claude/.credentials.json'];
    }

    /**
     * The explicit CLAUDE_CONFIG_DIR, if the runs use one (config override first,
     * then the live environment variable). Null means the HOME-based layout.
     */
    private function configDir(): ?string
    {
        $dir = config('developer-tool.claude.config_dir');

        return is_string($dir) && $dir !== '' ? rtrim($dir, '/') : null;
    }

    /**
     * The HOME directory the `claude` CLI uses — same resolution as the runner.
     */
    private function home(): string
    {
        $configured = config('developer-tool.claude.home');

        if (is_string($configured) && $configured !== '') {
            return rtrim($configured, '/');
        }

        $home = $_SERVER['HOME'] ?? getenv('HOME');

        return is_string($home) ? rtrim($home, '/') : '';
    }

    /**
     * @return array<string, mixed>
     */
    private function readJson(string $path): array
    {
        if ($path === '' || ! is_file($path) || ! is_readable($path)) {
            return [];
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        return is_array($decoded) ? $decoded : [];
    }

    private function toIso(mixed $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value)->toIso8601String();
        } catch (\Throwable) {
            return null;
        }
    }

    private function millisToIso(mixed $millis): ?string
    {
        // Treat 0/negative as "no timestamp": a failed refresh wipes expiresAt to 0,
        // which would otherwise render as 1970-01-01.
        if (! is_numeric($millis) || (int) $millis <= 0) {
            return null;
        }

        return CarbonImmutable::createFromTimestampMs((int) $millis)->toIso8601String();
    }
}
