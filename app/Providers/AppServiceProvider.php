<?php

namespace App\Providers;

use App\Enums\UserRole;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\Sprint;
use App\Models\User;
use App\Models\WorkItem;
use App\Policies\ProjectMemberPolicy;
use App\Policies\ProjectPolicy;
use App\Policies\SprintPolicy;
use App\Policies\UserPolicy;
use App\Policies\WorkItemPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Fail closed for inactive users across all gates and policies.
        // Do not blindly allow Admins here so project invariants (such as
        // Lite sprint restrictions and self-lockout guards) always run.
        Gate::before(static function (User $user, string $ability): ?bool {
            if (! $user->is_active) {
                return false;
            }

            return null;
        });

        Gate::policy(Project::class, ProjectPolicy::class);
        Gate::policy(ProjectMember::class, ProjectMemberPolicy::class);
        Gate::policy(Sprint::class, SprintPolicy::class);
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(WorkItem::class, WorkItemPolicy::class);

        Gate::define('access-admin', static fn (User $user): bool => $user->isAdmin());
        Gate::define('manage-users', static fn (User $user): bool => $user->isAdmin());
        Gate::define('create-projects', static fn (User $user): bool => $user->hasAnyRole(
            UserRole::Admin,
            UserRole::ProjectManager
        ));
        Gate::define('manage-projects', static fn (User $user): bool => $user->hasAnyRole(
            UserRole::Admin,
            UserRole::ProjectManager
        ));
        Gate::define('manage-sprints', static fn (User $user): bool => $user->hasAnyRole(
            UserRole::Admin,
            UserRole::ProjectManager
        ));
        Gate::define('view-attention-feed', static fn (User $user): bool => $user->is_active);
        Gate::define('view-time-tracking', static fn (User $user): bool => $user->is_active);
        Gate::define('view-members', static fn (User $user): bool => $user->is_active);
    }
}
