<?php

use App\Enums\WorkItemStatus;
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
        Schema::create('work_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            // Foreign key constraint to sprints is added in SF-301 after the sprints table is created.
            $table->unsignedBigInteger('sprint_id')->nullable();
            $table->foreignId('parent_id')->nullable()->constrained('work_items')->nullOnDelete();
            $table->unsignedInteger('item_number');
            $table->string('item_key', 40)->unique();
            $table->string('title', 255);
            $table->longText('description')->nullable();
            $table->longText('acceptance_criteria')->nullable();
            $table->unsignedInteger('story_points')->default(0);
            $table->unsignedInteger('estimated_minutes')->nullable();
            $table->string('type', 30);
            $table->string('priority', 30);
            $table->string('status', 30)->default(WorkItemStatus::Todo->value);
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reporter_id')->constrained('users')->restrictOnDelete();
            $table->date('due_date')->nullable();
            $table->unsignedInteger('backlog_position')->nullable();
            $table->unsignedInteger('board_position')->default(0);
            $table->boolean('is_blocked')->default(false);
            $table->text('blocked_reason')->nullable();
            $table->foreignId('blocked_owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('blocked_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('done_at')->nullable();
            $table->timestamp('status_changed_at')->useCurrent();
            $table->unsignedInteger('reopened_count')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['project_id', 'item_number']);
            $table->index(['project_id', 'status']);
            $table->index(['project_id', 'type']);
            $table->index(['project_id', 'assignee_id']);
            $table->index(['project_id', 'backlog_position']);
            $table->index(['project_id', 'status', 'board_position']);
            $table->index('sprint_id');
            $table->index(['is_blocked', 'blocked_at']);
            $table->index('status_changed_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('work_items');
    }
};
