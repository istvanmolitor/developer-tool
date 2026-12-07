<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Normalize questionnaires onto the agent context they were created in and a
     * mail address for the recipient, dropping the project, agent, recipient-user
     * and recipient-email columns those duplicate.
     *
     * Existing rows are preserved: each questionnaire's project + sending agent is
     * matched to an agent context (a chat context preferred), or a fresh one is
     * created when none fits; its recipient e-mail is recorded as a mail address.
     * The new foreign keys are left nullable to match how prompt_runs carries its
     * context — always set in practice, kept lenient at the database level.
     */
    public function up(): void
    {
        // Each step is guarded so the migration can be re-run after a mid-way
        // failure: MySQL commits DDL immediately, so a half-applied up() must be
        // able to pick up where it left off rather than trip on its own columns.
        Schema::table('questionnaires', function (Blueprint $table) {
            if (! Schema::hasColumn('questionnaires', 'agent_context_id')) {
                $table->foreignId('agent_context_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
            }
            if (! Schema::hasColumn('questionnaires', 'recipient_mail_address_id')) {
                $table->foreignId('recipient_mail_address_id')->nullable()->after('agent_context_id')->constrained('mail_addresses')->cascadeOnDelete();
            }
        });

        // Backfill only the rows still missing their anchor (safe to re-run).
        DB::table('questionnaires')->whereNull('agent_context_id')->orderBy('id')->lazyById()->each(function (object $questionnaire): void {
            DB::table('questionnaires')->where('id', $questionnaire->id)->update([
                'agent_context_id' => $this->contextIdFor($questionnaire),
                'recipient_mail_address_id' => $this->mailAddressIdFor((string) $questionnaire->recipient_email),
            ]);
        });

        if (Schema::hasColumn('questionnaires', 'project_id')) {
            // MySQL backs the project_id foreign key with the composite index, so
            // the foreign keys go first, then the index, then the columns.
            Schema::table('questionnaires', function (Blueprint $table) {
                $table->dropForeign(['project_id']);
                $table->dropForeign(['created_by_agent_id']);
                $table->dropForeign(['recipient_user_id']);
            });

            Schema::table('questionnaires', function (Blueprint $table) {
                $table->dropIndex(['project_id', 'status']);
            });

            Schema::table('questionnaires', function (Blueprint $table) {
                $table->dropColumn(['project_id', 'created_by_agent_id', 'recipient_user_id', 'recipient_email']);
                $table->index(['agent_context_id', 'status']);
            });
        }
    }

    /**
     * Reverse: restore the project / agent / recipient columns from the context and
     * mail address, then drop the normalized foreign keys. Nullability is left
     * lenient — a down migration need not reproduce the original NOT NULL columns.
     */
    public function down(): void
    {
        Schema::table('questionnaires', function (Blueprint $table) {
            $table->foreignId('project_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by_agent_id')->nullable()->after('project_id')->constrained('agents')->nullOnDelete();
            $table->foreignId('recipient_user_id')->nullable()->after('created_by_agent_id')->constrained('users')->nullOnDelete();
            $table->string('recipient_email')->nullable()->after('recipient_user_id');
        });

        DB::table('questionnaires')->orderBy('id')->lazyById()->each(function (object $questionnaire): void {
            $context = DB::table('agent_contexts')->where('id', $questionnaire->agent_context_id)->first();
            $email = DB::table('mail_addresses')->where('id', $questionnaire->recipient_mail_address_id)->value('mail');

            DB::table('questionnaires')->where('id', $questionnaire->id)->update([
                'project_id' => $context?->project_id,
                'created_by_agent_id' => $context?->agent_id,
                'recipient_user_id' => $email === null
                    ? null
                    : DB::table('users')->whereRaw('LOWER(email) = ?', [Str::lower($email)])->value('id'),
                'recipient_email' => $email,
            ]);
        });

        // Foreign keys first, then the index backing agent_context_id, then columns.
        Schema::table('questionnaires', function (Blueprint $table) {
            $table->dropForeign(['agent_context_id']);
            $table->dropForeign(['recipient_mail_address_id']);
        });

        Schema::table('questionnaires', function (Blueprint $table) {
            $table->dropIndex(['agent_context_id', 'status']);
        });

        Schema::table('questionnaires', function (Blueprint $table) {
            $table->dropColumn(['agent_context_id', 'recipient_mail_address_id']);
            $table->index(['project_id', 'status']);
        });
    }

    /**
     * The id of an agent context for the questionnaire's project and sending agent —
     * an existing one (a chat context, i.e. no task, preferred) or a fresh one.
     */
    private function contextIdFor(object $questionnaire): int
    {
        $query = DB::table('agent_contexts')->where('project_id', $questionnaire->project_id);

        if ($questionnaire->created_by_agent_id === null) {
            $query->whereNull('agent_id');
        } else {
            $query->where('agent_id', $questionnaire->created_by_agent_id);
        }

        $contextId = $query
            ->orderByRaw('task_id is null desc')
            ->orderByDesc('id')
            ->value('id');

        return $contextId ?? DB::table('agent_contexts')->insertGetId([
            'project_id' => $questionnaire->project_id,
            'agent_id' => $questionnaire->created_by_agent_id,
            'task_id' => null,
            'user_id' => null,
            'session_id' => null,
            'created_at' => $questionnaire->created_at ?? now(),
        ]);
    }

    /**
     * The id of the mail address for the recipient e-mail, recorded (lowercased) if
     * it is not already stored.
     */
    private function mailAddressIdFor(string $email): int
    {
        $email = Str::lower(trim($email));

        return DB::table('mail_addresses')->where('mail', $email)->value('id')
            ?? DB::table('mail_addresses')->insertGetId([
                'mail' => $email,
                'name' => null,
                'is_spam' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
    }
};
