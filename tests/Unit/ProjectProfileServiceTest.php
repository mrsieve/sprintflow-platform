<?php

namespace Tests\Unit;

use App\Enums\ProjectCriticality;
use App\Enums\ProjectProfile;
use App\Services\ProjectProfileService;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ProjectProfileServiceTest extends TestCase
{
    private ProjectProfileService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new ProjectProfileService;
    }

    #[DataProvider('recommendationCasesProvider')]
    public function test_recommendation_rules_and_boundaries(
        int $teamSize,
        int $durationWeeks,
        bool $hasExternalCustomer,
        bool $requiresContract,
        ProjectCriticality $criticality,
        ProjectProfile $expectedProfile
    ): void {
        $result = $this->service->recommend(
            $teamSize,
            $durationWeeks,
            $hasExternalCustomer,
            $requiresContract,
            $criticality
        );

        $this->assertSame($expectedProfile, $result);
    }

    /**
     * @return array<string, array{int, int, bool, bool, ProjectCriticality, ProjectProfile}>
     */
    public static function recommendationCasesProvider(): array
    {
        return [
            'formal via external customer only (small/short)' => [1, 1, true, false, ProjectCriticality::Low, ProjectProfile::Formal],
            'formal via contract only (small/short)' => [2, 3, false, true, ProjectCriticality::Low, ProjectProfile::Formal],
            'formal via high criticality only (small/short)' => [3, 6, false, false, ProjectCriticality::High, ProjectProfile::Formal],
            'formal via all conditions' => [8, 16, true, true, ProjectCriticality::High, ProjectProfile::Formal],
            'lite minimum values' => [1, 1, false, false, ProjectCriticality::Low, ProjectProfile::Lite],
            'lite exact upper boundary with low criticality' => [3, 6, false, false, ProjectCriticality::Low, ProjectProfile::Lite],
            'lite exact upper boundary with medium criticality' => [3, 6, false, false, ProjectCriticality::Medium, ProjectProfile::Lite],
            'standard when team size is 4 and duration is 6' => [4, 6, false, false, ProjectCriticality::Low, ProjectProfile::Standard],
            'standard when team size is 3 and duration is 7' => [3, 7, false, false, ProjectCriticality::Low, ProjectProfile::Standard],
            'standard when both thresholds exceeded' => [4, 7, false, false, ProjectCriticality::Medium, ProjectProfile::Standard],
            'standard large internal project' => [12, 24, false, false, ProjectCriticality::Medium, ProjectProfile::Standard],
        ];
    }

    public function test_formal_evaluation_lists_all_matching_reasons(): void
    {
        $evaluation = $this->service->evaluate(2, 4, true, true, ProjectCriticality::High);

        $this->assertSame(ProjectProfile::Formal, $evaluation['profile']);
        $this->assertSame('Formal', $evaluation['label']);
        $this->assertSame('formal', $evaluation['matched_rule']);
        $this->assertSame([
            'Has an external customer.',
            'Requires a contract.',
            'Criticality level is High.',
        ], $evaluation['reasons']);
    }

    public function test_lite_evaluation_explains_thresholds(): void
    {
        $evaluation = $this->service->evaluate(3, 6, false, false, ProjectCriticality::Medium);

        $this->assertSame(ProjectProfile::Lite, $evaluation['profile']);
        $this->assertSame('lite', $evaluation['matched_rule']);
        $this->assertCount(3, $evaluation['reasons']);
        $this->assertStringContainsString('No external customer, contract, or High criticality condition applies.', $evaluation['reasons'][0]);
        $this->assertStringContainsString('3 members', $evaluation['reasons'][1]);
        $this->assertStringContainsString('6 weeks', $evaluation['reasons'][2]);
    }

    public function test_standard_evaluation_explains_exceeded_thresholds(): void
    {
        $teamOnly = $this->service->evaluate(4, 6, false, false, ProjectCriticality::Low);
        $this->assertSame(ProjectProfile::Standard, $teamOnly['profile']);
        $this->assertCount(2, $teamOnly['reasons']);
        $this->assertStringContainsString('4 members', $teamOnly['reasons'][1]);

        $durationOnly = $this->service->evaluate(3, 7, false, false, ProjectCriticality::Low);
        $this->assertSame(ProjectProfile::Standard, $durationOnly['profile']);
        $this->assertCount(2, $durationOnly['reasons']);
        $this->assertStringContainsString('7 weeks', $durationOnly['reasons'][1]);

        $both = $this->service->evaluate(5, 10, false, false, ProjectCriticality::Medium);
        $this->assertSame(ProjectProfile::Standard, $both['profile']);
        $this->assertCount(3, $both['reasons']);
    }

    public function test_invalid_team_size_or_duration_throws_exception(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->service->recommend(0, 4, false, false, ProjectCriticality::Low);
    }

    public function test_invalid_duration_throws_exception(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->service->recommend(2, 0, false, false, ProjectCriticality::Low);
    }

    public function test_resolve_profile_selection_handles_accept_override_and_fallback(): void
    {
        // Accepting suggested profile always clears override reason.
        $accepted = $this->service->resolveProfileSelection(
            ProjectProfile::Standard,
            ProjectProfile::Standard,
            'Old reason that should clear'
        );
        $this->assertSame(ProjectProfile::Standard, $accepted['suggested_profile']);
        $this->assertSame(ProjectProfile::Standard, $accepted['profile']);
        $this->assertNull($accepted['profile_override_reason']);

        // Overriding trims valid reason.
        $overridden = $this->service->resolveProfileSelection(
            ProjectProfile::Formal,
            ProjectProfile::Standard,
            '  Client approved lighter governance.  '
        );
        $this->assertSame(ProjectProfile::Formal, $overridden['suggested_profile']);
        $this->assertSame(ProjectProfile::Standard, $overridden['profile']);
        $this->assertSame('Client approved lighter governance.', $overridden['profile_override_reason']);

        // Fallback profile is preserved when requested profile is null.
        $preserved = $this->service->resolveProfileSelection(
            ProjectProfile::Standard,
            null,
            null,
            ProjectProfile::Formal,
            'Executive mandate'
        );
        $this->assertSame(ProjectProfile::Standard, $preserved['suggested_profile']);
        $this->assertSame(ProjectProfile::Formal, $preserved['profile']);
        $this->assertSame('Executive mandate', $preserved['profile_override_reason']);

        // Fallback reason clears when new suggestion now matches fallback profile.
        $converged = $this->service->resolveProfileSelection(
            ProjectProfile::Formal,
            null,
            null,
            ProjectProfile::Formal,
            'No longer overridden'
        );
        $this->assertSame(ProjectProfile::Formal, $converged['suggested_profile']);
        $this->assertSame(ProjectProfile::Formal, $converged['profile']);
        $this->assertNull($converged['profile_override_reason']);
    }
}
