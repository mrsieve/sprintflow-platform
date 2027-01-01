<?php

namespace App\Models;

use App\Enums\WorkItemStatus;
use Database\Factories\StatusHistoryFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StatusHistory extends Model
{
    /** @use HasFactory<StatusHistoryFactory> */
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     * work_item_id and changed_by are excluded and must be set explicitly by services.
     *
     * @var list<string>
     */
    protected $fillable = [
        'from_status',
        'to_status',
        'changed_at',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'from_status' => WorkItemStatus::class,
            'to_status' => WorkItemStatus::class,
            'changed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<WorkItem, $this>
     */
    public function workItem(): BelongsTo
    {
        return $this->belongsTo(WorkItem::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }

    /**
     * @param  Builder<StatusHistory>  $query
     * @return Builder<StatusHistory>
     */
    public function scopeLatestFirst(Builder $query): Builder
    {
        return $query->orderByDesc('changed_at')->orderByDesc('id');
    }
}
