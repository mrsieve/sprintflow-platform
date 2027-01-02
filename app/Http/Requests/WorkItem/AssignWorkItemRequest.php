<?php

namespace App\Http\Requests\WorkItem;

use App\Models\Project;
use App\Models\WorkItem;
use App\Services\WorkItemService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class AssignWorkItemRequest extends FormRequest
{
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

        return $this->user()?->can('assign', $workItem) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $assigneeId = $this->input('assignee_id');

        $this->merge([
            'assignee_id' => $assigneeId === '' ? null : $assigneeId,
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'assignee_id' => ['nullable', 'integer'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'assignee_id.integer' => 'Please select a valid project member.',
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('assignee_id')) {
                    return;
                }

                $assigneeId = $this->input('assignee_id');

                if ($assigneeId === null) {
                    return;
                }

                /** @var Project $project */
                $project = $this->route('project');
                $service = app(WorkItemService::class);

                if (! $service->isEligibleAssignee($project, (int) $assigneeId)) {
                    $validator->errors()->add(
                        'assignee_id',
                        'The selected assignee must be an active member of this project.'
                    );
                }
            },
        ];
    }
}
