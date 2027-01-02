<?php

namespace App\Http\Controllers;

use App\Enums\WorkItemPriority;
use App\Enums\WorkItemType;
use App\Http\Requests\Board\UpdateWipLimitsRequest;
use App\Models\BoardColumn;
use App\Models\Project;
use App\Models\WorkItem;
use App\Services\BoardService;
use App\Services\NavigationService;
use App\Services\ProjectService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class BoardController extends Controller
{
    public function __construct(
        private readonly BoardService $boardService,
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

        $filters = $this->boardService->normalizeFilters($request->query());
        $hasActiveFilters = $this->boardService->hasActiveFilters($filters);
        $board = $this->boardService->getBoardData($user, $currentProject, $filters);

        $canCreateCurrentProject = $currentProject !== null
            && Gate::allows('create', [WorkItem::class, $currentProject]);

        $canManageBoardSettings = $currentProject !== null
            && Gate::allows('manageBoardSettings', $currentProject);

        $canTransitionIds = [];
        if ($currentProject !== null && ! $hasActiveFilters) {
            foreach ($board['columns'] as $column) {
                foreach ($column['items'] as $item) {
                    if (Gate::forUser($user)->allows('transition', $item)) {
                        $canTransitionIds[$item->id] = true;
                    }
                }
            }
        }

        $canDragBoard = $currentProject !== null && ! $hasActiveFilters && $canTransitionIds !== [];

        return view('board.index', [
            'user' => $user,
            'currentProject' => $currentProject,
            'accessibleProjects' => $accessibleProjects,
            'filters' => $filters,
            'hasActiveFilters' => $hasActiveFilters,
            'types' => WorkItemType::cases(),
            'priorities' => WorkItemPriority::cases(),
            'epicOptions' => $this->boardService->availableEpicsForFilter($user, $currentProject),
            'assigneeOptions' => $this->boardService->availableAssigneesForFilter($user, $currentProject),
            'columns' => $board['columns'],
            'exceededColumns' => $board['exceededColumns'],
            'projectWipAlerts' => $currentProject === null
                ? $this->boardService->projectWipAlertsForUser($user)
                : [],
            'summary' => $board['summary'],
            'cardAges' => $board['cardAges'],
            'blockedAges' => $board['blockedAges'],
            'matchingCount' => $board['matchingCount'],
            'totalBoardCount' => $board['totalBoardCount'],
            'canCreateCurrentProject' => $canCreateCurrentProject,
            'canManageBoardSettings' => $canManageBoardSettings,
            'canDragBoard' => $canDragBoard,
            'canTransitionIds' => $canTransitionIds,
            'navigationGroups' => $this->navigationService->forUser($user, $currentProject, $accessibleProjects),
        ]);
    }

    public function updateWipLimits(UpdateWipLimitsRequest $request, Project $project): RedirectResponse|JsonResponse
    {
        Gate::authorize('manageBoardSettings', $project);

        $columns = $this->boardService->updateWipLimits($project, $request->validated('wip_limits'));
        $message = "WIP limits updated for {$project->key}.";

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'columns' => $columns
                    ->map(static fn (BoardColumn $column): array => [
                        'id' => $column->id,
                        'status' => $column->status->value,
                        'name' => $column->name,
                        'position' => $column->position,
                        'wip_limit' => $column->wip_limit,
                    ])
                    ->values()
                    ->all(),
            ]);
        }

        return redirect()
            ->route('board.index', ['project' => $project->key])
            ->with('success', $message);
    }
}
