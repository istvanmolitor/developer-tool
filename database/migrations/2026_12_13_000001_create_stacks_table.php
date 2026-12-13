<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A reusable technology-stack preset. Defined once, assigned to many
     * projects; its fields are written into each assigned project's CLAUDE.md
     * so the agents developing the project follow that stack — the stack is a
     * property of the project, not of the agents.
     */
    public function up(): void
    {
        Schema::create('stacks', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            // The individual layers, each free-form and optional, so a preset can
            // describe as much or as little of the stack as it needs.
            $table->string('backend')->nullable();
            $table->string('frontend')->nullable();
            $table->string('database')->nullable();
            $table->string('testing')->nullable();
            $table->string('infra')->nullable();
            // Longer, free-text conventions/guidelines appended to the project's
            // CLAUDE.md verbatim.
            $table->text('guidelines')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stacks');
    }
};
