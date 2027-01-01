<?php

namespace App\Services;

use App\Models\Project;
use App\Models\WorkItem;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class WorkItemKeyService
{
    /**
     * Atomically allocate the next unique project-specific item number and key.
     *
     * Soft-deleted work items are included when computing the high-water mark so
     * historical item keys are never reused.
     *
     * @return array{item_number: int, item_key: string}
     */
    public function generateNextKey(Project $project): array
    {
        return DB::transaction(function () use ($project): array {
            /** @var Project $lockedProject */
            $lockedProject = Project::query()
                ->whereKey($project->id)
                ->lockForUpdate()
                ->firstOrFail();

            $projectKey = strtoupper(trim((string) $lockedProject->key));

            if ($projectKey === '') {
                throw new InvalidArgumentException('Project key must not be empty when generating a work item key.');
            }

            $maxExistingNumber = (int) WorkItem::withTrashed()
                ->where('project_id', $lockedProject->id)
                ->max('item_number');

            $itemNumber = max(1, (int) $lockedProject->next_item_number, $maxExistingNumber + 1);
            $itemKey = $this->formatKey($projectKey, $itemNumber);

            $lockedProject->next_item_number = $itemNumber + 1;
            $lockedProject->save();

            $project->next_item_number = $lockedProject->next_item_number;

            return [
                'item_number' => $itemNumber,
                'item_key' => $itemKey,
            ];
        });
    }

    /**
     * Format a project key and positive item number into a work item key.
     */
    public function formatKey(string $projectKey, int $itemNumber): string
    {
        $normalizedKey = strtoupper(trim($projectKey));

        if ($normalizedKey === '') {
            throw new InvalidArgumentException('Project key must not be empty.');
        }

        if ($itemNumber < 1) {
            throw new InvalidArgumentException('Work item number must be at least 1.');
        }

        return "{$normalizedKey}-{$itemNumber}";
    }
}
