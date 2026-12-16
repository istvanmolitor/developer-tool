<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ties an agent message to a task, so a message can carry the hand-off from
     * one agent to the next on a specific task. Nullable: a null task_id is the
     * existing task-independent agent-to-agent message; a set task_id is a
     * task hand-off, delivered to the recipient through the get-task-focus tool.
     *
     * nullOnDelete: deleting a task leaves its messages as plain (task-less)
     * messages rather than destroying them.
     */
    public function up(): void
    {
        Schema::table('agent_messages', function (Blueprint $table) {
            $table->foreignId('task_id')->nullable()->after('project_id')->constrained()->nullOnDelete();

            // Delivery looks up a recipient's messages for one task, in time order.
            $table->index(['task_id', 'recipient_agent_id']);
        });
    }

    public function down(): void
    {
        Schema::table('agent_messages', function (Blueprint $table) {
            $table->dropIndex(['task_id', 'recipient_agent_id']);
            $table->dropConstrainedForeignId('task_id');
        });
    }
};
