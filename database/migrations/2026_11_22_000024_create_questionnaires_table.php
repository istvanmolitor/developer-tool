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
            // The agent context the questionnaire was created in — it carries the
            // project and the sending agent, so neither is duplicated here. Always
            // set in practice, kept nullable to match how prompt_runs carries its
            // context.
            $table->foreignId('agent_context_id')->nullable()->constrained()->cascadeOnDelete();
            // The recipient's address. A known user must log in to fill it in;
            // an external address is reached through the token link.
            $table->foreignId('recipient_mail_address_id')->nullable()->constrained('mail_addresses')->cascadeOnDelete();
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

            $table->index(['agent_context_id', 'status']);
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
