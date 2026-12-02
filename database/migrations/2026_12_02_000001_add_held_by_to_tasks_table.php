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
        Schema::table('tasks', function (Blueprint $table) {
            // The agent currently holding (actively working) the task. Set when
            // the queue dispatches the task, cleared when its run finishes. While
            // non-null the task is out of the execution queue and the serial
            // processor treats the system as busy.
            $table->foreignId('held_by_agent_id')
                ->nullable()
                ->after('agent_id')
                ->constrained('agents')
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('held_by_agent_id');
        });
    }
};
