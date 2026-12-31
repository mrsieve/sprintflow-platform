<?php

namespace Tests\Unit;

use App\Enums\ProjectCriticality;
use App\Enums\ProjectProfile;
use App\Enums\ProjectStatus;
use PHPUnit\Framework\TestCase;

class ProjectEnumsTest extends TestCase
{
    public function test_project_profile_values_and_labels(): void
    {
        $this->assertSame(['formal', 'standard', 'lite'], ProjectProfile::values());
        $this->assertSame('Formal', ProjectProfile::Formal->label());
        $this->assertSame('Standard', ProjectProfile::Standard->label());
        $this->assertSame('Lite', ProjectProfile::Lite->label());
    }

    public function test_project_status_values_and_labels(): void
    {
        $this->assertSame(['draft', 'active'], ProjectStatus::values());
        $this->assertSame('Draft', ProjectStatus::Draft->label());
        $this->assertSame('Active', ProjectStatus::Active->label());
    }

    public function test_project_criticality_values_and_labels(): void
    {
        $this->assertSame(['low', 'medium', 'high'], ProjectCriticality::values());
        $this->assertSame('Low', ProjectCriticality::Low->label());
        $this->assertSame('Medium', ProjectCriticality::Medium->label());
        $this->assertSame('High', ProjectCriticality::High->label());
    }
}
