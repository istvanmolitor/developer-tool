<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A project's *runnable application* bookkeeping. The platform owns the host
     * port the project's app is published on (allocated once, conflict-free, and
     * never reused by another project) and the last-known run state of that app.
     * The actual Docker run environment (Dockerfile/compose/run.sh) is authored
     * by the DevOps agent per the run convention — the platform only allocates
     * the port and drives `run.sh up/down` on behalf of the UI.
     */
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            // The host port the project's app is published on. Unique so two
            // projects can never claim the same port; nullable until allocated.
            $table->unsignedInteger('app_port')->nullable()->unique()->after('stack_notes');
            // Last-known run state of the project's app container(s).
            $table->string('app_run_status')->default('stopped')->after('app_port');
            $table->timestamp('app_run_status_checked_at')->nullable()->after('app_run_status');
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            $table->dropUnique(['app_port']);
            $table->dropColumn(['app_port', 'app_run_status', 'app_run_status_checked_at']);
        });
    }
};
