<?php

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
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
        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            // Every task belongs to a project; deleting the project removes its tasks.
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            // Optional assignee: the agent responsible for the task. Null = unassigned.
            // Deleting the agent leaves the task but clears the assignment.
            $table->foreignId('agent_id')->nullable()->constrained()->nullOnDelete();
            // The agent currently holding (actively working) the task. Set when
            // the queue dispatches the task, cleared when its run finishes. While
            // non-null the task is out of the execution queue and the serial
            // processor treats the system as busy.
            $table->foreignId('held_by_agent_id')->nullable()->constrained('agents')->nullOnDelete();
            // Who created the task: either a user (web UI) or an agent (tasks MCP).
            // Exactly one is set; both null for rows created before this existed.
            // Deleting the creator leaves the task but clears the link.
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by_agent_id')->nullable()->constrained('agents')->nullOnDelete();
            $table->string('title');
            // Kind of work: development / design / bug / documentation / testing / other.
            $table->string('type')->default(TaskType::Development->value);
            $table->text('description')->nullable();
            // Workflow state: draft / todo / in_progress / done / closed.
            $table->string('status')->default(TaskStatus::Todo->value);
            // When set, the task is meant to run automatically (no manual start).
            $table->boolean('auto_run')->default(false);
            // Importance: low / medium / high.
            $table->string('priority')->default(TaskPriority::Medium->value);
            $table->date('due_date')->nullable();
            // Manual ordering within a project's list (ascending).
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            $table->index(['project_id', 'status']);
            $table->index(['project_id', 'position']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tasks');
    }
};
