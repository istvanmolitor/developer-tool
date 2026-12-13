<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Track the real running state of each project's sandbox sidecar container,
     * so the run path can check it without calling the docker daemon every time.
     * The daemon is the source of truth; this mirrors its last known answer.
     */
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->string('container_status')->default('stopped');
            $table->timestamp('container_status_checked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn(['container_status', 'container_status_checked_at']);
        });
    }
};
