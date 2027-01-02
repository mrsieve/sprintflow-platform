<?php

namespace App\Models;

use App\Enums\ProjectCriticality;
use App\Enums\ProjectProfile;
use App\Enums\ProjectStatus;
use App\Enums\SprintStatus;
use App\Enums\UserRole;
use App\Enums\WorkItemType;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'key',
        'name',
        'objective',
        'description',
        'manager_id',
        'product_owner_id',
        'team_size',
        'duration_weeks',
        'start_date',
        'end_date',
        'has_external_customer',
        'requires_contract',
        'criticality',
        'suggested_profile',
        'profile',
        'profile_override_reason',
    ];

    /**
     * The model's default attribute values.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => ProjectStatus::Draft->value,
        'has_external_customer' => false,
        'requires_contract' => false,
        'next_item_number' => 1,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'team_size' => 'integer',
            'duration_weeks' => 'integer',
            'next_item_number' => 'integer',
            'start_date' => 'date',
            'end_date' => 'date',
            'has_external_customer' => 'boolean',
            'requires_contract' => 'boolean',
            'criticality' => ProjectCriticality::class,
            'suggested_profile' => ProjectProfile::class,
            'profile' => ProjectProfile::class,
            'status' => ProjectStatus::class,
            'activated_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function productOwner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'product_owner_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<ProjectMember, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(ProjectMember::class);
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'project_members')
            ->withPivot(['added_by', 'joined_at'])
            ->withTimestamps();
    }

    /**
     * @return HasMany<WorkItem, $this>
     */
    public function workItems(): HasMany
    {
        return $this->hasMany(WorkItem::class);
    }

    /**
     * @return HasMany<WorkItem, $this>
     */
    public function epics(): HasMany
    {
        return $this->hasMany(WorkItem::class)
            ->where('type', WorkItemType::Epic->value);
    }

    /**
     * @return HasMany<BoardColumn, $this>
     */
    public function boardColumns(): HasMany
    {
        return $this->hasMany(BoardColumn::class)
            ->orderBy('position');
    }

    /**
     * @return HasMany<Sprint, $this>
     */
    public function sprints(): HasMany
    {
        return $this->hasMany(Sprint::class)
            ->orderBy('start_date')
            ->orderBy('id');
    }

    /**
     * @return HasOne<Sprint, $this>
     */
    public function activeSprint(): HasOne
    {
        return $this->hasOne(Sprint::class)
            ->where('status', SprintStatus::Active->value);
    }

    public function isDraft(): bool
    {
        return $this->status === ProjectStatus::Draft;
    }

    public function isActive(): bool
    {
        return $this->status === ProjectStatus::Active;
    }

    public function supportsSprints(): bool
    {
        return $this->profile !== ProjectProfile::Lite;
    }

    public function isManagedBy(User $user): bool
    {
        return $this->manager_id === $user->id;
    }

    public function hasMember(User $user): bool
    {
        if ($this->relationLoaded('members')) {
            return $this->members->contains('id', $user->id);
        }

        if ($this->relationLoaded('memberships')) {
            return $this->memberships->contains('user_id', $user->id);
        }

        return $this->memberships()->where('user_id', $user->id)->exists();
    }

    /**
     * Scope projects visible to the given user according to role and membership rules.
     *
     * @param  Builder<Project>  $query
     * @return Builder<Project>
     */
    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        if (! $user->is_active) {
            return $query->whereRaw('1 = 0');
        }

        return match ($user->role) {
            UserRole::Admin => $query,
            UserRole::ProjectManager => $query->where(function (Builder $projectQuery) use ($user): void {
                $projectQuery->where('manager_id', $user->id)
                    ->orWhere('created_by', $user->id)
                    ->orWhereHas('memberships', fn (Builder $membershipQuery) => $membershipQuery->where('user_id', $user->id));
            }),
            UserRole::ProductOwner => $query->where(function (Builder $projectQuery) use ($user): void {
                $projectQuery->where('product_owner_id', $user->id)
                    ->orWhereHas('memberships', fn (Builder $membershipQuery) => $membershipQuery->where('user_id', $user->id));
            }),
            UserRole::Developer, UserRole::QA => $query->whereHas(
                'memberships',
                fn (Builder $membershipQuery) => $membershipQuery->where('user_id', $user->id)
            ),
        };
    }
}
