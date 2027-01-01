<?php

namespace App\Services;

use App\Enums\ProjectCriticality;
use App\Enums\ProjectProfile;
use App\Models\Project;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ProjectProfileService
{
    public const MAX_LITE_TEAM_SIZE = 3;

    public const MAX_LITE_DURATION_WEEKS = 6;

    /**
     * Recommend a project profile from documented assignment rules.
     *
     * Priority order:
     * 1. Formal: external customer, contract requirement, or High criticality.
     * 2. Lite: no Formal condition, team size <= 3, and duration <= 6 weeks.
     * 3. Standard: all remaining projects.
     */
    public function recommend(
        int $teamSize,
        int $durationWeeks,
        bool $hasExternalCustomer,
        bool $requiresContract,
        ProjectCriticality $criticality
    ): ProjectProfile {
        return $this->evaluate(
            $teamSize,
            $durationWeeks,
            $hasExternalCustomer,
            $requiresContract,
            $criticality
        )['profile'];
    }

    /**
     * Evaluate project attributes and return the recommended profile with explanations.
     *
     * @return array{
     *     profile: ProjectProfile,
     *     label: string,
     *     summary: string,
     *     reasons: list<string>,
     *     matched_rule: string
     * }
     */
    public function evaluate(
        int $teamSize,
        int $durationWeeks,
        bool $hasExternalCustomer,
        bool $requiresContract,
        ProjectCriticality $criticality
    ): array {
        if ($teamSize < 1) {
            throw new InvalidArgumentException('Team size must be at least 1.');
        }

        if ($durationWeeks < 1) {
            throw new InvalidArgumentException('Duration in weeks must be at least 1.');
        }

        $formalReasons = [];

        if ($hasExternalCustomer) {
            $formalReasons[] = 'Has an external customer.';
        }

        if ($requiresContract) {
            $formalReasons[] = 'Requires a contract.';
        }

        if ($criticality === ProjectCriticality::High) {
            $formalReasons[] = 'Criticality level is High.';
        }

        if ($formalReasons !== []) {
            return [
                'profile' => ProjectProfile::Formal,
                'label' => ProjectProfile::Formal->label(),
                'summary' => 'Formal governance is recommended because one or more Formal conditions apply.',
                'reasons' => $formalReasons,
                'matched_rule' => ProjectProfile::Formal->value,
            ];
        }

        if ($teamSize <= self::MAX_LITE_TEAM_SIZE && $durationWeeks <= self::MAX_LITE_DURATION_WEEKS) {
            $weekLabel = $durationWeeks === 1 ? 'week' : 'weeks';
            $memberLabel = $teamSize === 1 ? 'member' : 'members';

            return [
                'profile' => ProjectProfile::Lite,
                'label' => ProjectProfile::Lite->label(),
                'summary' => 'Lite workflow is recommended for small, short-duration internal projects.',
                'reasons' => [
                    'No external customer, contract, or High criticality condition applies.',
                    "Team size is {$teamSize} {$memberLabel} (within the ".self::MAX_LITE_TEAM_SIZE.' member threshold).',
                    "Duration is {$durationWeeks} {$weekLabel} (within the ".self::MAX_LITE_DURATION_WEEKS.' week threshold).',
                ],
                'matched_rule' => ProjectProfile::Lite->value,
            ];
        }

        $standardReasons = [
            'No external customer, contract, or High criticality condition applies.',
        ];

        if ($teamSize > self::MAX_LITE_TEAM_SIZE) {
            $standardReasons[] = "Team size is {$teamSize} members (exceeds the ".self::MAX_LITE_TEAM_SIZE.' member threshold for Lite).';
        }

        if ($durationWeeks > self::MAX_LITE_DURATION_WEEKS) {
            $standardReasons[] = "Duration is {$durationWeeks} weeks (exceeds the ".self::MAX_LITE_DURATION_WEEKS.' week threshold for Lite).';
        }

        return [
            'profile' => ProjectProfile::Standard,
            'label' => ProjectProfile::Standard->label(),
            'summary' => 'Standard workflow is recommended for projects outside Formal and Lite thresholds.',
            'reasons' => $standardReasons,
            'matched_rule' => ProjectProfile::Standard->value,
        ];
    }

    /**
     * Evaluate project attributes from validated request input.
     *
     * @param  array<string, mixed>  $data
     * @return array{
     *     profile: ProjectProfile,
     *     label: string,
     *     summary: string,
     *     reasons: list<string>,
     *     matched_rule: string
     * }
     */
    public function evaluateFromInput(array $data): array
    {
        $criticality = $data['criticality'] instanceof ProjectCriticality
            ? $data['criticality']
            : ProjectCriticality::from((string) $data['criticality']);

        return $this->evaluate(
            (int) $data['team_size'],
            (int) $data['duration_weeks'],
            (bool) ($data['has_external_customer'] ?? false),
            (bool) ($data['requires_contract'] ?? false),
            $criticality
        );
    }

    /**
     * Evaluate an existing project record without modifying it.
     *
     * @return array{
     *     profile: ProjectProfile,
     *     label: string,
     *     summary: string,
     *     reasons: list<string>,
     *     matched_rule: string
     * }
     */
    public function evaluateProject(Project $project): array
    {
        $criticality = $project->criticality instanceof ProjectCriticality
            ? $project->criticality
            : ProjectCriticality::Medium;

        return $this->evaluate(
            max(1, (int) ($project->team_size ?? 1)),
            max(1, (int) ($project->duration_weeks ?? 1)),
            (bool) $project->has_external_customer,
            (bool) $project->requires_contract,
            $criticality
        );
    }

    /**
     * Resolve suggested profile, selected profile, and override reason consistently.
     *
     * @return array{
     *     suggested_profile: ProjectProfile,
     *     profile: ProjectProfile,
     *     profile_override_reason: string|null
     * }
     */
    public function resolveProfileSelection(
        ProjectProfile $suggestedProfile,
        ?ProjectProfile $requestedProfile,
        ?string $overrideReason,
        ?ProjectProfile $fallbackProfile = null,
        ?string $fallbackReason = null
    ): array {
        $selectedProfile = $requestedProfile ?? $fallbackProfile ?? $suggestedProfile;

        if ($selectedProfile === $suggestedProfile) {
            return [
                'suggested_profile' => $suggestedProfile,
                'profile' => $suggestedProfile,
                'profile_override_reason' => null,
            ];
        }

        $normalizedReason = $this->normalizeReason($overrideReason);

        if ($normalizedReason === null && $requestedProfile === null) {
            $normalizedReason = $this->normalizeReason($fallbackReason);
        }

        return [
            'suggested_profile' => $suggestedProfile,
            'profile' => $selectedProfile,
            'profile_override_reason' => $normalizedReason,
        ];
    }

    /**
     * Persist an authorized profile selection (accepted recommendation or override)
     * against a freshly evaluated suggestion from the project's stored attributes.
     */
    public function applyProfileChoice(
        Project $project,
        ProjectProfile $selectedProfile,
        ?string $overrideReason
    ): Project {
        return DB::transaction(function () use ($project, $selectedProfile, $overrideReason): Project {
            $evaluation = $this->evaluateProject($project);
            $resolved = $this->resolveProfileSelection(
                $evaluation['profile'],
                $selectedProfile,
                $overrideReason
            );

            $project->fill([
                'suggested_profile' => $resolved['suggested_profile']->value,
                'profile' => $resolved['profile']->value,
                'profile_override_reason' => $resolved['profile_override_reason'],
            ]);
            $project->save();

            return $project->refresh();
        });
    }

    /**
     * Return Lite rule thresholds for keeping client-side previews aligned with server rules.
     *
     * @return array{max_team_size: int, max_duration_weeks: int}
     */
    public function thresholds(): array
    {
        return [
            'max_team_size' => self::MAX_LITE_TEAM_SIZE,
            'max_duration_weeks' => self::MAX_LITE_DURATION_WEEKS,
        ];
    }

    public function normalizeReason(?string $reason): ?string
    {
        if ($reason === null) {
            return null;
        }

        $trimmed = trim($reason);

        return $trimmed === '' ? null : $trimmed;
    }
}
