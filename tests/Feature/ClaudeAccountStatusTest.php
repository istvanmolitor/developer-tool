<?php

use App\Models\User;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->actingAs(User::factory()->create());

    // No test may hit the real usage endpoint; the live-path test fakes it explicitly.
    Http::preventStrayRequests();

    // Point the "claude home" at a throwaway directory we fill with a crafted
    // .claude.json, so the page reads our fixture instead of the real account.
    $this->claudeHome = sys_get_temp_dir().'/claude-home-'.uniqid();
    mkdir($this->claudeHome.'/.claude', 0777, true);
    config([
        'developer-tool.claude.home' => $this->claudeHome,
        // Keep these tests on the HOME layout regardless of the runtime env.
        'developer-tool.claude.config_dir' => null,
    ]);
});

afterEach(function () {
    $base = $this->claudeHome;
    @unlink($base.'/.claude/.credentials.json');
    @unlink($base.'/.claude.json');
    @rmdir($base.'/.claude');
    @rmdir($base);
});

function writeClaudeJson(string $home, array $data): void
{
    file_put_contents($home.'/.claude.json', json_encode($data));
}

test('the Claude account page shows the logged-in account and usage windows', function () {
    writeClaudeJson($this->claudeHome, [
        'oauthAccount' => [
            'emailAddress' => 'pilot@example.com',
            'displayName' => 'Test Pilot',
            'organizationType' => 'claude_pro',
            'organizationName' => 'Acme',
            'hasExtraUsageEnabled' => false,
        ],
        'cachedUsageUtilization' => [
            'fetchedAtMs' => 1796065000155,
            'utilization' => [
                'five_hour' => ['utilization' => 2, 'resets_at' => '2026-11-30T23:50:00+00:00', 'locked_reason' => null],
                'seven_day' => ['utilization' => 40, 'resets_at' => '2026-12-01T23:00:00+00:00', 'locked_reason' => null],
                'seven_day_breakdown' => [
                    'rows' => [
                        ['display_name' => 'Claude Code', 'percent' => 94, 'percent_of_limit' => 38],
                    ],
                ],
            ],
        ],
    ]);

    $this->get(route('app-settings.claude'))
        ->assertOk()
        ->assertInertia(
            fn ($page) => $page
                ->component('AppSettings/Claude')
                ->where('status.logged_in', true)
                ->where('status.account.email', 'pilot@example.com')
                ->where('status.account.plan', 'Claude Pro')
                ->where('status.windows.0.used_percent', 2)
                ->where('status.windows.0.remaining_percent', 98)
                ->where('status.windows.1.used_percent', 40)
                ->where('status.windows.1.remaining_percent', 60)
                ->where('status.breakdown.0.label', 'Claude Code')
                ->where('status.breakdown.0.percent_of_limit', 38)
        );
});

test('the page reports when no account is logged in', function () {
    // No .claude.json at all.
    $this->get(route('app-settings.claude'))
        ->assertOk()
        ->assertInertia(
            fn ($page) => $page
                ->component('AppSettings/Claude')
                ->where('status.logged_in', false)
                ->where('status.account', null)
                ->where('status.windows', [])
        );
});

test('CLAUDE_CONFIG_DIR selects the account the runs authenticate as', function () {
    // The dh.hu team login lives in a self-contained config dir: .claude.json and
    // .credentials.json sit directly inside it (no nested .claude/ subdir).
    $dir = sys_get_temp_dir().'/claude-cfg-'.uniqid();
    mkdir($dir, 0777, true);
    file_put_contents($dir.'/.claude.json', json_encode([
        'oauthAccount' => [
            'emailAddress' => 'molitor.istvan@dh.hu',
            'displayName' => 'Molitor István',
            'organizationType' => 'claude_team',
            'organizationName' => 'DH',
        ],
    ]));
    file_put_contents($dir.'/.credentials.json', json_encode([
        'claudeAiOauth' => ['subscriptionType' => 'team', 'expiresAt' => 1796405821967],
    ]));

    config(['developer-tool.claude.config_dir' => $dir]);

    try {
        $this->get(route('app-settings.claude'))
            ->assertOk()
            ->assertInertia(
                fn ($page) => $page
                    ->where('status.home', $dir)
                    ->where('status.logged_in', true)
                    ->where('status.account.email', 'molitor.istvan@dh.hu')
                    ->where('status.account.plan', 'Claude Team')
            );
    } finally {
        @unlink($dir.'/.claude.json');
        @unlink($dir.'/.credentials.json');
        @rmdir($dir);
    }
});

test('usage windows come from the live endpoint when the CLI has not cached them', function () {
    // Team accounts do not get a cachedUsageUtilization on disk, so the windows must
    // come from the live OAuth usage endpoint (shape = the on-disk utilization block).
    Http::fake([
        'api.anthropic.com/api/oauth/usage' => Http::response([
            'five_hour' => ['utilization' => 4, 'resets_at' => '2026-12-04T20:29:59+00:00', 'locked_reason' => null],
            'seven_day' => ['utilization' => 7, 'resets_at' => '2026-12-09T07:59:59+00:00', 'locked_reason' => null],
            'seven_day_breakdown' => null,
        ], 200),
    ]);

    $dir = sys_get_temp_dir().'/claude-live-'.uniqid();
    mkdir($dir, 0777, true);
    file_put_contents($dir.'/.claude.json', json_encode([
        'oauthAccount' => ['emailAddress' => 'molitor.istvan@dh.hu', 'displayName' => 'Molitor István', 'organizationType' => 'claude_team'],
        // Deliberately no cachedUsageUtilization.
    ]));
    file_put_contents($dir.'/.credentials.json', json_encode([
        'claudeAiOauth' => ['accessToken' => 'tok-test', 'expiresAt' => 4102444800000],
    ]));

    config(['developer-tool.claude.config_dir' => $dir]);

    try {
        $this->get(route('app-settings.claude'))
            ->assertOk()
            ->assertInertia(
                fn ($page) => $page
                    ->where('status.account.email', 'molitor.istvan@dh.hu')
                    ->where('status.windows.0.used_percent', 4)
                    ->where('status.windows.0.remaining_percent', 96)
                    ->where('status.windows.1.used_percent', 7)
                    ->where('status.windows.1.remaining_percent', 93)
                    ->where('status.breakdown', [])
            );
    } finally {
        @unlink($dir.'/.claude.json');
        @unlink($dir.'/.credentials.json');
        @rmdir($dir);
    }
});

test('an unreadable config file is reported, not mistaken for a logout', function () {
    writeClaudeJson($this->claudeHome, [
        'oauthAccount' => ['emailAddress' => 'pilot@example.com', 'displayName' => 'Test Pilot'],
    ]);
    chmod($this->claudeHome.'/.claude.json', 0000);

    try {
        $this->get(route('app-settings.claude'))
            ->assertOk()
            ->assertInertia(
                fn ($page) => $page
                    ->where('status.config_readable', false)
                    ->where('status.logged_in', false)
            );
    } finally {
        chmod($this->claudeHome.'/.claude.json', 0600);
    }
})->skip(fn () => posix_getuid() === 0, 'root bypasses file permission checks');

test('a wiped access token is reported as needing a fresh login', function () {
    // A failed refresh empties the accessToken and zeroes expiresAt; the account is
    // still "logged in" (oauthAccount present) but cannot fetch usage or run.
    $dir = sys_get_temp_dir().'/claude-dead-'.uniqid();
    mkdir($dir, 0777, true);
    file_put_contents($dir.'/.claude.json', json_encode([
        'oauthAccount' => ['emailAddress' => 'molitor.istvan@dh.hu', 'displayName' => 'Molitor István', 'organizationType' => 'claude_team'],
    ]));
    file_put_contents($dir.'/.credentials.json', json_encode([
        'claudeAiOauth' => ['accessToken' => '', 'expiresAt' => 0],
    ]));

    config(['developer-tool.claude.config_dir' => $dir]);

    try {
        $this->get(route('app-settings.claude'))
            ->assertOk()
            ->assertInertia(
                fn ($page) => $page
                    ->where('status.logged_in', true)
                    ->where('status.needs_relogin', true)
                    ->where('status.token_expired', true)
                    // expiresAt 0 must not render as a 1970 date.
                    ->where('status.token_expires_at', null)
                    ->where('status.windows', [])
            );
    } finally {
        @unlink($dir.'/.claude.json');
        @unlink($dir.'/.credentials.json');
        @rmdir($dir);
    }
});

test('an expired but present token is refreshable, not a re-login', function () {
    // Token still present, just past its expiry: the next run refreshes it, so this
    // is the soft "token_expired" state, not needs_relogin.
    $dir = sys_get_temp_dir().'/claude-stale-'.uniqid();
    mkdir($dir, 0777, true);
    file_put_contents($dir.'/.claude.json', json_encode([
        'oauthAccount' => ['emailAddress' => 'molitor.istvan@dh.hu', 'displayName' => 'Molitor István', 'organizationType' => 'claude_team'],
    ]));
    file_put_contents($dir.'/.credentials.json', json_encode([
        // Expired well in the past, but the token string is still there.
        'claudeAiOauth' => ['accessToken' => 'tok-stale', 'expiresAt' => 1577836800000],
    ]));

    config(['developer-tool.claude.config_dir' => $dir]);

    try {
        $this->get(route('app-settings.claude'))
            ->assertOk()
            ->assertInertia(
                fn ($page) => $page
                    ->where('status.logged_in', true)
                    ->where('status.token_expired', true)
                    ->where('status.needs_relogin', false)
                    ->where('status.windows', [])
            );
    } finally {
        @unlink($dir.'/.claude.json');
        @unlink($dir.'/.credentials.json');
        @rmdir($dir);
    }
});

test('a near-exhausted weekly window is flagged critical', function () {
    writeClaudeJson($this->claudeHome, [
        'oauthAccount' => ['emailAddress' => 'pilot@example.com', 'displayName' => 'Test Pilot'],
        'cachedUsageUtilization' => [
            'fetchedAtMs' => 1796065000155,
            'utilization' => [
                'seven_day' => ['utilization' => 95, 'resets_at' => '2026-12-01T23:00:00+00:00', 'locked_reason' => null],
            ],
        ],
    ]);

    $this->get(route('app-settings.claude'))
        ->assertInertia(
            fn ($page) => $page
                ->where('status.windows.0.severity', 'critical')
                ->where('status.windows.0.remaining_percent', 5)
        );
});
