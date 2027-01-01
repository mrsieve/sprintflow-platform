<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Http\Requests\ProjectMember\StoreProjectMemberRequest;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Services\NavigationService;
use App\Services\ProjectMemberService;
use App\Services\ProjectService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ProjectMemberController extends Controller
{
    public function __construct(
        private readonly ProjectMemberService $memberService,
        private readonly ProjectService $projectService,
        private readonly NavigationService $navigationService
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('view-members');

        $user = $request->user();
        $accessibleProjects = $this->projectService->accessibleOptionsForUser($user);

        $rawProjectKey = $request->query('project');
        $selectedProjectKey = is_string($rawProjectKey) && mb_strlen(trim($rawProjectKey)) <= 20
            ? trim($rawProjectKey)
            : null;

        $currentProject = $this->projectService->resolveCurrentProject($accessibleProjects, $selectedProjectKey);

        $canManageCurrentProject = false;
        $eligibleUsers = collect();

        if ($currentProject !== null) {
            $currentProject = Project::query()
                ->with([
                    'manager:id,name,email,role,avatar',
                    'productOwner:id,name,email,role,avatar',
                ])
                ->withCount('memberships')
                ->findOrFail($currentProject->id);

            Gate::authorize('viewAny', [ProjectMember::class, $currentProject]);

            $canManageCurrentProject = Gate::allows('create', [ProjectMember::class, $currentProject]);

            if ($canManageCurrentProject) {
                $eligibleUsers = $this->memberService->eligibleUsersForProject($currentProject);
            }
        }

        $filters = $this->memberService->normalizeFilters($request->query());
        $memberships = $this->memberService->listMembershipsForUser($user, $currentProject, $filters);

        $hasActiveFilters = $filters['search'] !== '' || $filters['role'] !== '';

        return view('members.index', [
            'user' => $user,
            'memberships' => $memberships,
            'filters' => $filters,
            'hasActiveFilters' => $hasActiveFilters,
            'roles' => UserRole::cases(),
            'accessibleProjects' => $accessibleProjects,
            'currentProject' => $currentProject,
            'canManageCurrentProject' => $canManageCurrentProject,
            'eligibleUsers' => $eligibleUsers,
            'navigationGroups' => $this->navigationService->forUser($user, $currentProject, $accessibleProjects),
        ]);
    }

    public function store(StoreProjectMemberRequest $request, Project $project): RedirectResponse
    {
        Gate::authorize('create', [ProjectMember::class, $project]);

        $membership = $this->memberService->addMember(
            $request->user(),
            $project,
            (int) $request->validated('user_id')
        );

        $redirectRoute = $request->validated('return_to') === 'project'
            ? route('projects.show', $project)
            : route('members.index', ['project' => $project->key]);

        return redirect($redirectRoute)
            ->with('success', "{$membership->user->name} added to project {$project->key}.");
    }

    public function destroy(Request $request, Project $project, ProjectMember $projectMember): RedirectResponse
    {
        abort_if($projectMember->project_id !== $project->id, 404);

        Gate::authorize('delete', $projectMember);

        $projectMember->loadMissing('user:id,name');
        $removedName = $this->memberService->removeMember($project, $projectMember);

        $returnTo = $request->input('return_to');
        $redirectRoute = $returnTo === 'project'
            ? route('projects.show', $project)
            : route('members.index', ['project' => $project->key]);

        return redirect($redirectRoute)
            ->with('success', "{$removedName} removed from project {$project->key}.");
    }
}
