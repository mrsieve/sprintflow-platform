<?php

namespace App\Http\Requests\ProjectMember;

use App\Models\Project;
use App\Models\ProjectMember;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProjectMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        $project = $this->route('project');

        if (! $project instanceof Project || $this->user() === null) {
            return false;
        }

        return $this->user()->can('create', [ProjectMember::class, $project]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Project $project */
        $project = $this->route('project');

        return [
            'user_id' => [
                'required',
                'integer',
                Rule::exists('users', 'id')->where(static function ($query): void {
                    $query->where('is_active', true);
                }),
                Rule::unique('project_members', 'user_id')->where(static function ($query) use ($project): void {
                    $query->where('project_id', $project->id);
                }),
            ],
            'return_to' => ['nullable', 'string', Rule::in(['members', 'project'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'user_id.required' => 'Please select a user to add to this project.',
            'user_id.integer' => 'Please select a valid user account.',
            'user_id.exists' => 'The selected user must be an active account.',
            'user_id.unique' => 'This user is already a member of this project.',
        ];
    }
}
