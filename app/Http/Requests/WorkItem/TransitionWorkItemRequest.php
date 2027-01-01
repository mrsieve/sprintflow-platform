<?php

namespace App\Http\Requests\WorkItem;

use App\Enums\WorkItemStatus;
use App\Models\Project;
use App\Models\WorkItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class TransitionWorkItemRequest extends FormRequest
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

        return Gate::allows('transition', $workItem);
    }

    protected function prepareForValidation(): void
    {
        $rawPosition = $this->input('position');

        if ($rawPosition === '' || $rawPosition === null) {
            $this->merge(['position' => null]);
        } elseif (is_string($rawPosition)) {
            $this->merge(['position' => trim($rawPosition)]);
        }

        $rawFromStatus = $this->input('from_status');
        if ($rawFromStatus === '' || $rawFromStatus === null) {
            $this->merge(['from_status' => null]);
        } elseif (is_string($rawFromStatus)) {
            $this->merge(['from_status' => trim($rawFromStatus)]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'to_status' => ['required', 'string', Rule::in(WorkItemStatus::values())],
            'position' => ['nullable', 'integer', 'min:0'],
            'from_status' => ['nullable', 'string', Rule::in(WorkItemStatus::values())],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'to_status.required' => 'Please select a target board status.',
            'to_status.in' => 'The selected board status is invalid.',
            'position.integer' => 'The card position must be a valid integer.',
            'position.min' => 'The card position cannot be negative.',
            'from_status.in' => 'The current board status is invalid.',
        ];
    }
}
