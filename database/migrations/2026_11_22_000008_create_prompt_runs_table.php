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
        Schema::create('prompt_runs', function (Blueprint $table) {
            $table->id();
            // The conversation this run belongs to. The project, agent and user a
            // run executes as all live on the context (prompt_runs -> agent_context),
            // so there is nothing to keep in sync here. Null-on-delete so a run's
            // history survives the deletion of its context.
            $table->foreignId('agent_context_id')->nullable()->constrained()->nullOnDelete();
            $table->text('prompt');
            $table->string('status')->default('pending')->index();
            $table->integer('exit_code')->nullable();
            $table->longText('output')->nullable();
            $table->longText('error_output')->nullable();
            // USD cost reported by `claude -p --output-format json`
            // (total_cost_usd). Nullable: older runs and non-JSON results
            // carry no cost. decimal(12, 6) keeps sub-cent precision.
            $table->decimal('cost_usd', 12, 6)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            // A run is created once and streamed onto in place — there is no
            // meaningful "updated_at", so only track when it was created.
            $table->timestamp('created_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('prompt_runs');
    }
};
