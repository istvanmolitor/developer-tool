<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Optionally place a task in a sprint. Nullable — a task may have no sprint —
     * and the sprint must belong to the same project (enforced in the request).
     * On sprint delete the tasks keep existing, just without a sprint.
     */
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->foreignId('sprint_id')
                ->nullable()
                ->after('project_id')
                ->constrained('sprints')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sprint_id');
        });
    }
};
