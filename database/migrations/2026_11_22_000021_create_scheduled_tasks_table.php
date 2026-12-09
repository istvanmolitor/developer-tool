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
        Schema::create('scheduled_tasks', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            // The project the prompt runs against, and the agent that runs it. Both
            // are cleared (not cascaded) when deleted, so the row survives and the
            // scheduler simply skips it until reassigned.
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('agent_id')->nullable()->constrained()->nullOnDelete();
            // The prompt text handed to the agent on every scheduled run.
            $table->text('prompt');
            // Standard five-field cron expression driving the recurrence.
            $table->string('cron_expression');
            $table->boolean('is_active')->default(true);
            // The moment the most recent occurrence was queued, so an occurrence
            // never fires twice and a missed minute still fires on a later tick.
            $table->timestamp('last_run_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('scheduled_tasks');
    }
};
