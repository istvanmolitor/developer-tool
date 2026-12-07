<?php

use App\Enums\QuestionnaireStatus;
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
        Schema::create('questionnaires', function (Blueprint $table) {
            $table->id();
            // Every questionnaire belongs to a project; deleting it removes them.
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            // The agent that created and sent the questionnaire, notified on approval.
            $table->foreignId('created_by_agent_id')->nullable()->constrained('agents')->nullOnDelete();
            // When the recipient is a known user they must log in to fill it in;
            // otherwise it is an external address reached through the token link.
            $table->foreignId('recipient_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('recipient_email');
            $table->string('title');
            $table->text('description')->nullable();
            // The hash in the fill-in link; the public route resolves by it.
            $table->string('token', 64)->unique();
            // Workflow state: draft / sent / answered / approved.
            $table->string('status')->default(QuestionnaireStatus::Draft->value);
            // The run queued for the sending agent when the answers are approved.
            $table->foreignId('prompt_run_id')->nullable()->constrained('prompt_runs')->nullOnDelete();
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->index(['project_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('questionnaires');
    }
};
