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
        Schema::create('prompts', function (Blueprint $table) {
            $table->id();
            // Machine identifier the code looks the prompt up by, e.g.
            // `task-assignment`. Never translate or prettify it — changing a
            // slug breaks the call site that asks for it.
            $table->string('slug')->unique();
            // Readable name of the prompt.
            $table->string('name');
            // Where this prompt is used, so whoever edits it knows what it
            // affects and which placeholders it is given.
            $table->text('description')->nullable();
            // The prompt text, with `{{ placeholder }}` slots the caller fills
            // in (see Prompt::render()).
            $table->longText('prompt');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('prompts');
    }
};
