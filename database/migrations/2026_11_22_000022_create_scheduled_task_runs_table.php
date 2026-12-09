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
        Schema::create('scheduled_task_runs', function (Blueprint $table) {
            $table->id();
            // The scheduled task this run came from, and the prompt run it queued.
            // Both go when their parent is removed — the log is history of a run,
            // meaningless once the task or the run it points at is gone.
            $table->foreignId('scheduled_task_id')->constrained()->cascadeOnDelete();
            $table->foreignId('prompt_run_id')->constrained()->cascadeOnDelete();
            // When the scheduler queued this occurrence. No updated_at — a log row
            // is written once and never changes.
            $table->timestamp('created_at')->nullable();

            $table->index(['scheduled_task_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('scheduled_task_runs');
    }
};
