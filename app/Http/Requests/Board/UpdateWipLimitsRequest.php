<?php

namespace App\Http\Requests\Board;

use App\Enums\WorkItemStatus;
use App\Models\BoardColumn;
use App\Models\Project;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class UpdateWipLimitsRequest extends FormRequest
{
    /**
     * The key to be used for the view error bag.
     *
     * @var string
     */
    protected $errorBag = 'wipLimits';

    public function authorize(): bool
    {
        $project = $this->route('project');

        if (! $project instanceof Project) {
            return false;
        }

        return Gate::allows('manageBoardSettings', $project);
    }

    protected function prepareForValidation(): void
    {
        $rawLimits = $this->input('wip_limits');

        if (! is_array($rawLimits)) {
            return;
        }

        $normalized = [];
        foreach ($rawLimits as $status => $value) {
            if (is_string($value)) {
                $trimmed = trim($value);
                $normalized[$status] = $trimmed === '' ? null : $trimmed;
            } else {
                $normalized[$status] = $value;
            }
        }

        $this->merge(['wip_limits' => $normalized]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'wip_limits' => ['required', 'array'],
        ];

        foreach (WorkItemStatus::cases() as $status) {
            $rules["wip_limits.{$status->value}"] = [
                'present',
                'nullable',
                'integer',
                'min:'.BoardColumn::WIP_MIN,
                'max:'.BoardColumn::WIP_MAX,
            ];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $messages = [
            'wip_limits.required' => 'Please provide WIP limit settings for all board columns.',
            'wip_limits.array' => 'WIP limit settings must be submitted as a valid map of columns.',
        ];

        foreach (WorkItemStatus::cases() as $status) {
            $label = $status->label();
            $key = "wip_limits.{$status->value}";
            $messages["{$key}.present"] = "Please include the WIP limit setting for {$label}.";
            $messages["{$key}.integer"] = "The WIP limit for {$label} must be a whole number, or leave blank for unlimited.";
            $messages["{$key}.min"] = "The WIP limit for {$label} must be at least ".BoardColumn::WIP_MIN.', or leave blank for unlimited.';
            $messages["{$key}.max"] = "The WIP limit for {$label} may not be greater than ".BoardColumn::WIP_MAX.'.';
        }

        return $messages;
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $rawLimits = $this->input('wip_limits');

            if (! is_array($rawLimits)) {
                return;
            }

            $allowedKeys = WorkItemStatus::values();
            foreach (array_keys($rawLimits) as $key) {
                if (! is_string($key) || ! in_array($key, $allowedKeys, true)) {
                    $validator->errors()->add('wip_limits', 'Unknown board column specified in WIP limit settings.');

                    return;
                }
            }
        });
    }
}
