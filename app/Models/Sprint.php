<?php

namespace App\Models;

use App\Enums\ProjectProfile;
use App\Enums\SprintStatus;
use Database\Factories\SprintFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Sprint extends Model
{
    /** @use HasFactory<SprintFactory> */
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * Server-managed and lifecycle fields (project_id, status, created_by,
     * started_at, completed_at) are excluded and must be set explicitly by
     * domain services or trusted callers.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'goal',
        'start_date',
        'end_date',
        'capacity_points',
        'capacity_note',
    ];

    /**
     * The model's default attribute values.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => SprintStatus::Planned->value,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'capacity_points' => 'integer',
            'status' => SprintStatus::class,
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<WorkItem, $this>
     */
    public function workItems(): HasMany
    {
        return $this->hasMany(WorkItem::class);
    }

    public function isPlanned(): bool
    {
        return $this->status === SprintStatus::Planned;
    }

    public function isActive(): bool
    {
        return $this->status === SprintStatus::Active;
    }

    public function isCompleted(): bool
    {
        return $this->status === SprintStatus::Completed;
    }

    public function isReadOnly(): bool
    {
        return $this->isCompleted();
    }

    public function belongsToProject(Project $project): bool
    {
        return $this->project_id === $project->id;
    }

    /**
     * Scope sprints to non-Lite projects accessible by the given user.
     *
     * @param  Builder<Sprint>  $query
     * @return Builder<Sprint>
     */
    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        if (! $user->is_active) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereHas(
            'project',
            static fn (Builder $projectQuery): Builder => $projectQuery
                ->accessibleBy($user)
                ->where('profile', '!=', ProjectProfile::Lite->value)
        );
    }

    /**
     * @param  Builder<Sprint>  $query
     * @return Builder<Sprint>
     */
    public function scopeForProject(Builder $query, Project|int $project): Builder
    {
        $projectId = $project instanceof Project ? $project->id : $project;

        return $query->where('project_id', $projectId);
    }

    /**
     * @param  Builder<Sprint>  $query
     * @return Builder<Sprint>
     */
    public function scopeWithStatus(Builder $query, SprintStatus $status): Builder
    {
        return $query->where('status', $status->value);
    }

    /**
     * @param  Builder<Sprint>  $query
     * @return Builder<Sprint>
     */
    public function scopePlanned(Builder $query): Builder
    {
        return $query->where('status', SprintStatus::Planned->value);
    }

    /**
     * @param  Builder<Sprint>  $query
     * @return Builder<Sprint>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', SprintStatus::Active->value);
    }

    /**
     * @param  Builder<Sprint>  $query
     * @return Builder<Sprint>
     */
    public function scopeCompleted(Builder $query): Builder
    {
        return $query->where('status', SprintStatus::Completed->value);
    }

    /**
     * @param  Builder<Sprint>  $query
     * @return Builder<Sprint>
     */
    public function scopeOrderedByDate(Builder $query): Builder
    {
        return $query->orderBy('start_date')->orderBy('id');
    }
}
