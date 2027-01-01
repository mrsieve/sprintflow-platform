<?php

namespace App\Http\Controllers;

use App\Enums\WorkItemPriority;
use App\Enums\WorkItemType;
use App\Http\Requests\WorkItem\AssignWorkItemRequest;
use App\Http\Requests\WorkItem\StoreWorkItemRequest;
use App\Http\Requests\WorkItem\UpdateWorkItemParentRequest;
use App\Http\Requests\WorkItem\UpdateWorkItemRequest;
use App\Models\Project;
use App\Models\WorkItem;
use App\Services\BacklogService;
use App\Services\NavigationService;
use App\Services\ProjectService;
use App\Services\WorkItemService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class WorkItemController extends Controller
{
    public function __construct(
        private readonly WorkItemService $workItemService,
        private readonly BacklogService $backlogService,
        private readonly ProjectService $projectService,
        private readonly NavigationService $navigationService
    ) {}

    public function index(Request $request, Project $project): View
    {
        Gate::authorize('viewAny', [WorkItem::class, $project]);

        $user = $request->user();
        $accessibleProjects = $this->projectService->accessibleOptionsForUser($user);

        return view('work-items.index', [
            'user' => $user,
            'project' => $project,
            'workItems' => $this->workItemService->listForProject($project),
            'summary' => $this->workItemService->summaryCountsForProject($project),
            'canCreateWorkItem' => Gate::allows('create', [WorkItem::class, $project]),
            'accessibleProjects' => $accessibleProjects,
            'currentProject' => $project,
            'navigationGroups' => $this->navigationService->forUser($user, $project, $accessibleProjects),
        ]);
    }

    public function create(Request $request, Project $project): View
    {
        Gate::authorize('create', [WorkItem::class, $project]);

        $user = $request->user();
        $accessibleProjects = $this->projectService->accessibleOptionsForUser($user);
        $canAssign = $this->workItemService->canAssignInProject($user, $project);

        $preselectedParentId = null;
        $rawParentId = $request->query('parent_id');
        if (is_string($rawParentId) && ctype_digit($rawParentId)) {
            $candidateParent = WorkItem::query()
                ->forProject($project)
                ->epics()
                ->whereKey((int) $rawParentId)
                ->value('id');
            $preselectedParentId = $candidateParent !== null ? (int) $candidateParent : null;
        }

        $draftWorkItem = new WorkItem([
            'type' => WorkItemType::Story,
            'priority' => WorkItemPriority::Medium,
            'story_points' => 0,
            'parent_id' => $preselectedParentId,
        ]);

        return view('work-items.create', [
            'user' => $user,
            'project' => $project,
            'workItem' => $draftWorkItem,
            'types' => WorkItemType::cases(),
            'priorities' => WorkItemPriority::cases(),
            'epics' => $this->workItemService->availableEpicsForProject($project),
            'eligibleAssignees' => $canAssign
                ? $this->workItemService->eligibleAssigneesForProject($project)
                : collect(),
            'canAssign' => $canAssign,
            'hasActiveChildren' => false,
            'accessibleProjects' => $accessibleProjects,
            'currentProject' => $project,
            'navigationGroups' => $this->navigationService->forUser($user, $project, $accessibleProjects),
        ]);
    }

    public function store(StoreWorkItemRequest $request, Project $project): RedirectResponse
    {
        Gate::authorize('create', [WorkItem::class, $project]);

        $workItem = $this->workItemService->create($request->user(), $project, $request->validated());

        return redirect()
            ->route('projects.work-items.show', [$project, $workItem])
            ->with('success', "Work item {$workItem->item_key} created successfully.");
    }

    public function show(Request $request, Project $project, WorkItem $workItem): View
    {
        abort_if(! $workItem->belongsToProject($project), 404);
        $workItem->setRelation('project', $project);

        Gate::authorize('view', $workItem);

        $user = $request->user();
        $workItem->load([
            'parent:id,project_id,item_key,title,type,status',
            'assignee:id,name,email,role,avatar,is_active',
            'reporter:id,name,email,role,avatar',
        ])->loadCount('children');

        $children = $workItem->isEpic()
            ? $workItem->children()
                ->with(['assignee:id,name,email,role,avatar,is_active'])
                ->orderBy('item_number')
                ->get()
            : collect();

        $canAssign = Gate::allows('assign', $workItem);
        $accessibleProjects = $this->projectService->accessibleOptionsForUser($user);

        return view('work-items.show', [
            'user' => $user,
            'project' => $project,
            'workItem' => $workItem,
            'children' => $children,
            'canAssign' => $canAssign,
            'eligibleAssignees' => $canAssign
                ? $this->workItemService->eligibleAssigneesForProject($project)
                : collect(),
            'accessibleProjects' => $accessibleProjects,
            'currentProject' => $project,
            'navigationGroups' => $this->navigationService->forUser($user, $project, $accessibleProjects),
        ]);
    }

    public function edit(Request $request, Project $project, WorkItem $workItem): View
    {
        abort_if(! $workItem->belongsToProject($project), 404);
        $workItem->setRelation('project', $project);

        Gate::authorize('update', $workItem);

        $user = $request->user();
        $workItem->load([
            'parent:id,project_id,item_key,title,type',
            'assignee:id,name,email,role,avatar,is_active',
        ]);

        $canAssign = Gate::allows('assign', $workItem);
        $accessibleProjects = $this->projectService->accessibleOptionsForUser($user);

        return view('work-items.edit', [
            'user' => $user,
            'project' => $project,
            'workItem' => $workItem,
            'types' => WorkItemType::cases(),
            'priorities' => WorkItemPriority::cases(),
            'epics' => $this->workItemService->availableEpicsForProject($project, $workItem),
            'eligibleAssignees' => $canAssign
                ? $this->workItemService->eligibleAssigneesForProject($project)
                : collect(),
            'canAssign' => $canAssign,
            'hasActiveChildren' => $workItem->isEpic() && $workItem->children()->exists(),
            'accessibleProjects' => $accessibleProjects,
            'currentProject' => $project,
            'navigationGroups' => $this->navigationService->forUser($user, $project, $accessibleProjects),
        ]);
    }

    public function update(UpdateWorkItemRequest $request, Project $project, WorkItem $workItem): RedirectResponse
    {
        abort_if(! $workItem->belongsToProject($project), 404);
        $workItem->setRelation('project', $project);

        Gate::authorize('update', $workItem);

        $updated = $this->workItemService->update($request->user(), $project, $workItem, $request->validated());

        return redirect()
            ->route('projects.work-items.show', [$project, $updated])
            ->with('success', "Work item {$updated->item_key} updated successfully.");
    }

    public function assign(AssignWorkItemRequest $request, Project $project, WorkItem $workItem): RedirectResponse
    {
        abort_if(! $workItem->belongsToProject($project), 404);
        $workItem->setRelation('project', $project);

        Gate::authorize('assign', $workItem);

        $rawAssigneeId = $request->validated('assignee_id');
        $assigneeId = $rawAssigneeId !== null ? (int) $rawAssigneeId : null;

        $updated = $this->workItemService->assign($project, $workItem, $assigneeId);

        $message = $updated->assignee !== null
            ? "Work item {$updated->item_key} assigned to {$updated->assignee->name}."
            : "Work item {$updated->item_key} is now unassigned.";

        return redirect()
            ->route('projects.work-items.show', [$project, $updated])
            ->with('success', $message);
    }

    public function detail(Request $request, Project $project, WorkItem $workItem): JsonResponse
    {
        abort_if(! $workItem->belongsToProject($project), 404);
        $workItem->setRelation('project', $project);

        Gate::authorize('view', $workItem);

        return response()->json(
            $this->backlogService->buildDrawerPayload($request->user(), $project, $workItem)
        );
    }

    public function updateParent(UpdateWorkItemParentRequest $request, Project $project, WorkItem $workItem): RedirectResponse|JsonResponse
    {
        abort_if(! $workItem->belongsToProject($project), 404);
        $workItem->setRelation('project', $project);

        Gate::authorize('update', $workItem);

        $rawParentId = $request->validated('parent_id');
        $parentId = $rawParentId !== null ? (int) $rawParentId : null;

        $updated = $this->workItemService->assignParent($project, $workItem, $parentId);

        $message = $updated->parent !== null
            ? "Work item {$updated->item_key} linked to Epic {$updated->parent->item_key}."
            : "Work item {$updated->item_key} unlinked from its parent Epic.";

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'item' => $this->backlogService->buildDrawerPayload($request->user(), $project, $updated),
            ]);
        }

        return redirect()
            ->route('backlog.index', ['project' => $project->key])
            ->with('success', $message);
    }

    public function destroy(Project $project, WorkItem $workItem): RedirectResponse
    {
        abort_if(! $workItem->belongsToProject($project), 404);
        $workItem->setRelation('project', $project);

        Gate::authorize('delete', $workItem);

        $itemKey = $this->workItemService->delete($project, $workItem);

        return redirect()
            ->route('projects.work-items.index', $project)
            ->with('success', "Work item {$itemKey} deleted successfully.");
    }
}
