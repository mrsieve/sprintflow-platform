<?php

namespace Tests\Unit;

use App\Enums\WorkItemPriority;
use App\Enums\WorkItemStatus;
use App\Enums\WorkItemType;
use PHPUnit\Framework\TestCase;

class WorkItemEnumsTest extends TestCase
{
    public function test_work_item_type_values_and_labels(): void
    {
        $this->assertSame(['epic', 'story', 'task', 'bug'], WorkItemType::values());
        $this->assertSame('Epic', WorkItemType::Epic->label());
        $this->assertSame('Story', WorkItemType::Story->label());
        $this->assertSame('Task', WorkItemType::Task->label());
        $this->assertSame('Bug', WorkItemType::Bug->label());
    }

    public function test_work_item_priority_values_and_labels(): void
    {
        $this->assertSame(['low', 'medium', 'high', 'urgent'], WorkItemPriority::values());
        $this->assertSame('Low', WorkItemPriority::Low->label());
        $this->assertSame('Medium', WorkItemPriority::Medium->label());
        $this->assertSame('High', WorkItemPriority::High->label());
        $this->assertSame('Urgent', WorkItemPriority::Urgent->label());
    }

    public function test_work_item_status_values_and_labels(): void
    {
        $this->assertSame(['todo', 'in_progress', 'review', 'done'], WorkItemStatus::values());
        $this->assertSame('To Do', WorkItemStatus::Todo->label());
        $this->assertSame('In Progress', WorkItemStatus::InProgress->label());
        $this->assertSame('Review', WorkItemStatus::Review->label());
        $this->assertSame('Done', WorkItemStatus::Done->label());
    }
}
