<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Bind a context to the task it works on, so a task's runs talk to claude in a
     * conversation of their own, apart from the chat the user has with the agent.
     * Null for every chat context; null on delete so a finished task's conversation
     * survives the deletion of the task.
     */
    public function up(): void
    {
        Schema::table('agent_contexts', function (Blueprint $table) {
            $table->foreignId('task_id')->nullable()->after('agent_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('agent_contexts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('task_id');
        });
    }
};
