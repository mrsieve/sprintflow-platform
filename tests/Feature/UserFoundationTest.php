<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class UserFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_tests_use_isolated_in_memory_sqlite_database(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    public function test_users_table_has_required_columns_and_role_index(): void
    {
        $this->assertTrue(Schema::hasColumns('users', [
            'id',
            'name',
            'email',
            'email_verified_at',
            'password',
            'role',
            'avatar',
            'is_active',
            'remember_token',
            'created_at',
            'updated_at',
        ]));

        $this->assertTrue(Schema::hasIndex('users', ['role']));
    }

    public function test_user_defaults_casts_and_password_hashing(): void
    {
        $user = User::create([
            'name' => 'Jordan Lee',
            'email' => 'jordan@example.com',
            'password' => 'SecretPass@123',
        ]);

        $fresh = $user->fresh();

        $this->assertNotNull($fresh);
        $this->assertSame(UserRole::Developer, $fresh->role);
        $this->assertTrue($fresh->is_active);
        $this->assertNull($fresh->avatar);
        $this->assertNotSame('SecretPass@123', $fresh->password);
        $this->assertTrue(Hash::check('SecretPass@123', $fresh->password));

        $serialized = $fresh->toArray();
        $this->assertArrayNotHasKey('password', $serialized);
        $this->assertArrayNotHasKey('remember_token', $serialized);
    }

    public function test_duplicate_email_addresses_are_rejected(): void
    {
        User::factory()->create(['email' => 'duplicate@example.com']);

        $this->expectException(QueryException::class);

        User::factory()->create(['email' => 'duplicate@example.com']);
    }

    public function test_mass_assignment_protects_role_and_is_active(): void
    {
        $user = User::create([
            'name' => 'Taylor Reed',
            'email' => 'taylor@example.com',
            'password' => 'Password@123',
            'role' => UserRole::Admin->value,
            'is_active' => false,
        ]);

        $fresh = $user->fresh();

        $this->assertSame(UserRole::Developer, $fresh->role);
        $this->assertTrue($fresh->is_active);

        $fresh->fill([
            'role' => UserRole::Admin->value,
            'is_active' => false,
        ])->save();

        $reloaded = $fresh->fresh();

        $this->assertSame(UserRole::Developer, $reloaded->role);
        $this->assertTrue($reloaded->is_active);
    }

    public function test_user_factory_supports_all_roles_and_states(): void
    {
        $admin = User::factory()->admin()->create();
        $pm = User::factory()->projectManager()->create();
        $po = User::factory()->productOwner()->create();
        $dev = User::factory()->developer()->create();
        $qa = User::factory()->qa()->create();
        $inactive = User::factory()->inactive()->unverified()->create();

        $this->assertSame(UserRole::Admin, $admin->role);
        $this->assertSame(UserRole::ProjectManager, $pm->role);
        $this->assertSame(UserRole::ProductOwner, $po->role);
        $this->assertSame(UserRole::Developer, $dev->role);
        $this->assertSame(UserRole::QA, $qa->role);
        $this->assertFalse($inactive->is_active);
        $this->assertNull($inactive->email_verified_at);
    }

    public function test_role_helper_and_query_scopes_filter_users(): void
    {
        $activeAdmin = User::factory()->admin()->create();
        $inactiveAdmin = User::factory()->admin()->inactive()->create();
        $activeDeveloper = User::factory()->developer()->create();

        $this->assertTrue($activeAdmin->hasRole(UserRole::Admin));
        $this->assertFalse($activeAdmin->hasRole(UserRole::Developer));

        $activeIds = User::query()->active()->pluck('id')->all();
        $this->assertContains($activeAdmin->id, $activeIds);
        $this->assertContains($activeDeveloper->id, $activeIds);
        $this->assertNotContains($inactiveAdmin->id, $activeIds);

        $adminIds = User::query()->withRole(UserRole::Admin)->pluck('id')->all();
        $this->assertContains($activeAdmin->id, $adminIds);
        $this->assertContains($inactiveAdmin->id, $adminIds);
        $this->assertNotContains($activeDeveloper->id, $adminIds);
    }

    public function test_demo_data_seeder_creates_five_valid_demo_accounts(): void
    {
        $this->seed(DemoDataSeeder::class);

        $expectedAccounts = [
            ['name' => 'Alex Morgan', 'email' => 'admin@sprintflow.test', 'role' => UserRole::Admin],
            ['name' => 'Daniel Wilson', 'email' => 'pm@sprintflow.test', 'role' => UserRole::ProjectManager],
            ['name' => 'Sophia Carter', 'email' => 'po@sprintflow.test', 'role' => UserRole::ProductOwner],
            ['name' => 'Ethan Parker', 'email' => 'dev@sprintflow.test', 'role' => UserRole::Developer],
            ['name' => 'Olivia Davis', 'email' => 'qa@sprintflow.test', 'role' => UserRole::QA],
        ];

        $this->assertDatabaseCount('users', 5);

        foreach ($expectedAccounts as $expected) {
            $user = User::query()->where('email', $expected['email'])->first();

            $this->assertNotNull($user);
            $this->assertSame($expected['name'], $user->name);
            $this->assertSame($expected['role'], $user->role);
            $this->assertTrue($user->is_active);
            $this->assertNotNull($user->email_verified_at);
            $this->assertNotSame(DemoDataSeeder::DEMO_PASSWORD, $user->password);
            $this->assertTrue(Hash::check(DemoDataSeeder::DEMO_PASSWORD, $user->password));
        }
    }

    public function test_demo_data_seeder_is_idempotent_and_preserves_existing_records(): void
    {
        $this->seed(DemoDataSeeder::class);

        $existingAdmin = User::query()->where('email', 'admin@sprintflow.test')->firstOrFail();
        $customPassword = Hash::make('CustomExistingPass@999');

        $existingAdmin->forceFill([
            'name' => 'Existing Admin',
            'password' => $customPassword,
            'role' => UserRole::ProjectManager,
            'is_active' => false,
        ])->save();

        $this->seed(DemoDataSeeder::class);

        $this->assertDatabaseCount('users', 5);

        $reloaded = User::query()->where('email', 'admin@sprintflow.test')->firstOrFail();
        $this->assertSame('Existing Admin', $reloaded->name);
        $this->assertSame(UserRole::ProjectManager, $reloaded->role);
        $this->assertFalse($reloaded->is_active);
        $this->assertTrue(Hash::check('CustomExistingPass@999', $reloaded->password));
    }

    public function test_demo_data_seeder_skips_production_environment(): void
    {
        $originalEnvironment = $this->app['env'];
        $this->app['env'] = 'production';

        try {
            $this->app->make(DemoDataSeeder::class)->run();
            $this->assertDatabaseCount('users', 0);
        } finally {
            $this->app['env'] = $originalEnvironment;
        }
    }
}
