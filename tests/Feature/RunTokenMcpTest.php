<?php

use App\Http\Middleware\AuthenticateRunToken;
use App\Models\Agent;
use App\Models\Project;
use App\Models\PromptRun;
use App\Services\AgentMcpConfig;
use App\Services\Mcp\RunContext;
use App\Services\Mcp\RunToken;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;

/**
 * A run of the given agent, so a config/token can be built for it.
 */
function tokenRunFor(Agent $agent): PromptRun
{
    return PromptRun::factory()
        ->inContext(['project_id' => Project::factory()->create()->id, 'agent_id' => $agent->id])
        ->create();
}

/**
 * A POST request to a web MCP route carrying the given bearer token (or none).
 */
function mcpRequest(?string $token): Request
{
    $request = Request::create('/mcp/tasks', 'POST');

    if ($token !== null) {
        $request->headers->set('Authorization', 'Bearer '.$token);
    }

    return $request;
}

// --- The token itself ------------------------------------------------------

test('a run token round-trips its run, scope and expiry', function () {
    $token = app(RunToken::class)->issue(42, 7, 3, ['tasks', 'messages'], now()->timestamp);

    $payload = app(RunToken::class)->parse($token);

    expect($payload)->not->toBeNull();
    expect($payload->promptRunId)->toBe(42);
    expect($payload->projectId)->toBe(7);
    expect($payload->agentId)->toBe(3);
    expect($payload->allows('tasks'))->toBeTrue();
    expect($payload->allows('messages'))->toBeTrue();
    expect($payload->allows('docs'))->toBeFalse();
    expect($payload->isExpired(now()->timestamp))->toBeFalse();
});

test('a run token is valid up to its ttl and expired after', function () {
    $issuedAt = now()->timestamp;

    $payload = app(RunToken::class)->parse(
        app(RunToken::class)->issue(1, null, null, ['tasks'], $issuedAt),
    );

    expect($payload->isExpired($issuedAt + RunToken::TTL_SECONDS - 1))->toBeFalse();
    expect($payload->isExpired($issuedAt + RunToken::TTL_SECONDS))->toBeTrue();
});

test('a tampered or foreign token does not parse', function () {
    expect(app(RunToken::class)->parse('not-a-real-token'))->toBeNull();
    expect(app(RunToken::class)->parse(base64_encode('{"run":1}')))->toBeNull();
});

// --- The middleware --------------------------------------------------------

test('the run-token middleware rejects a request with no token', function () {
    $response = app(AuthenticateRunToken::class)->handle(
        mcpRequest(null),
        fn () => new HttpResponse('ok'),
        'tasks',
    );

    expect($response->getStatusCode())->toBe(401);
});

test('the run-token middleware rejects an invalid token', function () {
    $response = app(AuthenticateRunToken::class)->handle(
        mcpRequest('garbage'),
        fn () => new HttpResponse('ok'),
        'tasks',
    );

    expect($response->getStatusCode())->toBe(401);
});

test('the run-token middleware rejects an expired token', function () {
    $expired = app(RunToken::class)->issue(1, null, null, ['tasks'], now()->timestamp - RunToken::TTL_SECONDS - 10);

    $response = app(AuthenticateRunToken::class)->handle(
        mcpRequest($expired),
        fn () => new HttpResponse('ok'),
        'tasks',
    );

    expect($response->getStatusCode())->toBe(401);
});

test('the run-token middleware rejects a server outside the token scope', function () {
    $token = app(RunToken::class)->issue(1, null, null, ['tasks'], now()->timestamp);

    // The token grants `tasks`, but this route serves `messages`.
    $response = app(AuthenticateRunToken::class)->handle(
        mcpRequest($token),
        fn () => new HttpResponse('ok'),
        'messages',
    );

    expect($response->getStatusCode())->toBe(403);
});

test('the run-token middleware passes a valid in-scope token and binds the run context', function () {
    $token = app(RunToken::class)->issue(99, 5, 8, ['tasks'], now()->timestamp);

    $passed = false;

    $response = app(AuthenticateRunToken::class)->handle(
        mcpRequest($token),
        function () use (&$passed) {
            $passed = true;

            return new HttpResponse('ok');
        },
        'tasks',
    );

    expect($passed)->toBeTrue();
    expect($response->getStatusCode())->toBe(200);

    // The same scoped RunContext the servers resolve now answers from the token.
    $context = app(RunContext::class);
    expect($context->promptRunId())->toBe(99);
    expect($context->loggingRunId())->toBe(99);
    expect($context->server())->toBe('tasks');
    expect($context->token()?->projectId)->toBe(5);
});

// --- AgentMcpConfig HTTP mode ---------------------------------------------

test('with the sandbox on and an mcp base url, servers are HTTP with a scoped token', function () {
    config()->set('developer-tool.sandbox.enabled', true);
    config()->set('developer-tool.sandbox.mcp_base_url', 'http://control-plane.test:8000');

    $agent = Agent::factory()->create(['tools' => [
        'mcp__tasks__next-task',
        'mcp__messages__send-message',
    ]]);
    $run = tokenRunFor($agent);

    $servers = (new AgentMcpConfig($agent, $run))->servers();

    expect(array_keys($servers))->toBe(['tasks', 'messages']);

    expect($servers['tasks']['type'])->toBe('http');
    expect($servers['tasks']['url'])->toBe('http://control-plane.test:8000/mcp/tasks');
    expect($servers['messages']['url'])->toBe('http://control-plane.test:8000/mcp/messages');

    // Each server carries a bearer token; it decodes to this run, scoped to
    // exactly the granted servers.
    $header = $servers['tasks']['headers']['Authorization'];
    expect($header)->toStartWith('Bearer ');

    $payload = app(RunToken::class)->parse(substr($header, 7));
    expect($payload->promptRunId)->toBe($run->id);
    expect($payload->servers)->toBe(['tasks', 'messages']);
    expect($payload->allows('docs'))->toBeFalse();
});

test('with the sandbox off, servers stay stdio', function () {
    config()->set('developer-tool.sandbox.enabled', false);

    $agent = Agent::factory()->create(['tools' => ['mcp__tasks__next-task']]);

    $servers = (new AgentMcpConfig($agent, tokenRunFor($agent)))->servers();

    expect($servers['tasks']['command'])->toBe('php');
    expect($servers['tasks'])->not->toHaveKey('url');
});
