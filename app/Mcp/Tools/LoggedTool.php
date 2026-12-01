<?php

namespace App\Mcp\Tools;

use App\Enums\McpToolCallStatus;
use App\Services\McpToolCallLogger;
use Illuminate\Container\Container;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\ToolInvoker;
use Throwable;

/**
 * Base for every tool whose calls are recorded in the database.
 *
 * The MCP runtime invokes a tool through `Container::call([$tool, 'handle'])`
 * (see {@see ToolInvoker}). This class makes `handle()` the
 * single logging seam: it times the call, delegates the real work to the tool's
 * own {@see run()} — resolved through the container so each tool keeps its own
 * dependency-injected signature — and writes a row for the result or the error.
 * Subclasses therefore only rename their `handle()` to `run()`; nothing else
 * changes.
 *
 * Logging never breaks a tool call: the write is guarded and a failure is
 * reported, not thrown. A failing tool still logs (status `error`) and then
 * re-throws, so the runtime's own error handling is unaffected.
 */
abstract class LoggedTool extends Tool
{
    /**
     * Entry point the MCP runtime calls. Runs the tool's own `run()` and records
     * the call.
     *
     * Every subclass defines a `run()` method — the body that used to be
     * `handle()` — with whatever dependency-injected signature it needs. It is
     * deliberately not declared abstract here: an abstract `run(Request): Response`
     * would forbid the extra injected parameters each tool's `run()` actually
     * takes (PHP rejects added required parameters as an incompatible override).
     * Instead it is resolved through the container, so each tool keeps its own
     * signature and the request is passed in explicitly.
     */
    final public function handle(Request $request): mixed
    {
        $startedAt = microtime(true);

        try {
            // @phpstan-ignore-next-line argument.type ($this has no declared run())
            $response = Container::getInstance()->call([$this, 'run'], ['request' => $request]);

            $this->record($request, $response, null, $startedAt);

            return $response;
        } catch (Throwable $exception) {
            $this->record($request, null, $exception, $startedAt);

            throw $exception;
        }
    }

    /**
     * Write the log row for one finished (or failed) call, swallowing any
     * logging error so it cannot affect the tool's own result.
     */
    private function record(Request $request, mixed $response, ?Throwable $exception, float $startedAt): void
    {
        try {
            $durationMs = (int) round((microtime(true) - $startedAt) * 1000);

            [$status, $result] = $this->resolveOutcome($response, $exception);

            app(McpToolCallLogger::class)->log(
                server: $this->serverHandle(),
                tool: $this->name(),
                arguments: $request->all(),
                result: $result,
                status: $status,
                errorMessage: $exception?->getMessage(),
                durationMs: $durationMs,
            );
        } catch (Throwable $loggingError) {
            report($loggingError);
        }
    }

    /**
     * The status and textual result to store for a response (or an exception).
     *
     * @return array{0: McpToolCallStatus, 1: string|null}
     */
    private function resolveOutcome(mixed $response, ?Throwable $exception): array
    {
        if ($exception !== null) {
            return [McpToolCallStatus::Error, null];
        }

        if ($response instanceof Response) {
            return [
                $response->isError() ? McpToolCallStatus::Error : McpToolCallStatus::Ok,
                (string) $response->content(),
            ];
        }

        // A streamed (Generator) or otherwise non-Response result: record the
        // call succeeded, but without a body we cannot cheaply materialise.
        return [McpToolCallStatus::Ok, null];
    }

    /**
     * Which MCP server this tool is serving, read from the running
     * `php artisan mcp:start <handle>` process. Falls back to `unknown` when the
     * handle cannot be determined (e.g. a non-stdio context).
     */
    private function serverHandle(): string
    {
        $argv = $_SERVER['argv'] ?? [];

        if (! is_array($argv)) {
            return 'unknown';
        }

        foreach ($argv as $index => $argument) {
            if ($argument === 'mcp:start') {
                return (string) ($argv[$index + 1] ?? 'unknown');
            }
        }

        return 'unknown';
    }
}
