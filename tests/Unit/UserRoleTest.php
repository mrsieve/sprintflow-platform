<?php

namespace Tests\Unit;

use App\Enums\UserRole;
use PHPUnit\Framework\TestCase;

class UserRoleTest extends TestCase
{
    public function test_all_five_roles_have_expected_backing_values(): void
    {
        $this->assertSame([
            'admin',
            'project_manager',
            'product_owner',
            'developer',
            'qa',
        ], UserRole::values());

        $this->assertCount(5, UserRole::cases());
        $this->assertSame('admin', UserRole::Admin->value);
        $this->assertSame('project_manager', UserRole::ProjectManager->value);
        $this->assertSame('product_owner', UserRole::ProductOwner->value);
        $this->assertSame('developer', UserRole::Developer->value);
        $this->assertSame('qa', UserRole::QA->value);
    }

    public function test_all_roles_return_expected_display_labels(): void
    {
        $this->assertSame('Admin', UserRole::Admin->label());
        $this->assertSame('Project Manager', UserRole::ProjectManager->label());
        $this->assertSame('Product Owner', UserRole::ProductOwner->label());
        $this->assertSame('Developer', UserRole::Developer->label());
        $this->assertSame('QA', UserRole::QA->label());
    }
}
