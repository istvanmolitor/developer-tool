<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('mcp_tool_calls', function (Blueprint $table) {
            $table->id();

            // The prompt run that made the call, when the MCP server was started
            // for one (its id arrives in the server's environment). A call made
            // by Claude Code directly — from .mcp.json, outside any run — has none.
            // The acting agent and project are not stored: they are derived from
            // the run's context (prompt_run -> agent_context), so there is nothing
            // to keep in sync here.
            $table->foreignId('prompt_run_id')->nullable()->constrained()->nullOnDelete();

            // Which MCP server the tool belongs to, e.g. `tasks`, and the tool's
            // own name, e.g. `get-task` — read from the running mcp:start process.
            $table->string('server');
            $table->string('tool');

            // The arguments the tool was called with, as the client sent them.
            $table->json('arguments')->nullable();

            // Whether the call succeeded or raised an error (see McpToolCallStatus).
            $table->string('status');
            // The tool's answer as text (JSON for a json response). Can be large,
            // so the list page never selects it — only the details view does.
            $table->longText('result')->nullable();
            // The exception message when the call failed.
            $table->text('error_message')->nullable();
            // How long the tool took to run, in milliseconds.
            $table->unsignedInteger('duration_ms')->nullable();

            // Calls are written once and never updated, so there is no updated_at.
            $table->timestamp('created_at')->nullable();

            // The list page filters and sorts by these.
            $table->index(['server', 'tool']);
            $table->index('status');
            $table->index('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('mcp_tool_calls');
    }
};
