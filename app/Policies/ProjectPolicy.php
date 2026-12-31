<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Project;
use App\Models\User;

class ProjectPolicy
{
    /**
     * Determine whether the user can view the project listing.
     * Results must be scoped using Project::accessibleBy($user).
     */
    public function viewAny(User $user): bool
    {
        return $user->is_active;
    }

    /**
     * Determine whether the user can view the given project.
     */
    public function view(User $user, Project $project): bool
    {
        return match ($user->role) {
            UserRole::Admin => true,
            UserRole::ProjectManager => $project->manager_id === $user->id
                || $project->created_by === $user->id
                || $project->hasMember($user),
            UserRole::ProductOwner => $project->product_owner_id === $user->id
                || $project->hasMember($user),
            UserRole::Developer, UserRole::QA => $project->hasMember($user),
        };
    }

    /**
     * Determine whether the user can create projects.
     */
    public function create(User $user): bool
    {
        return $user->hasAnyRole(UserRole::Admin, UserRole::ProjectManager);
    }

    /**
     * Determine whether the user can update the project.
     */
    public function update(User $user, Project $project): bool
    {
        return $user->isAdmin()
            || ($user->isProjectManager() && $project->isManagedBy($user));
    }

    /**
     * Determine whether the user can delete the project.
     */
    public function delete(User $user, Project $project): bool
    {
        return $user->isAdmin();
    }

    /**
     * Determine whether the user can override the suggested project profile.
     */
    public function overrideProfile(User $user, Project $project): bool
    {
        return $user->isAdmin()
            || ($user->isProjectManager() && $project->isManagedBy($user));
    }

    /**
     * Determine whether the user can activate a draft project.
     */
    public function activate(User $user, Project $project): bool
    {
        if (! $project->isDraft()) {
            return false;
        }

        return $user->isAdmin()
            || ($user->isProjectManager() && $project->isManagedBy($user));
    }

    /**
     * Determine whether the user can add or remove project members.
     */
    public function manageMembers(User $user, Project $project): bool
    {
        return $user->isAdmin()
            || ($user->isProjectManager() && $project->isManagedBy($user));
    }

    /**
     * Determine whether the user can view sprints for the project.
     * Lite projects never expose sprint functionality.
     */
    public function viewSprints(User $user, Project $project): bool
    {
        if (! $project->supportsSprints()) {
            return false;
        }

        return $this->view($user, $project);
    }

    /**
     * Determine whether the user can create or manage sprints for the project.
     * Lite projects never allow sprint operations, even for Admin.
     */
    public function manageSprints(User $user, Project $project): bool
    {
        if (! $project->supportsSprints()) {
            return false;
        }

        return $user->isAdmin()
            || ($user->isProjectManager() && $project->isManagedBy($user));
    }

    /**
     * Determine whether the user can manage board settings such as WIP limits.
     */
    public function manageBoardSettings(User $user, Project $project): bool
    {
        return $user->isAdmin()
            || ($user->isProjectManager() && $project->isManagedBy($user));
    }
}
