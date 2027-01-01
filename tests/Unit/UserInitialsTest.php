<?php

namespace Tests\Unit;

use App\Models\User;
use PHPUnit\Framework\TestCase;

class UserInitialsTest extends TestCase
{
    public function test_initials_uses_first_two_words(): void
    {
        $user = new User(['name' => 'Alex Morgan']);

        $this->assertSame('AM', $user->initials());
    }

    public function test_initials_handles_extra_spaces_and_multiple_words(): void
    {
        $user = new User(['name' => '  sophia   grace   carter  ']);

        $this->assertSame('SG', $user->initials());
    }

    public function test_initials_handles_single_word_name(): void
    {
        $user = new User(['name' => 'olivia']);

        $this->assertSame('O', $user->initials());
    }
}
