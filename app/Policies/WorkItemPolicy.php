<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\User;
use App\Models\WorkItem;

class WorkItemPolicy
{
    public function __construct(
        private readonly ProjectPolicy $projectPolicy = new ProjectPolicy
    ) {}

    /**
     * Determine whether the user can list work items in the given project.
     */
    public function viewAny(User $user, Project $project): bool
    {
        return $this->projectPolicy->view($user, $project);
    }

    /**
     * Determine whether the user can view the given work item.
     */
    public function view(User $user, WorkItem $workItem): bool
    {
        $project = $workItem->project;

        if ($project === null) {
            return false;
        }

        return $this->projectPolicy->view($user, $project);
    }

    /**
     * Determine whether the user can create work items in the given project.
     */
    public function create(User $user, Project $project): bool
    {
        return $this->projectPolicy->view($user, $project);
    }

    /**
     * Determine whether the user can update the given work item.
     *
     * Requires active project access and one of: Admin, managing PM,
     * assigned project PO, current assignee, or original reporter.
     */
    public function update(User $user, WorkItem $workItem): bool
    {
        $project = $workItem->project;

        if ($project === null || ! $this->projectPolicy->view($user, $project)) {
            return false;
        }

        return $this->isProjectLead($user, $project)
            || $workItem->assignee_id === $user->id
            || $workItem->reporter_id === $user->id;
    }

    /**
     * Determine whether the user can assign or reassign the given work item.
     */
    public function assign(User $user, WorkItem $workItem): bool
    {
        $project = $workItem->project;

        if ($project === null) {
            return false;
        }

        return $this->isProjectLead($user, $project);
    }

    /**
     * Determine whether the user can soft-delete the given work item.
     */
    public function delete(User $user, WorkItem $workItem): bool
    {
        $project = $workItem->project;

        if ($project === null) {
            return false;
        }

        return $this->isProjectLead($user, $project);
    }

    /**
     * Determine whether the user can transition or reorder the given work item on the board.
     *
     * Reuses update permissions: active project access plus Admin, managing PM,
     * assigned project PO, current assignee, or original reporter.
     */
    public function transition(User $user, WorkItem $workItem): bool
    {
        return $this->update($user, $workItem);
    }

    /**
     * Determine whether the user can mark a work item as blocked or edit its blocking details.
     *
     * Reuses update permissions: active project access plus Admin, managing PM,
     * assigned project PO, current assignee, or original reporter.
     */
    public function block(User $user, WorkItem $workItem): bool
    {
        return $this->update($user, $workItem);
    }

    /**
     * Determine whether the user can unblock a work item.
     *
     * Reuses update permissions: active project access plus Admin, managing PM,
     * assigned project PO, current assignee, or original reporter.
     */
    public function unblock(User $user, WorkItem $workItem): bool
    {
        return $this->update($user, $workItem);
    }

    /**
     * Determine whether the user can reorder backlog items in the given project.
     */
    public function reorder(User $user, Project $project): bool
    {
        if (! $this->projectPolicy->view($user, $project)) {
            return false;
        }

        return $this->isProjectLead($user, $project);
    }

    /**
     * Determine whether the user can restore a soft-deleted work item.
     */
    public function restore(User $user, WorkItem $workItem): bool
    {
        return $user->isAdmin();
    }

    /**
     * Determine whether the user can permanently delete a work item.
     */
    public function forceDelete(User $user, WorkItem $workItem): bool
    {
        return $user->isAdmin();
    }

    private function isProjectLead(User $user, Project $project): bool
    {
        return $user->isAdmin()
            || ($user->isProjectManager() && $project->isManagedBy($user))
            || ($user->isProductOwner() && $project->product_owner_id === $user->id);
    }
}
