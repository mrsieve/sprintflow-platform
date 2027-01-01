<?php

namespace App\Models;

use App\Enums\WorkItemStatus;
use Database\Factories\BoardColumnFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BoardColumn extends Model
{
    /** @use HasFactory<BoardColumnFactory> */
    use HasFactory;

    /**
     * Default Kanban board column definitions per DATABASE-DESIGN.md.
     *
     * @var list<array{status: WorkItemStatus, name: string, position: int, wip_limit: int|null}>
     */
    public const DEFAULT_COLUMNS = [
        [
            'status' => WorkItemStatus::Todo,
            'name' => 'To Do',
            'position' => 1,
            'wip_limit' => null,
        ],
        [
            'status' => WorkItemStatus::InProgress,
            'name' => 'In Progress',
            'position' => 2,
            'wip_limit' => 5,
        ],
        [
            'status' => WorkItemStatus::Review,
            'name' => 'Review',
            'position' => 3,
            'wip_limit' => 3,
        ],
        [
            'status' => WorkItemStatus::Done,
            'name' => 'Done',
            'position' => 4,
            'wip_limit' => null,
        ],
    ];

    /**
     * The attributes that are mass assignable.
     * project_id is excluded so columns cannot be reassigned across projects.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'status',
        'position',
        'wip_limit',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => WorkItemStatus::class,
            'position' => 'integer',
            'wip_limit' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function hasWipLimit(): bool
    {
        return $this->wip_limit !== null;
    }

    /**
     * @param  Builder<BoardColumn>  $query
     * @return Builder<BoardColumn>
     */
    public function scopeForProject(Builder $query, Project|int $project): Builder
    {
        $projectId = $project instanceof Project ? $project->id : $project;

        return $query->where('project_id', $projectId);
    }

    /**
     * @param  Builder<BoardColumn>  $query
     * @return Builder<BoardColumn>
     */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('position');
    }
}
