<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Re-introduce the `is_system` flag (dropped in
     * 2026_11_22_000026_remove_is_system_from_projects): the tool now keeps one
     * permanent "system" project that cannot be deleted and that every run with
     * no project of its own (a project-less run-agent prompt, a mailbox without a
     * project, a context whose project was deleted) falls back to. It is seeded
     * by the ProjectService and marked here with this flag.
     */
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->boolean('is_system')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn('is_system');
        });
    }
};
