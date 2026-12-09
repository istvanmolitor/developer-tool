<?php

use App\Enums\QuestionType;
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
        Schema::create('questionnaire_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('questionnaire_id')->constrained()->cascadeOnDelete();
            $table->string('label');
            // Input kind: text / textarea / number / boolean / choice.
            $table->string('type')->default(QuestionType::Text->value);
            // The list of options for a `choice` question.
            $table->json('options')->nullable();
            $table->boolean('required')->default(false);
            // The recipient's saved answer (a draft until the questionnaire is approved).
            $table->text('answer')->nullable();
            // Manual ordering within the questionnaire (ascending).
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            $table->index(['questionnaire_id', 'position']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('questionnaire_questions');
    }
};
