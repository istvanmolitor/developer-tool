<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The repository of a legacy system a "modernize" project is rewritten from.
     * The legacy source is cloned into the project's read-only `legacy/` folder;
     * the project root itself starts empty and is rebuilt from scratch in the
     * assigned stack. Only set for modernization projects (nullable otherwise).
     */
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->string('legacy_git_url', 1024)->nullable()->after('git_url');
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn('legacy_git_url');
        });
    }
};
