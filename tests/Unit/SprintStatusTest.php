<?php

namespace Tests\Unit;

use App\Enums\SprintStatus;
use PHPUnit\Framework\TestCase;

class SprintStatusTest extends TestCase
{
    public function test_sprint_status_values_and_labels(): void
    {
        $this->assertSame(['planned', 'active', 'completed'], SprintStatus::values());
        $this->assertSame('Planned', SprintStatus::Planned->label());
        $this->assertSame('Active', SprintStatus::Active->label());
        $this->assertSame('Completed', SprintStatus::Completed->label());
    }
}
