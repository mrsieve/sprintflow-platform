<?php

namespace App\Http\Requests\Backlog;

use App\Enums\WorkItemType;
use App\Models\Project;
use App\Models\WorkItem;
use App\Services\BacklogService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ReorderBacklogRequest extends FormRequest
{
    public function authorize(): bool
    {
        $project = $this->route('project');

        if (! $project instanceof Project) {
            return false;
        }

        return Gate::allows('reorder', [WorkItem::class, $project]);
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
            'scope' => ['required', 'string', Rule::in(BacklogService::REORDER_SCOPES)],
            'parent_id' => ['nullable', 'integer'],
            'item_ids' => ['required', 'array', 'min:1'],
            'item_ids.*' => ['required', 'integer', 'distinct'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'scope.required' => 'A backlog reorder scope is required.',
            'scope.in' => 'The selected backlog reorder scope is invalid.',
            'parent_id.integer' => 'The parent Epic identifier must be a valid integer.',
            'item_ids.required' => 'Please provide the ordered list of work items.',
            'item_ids.array' => 'The ordered work item list must be an array.',
            'item_ids.min' => 'At least one work item is required to reorder.',
            'item_ids.*.required' => 'Each work item entry must contain a valid identifier.',
            'item_ids.*.integer' => 'Each work item identifier must be a valid integer.',
            'item_ids.*.distinct' => 'Duplicate work items are not allowed in a reorder request.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            /** @var Project $project */
            $project = $this->route('project');
            $scope = (string) $this->input('scope');
            $parentId = $this->input('parent_id');

            if ($scope === 'epic_children') {
                if ($parentId === null) {
                    $validator->errors()->add('parent_id', 'A parent Epic is required when reordering Epic child items.');

                    return;
                }

                $parent = WorkItem::query()
                    ->whereKey((int) $parentId)
                    ->select(['id', 'project_id', 'type'])
                    ->first();

                if ($parent === null || $parent->project_id !== $project->id || $parent->type !== WorkItemType::Epic) {
                    $validator->errors()->add('parent_id', 'The selected parent Epic must belong to this project and must not be deleted.');
                }

                return;
            }

            if ($parentId !== null) {
                $validator->errors()->add('parent_id', 'A parent Epic must not be provided for this reorder scope.');
            }
        });
    }
}
