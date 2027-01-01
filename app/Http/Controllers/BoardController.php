<?php

namespace App\Http\Controllers;

use App\Enums\WorkItemPriority;
use App\Enums\WorkItemType;
use App\Models\Project;
use App\Models\WorkItem;
use App\Services\BoardService;
use App\Services\NavigationService;
use App\Services\ProjectService;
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
            'summary' => $board['summary'],
            'matchingCount' => $board['matchingCount'],
            'totalBoardCount' => $board['totalBoardCount'],
            'canCreateCurrentProject' => $canCreateCurrentProject,
            'canDragBoard' => $canDragBoard,
            'canTransitionIds' => $canTransitionIds,
            'navigationGroups' => $this->navigationService->forUser($user, $currentProject, $accessibleProjects),
        ]);
    }
}
