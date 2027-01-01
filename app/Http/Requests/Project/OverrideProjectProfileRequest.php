<?php

namespace App\Http\Requests\Project;

use App\Enums\ProjectProfile;
use App\Models\Project;
use App\Services\ProjectProfileService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class OverrideProjectProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        $project = $this->route('project');

        return $project instanceof Project
            && ($this->user()?->can('overrideProfile', $project) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $profile = is_string($this->input('profile'))
            ? strtolower(trim($this->input('profile')))
            : $this->input('profile');

        $overrideReason = is_string($this->input('profile_override_reason'))
            ? trim($this->input('profile_override_reason'))
            : $this->input('profile_override_reason');

        $this->merge([
            'profile' => $profile === '' ? null : $profile,
            'profile_override_reason' => $overrideReason === '' ? null : $overrideReason,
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
            'profile' => ['required', Rule::enum(ProjectProfile::class)],
            'profile_override_reason' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'profile.required' => 'Please select a project profile.',
            'profile.enum' => 'Please select a valid project profile.',
            'profile_override_reason.max' => 'The override reason must not exceed 1000 characters.',
        ];
    }

    /**
     * Require a non-empty override reason whenever the selected profile differs
     * from the server-computed recommendation for this project.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('profile')) {
                    return;
                }

                /** @var Project $project */
                $project = $this->route('project');
                $profileService = app(ProjectProfileService::class);
                $evaluation = $profileService->evaluateProject($project);
                $selected = ProjectProfile::from((string) $this->input('profile'));
                $reason = $profileService->normalizeReason(
                    is_string($this->input('profile_override_reason')) ? $this->input('profile_override_reason') : null
                );

                if ($selected !== $evaluation['profile'] && $reason === null) {
                    $validator->errors()->add(
                        'profile_override_reason',
                        'Please provide a reason when overriding the suggested project profile.'
                    );
                }
            },
        ];
    }
}
