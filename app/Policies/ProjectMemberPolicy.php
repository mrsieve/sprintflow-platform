<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;

class ProjectMemberPolicy
{
    public function __construct(
        private readonly ProjectPolicy $projectPolicy = new ProjectPolicy
    ) {}

    /**
     * Determine whether the user can view the members of a project.
     */
    public function viewAny(User $user, Project $project): bool
    {
        return $this->projectPolicy->view($user, $project);
    }

    /**
     * Determine whether the user can view a specific membership record.
     */
    public function view(User $user, ProjectMember $member): bool
    {
        return $this->projectPolicy->view($user, $member->project);
    }

    /**
     * Determine whether the user can add members to a project.
     */
    public function create(User $user, Project $project): bool
    {
        return $this->projectPolicy->manageMembers($user, $project);
    }

    /**
     * Determine whether the user can remove a member from a project.
     */
    public function delete(User $user, ProjectMember $member): bool
    {
        return $this->projectPolicy->manageMembers($user, $member->project);
    }
}
