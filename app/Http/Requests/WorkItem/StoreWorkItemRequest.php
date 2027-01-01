<?php

namespace App\Http\Requests\WorkItem;

use App\Enums\WorkItemPriority;
use App\Enums\WorkItemStatus;
use App\Enums\WorkItemType;
use App\Models\Project;
use App\Models\WorkItem;
use App\Services\WorkItemService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreWorkItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        $project = $this->route('project');

        return $project instanceof Project
            && ($this->user()?->can('create', [WorkItem::class, $project]) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $title = is_string($this->input('title')) ? trim($this->input('title')) : $this->input('title');
        $description = is_string($this->input('description')) ? trim($this->input('description')) : $this->input('description');
        $acceptanceCriteria = is_string($this->input('acceptance_criteria'))
            ? trim($this->input('acceptance_criteria'))
            : $this->input('acceptance_criteria');
        $type = is_string($this->input('type')) ? strtolower(trim($this->input('type'))) : $this->input('type');
        $priority = is_string($this->input('priority')) ? strtolower(trim($this->input('priority'))) : $this->input('priority');
        $status = is_string($this->input('status')) ? strtolower(trim($this->input('status'))) : $this->input('status');
        $storyPoints = $this->input('story_points');
        $estimatedMinutes = $this->input('estimated_minutes');
        $parentId = $this->input('parent_id');
        $assigneeId = $this->input('assignee_id');
        $dueDate = $this->input('due_date');

        $normalized = [
            'title' => $title,
            'description' => $description === '' ? null : $description,
            'acceptance_criteria' => $acceptanceCriteria === '' ? null : $acceptanceCriteria,
            'type' => $type,
            'priority' => $priority,
            'story_points' => ($storyPoints === null || $storyPoints === '') ? 0 : $storyPoints,
            'estimated_minutes' => $estimatedMinutes === '' ? null : $estimatedMinutes,
            'parent_id' => $parentId === '' ? null : $parentId,
            'assignee_id' => $assigneeId === '' ? null : $assigneeId,
            'due_date' => $dueDate === '' ? null : $dueDate,
        ];

        if ($this->has('status')) {
            $normalized['status'] = $status === '' ? null : $status;
        }

        $this->merge($normalized);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::enum(WorkItemType::class)],
            'priority' => ['required', Rule::enum(WorkItemPriority::class)],
            'status' => ['sometimes', 'nullable', Rule::enum(WorkItemStatus::class)],
            'description' => ['nullable', 'string', 'max:20000'],
            'acceptance_criteria' => ['nullable', 'string', 'max:20000'],
            'story_points' => ['required', 'integer', 'min:0', 'max:1000'],
            'estimated_minutes' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'due_date' => ['nullable', 'date'],
            'parent_id' => ['nullable', 'integer'],
            'assignee_id' => ['nullable', 'integer'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'Please enter a work item title.',
            'title.max' => 'The work item title must not exceed 255 characters.',
            'type.required' => 'Please select a work item type.',
            'type.enum' => 'Please select a valid work item type (Epic, Story, Task, or Bug).',
            'priority.required' => 'Please select a priority level.',
            'priority.enum' => 'Please select a valid priority level.',
            'status.enum' => 'Please provide a valid work item status.',
            'story_points.integer' => 'Story points must be a whole number.',
            'story_points.min' => 'Story points cannot be negative.',
            'story_points.max' => 'Story points must not exceed 1000.',
            'estimated_minutes.integer' => 'Estimated time must be a whole number of minutes.',
            'estimated_minutes.min' => 'Estimated time cannot be negative.',
            'estimated_minutes.max' => 'Estimated time must not exceed 100000 minutes.',
            'due_date.date' => 'Please enter a valid due date.',
            'parent_id.integer' => 'Please select a valid parent Epic.',
            'assignee_id.integer' => 'Please select a valid project member.',
        ];
    }

    /**
     * Enforce status default, parent Epic integrity, and assignment rules.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                /** @var Project $project */
                $project = $this->route('project');
                $service = app(WorkItemService::class);
                $user = $this->user();

                if ($this->has('status') && ! $validator->errors()->has('status')) {
                    $status = $this->input('status');
                    if ($status !== null && $status !== WorkItemStatus::Todo->value) {
                        $validator->errors()->add('status', 'New work items must start in To Do status.');
                    }
                }

                if (! $validator->errors()->hasAny(['type', 'parent_id'])) {
                    $parentId = $this->input('parent_id');
                    $type = WorkItemType::from((string) $this->input('type'));

                    if ($parentId !== null) {
                        if ($type === WorkItemType::Epic) {
                            $validator->errors()->add('parent_id', 'Epics cannot be assigned to a parent Epic.');
                        } else {
                            $parent = WorkItem::query()
                                ->whereKey((int) $parentId)
                                ->select(['id', 'project_id', 'type'])
                                ->first();

                            if ($parent === null || $parent->project_id !== $project->id) {
                                $validator->errors()->add('parent_id', 'The selected parent Epic must belong to this project and must not be deleted.');
                            } elseif (! $parent->isEpic()) {
                                $validator->errors()->add('parent_id', 'The selected parent work item must be an Epic.');
                            }
                        }
                    }
                }

                if (! $validator->errors()->has('assignee_id') && $this->input('assignee_id') !== null) {
                    if ($user === null || ! $service->canAssignInProject($user, $project)) {
                        $validator->errors()->add(
                            'assignee_id',
                            'Only Admin, the managing Project Manager, or the assigned Product Owner can assign work items.'
                        );

                        return;
                    }

                    if (! $service->isEligibleAssignee($project, (int) $this->input('assignee_id'))) {
                        $validator->errors()->add(
                            'assignee_id',
                            'The selected assignee must be an active member of this project.'
                        );
                    }
                }
            },
        ];
    }
}
