<?php

namespace App\Models;

use App\Enums\WorkItemPriority;
use App\Enums\WorkItemStatus;
use App\Enums\WorkItemType;
use Database\Factories\WorkItemFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class WorkItem extends Model
{
    /** @use HasFactory<WorkItemFactory> */
    use HasFactory, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * Server-managed and workflow-protected fields (project_id, sprint_id,
     * item_number, item_key, status, reporter_id, positions, blocking metadata,
     * lifecycle timestamps, and reopened_count) are excluded and must be set
     * explicitly by domain services or trusted callers.
     *
     * @var list<string>
     */
    protected $fillable = [
        'parent_id',
        'title',
        'description',
        'acceptance_criteria',
        'story_points',
        'estimated_minutes',
        'type',
        'priority',
        'assignee_id',
        'due_date',
    ];

    /**
     * The model's default attribute values.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'story_points' => 0,
        'priority' => WorkItemPriority::Medium->value,
        'status' => WorkItemStatus::Todo->value,
        'board_position' => 0,
        'is_blocked' => false,
        'reopened_count' => 0,
    ];

    protected static function booted(): void
    {
        static::creating(function (WorkItem $workItem): void {
            if ($workItem->status_changed_at === null) {
                $workItem->status_changed_at = now();
            }
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'item_number' => 'integer',
            'story_points' => 'integer',
            'estimated_minutes' => 'integer',
            'backlog_position' => 'integer',
            'board_position' => 'integer',
            'reopened_count' => 'integer',
            'is_blocked' => 'boolean',
            'type' => WorkItemType::class,
            'priority' => WorkItemPriority::class,
            'status' => WorkItemStatus::class,
            'due_date' => 'date',
            'blocked_at' => 'datetime',
            'started_at' => 'datetime',
            'done_at' => 'datetime',
            'status_changed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return BelongsTo<Sprint, $this>
     */
    public function sprint(): BelongsTo
    {
        return $this->belongsTo(Sprint::class);
    }

    /**
     * @return BelongsTo<WorkItem, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<WorkItem, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function blockedOwner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'blocked_owner_id');
    }

    /**
     * @return HasMany<StatusHistory, $this>
     */
    public function statusHistories(): HasMany
    {
        return $this->hasMany(StatusHistory::class);
    }

    public function isEpic(): bool
    {
        return $this->type === WorkItemType::Epic;
    }

    public function isStory(): bool
    {
        return $this->type === WorkItemType::Story;
    }

    public function isTask(): bool
    {
        return $this->type === WorkItemType::Task;
    }

    public function isBug(): bool
    {
        return $this->type === WorkItemType::Bug;
    }

    public function isDone(): bool
    {
        return $this->status === WorkItemStatus::Done;
    }

    public function isReopened(): bool
    {
        return $this->reopened_count > 0;
    }

    public function isBlocked(): bool
    {
        return (bool) $this->is_blocked;
    }

    public function belongsToProject(Project $project): bool
    {
        return $this->project_id === $project->id;
    }

    /**
     * Format estimated working minutes as human-readable hours and minutes.
     */
    public function formattedEstimatedTime(): ?string
    {
        if ($this->estimated_minutes === null) {
            return null;
        }

        $minutes = max(0, $this->estimated_minutes);
        $hours = intdiv($minutes, 60);
        $remainingMinutes = $minutes % 60;

        if ($hours > 0 && $remainingMinutes > 0) {
            return "{$hours}h {$remainingMinutes}m";
        }

        if ($hours > 0) {
            return "{$hours}h";
        }

        return "{$remainingMinutes}m";
    }

    /**
     * Scope work items to projects accessible by the given user.
     *
     * @param  Builder<WorkItem>  $query
     * @return Builder<WorkItem>
     */
    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        if (! $user->is_active) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereHas(
            'project',
            static fn (Builder $projectQuery): Builder => $projectQuery->accessibleBy($user)
        );
    }

    /**
     * @param  Builder<WorkItem>  $query
     * @return Builder<WorkItem>
     */
    public function scopeForProject(Builder $query, Project|int $project): Builder
    {
        $projectId = $project instanceof Project ? $project->id : $project;

        return $query->where('project_id', $projectId);
    }

    /**
     * @param  Builder<WorkItem>  $query
     * @return Builder<WorkItem>
     */
    public function scopeOfType(Builder $query, WorkItemType $type): Builder
    {
        return $query->where('type', $type->value);
    }

    /**
     * @param  Builder<WorkItem>  $query
     * @return Builder<WorkItem>
     */
    public function scopeWithStatus(Builder $query, WorkItemStatus $status): Builder
    {
        return $query->where('status', $status->value);
    }

    /**
     * @param  Builder<WorkItem>  $query
     * @return Builder<WorkItem>
     */
    public function scopeEpics(Builder $query): Builder
    {
        return $query->where('type', WorkItemType::Epic->value);
    }

    /**
     * @param  Builder<WorkItem>  $query
     * @return Builder<WorkItem>
     */
    public function scopeUnassigned(Builder $query): Builder
    {
        return $query->whereNull('assignee_id');
    }

    /**
     * @param  Builder<WorkItem>  $query
     * @return Builder<WorkItem>
     */
    public function scopeInBacklog(Builder $query): Builder
    {
        return $query->whereNull('sprint_id');
    }

    /**
     * Scope work items that are currently marked as blocked.
     * Uses the composite (is_blocked, blocked_at) index for Attention Feed compatibility.
     *
     * @param  Builder<WorkItem>  $query
     * @return Builder<WorkItem>
     */
    public function scopeBlocked(Builder $query): Builder
    {
        return $query->where('is_blocked', true);
    }

    /**
     * Scope work items that are not currently marked as blocked.
     *
     * @param  Builder<WorkItem>  $query
     * @return Builder<WorkItem>
     */
    public function scopeUnblocked(Builder $query): Builder
    {
        return $query->where('is_blocked', false);
    }

    /**
     * @param  Builder<WorkItem>  $query
     * @return Builder<WorkItem>
     */
    public function scopeOrderedForBacklog(Builder $query): Builder
    {
        return $query
            ->orderByRaw('CASE WHEN backlog_position IS NULL THEN 1 ELSE 0 END')
            ->orderBy('backlog_position')
            ->orderBy('item_number');
    }

    /**
     * Order work items within a Kanban column, preparing for SF-206 board_position
     * while preserving existing Backlog ordering and deterministic item_number order.
     *
     * @param  Builder<WorkItem>  $query
     * @return Builder<WorkItem>
     */
    public function scopeOrderedForBoard(Builder $query): Builder
    {
        return $query
            ->orderBy('board_position')
            ->orderByRaw('CASE WHEN backlog_position IS NULL THEN 1 ELSE 0 END')
            ->orderBy('backlog_position')
            ->orderBy('item_number');
    }
}
