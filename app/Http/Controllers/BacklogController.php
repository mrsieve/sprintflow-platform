<?php

namespace App\Http\Controllers;

use App\Enums\WorkItemPriority;
use App\Enums\WorkItemStatus;
use App\Enums\WorkItemType;
use App\Models\Project;
use App\Models\WorkItem;
use App\Services\BacklogService;
use App\Services\NavigationService;
use App\Services\ProjectService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class BacklogController extends Controller
{
    public function __construct(
        private readonly BacklogService $backlogService,
        private readonly ProjectService $projectService,
        private readonly NavigationService $navigationService
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $accessibleProjects = $this->projectService->accessibleOptionsForUser($user);

        $rawProjectKey = $request->query('project');
        $selectedProjectKey = is_string($rawProjectKey) && mb_strlen(trim($rawProjectKey)) <= 20
            ? trim($rawProjectKey)
            : null;

        $currentProject = $this->projectService->resolveCurrentProject($accessibleProjects, $selectedProjectKey);

        if ($currentProject !== null) {
            $currentProject = Project::query()
                ->select(['id', 'key', 'name', 'profile', 'status', 'manager_id', 'product_owner_id'])
                ->findOrFail($currentProject->id);
        }

        $filters = $this->backlogService->normalizeFilters($request->query());
        $backlog = $this->backlogService->listBacklogForUser($user, $currentProject, $filters);

        $canCreateCurrentProject = $currentProject !== null
            && Gate::allows('create', [WorkItem::class, $currentProject]);

        return view('backlog.index', [
            'user' => $user,
            'currentProject' => $currentProject,
            'accessibleProjects' => $accessibleProjects,
            'filters' => $filters,
            'hasActiveFilters' => $this->backlogService->hasActiveFilters($filters),
            'types' => WorkItemType::cases(),
            'priorities' => WorkItemPriority::cases(),
            'statuses' => WorkItemStatus::cases(),
            'epicOptions' => $this->backlogService->availableEpicsForFilter($user, $currentProject),
            'assigneeOptions' => $this->backlogService->availableAssigneesForFilter($user, $currentProject),
            'epicGroups' => $backlog['epicGroups'],
            'standaloneItems' => $backlog['standaloneItems'],
            'summary' => $backlog['summary'],
            'matchingCount' => $backlog['matchingCount'],
            'totalBacklogCount' => $backlog['totalBacklogCount'],
            'canCreateCurrentProject' => $canCreateCurrentProject,
            'navigationGroups' => $this->navigationService->forUser($user, $currentProject, $accessibleProjects),
        ]);
    }
}
