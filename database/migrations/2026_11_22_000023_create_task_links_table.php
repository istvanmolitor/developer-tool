<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Directed relationships between two tasks (Jira-style issue links): the
     * link reads source → (type) → target, e.g. source *blocks* target, or
     * source *depends on* target. The type carries its own direction, so a
     * single row describes both the outward and the inward view.
     */
    public function up(): void
    {
        Schema::create('task_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('source_task_id')->constrained('tasks')->cascadeOnDelete();
            $table->foreignId('target_task_id')->constrained('tasks')->cascadeOnDelete();
            $table->string('type');
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by_agent_id')->nullable()->constrained('agents')->nullOnDelete();
            $table->timestamps();

            // At most one link of a given type between the same ordered pair.
            $table->unique(['source_task_id', 'target_task_id', 'type']);
            // The blocking gate and the inward view both read links by target.
            $table->index('target_task_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('task_links');
    }
};
