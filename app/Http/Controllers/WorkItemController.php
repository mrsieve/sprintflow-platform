<?php

namespace App\Http\Controllers;

use App\Enums\WorkItemPriority;
use App\Enums\WorkItemStatus;
use App\Enums\WorkItemType;
use App\Http\Requests\WorkItem\AssignWorkItemRequest;
use App\Http\Requests\WorkItem\BlockWorkItemRequest;
use App\Http\Requests\WorkItem\StoreWorkItemRequest;
use App\Http\Requests\WorkItem\TransitionWorkItemRequest;
use App\Http\Requests\WorkItem\UnblockWorkItemRequest;
use App\Http\Requests\WorkItem\UpdateWorkItemParentRequest;
use App\Http\Requests\WorkItem\UpdateWorkItemRequest;
use App\Models\Project;
use App\Models\WorkItem;
use App\Services\BacklogService;
use App\Services\BoardTransitionService;
use App\Services\NavigationService;
use App\Services\ProjectService;
use App\Services\WorkingDayService;
use App\Services\WorkItemService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class WorkItemController extends Controller
{
    public function __construct(
        private readonly WorkItemService $workItemService,
        private readonly BacklogService $backlogService,
        private readonly BoardTransitionService $boardTransitionService,
        private readonly WorkingDayService $workingDayService,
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
            'blockedOwner:id,name,email,role,avatar,is_active',
            'statusHistories' => static fn ($query) => $query
                ->with(['changedBy:id,name,email,role,avatar'])
                ->latestFirst(),
        ])->loadCount('children');

        $children = $workItem->isEpic()
            ? $workItem->children()
                ->with(['assignee:id,name,email,role,avatar,is_active'])
                ->orderBy('item_number')
                ->get()
            : collect();

        $canAssign = Gate::allows('assign', $workItem);
        $canBlock = Gate::allows('block', $workItem);
        $canUnblock = Gate::allows('unblock', $workItem);
        $accessibleProjects = $this->projectService->accessibleOptionsForUser($user);

        return view('work-items.show', [
            'user' => $user,
            'project' => $project,
            'workItem' => $workItem,
            'cardAge' => $this->workingDayService->cardAge($workItem),
            'blockedAge' => $this->workingDayService->blockedAge($workItem),
            'children' => $children,
            'canAssign' => $canAssign,
            'canBlock' => $canBlock,
            'canUnblock' => $canUnblock,
            'eligibleAssignees' => $canAssign
                ? $this->workItemService->eligibleAssigneesForProject($project)
                : collect(),
            'eligibleBlockedOwners' => $canBlock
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

    public function transition(TransitionWorkItemRequest $request, Project $project, WorkItem $workItem): JsonResponse|RedirectResponse
    {
        abort_if(! $workItem->belongsToProject($project), 404);
        $workItem->setRelation('project', $project);

        Gate::authorize('transition', $workItem);

        $toStatus = WorkItemStatus::from((string) $request->validated('to_status'));
        $rawPosition = $request->validated('position');
        $targetPosition = $rawPosition !== null ? (int) $rawPosition : null;
        $rawFromStatus = $request->validated('from_status');
        $expectedFromStatus = is_string($rawFromStatus) ? WorkItemStatus::from($rawFromStatus) : null;

        try {
            $result = $this->boardTransitionService->transition(
                $request->user(),
                $project,
                $workItem,
                $toStatus,
                $targetPosition,
                $expectedFromStatus
            );
        } catch (ConflictHttpException $exception) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => $exception->getMessage(),
                ], 409);
            }

            return redirect()
                ->back()
                ->withErrors(['work_item' => $exception->getMessage()]);
        }

        $updated = $result['work_item'];
        $wipWarning = $result['wip_warning'];

        if ($result['status_changed']) {
            $message = "Moved {$updated->item_key} to {$updated->status->label()}.";
            if ($wipWarning !== null) {
                $message .= " Warning: {$wipWarning['message']}";
            }
        } elseif ($result['changed']) {
            $message = "Updated position for {$updated->item_key} in {$updated->status->label()}.";
        } else {
            $message = "No changes made to {$updated->item_key}.";
        }

        if ($request->expectsJson()) {
            $history = $result['history'];

            return response()->json([
                'message' => $message,
                'changed' => $result['changed'],
                'status_changed' => $result['status_changed'],
                'item' => $this->backlogService->buildDrawerPayload($request->user(), $project, $updated),
                'history' => $history !== null ? [
                    'id' => $history->id,
                    'from_status' => [
                        'value' => $history->from_status->value,
                        'label' => $history->from_status->label(),
                    ],
                    'to_status' => [
                        'value' => $history->to_status->value,
                        'label' => $history->to_status->label(),
                    ],
                    'changed_by' => $history->changedBy?->name ?? 'Unknown',
                    'changed_at' => $history->changed_at?->format('Y-m-d H:i'),
                ] : null,
                'column_positions' => $result['column_positions'],
                'summary' => $result['summary'],
                'wip' => $result['wip'],
                'exceeded_columns' => $result['exceeded_columns'],
                'wip_warning' => $wipWarning,
            ]);
        }

        return redirect()
            ->back()
            ->with($wipWarning !== null ? 'warning' : 'success', $message);
    }

    public function block(BlockWorkItemRequest $request, Project $project, WorkItem $workItem): JsonResponse|RedirectResponse
    {
        abort_if(! $workItem->belongsToProject($project), 404);
        $workItem->setRelation('project', $project);

        Gate::authorize('block', $workItem);

        $result = $this->workItemService->block(
            $project,
            $workItem,
            (string) $request->validated('blocked_reason'),
            (int) $request->validated('blocked_owner_id')
        );

        $updated = $result['work_item'];
        $message = $result['was_already_blocked']
            ? "Updated blocking details for {$updated->item_key}."
            : "Marked {$updated->item_key} as blocked.";

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'is_blocked' => true,
                'was_already_blocked' => $result['was_already_blocked'],
                'blocked_count' => $result['blocked_count'],
                'item' => $this->backlogService->buildDrawerPayload($request->user(), $project, $updated),
            ]);
        }

        return redirect()
            ->route('projects.work-items.show', [$project, $updated])
            ->with('success', $message);
    }

    public function unblock(UnblockWorkItemRequest $request, Project $project, WorkItem $workItem): JsonResponse|RedirectResponse
    {
        abort_if(! $workItem->belongsToProject($project), 404);
        $workItem->setRelation('project', $project);

        Gate::authorize('unblock', $workItem);

        $result = $this->workItemService->unblock($project, $workItem);
        $updated = $result['work_item'];
        $message = $result['was_blocked']
            ? "Unblocked {$updated->item_key}."
            : "No changes made to {$updated->item_key}.";

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'is_blocked' => false,
                'was_blocked' => $result['was_blocked'],
                'blocked_count' => $result['blocked_count'],
                'item' => $this->backlogService->buildDrawerPayload($request->user(), $project, $updated),
            ]);
        }

        return redirect()
            ->route('projects.work-items.show', [$project, $updated])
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
