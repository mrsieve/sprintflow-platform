<?php

namespace App\Http\Controllers;

use App\Enums\ProjectCriticality;
use App\Enums\ProjectProfile;
use App\Enums\ProjectStatus;
use App\Http\Requests\Project\StoreProjectRequest;
use App\Http\Requests\Project\UpdateProjectRequest;
use App\Models\Project;
use App\Models\User;
use App\Services\NavigationService;
use App\Services\ProjectService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ProjectController extends Controller
{
    public function __construct(
        private readonly ProjectService $projectService,
        private readonly NavigationService $navigationService
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Project::class);

        $user = $request->user();
        $filters = $this->projectService->normalizeFilters($request->query());
        $projects = $this->projectService->listForUser($user, $filters);

        $rawProjectKey = $request->query('project');
        $selectedProjectKey = is_string($rawProjectKey) && mb_strlen(trim($rawProjectKey)) <= 20
            ? trim($rawProjectKey)
            : null;

        $accessibleProjects = $this->projectService->accessibleOptionsForUser($user);
        $currentProject = $this->projectService->resolveCurrentProject($accessibleProjects, $selectedProjectKey);

        $hasActiveFilters = $filters['search'] !== ''
            || $filters['status'] !== ''
            || $filters['profile'] !== ''
            || $filters['criticality'] !== ''
            || $filters['sort'] !== 'updated_desc';

        return view('projects.index', [
            'user' => $user,
            'projects' => $projects,
            'filters' => $filters,
            'hasActiveFilters' => $hasActiveFilters,
            'statuses' => ProjectStatus::cases(),
            'profiles' => ProjectProfile::cases(),
            'criticalities' => ProjectCriticality::cases(),
            'accessibleProjects' => $accessibleProjects,
            'currentProject' => $currentProject,
            'navigationGroups' => $this->navigationService->forUser($user, $currentProject, $accessibleProjects),
        ]);
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', Project::class);

        $user = $request->user();
        $accessibleProjects = $this->projectService->accessibleOptionsForUser($user);

        return view('projects.create', [
            'user' => $user,
            'project' => new Project([
                'criticality' => ProjectCriticality::Medium,
                'team_size' => 1,
                'duration_weeks' => 4,
            ]),
            'managers' => $user->isAdmin() ? $this->projectService->assignableManagers() : collect(),
            'productOwners' => $this->projectService->assignableProductOwners(),
            'criticalities' => ProjectCriticality::cases(),
            'accessibleProjects' => $accessibleProjects,
            'currentProject' => null,
            'navigationGroups' => $this->navigationService->forUser($user, null, $accessibleProjects),
        ]);
    }

    public function store(StoreProjectRequest $request): RedirectResponse
    {
        Gate::authorize('create', Project::class);

        $project = $this->projectService->create($request->user(), $request->validated());

        return redirect()
            ->route('projects.show', $project)
            ->with('success', "Project {$project->key} created as Draft.");
    }

    public function show(Request $request, Project $project): View
    {
        Gate::authorize('view', $project);

        $user = $request->user();
        $project->load([
            'manager:id,name,email,role',
            'productOwner:id,name,email,role',
            'creator:id,name,email,role',
        ])->loadCount('memberships');

        $accessibleProjects = $this->projectService->accessibleOptionsForUser($user);

        return view('projects.show', [
            'user' => $user,
            'project' => $project,
            'accessibleProjects' => $accessibleProjects,
            'currentProject' => $project,
            'navigationGroups' => $this->navigationService->forUser($user, $project, $accessibleProjects),
        ]);
    }

    public function edit(Request $request, Project $project): View
    {
        Gate::authorize('update', $project);

        /** @var User $user */
        $user = $request->user();
        $project->load(['manager:id,name,email,role', 'productOwner:id,name,email,role']);
        $accessibleProjects = $this->projectService->accessibleOptionsForUser($user);

        return view('projects.edit', [
            'user' => $user,
            'project' => $project,
            'managers' => $user->isAdmin() ? $this->projectService->assignableManagers() : collect(),
            'productOwners' => $this->projectService->assignableProductOwners(),
            'criticalities' => ProjectCriticality::cases(),
            'accessibleProjects' => $accessibleProjects,
            'currentProject' => $project,
            'navigationGroups' => $this->navigationService->forUser($user, $project, $accessibleProjects),
        ]);
    }

    public function update(UpdateProjectRequest $request, Project $project): RedirectResponse
    {
        Gate::authorize('update', $project);

        $updated = $this->projectService->update($request->user(), $project, $request->validated());

        return redirect()
            ->route('projects.show', $updated)
            ->with('success', "Project {$updated->key} updated successfully.");
    }

    public function destroy(Project $project): RedirectResponse
    {
        Gate::authorize('delete', $project);

        $key = $project->key;
        $this->projectService->delete($project);

        return redirect()
            ->route('projects.index')
            ->with('success', "Project {$key} deleted successfully.");
    }
}
