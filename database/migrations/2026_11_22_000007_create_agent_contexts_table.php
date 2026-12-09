<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * An agent context is a `claude -p` conversation the runs of a chat (or a
     * task) share through its session id.
     */
    public function up(): void
    {
        Schema::create('agent_contexts', function (Blueprint $table) {
            $table->id();
            // All nullable + null-on-delete so a context's history survives the
            // deletion of its project, agent or user.
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('agent_id')->nullable()->constrained()->nullOnDelete();
            // The task the context works on, so a task's runs talk to claude in a
            // conversation of their own, apart from the chat the user has with the
            // agent. Null for every chat context; null on delete so a finished
            // task's conversation survives the deletion of the task.
            $table->foreignId('task_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // The `claude -p` session id, known once the context's first run finished.
            $table->string('session_id')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['project_id', 'agent_id', 'user_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('agent_contexts');
    }
};
