<?php

namespace App\Http\Requests\WorkItem;

use App\Models\Project;
use App\Models\WorkItem;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UnblockWorkItemRequest extends FormRequest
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

        return Gate::allows('unblock', $workItem);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [];
    }
}
