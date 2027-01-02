<?php

namespace App\Http\Controllers;

use App\Enums\WorkItemPriority;
use App\Enums\WorkItemStatus;
use App\Enums\WorkItemType;
use App\Http\Requests\Backlog\ReorderBacklogRequest;
use App\Models\Project;
use App\Models\WorkItem;
use App\Services\BacklogService;
use App\Services\NavigationService;
use App\Services\ProjectService;
use Illuminate\Http\JsonResponse;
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
        $hasActiveFilters = $this->backlogService->hasActiveFilters($filters);
        $backlog = $this->backlogService->listBacklogForUser($user, $currentProject, $filters);

        $canCreateCurrentProject = $currentProject !== null
            && Gate::allows('create', [WorkItem::class, $currentProject]);
        $canReorderRole = $currentProject !== null
            && Gate::allows('reorder', [WorkItem::class, $currentProject]);
        $canReorderBacklog = $canReorderRole && ! $hasActiveFilters;

        return view('backlog.index', [
            'user' => $user,
            'currentProject' => $currentProject,
            'accessibleProjects' => $accessibleProjects,
            'filters' => $filters,
            'hasActiveFilters' => $hasActiveFilters,
            'types' => WorkItemType::cases(),
            'priorities' => WorkItemPriority::cases(),
            'statuses' => WorkItemStatus::cases(),
            'epicOptions' => $this->backlogService->availableEpicsForFilter($user, $currentProject),
            'assigneeOptions' => $this->backlogService->availableAssigneesForFilter($user, $currentProject),
            'epicGroups' => $backlog['epicGroups'],
            'standaloneItems' => $backlog['standaloneItems'],
            'summary' => $backlog['summary'],
            'blockedAges' => $backlog['blockedAges'],
            'matchingCount' => $backlog['matchingCount'],
            'totalBacklogCount' => $backlog['totalBacklogCount'],
            'canCreateCurrentProject' => $canCreateCurrentProject,
            'canReorderRole' => $canReorderRole,
            'canReorderBacklog' => $canReorderBacklog,
            'navigationGroups' => $this->navigationService->forUser($user, $currentProject, $accessibleProjects),
        ]);
    }

    public function reorder(ReorderBacklogRequest $request, Project $project): JsonResponse
    {
        Gate::authorize('reorder', [WorkItem::class, $project]);

        $validated = $request->validated();
        $scope = (string) $validated['scope'];
        $parentId = isset($validated['parent_id']) && $validated['parent_id'] !== null
            ? (int) $validated['parent_id']
            : null;
        $itemIds = array_values(array_map('intval', $validated['item_ids']));

        $positions = $this->backlogService->reorder($project, $scope, $parentId, $itemIds);

        return response()->json([
            'message' => 'Backlog order saved.',
            'scope' => $scope,
            'parent_id' => $parentId,
            'positions' => $positions,
        ]);
    }
}
