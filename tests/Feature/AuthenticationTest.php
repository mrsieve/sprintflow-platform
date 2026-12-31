<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_authentication_tests_use_isolated_sqlite_database(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    public function test_root_redirects_guest_to_login(): void
    {
        $this->get('/')->assertRedirect(route('login'));
    }

    public function test_root_redirects_authenticated_user_to_dashboard(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/')
            ->assertRedirect(route('dashboard'));
    }

    public function test_login_page_can_be_rendered_without_unapproved_features(): void
    {
        $response = $this->get(route('login'));

        $response->assertOk();
        $response->assertSee('Sign in to SprintFlow');
        $response->assertSee('Remember me');
        $response->assertDontSee('Demo Accounts (Local Only)');
        $response->assertDontSee(DemoDataSeeder::DEMO_PASSWORD);
        $response->assertDontSee('Google');
        $response->assertDontSee('Forgot password');
    }

    public function test_protected_routes_redirect_guests_to_login(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_authenticated_user_is_redirected_away_from_login_page(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('login'))
            ->assertRedirect(route('dashboard'));
    }

    public function test_user_can_login_with_valid_credentials_and_session_is_regenerated(): void
    {
        $user = User::factory()->developer()->create([
            'email' => 'member@example.com',
            'password' => Hash::make('ValidPass@123'),
        ]);

        $this->startSession();
        $initialSessionId = session()->getId();

        $response = $this->post(route('login.store'), [
            'email' => '  MEMBER@EXAMPLE.COM  ',
            'password' => 'ValidPass@123',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($initialSessionId, session()->getId());

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee($user->name)
            ->assertSee($user->email)
            ->assertSee(UserRole::Developer->label());
    }

    public function test_all_five_demo_accounts_can_authenticate_and_logout(): void
    {
        $this->seed(DemoDataSeeder::class);

        $accounts = [
            ['email' => 'admin@sprintflow.test', 'role' => UserRole::Admin],
            ['email' => 'pm@sprintflow.test', 'role' => UserRole::ProjectManager],
            ['email' => 'po@sprintflow.test', 'role' => UserRole::ProductOwner],
            ['email' => 'dev@sprintflow.test', 'role' => UserRole::Developer],
            ['email' => 'qa@sprintflow.test', 'role' => UserRole::QA],
        ];

        foreach ($accounts as $account) {
            $loginResponse = $this->post(route('login.store'), [
                'email' => $account['email'],
                'password' => DemoDataSeeder::DEMO_PASSWORD,
            ]);

            $loginResponse->assertRedirect(route('dashboard'));
            $this->assertAuthenticated();
            $this->assertSame($account['email'], Auth::user()?->email);
            $this->assertSame($account['role'], Auth::user()?->role);

            $this->get(route('dashboard'))
                ->assertOk()
                ->assertSee($account['role']->label());

            $this->post(route('logout'))
                ->assertRedirect(route('login'));

            $this->assertGuest();
        }
    }

    public function test_invalid_password_is_rejected_with_generic_error(): void
    {
        User::factory()->create([
            'email' => 'user@example.com',
            'password' => Hash::make('CorrectPass@123'),
        ]);

        $response = $this->from(route('login'))->post(route('login.store'), [
            'email' => 'user@example.com',
            'password' => 'WrongPass@123',
        ]);

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors([
            'email' => trans('auth.failed'),
        ]);
        $this->assertGuest();
    }

    public function test_unknown_email_is_rejected_with_generic_error(): void
    {
        $response = $this->from(route('login'))->post(route('login.store'), [
            'email' => 'missing@example.com',
            'password' => 'AnyPass@123',
        ]);

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors([
            'email' => trans('auth.failed'),
        ]);
        $this->assertGuest();
    }

    public function test_inactive_user_with_valid_password_cannot_login(): void
    {
        $user = User::factory()->inactive()->create([
            'email' => 'inactive@example.com',
            'password' => Hash::make('ValidPass@123'),
            'remember_token' => null,
        ]);

        $response = $this->from(route('login'))->post(route('login.store'), [
            'email' => 'inactive@example.com',
            'password' => 'ValidPass@123',
            'remember' => '1',
        ]);

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors([
            'email' => 'Your account is inactive. Please contact an administrator.',
        ]);
        $this->assertGuest();
        $this->assertNull($user->fresh()?->remember_token);
        $response->assertCookieMissing(Auth::guard('web')->getRecallerName());
    }

    public function test_inactive_user_with_wrong_password_receives_generic_error(): void
    {
        User::factory()->inactive()->create([
            'email' => 'inactive@example.com',
            'password' => Hash::make('ValidPass@123'),
        ]);

        $response = $this->from(route('login'))->post(route('login.store'), [
            'email' => 'inactive@example.com',
            'password' => 'WrongPass@123',
        ]);

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors([
            'email' => trans('auth.failed'),
        ]);
        $this->assertGuest();
    }

    public function test_active_user_deactivated_mid_session_is_logged_out(): void
    {
        $user = User::factory()->create([
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk();

        $user->forceFill(['is_active' => false])->save();

        $response = $this->get(route('dashboard'));

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors([
            'email' => 'Your account is inactive. Please contact an administrator.',
        ]);
        $this->assertGuest();
    }

    public function test_login_validation_rejects_missing_and_invalid_inputs(): void
    {
        $this->from(route('login'))
            ->post(route('login.store'), [
                'email' => '',
                'password' => '',
            ])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors([
                'email' => 'Please enter your email address.',
                'password' => 'Please enter your password.',
            ]);

        $this->from(route('login'))
            ->post(route('login.store'), [
                'email' => 'not-an-email',
                'password' => 'ValidPass@123',
            ])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors([
                'email' => 'Please enter a valid email address.',
            ]);

        $this->assertGuest();
    }

    public function test_remember_me_issues_recaller_cookie_and_persists_token(): void
    {
        $user = User::factory()->create([
            'email' => 'remember@example.com',
            'password' => Hash::make('ValidPass@123'),
            'remember_token' => null,
        ]);

        $response = $this->post(route('login.store'), [
            'email' => 'remember@example.com',
            'password' => 'ValidPass@123',
            'remember' => '1',
        ]);

        $response->assertRedirect(route('dashboard'));
        $response->assertCookie(Auth::guard('web')->getRecallerName());
        $this->assertNotNull($user->fresh()?->remember_token);
    }

    public function test_login_attempts_are_rate_limited_after_five_failures(): void
    {
        User::factory()->create([
            'email' => 'limited@example.com',
            'password' => Hash::make('ValidPass@123'),
        ]);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->from(route('login'))
                ->post(route('login.store'), [
                    'email' => 'limited@example.com',
                    'password' => 'WrongPass@'.$attempt,
                ])
                ->assertRedirect(route('login'))
                ->assertSessionHasErrors([
                    'email' => trans('auth.failed'),
                ]);
        }

        $response = $this->from(route('login'))
            ->post(route('login.store'), [
                'email' => 'limited@example.com',
                'password' => 'ValidPass@123',
            ]);

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('email');
        $this->assertStringContainsString(
            'Too many login attempts',
            session('errors')->first('email')
        );
        $this->assertGuest();
    }

    public function test_authenticated_user_can_logout_and_session_and_token_are_regenerated(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);
        $this->startSession();
        $previousSessionId = session()->getId();
        $previousToken = session()->token();

        $response = $this->post(route('logout'));

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('status', 'You have been signed out.');
        $this->assertGuest();
        $this->assertNotSame($previousSessionId, session()->getId());
        $this->assertNotSame($previousToken, session()->token());

        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_demo_accounts_panel_is_only_visible_in_local_environment(): void
    {
        $originalEnvironment = $this->app['env'];

        try {
            $this->app['env'] = 'local';
            $localResponse = $this->get(route('login'));
            $localResponse->assertOk();
            $localResponse->assertSee('Demo Accounts (Local Only)');
            $localResponse->assertSee('admin@sprintflow.test');
            $localResponse->assertSee('pm@sprintflow.test');
            $localResponse->assertSee('po@sprintflow.test');
            $localResponse->assertSee('dev@sprintflow.test');
            $localResponse->assertSee('qa@sprintflow.test');
            $localResponse->assertSee(DemoDataSeeder::DEMO_PASSWORD);

            $this->app['env'] = 'production';
            $productionResponse = $this->get(route('login'));
            $productionResponse->assertOk();
            $productionResponse->assertDontSee('Demo Accounts (Local Only)');
            $productionResponse->assertDontSee('admin@sprintflow.test');
            $productionResponse->assertDontSee(DemoDataSeeder::DEMO_PASSWORD);
        } finally {
            $this->app['env'] = $originalEnvironment;
        }
    }
}
