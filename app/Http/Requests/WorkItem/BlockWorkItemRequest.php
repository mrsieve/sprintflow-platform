<?php

namespace App\Http\Requests\WorkItem;

use App\Models\Project;
use App\Models\WorkItem;
use App\Services\WorkItemService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class BlockWorkItemRequest extends FormRequest
{
    /**
     * Named error bag so the detail page modal auto-opens cleanly on validation failure.
     *
     * @var string
     */
    protected $errorBag = 'blockItem';

    public function authorize(): bool
    {
        $project = $this->route('project');
        $workItem = $this->route('workItem');

        if (! $project instanceof Project || ! $workItem instanceof WorkItem) {
            return false;
        }

        if (! $workItem->belongsToProject($project)) {
            abort(404);
        }

        $workItem->setRelation('project', $project);

        return Gate::allows('block', $workItem);
    }

    protected function prepareForValidation(): void
    {
        $rawReason = $this->input('blocked_reason');
        $reason = is_string($rawReason) ? trim($rawReason) : $rawReason;

        $rawOwnerId = $this->input('blocked_owner_id');
        if (is_string($rawOwnerId)) {
            $rawOwnerId = trim($rawOwnerId);
        }

        $this->merge([
            'blocked_reason' => $reason === '' ? null : $reason,
            'blocked_owner_id' => $rawOwnerId === '' ? null : $rawOwnerId,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'blocked_reason' => ['required', 'string', 'max:1000'],
            'blocked_owner_id' => ['required', 'integer'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'blocked_reason.required' => 'Please provide a reason for blocking this work item.',
            'blocked_reason.string' => 'The blocking reason must be valid text.',
            'blocked_reason.max' => 'The blocking reason must not exceed 1000 characters.',
            'blocked_owner_id.required' => 'Please select a responsible owner for this blocked work item.',
            'blocked_owner_id.integer' => 'Please select a valid project member as responsible owner.',
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                /** @var Project $project */
                $project = $this->route('project');
                /** @var WorkItem $workItem */
                $workItem = $this->route('workItem');

                if (! $workItem->is_blocked && $workItem->isDone()) {
                    $validator->errors()->add(
                        'blocked_reason',
                        'Completed work items cannot be blocked. Reopen the item first.'
                    );

                    return;
                }

                if ($validator->errors()->has('blocked_owner_id')) {
                    return;
                }

                $ownerId = $this->input('blocked_owner_id');
                if ($ownerId === null) {
                    return;
                }

                $service = app(WorkItemService::class);

                if (! $service->isEligibleAssignee($project, (int) $ownerId)) {
                    $validator->errors()->add(
                        'blocked_owner_id',
                        'The selected responsible owner must be an active member of this project.'
                    );
                }
            },
        ];
    }
}
