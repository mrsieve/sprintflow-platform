<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DemoDataSeeder extends Seeder
{
    public const DEMO_PASSWORD = 'SprintFlow@123';

    /**
     * Seed development-only demonstration data.
     */
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->warn('DemoDataSeeder skipped: restricted to local and testing environments.');

            return;
        }

        $hashedPassword = Hash::make(self::DEMO_PASSWORD);
        $verifiedAt = now();

        $demoUsers = [
            [
                'name' => 'Alex Morgan',
                'email' => 'admin@sprintflow.test',
                'role' => UserRole::Admin,
            ],
            [
                'name' => 'Daniel Wilson',
                'email' => 'pm@sprintflow.test',
                'role' => UserRole::ProjectManager,
            ],
            [
                'name' => 'Sophia Carter',
                'email' => 'po@sprintflow.test',
                'role' => UserRole::ProductOwner,
            ],
            [
                'name' => 'Ethan Parker',
                'email' => 'dev@sprintflow.test',
                'role' => UserRole::Developer,
            ],
            [
                'name' => 'Olivia Davis',
                'email' => 'qa@sprintflow.test',
                'role' => UserRole::QA,
            ],
        ];

        foreach ($demoUsers as $account) {
            $user = User::query()->firstOrNew([
                'email' => $account['email'],
            ]);

            if ($user->exists) {
                continue;
            }

            $user->forceFill([
                'name' => $account['name'],
                'email' => $account['email'],
                'email_verified_at' => $verifiedAt,
                'password' => $hashedPassword,
                'role' => $account['role'],
                'avatar' => null,
                'is_active' => true,
            ])->save();
        }
    }
}
