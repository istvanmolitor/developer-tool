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
        Schema::create('mailboxes', function (Blueprint $table) {
            $table->id();
            // Optional owner: the agent that uses this mailbox. Null = not assigned.
            // Deleting the agent keeps the mailbox but clears the assignment.
            $table->foreignId('agent_id')->nullable()->constrained()->nullOnDelete();
            // The project the agent works on when it reads a message from this mailbox.
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name')->unique();
            // Address used as the sender of outgoing mail.
            $table->string('email');
            $table->string('from_name')->nullable();
            // Login shared by IMAP and SMTP; the password is stored encrypted.
            $table->string('username');
            $table->text('password');
            $table->string('imap_host');
            $table->unsignedSmallInteger('imap_port')->default(993);
            $table->string('imap_encryption', 10)->default('ssl');
            $table->string('imap_folder')->default('INBOX');
            $table->string('smtp_host');
            $table->unsignedSmallInteger('smtp_port')->default(465);
            $table->string('smtp_encryption', 10)->default('ssl');
            $table->boolean('is_active')->default(true);
            // When on, every newly downloaded message is handed to the agent right away.
            $table->boolean('auto_read')->default(false);
            // When on, the agent's replies are sent right away; otherwise they wait as drafts for approval.
            $table->boolean('auto_reply')->default(false);
            $table->timestamp('last_fetched_at')->nullable();
            // Highest IMAP UID ever downloaded, so deleted messages are not fetched again.
            $table->unsignedBigInteger('last_uid')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('mailboxes');
    }
};
