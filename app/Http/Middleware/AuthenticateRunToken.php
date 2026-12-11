<?php

namespace App\Http\Middleware;

use App\Services\Mcp\RunContext;
use App\Services\Mcp\RunToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards the web (HTTP) MCP endpoints the project sandbox calls. A request must
 * carry a valid, unexpired run token (`Authorization: Bearer <token>`) whose
 * scope includes the server being addressed; on success the token is bound to
 * the {@see RunContext} so the servers attribute the call to its run, project
 * and agent — the HTTP replacement for the per-process environment the stdio
 * transport uses.
 *
 * The addressed server is passed as the middleware parameter, matching the
 * route it is attached to (e.g. `AuthenticateRunToken::class.':tasks'` on the
 * `mcp/tasks` route), so the scope check cannot drift from the registration.
 */
class AuthenticateRunToken
{
    public function __construct(
        private readonly RunToken $tokens,
        private readonly RunContext $context,
    ) {}

    public function handle(Request $request, Closure $next, string $server): Response
    {
        $bearer = $request->bearerToken();

        if ($bearer === null || $bearer === '') {
            return $this->deny('Hiányzó run-token.', 401);
        }

        $payload = $this->tokens->parse($bearer);

        if ($payload === null) {
            return $this->deny('Érvénytelen run-token.', 401);
        }

        if ($payload->isExpired((int) now()->timestamp)) {
            return $this->deny('A run-token lejárt.', 401);
        }

        if (! $payload->allows($server)) {
            return $this->deny("A run-token nem jogosult a(z) „{$server}” szerverhez.", 403);
        }

        $this->context->bind($payload, $server);

        return $next($request);
    }

    private function deny(string $message, int $status): Response
    {
        return response()->json(['error' => $message], $status);
    }
}
