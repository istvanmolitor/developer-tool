<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Assign a technology stack to a project. The stack is a reusable preset
     * (nullable — a project may have none), plus optional project-specific
     * notes that extend or override the preset for this one project.
     */
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->foreignId('stack_id')
                ->nullable()
                ->after('description')
                ->constrained('stacks')
                ->nullOnDelete();
            $table->text('stack_notes')->nullable()->after('stack_id');
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropConstrainedForeignId('stack_id');
            $table->dropColumn('stack_notes');
        });
    }
};
