<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\User;

class SprintPolicy
{
    public function __construct(
        private readonly ProjectPolicy $projectPolicy = new ProjectPolicy
    ) {}

    /**
     * Determine whether the user can view sprints for the given project.
     * Lite projects never expose sprint functionality.
     */
    public function viewAny(User $user, Project $project): bool
    {
        return $this->projectPolicy->viewSprints($user, $project);
    }

    /**
     * Determine whether the user can view the given sprint.
     */
    public function view(User $user, Sprint $sprint): bool
    {
        $project = $sprint->project;

        if ($project === null) {
            return false;
        }

        return $this->projectPolicy->viewSprints($user, $project);
    }

    /**
     * Determine whether the user can create sprints in the given project.
     * Only Admin and the managing Project Manager on non-Lite projects are allowed.
     */
    public function create(User $user, Project $project): bool
    {
        return $this->projectPolicy->manageSprints($user, $project);
    }

    /**
     * Determine whether the user can update the given sprint.
     * Completed sprints are read-only.
     */
    public function update(User $user, Sprint $sprint): bool
    {
        $project = $sprint->project;

        if ($project === null || $sprint->isCompleted()) {
            return false;
        }

        return $this->projectPolicy->manageSprints($user, $project);
    }

    /**
     * Determine whether the user can delete the given sprint.
     * Only Planned sprints can be deleted.
     */
    public function delete(User $user, Sprint $sprint): bool
    {
        $project = $sprint->project;

        if ($project === null || ! $sprint->isPlanned()) {
            return false;
        }

        return $this->projectPolicy->manageSprints($user, $project);
    }

    /**
     * Determine whether the user can start the given sprint.
     * Only Planned sprints can be started.
     */
    public function start(User $user, Sprint $sprint): bool
    {
        $project = $sprint->project;

        if ($project === null || ! $sprint->isPlanned()) {
            return false;
        }

        return $this->projectPolicy->manageSprints($user, $project);
    }

    /**
     * Determine whether the user can complete the given sprint.
     * Only Active sprints can be completed.
     */
    public function complete(User $user, Sprint $sprint): bool
    {
        $project = $sprint->project;

        if ($project === null || ! $sprint->isActive()) {
            return false;
        }

        return $this->projectPolicy->manageSprints($user, $project);
    }

    /**
     * Determine whether the user can add or move work items in the given sprint.
     * Completed sprints are read-only.
     */
    public function manageItems(User $user, Sprint $sprint): bool
    {
        $project = $sprint->project;

        if ($project === null || $sprint->isCompleted()) {
            return false;
        }

        return $this->projectPolicy->manageSprints($user, $project);
    }
}
