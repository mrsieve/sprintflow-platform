<?php

namespace App\Http\Requests\WorkItem;

use App\Enums\WorkItemType;
use App\Models\Project;
use App\Models\WorkItem;
use App\Services\WorkItemService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class UpdateWorkItemParentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $project = $this->route('project');
        $workItem = $this->route('workItem');

        if (! $project instanceof Project || ! $workItem instanceof WorkItem) {
            return false;
        }

        if (! $workItem->belongsToProject($project)) {
            return false;
        }

        $workItem->setRelation('project', $project);

        return Gate::allows('update', $workItem);
    }

    protected function prepareForValidation(): void
    {
        $rawParentId = $this->input('parent_id');

        if ($rawParentId === '' || $rawParentId === null) {
            $this->merge(['parent_id' => null]);
        } elseif (is_string($rawParentId)) {
            $this->merge(['parent_id' => trim($rawParentId)]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'parent_id' => ['nullable', 'integer'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'parent_id.integer' => 'Please select a valid parent Epic.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $parentId = $this->input('parent_id');
            if ($parentId === null) {
                return;
            }

            /** @var Project $project */
            $project = $this->route('project');
            /** @var WorkItem $workItem */
            $workItem = $this->route('workItem');

            if ($workItem->isEpic()) {
                $validator->errors()->add('parent_id', 'Epics cannot be assigned to a parent Epic.');

                return;
            }

            $parentIdInt = (int) $parentId;

            if (app(WorkItemService::class)->wouldCreateCycle($project, $workItem, $parentIdInt)) {
                $validator->errors()->add('parent_id', 'This parent relationship would create a circular hierarchy.');

                return;
            }

            $parent = WorkItem::query()
                ->whereKey($parentIdInt)
                ->select(['id', 'project_id', 'type'])
                ->first();

            if ($parent === null || $parent->project_id !== $project->id) {
                $validator->errors()->add('parent_id', 'The selected parent Epic must belong to this project and must not be deleted.');

                return;
            }

            if ($parent->type !== WorkItemType::Epic) {
                $validator->errors()->add('parent_id', 'The selected parent work item must be an Epic.');
            }
        });
    }
}
