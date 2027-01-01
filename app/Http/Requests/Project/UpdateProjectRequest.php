<?php

namespace App\Http\Requests\Project;

use App\Enums\ProjectCriticality;
use App\Enums\UserRole;
use App\Models\Project;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        $project = $this->route('project');

        return $project instanceof Project
            && ($this->user()?->can('update', $project) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $key = is_string($this->input('key')) ? strtoupper(trim($this->input('key'))) : $this->input('key');
        $name = is_string($this->input('name')) ? trim($this->input('name')) : $this->input('name');
        $objective = is_string($this->input('objective')) ? trim($this->input('objective')) : $this->input('objective');
        $description = is_string($this->input('description')) ? trim($this->input('description')) : $this->input('description');
        $productOwnerId = $this->input('product_owner_id');
        $startDate = $this->input('start_date');
        $endDate = $this->input('end_date');

        $this->merge([
            'key' => $key,
            'name' => $name,
            'objective' => $objective,
            'description' => $description === '' ? null : $description,
            'product_owner_id' => $productOwnerId === '' ? null : $productOwnerId,
            'start_date' => $startDate === '' ? null : $startDate,
            'end_date' => $endDate === '' ? null : $endDate,
            'has_external_customer' => $this->boolean('has_external_customer'),
            'requires_contract' => $this->boolean('requires_contract'),
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Project $project */
        $project = $this->route('project');

        $rules = [
            'key' => [
                'required',
                'string',
                'min:2',
                'max:20',
                'regex:/^[A-Z][A-Z0-9-]*$/',
                Rule::unique('projects', 'key')->ignore($project->id),
            ],
            'name' => ['required', 'string', 'max:255'],
            'objective' => ['required', 'string', 'max:5000'],
            'description' => ['nullable', 'string', 'max:10000'],
            'product_owner_id' => [
                'nullable',
                'integer',
                Rule::exists('users', 'id')
                    ->where('is_active', true)
                    ->where('role', UserRole::ProductOwner->value),
            ],
            'team_size' => ['required', 'integer', 'min:1', 'max:500'],
            'duration_weeks' => ['required', 'integer', 'min:1', 'max:520'],
            'start_date' => ['nullable', 'date', 'required_with:end_date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'has_external_customer' => ['boolean'],
            'requires_contract' => ['boolean'],
            'criticality' => ['required', Rule::enum(ProjectCriticality::class)],
        ];

        if ($this->user()?->isAdmin()) {
            $rules['manager_id'] = [
                'required',
                'integer',
                Rule::exists('users', 'id')
                    ->where('is_active', true)
                    ->where('role', UserRole::ProjectManager->value),
            ];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'key.required' => 'Please enter a project key.',
            'key.min' => 'The project key must be at least 2 characters.',
            'key.max' => 'The project key must not exceed 20 characters.',
            'key.regex' => 'The project key must start with a letter and contain only uppercase letters, numbers, or hyphens.',
            'key.unique' => 'This project key is already in use.',
            'name.required' => 'Please enter a project name.',
            'objective.required' => 'Please enter the project objective.',
            'manager_id.required' => 'Please select an active Project Manager.',
            'manager_id.exists' => 'The selected manager must be an active Project Manager account.',
            'product_owner_id.exists' => 'The selected Product Owner must be an active Product Owner account.',
            'team_size.required' => 'Please enter the planned team size.',
            'team_size.min' => 'Team size must be at least 1.',
            'duration_weeks.required' => 'Please enter the planned duration in weeks.',
            'duration_weeks.min' => 'Duration must be at least 1 week.',
            'start_date.required_with' => 'Please provide a start date when an end date is set.',
            'end_date.after_or_equal' => 'The end date must be on or after the start date.',
            'criticality.required' => 'Please select a criticality level.',
        ];
    }
}
