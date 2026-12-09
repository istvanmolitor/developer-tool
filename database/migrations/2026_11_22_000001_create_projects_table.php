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
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('path');
            $table->string('git_url')->nullable();
            // Tracks the background creation of the project directory:
            // "ready" for directories that already exist on disk, otherwise
            // "pending" → "provisioning" → "ready"/"failed" while a job runs
            // mkdir (new folder) or `git clone` (git link).
            $table->string('provision_status')->default('ready');
            $table->text('provision_error')->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_system')->default(false);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('projects');
    }
};
