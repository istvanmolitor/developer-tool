<?php

namespace App\Services\Mcp;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * Issues and verifies the signed, expiring run tokens the project sandbox uses
 * to reach the control-plane's HTTP MCP endpoint (plan.md II./10).
 *
 * The token is the application's encrypted payload (Laravel's APP_KEY): it is
 * both tamper-proof and opaque, so no extra signing key or JWT library is
 * needed. Verification is simply a successful decrypt into a well-formed
 * {@see RunTokenPayload}; expiry is a field on the payload, checked by the
 * caller against the current time.
 */
class RunToken
{
    /**
     * How long an issued token stays valid. One hour — comfortably longer than
     * the longest permitted claude run (developer-tool.claude.timeout, 1800s),
     * so a run never outlives its own token, but short enough that a leaked
     * token's blast radius stays small (plan.md II./10.2).
     */
    public const TTL_SECONDS = 3600;

    /**
     * Mint a token for the given run, scoped to the servers it may reach,
     * valid for {@see TTL_SECONDS} from the issuing moment.
     *
     * @param  list<string>  $servers
     */
    public function issue(int $promptRunId, ?int $projectId, ?int $agentId, array $servers, int $issuedAt): string
    {
        $payload = new RunTokenPayload(
            promptRunId: $promptRunId,
            projectId: $projectId,
            agentId: $agentId,
            servers: $servers,
            expiresAt: $issuedAt + self::TTL_SECONDS,
        );

        return Crypt::encrypt($payload->toArray());
    }

    /**
     * Verify a token and return its payload, or null when it is not a token
     * this application issued (wrong key, tampered, or malformed). Expiry is
     * NOT checked here — the caller compares {@see RunTokenPayload::isExpired()}
     * against its own clock, so the time source stays testable.
     */
    public function parse(string $token): ?RunTokenPayload
    {
        try {
            $data = Crypt::decrypt($token);
        } catch (DecryptException) {
            return null;
        }

        return RunTokenPayload::fromArray($data);
    }
}
