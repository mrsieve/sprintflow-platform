@extends('layouts.app')

@php
    $breadcrumbs = $currentProject
        ? [
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'Backlog', 'url' => route('backlog.index')],
            ['label' => $currentProject->key.' - '.$currentProject->name],
        ]
        : [
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'Backlog'],
        ];

    $showProjectChip = $currentProject === null;

    $allEpicIds = array_map(
        static fn (array $group): int => $group['epic']->id,
        $epicGroups
    );

    $canDeleteAny = $standaloneItems->contains(
        static fn (\App\Models\WorkItem $item): bool => Gate::allows('delete', $item)
    ) || collect($epicGroups)->contains(static function (array $group): bool {
        if (Gate::allows('delete', $group['epic'])) {
            return true;
        }

        return $group['items']->contains(
            static fn (\App\Models\WorkItem $item): bool => Gate::allows('delete', $item)
        );
    });

    $resetUrl = $currentProject
        ? route('backlog.index', ['project' => $currentProject->key])
        : route('backlog.index');

    $canReorderEpics = $canReorderBacklog && count($epicGroups) > 1;
@endphp

@section('title', ($currentProject ? $currentProject->key.' Backlog' : 'Backlog').' - '.config('app.name', 'SprintFlow'))
@section('page-title', $currentProject ? $currentProject->key.' Backlog' : 'Backlog')
@section('page-subtitle')
    @if ($currentProject)
        Organize Epics, filter backlog work items, and inspect details for {{ $currentProject->name }}.
    @else
        Review and filter backlog work items across your authorized workspace projects.
    @endif
@endsection

@section('page-actions')
    <div class="flex flex-wrap items-center gap-2.5">
        @if ($currentProject)
            <x-button variant="secondary" size="sm" :href="route('projects.show', $currentProject)">
                <i data-lucide="arrow-left" class="h-4 w-4" aria-hidden="true"></i>
                <span>View Project</span>
            </x-button>

            <x-button variant="secondary" size="sm" :href="route('projects.work-items.index', $currentProject)">
                <i data-lucide="list-checks" class="h-4 w-4" aria-hidden="true"></i>
                <span>Work Items</span>
            </x-button>

            @if ($canCreateCurrentProject)
                <x-button size="sm" :href="route('projects.work-items.create', $currentProject)">
                    <i data-lucide="plus" class="h-4 w-4" aria-hidden="true"></i>
                    <span>Create Item</span>
                </x-button>
            @endif
        @elseif ($accessibleProjects->isNotEmpty())
            <x-dropdown align="right" width="w-64">
                <x-slot:trigger>
                    <button
                        type="button"
                        aria-haspopup="menu"
                        class="inline-flex h-9 items-center justify-center gap-2 rounded-lg bg-primary px-3.5 text-sm font-medium text-white shadow-xs transition-colors duration-150 hover:bg-primary-hover focus:outline-none focus:ring-2 focus:ring-blue-300 focus:ring-offset-1"
                    >
                        <i data-lucide="plus" class="h-4 w-4" aria-hidden="true"></i>
                        <span>Create Item</span>
                        <i data-lucide="chevron-down" class="h-3.5 w-3.5 opacity-90" aria-hidden="true"></i>
                    </button>
                </x-slot:trigger>

                <div class="px-3 py-1.5">
                    <p class="text-[11px] font-semibold uppercase tracking-wide text-text-secondary">
                        Choose project
                    </p>
                </div>

                <div class="max-h-60 overflow-y-auto">
                    @foreach ($accessibleProjects as $projectOption)
                        <a
                            href="{{ route('projects.work-items.create', $projectOption) }}"
                            class="block px-3 py-2 text-sm text-text-primary transition-colors duration-150 hover:bg-background"
                        >
                            <span class="block truncate font-medium">{{ $projectOption->name }}</span>
                            <span class="block text-[11px] text-text-secondary">{{ $projectOption->key }}</span>
                        </a>
                    @endforeach
                </div>
            </x-dropdown>
        @endif
    </div>
@endsection

@section('content')
    @error('work_item')
        <x-alert variant="error" class="mb-6" :dismissible="true">
            {{ $message }}
        </x-alert>
    @enderror

    @if ($accessibleProjects->isEmpty())
        <x-card padding="p-0">
            <x-empty-state
                icon="folder-open"
                title="No accessible projects"
                description="Once you are assigned to a project or create one, its backlog work items will appear here."
            >
                <x-slot:action>
                    <x-button :href="route('projects.index')">
                        <i data-lucide="folder-kanban" class="h-4 w-4" aria-hidden="true"></i>
                        <span>Go to Projects</span>
                    </x-button>
                </x-slot:action>
            </x-empty-state>
        </x-card>
    @else
        {{-- Summary Cards --}}
        <div class="mb-6 grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-5">
            <x-stat-card
                label="Backlog Items"
                :value="$summary['total']"
                :description="$hasActiveFilters ? $matchingCount.' matching' : 'Outside sprints'"
                icon="list-todo"
                tone="primary"
            />
            <x-stat-card
                label="Epics"
                :value="$summary['epics']"
                description="Parent groups"
                icon="layers"
                tone="indigo"
            />
            <x-stat-card
                label="Stories / Tasks"
                :value="$summary['stories'] + $summary['tasks']"
                :description="$summary['stories'].' '.($summary['stories'] === 1 ? 'story' : 'stories').', '.$summary['tasks'].' '.($summary['tasks'] === 1 ? 'task' : 'tasks')"
                icon="check-square"
                tone="success"
            />
            <x-stat-card
                label="Bugs"
                :value="$summary['bugs']"
                description="In backlog"
                icon="bug"
                tone="warning"
            />
            <x-stat-card
                class="col-span-2 lg:col-span-1"
                label="Story Points"
                :value="$summary['total_points']"
                :description="$summary['unassigned'].' unassigned'"
                icon="gauge"
                tone="neutral"
            />
        </div>

        {{-- Search and Filters --}}
        <x-card class="mb-6" padding="p-4 sm:p-5">
            <form method="GET" action="{{ route('backlog.index') }}" class="space-y-4">
                @if ($currentProject)
                    <input type="hidden" name="project" value="{{ $currentProject->key }}">
                @endif

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-6">
                    {{-- Search --}}
                    <div class="sm:col-span-2 lg:col-span-2">
                        <label for="backlog-search" class="sr-only">Search backlog</label>
                        <div class="relative">
                            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-text-secondary" aria-hidden="true">
                                <i data-lucide="search" class="h-4 w-4"></i>
                            </span>
                            <input
                                id="backlog-search"
                                name="search"
                                type="search"
                                maxlength="100"
                                value="{{ $filters['search'] }}"
                                placeholder="Search by key, title, or description"
                                class="block w-full rounded-lg border border-border bg-surface py-2 pl-9 pr-3 text-sm text-text-primary placeholder:text-slate-400 focus:border-primary focus:outline-none focus:ring-2 focus:ring-blue-200"
                            >
                        </div>
                    </div>

                    {{-- Type --}}
                    <div>
                        <label for="backlog-type" class="sr-only">Filter by type</label>
                        <select
                            id="backlog-type"
                            name="type"
                            class="block w-full rounded-lg border border-border bg-surface px-3 py-2 text-sm text-text-primary focus:border-primary focus:outline-none focus:ring-2 focus:ring-blue-200"
                        >
                            <option value="">All Types</option>
                            @foreach ($types as $typeOption)
                                <option value="{{ $typeOption->value }}" @selected($filters['type'] === $typeOption->value)>
                                    {{ $typeOption->label() }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    {{-- Priority --}}
                    <div>
                        <label for="backlog-priority" class="sr-only">Filter by priority</label>
                        <select
                            id="backlog-priority"
                            name="priority"
                            class="block w-full rounded-lg border border-border bg-surface px-3 py-2 text-sm text-text-primary focus:border-primary focus:outline-none focus:ring-2 focus:ring-blue-200"
                        >
                            <option value="">All Priorities</option>
                            @foreach ($priorities as $priorityOption)
                                <option value="{{ $priorityOption->value }}" @selected($filters['priority'] === $priorityOption->value)>
                                    {{ $priorityOption->label() }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    {{-- Status --}}
                    <div>
                        <label for="backlog-status" class="sr-only">Filter by status</label>
                        <select
                            id="backlog-status"
                            name="status"
                            class="block w-full rounded-lg border border-border bg-surface px-3 py-2 text-sm text-text-primary focus:border-primary focus:outline-none focus:ring-2 focus:ring-blue-200"
                        >
                            <option value="">All Statuses</option>
                            @foreach ($statuses as $statusOption)
                                <option value="{{ $statusOption->value }}" @selected($filters['status'] === $statusOption->value)>
                                    {{ $statusOption->label() }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    {{-- Assignee --}}
                    <div>
                        <label for="backlog-assignee" class="sr-only">Filter by assignee</label>
                        <select
                            id="backlog-assignee"
                            name="assignee"
                            class="block w-full rounded-lg border border-border bg-surface px-3 py-2 text-sm text-text-primary focus:border-primary focus:outline-none focus:ring-2 focus:ring-blue-200"
                        >
                            <option value="">All Assignees</option>
                            <option value="unassigned" @selected($filters['assignee'] === 'unassigned')>Unassigned</option>
                            @foreach ($assigneeOptions as $assigneeOption)
                                <option value="{{ $assigneeOption->id }}" @selected($filters['assignee'] === (string) $assigneeOption->id)>
                                    {{ $assigneeOption->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex w-full flex-wrap items-center gap-3 sm:w-auto">
                        <div class="w-full sm:w-64">
                            <label for="backlog-epic" class="sr-only">Filter by Epic</label>
                            <select
                                id="backlog-epic"
                                name="epic"
                                class="block w-full rounded-lg border border-border bg-surface px-3 py-2 text-sm text-text-primary focus:border-primary focus:outline-none focus:ring-2 focus:ring-blue-200"
                            >
                                <option value="">All Epics</option>
                                <option value="none" @selected($filters['epic'] === 'none')>No Epic (Standalone)</option>
                                @foreach ($epicOptions as $epicOption)
                                    <option value="{{ $epicOption->id }}" @selected($filters['epic'] === (string) $epicOption->id)>
                                        {{ $showProjectChip && $epicOption->project ? '['.$epicOption->project->key.'] ' : '' }}{{ $epicOption->item_key }} - {{ $epicOption->title }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="flex items-center gap-2">
                        @if ($hasActiveFilters)
                            <x-button variant="secondary" size="sm" :href="$resetUrl">
                                <i data-lucide="rotate-ccw" class="h-3.5 w-3.5" aria-hidden="true"></i>
                                <span>Reset</span>
                            </x-button>
                        @endif

                        <x-button type="submit" size="sm">
                            <i data-lucide="filter" class="h-3.5 w-3.5" aria-hidden="true"></i>
                            <span>Apply Filters</span>
                        </x-button>
                    </div>
                </div>
            </form>
        </x-card>

        {{-- Backlog Groups --}}
        @if ($totalBacklogCount === 0)
            <x-card padding="p-0">
                <x-empty-state
                    icon="list-todo"
                    title="Backlog is empty"
                    :description="$currentProject ? 'Create the first Epic, Story, Task, or Bug for '.$currentProject->key.'.' : 'Create a work item in one of your projects to populate the backlog.'"
                >
                    @if ($canCreateCurrentProject)
                        <x-slot:action>
                            <x-button :href="route('projects.work-items.create', $currentProject)">
                                <i data-lucide="plus" class="h-4 w-4" aria-hidden="true"></i>
                                <span>Create Item</span>
                            </x-button>
                        </x-slot:action>
                    @endif
                </x-empty-state>
            </x-card>
        @elseif ($epicGroups === [] && $standaloneItems->isEmpty())
            <x-card padding="p-0">
                <x-empty-state
                    icon="search"
                    title="No matching backlog items"
                    description="Try adjusting your search text or clearing one or more active filters."
                >
                    <x-slot:action>
                        <x-button variant="secondary" :href="$resetUrl">
                            <i data-lucide="rotate-ccw" class="h-4 w-4" aria-hidden="true"></i>
                            <span>Reset Filters</span>
                        </x-button>
                    </x-slot:action>
                </x-empty-state>
            </x-card>
        @else
            @if ($currentProject === null)
                <x-alert variant="info" class="mb-4">
                    Select a specific project to reorder backlog items.
                </x-alert>
            @elseif ($canReorderRole && $hasActiveFilters)
                <x-alert variant="info" class="mb-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span>Clear search and filters to reorder backlog items.</span>
                        <a
                            href="{{ $resetUrl }}"
                            class="shrink-0 font-semibold text-primary underline hover:text-primary-hover focus:outline-none focus:ring-2 focus:ring-blue-200"
                        >
                            Reset Filters
                        </a>
                    </div>
                </x-alert>
            @endif

            <div
                class="space-y-4"
                @if ($canReorderBacklog)
                    data-backlog-reorder-root
                    data-reorder-url="{{ route('projects.backlog.reorder', $currentProject) }}"
                @endif
                x-data="{
                    collapsed: {},
                    epicIds: @js($allEpicIds),
                    toggle(id) {
                        this.collapsed[id] = !this.collapsed[id];
                    },
                    isCollapsed(id) {
                        return Boolean(this.collapsed[id]);
                    },
                    expandAll() {
                        this.collapsed = {};
                    },
                    collapseAll() {
                        const next = {};
                        this.epicIds.forEach((id) => { next[id] = true; });
                        this.collapsed = next;
                    }
                }"
            >
                {{-- Toolbar --}}
                <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-text-secondary">
                    <p>
                        Showing <span class="font-semibold tabular-nums text-text-primary">{{ $matchingCount }}</span>
                        of <span class="font-semibold tabular-nums text-text-primary">{{ $totalBacklogCount }}</span>
                        backlog {{ $totalBacklogCount === 1 ? 'item' : 'items' }}
                        @if (count($epicGroups) > 0)
                            across <span class="font-semibold tabular-nums text-text-primary">{{ count($epicGroups) }}</span>
                            {{ count($epicGroups) === 1 ? 'Epic' : 'Epics' }}
                        @endif
                    </p>

                    @if (count($epicGroups) > 0)
                        <div class="flex items-center gap-2">
                            <button
                                type="button"
                                @click="expandAll()"
                                class="rounded-md px-2 py-1 font-medium text-text-secondary transition-colors duration-150 hover:bg-surface hover:text-primary focus:outline-none focus:ring-2 focus:ring-blue-200"
                            >
                                Expand all
                            </button>
                            <span class="text-slate-300" aria-hidden="true">|</span>
                            <button
                                type="button"
                                @click="collapseAll()"
                                class="rounded-md px-2 py-1 font-medium text-text-secondary transition-colors duration-150 hover:bg-surface hover:text-primary focus:outline-none focus:ring-2 focus:ring-blue-200"
                            >
                                Collapse all
                            </button>
                        </div>
                    @endif
                </div>

                {{-- Epic Groups --}}
                <div
                    class="space-y-4"
                    @if ($canReorderEpics)
                        data-backlog-sortable-group="epics"
                    @endif
                >
                @foreach ($epicGroups as $group)
                    @php
                        $epic = $group['epic'];
                        $epicProject = $epic->project;
                        $epicItems = $group['items'];
                        $epicDetailUrl = route('projects.work-items.detail', [$epicProject, $epic]);
                        $canReorderEpicChildren = $canReorderBacklog && $epicItems->count() > 1;
                    @endphp
                    <section
                        data-epic-id="{{ $epic->id }}"
                        data-work-item-id="{{ $epic->id }}"
                        data-backlog-position="{{ $epic->backlog_position ?? '' }}"
                        data-blocked="{{ $epic->is_blocked ? 'true' : 'false' }}"
                        class="overflow-hidden rounded-xl border border-border bg-surface shadow-xs"
                    >
                        <div class="flex flex-col gap-3 border-b border-indigo-100/80 bg-indigo-50/40 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                            <div class="flex min-w-0 flex-1 items-center gap-2.5">
                                @if ($canReorderEpics)
                                    <button
                                        type="button"
                                        data-drag-handle="epic"
                                        title="Drag to reorder or use ArrowUp/ArrowDown"
                                        aria-label="Reorder Epic {{ $epic->item_key }}. Use ArrowUp and ArrowDown keys to move."
                                        class="inline-flex h-7 w-7 shrink-0 cursor-grab items-center justify-center rounded-md text-slate-400 transition-colors duration-150 hover:bg-surface hover:text-text-primary focus:outline-none focus:ring-2 focus:ring-blue-200 active:cursor-grabbing"
                                    >
                                        <i data-lucide="grip-vertical" class="h-4 w-4" aria-hidden="true"></i>
                                    </button>
                                @endif

                                <button
                                    type="button"
                                    @click="toggle({{ $epic->id }})"
                                    :aria-expanded="(!isCollapsed({{ $epic->id }})).toString()"
                                    aria-label="Toggle Epic {{ $epic->item_key }}"
                                    class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-md text-text-secondary transition-colors duration-150 hover:bg-surface hover:text-text-primary focus:outline-none focus:ring-2 focus:ring-blue-200"
                                >
                                    <span x-show="!isCollapsed({{ $epic->id }})">
                                        <i data-lucide="chevron-down" class="h-4 w-4" aria-hidden="true"></i>
                                    </span>
                                    <span x-show="isCollapsed({{ $epic->id }})" x-cloak>
                                        <i data-lucide="chevron-right" class="h-4 w-4" aria-hidden="true"></i>
                                    </span>
                                </button>

                                <div class="flex shrink-0 items-center gap-1.5">
                                    @if ($showProjectChip && $epicProject)
                                        <span class="rounded bg-blue-50 px-1.5 py-0.5 text-[11px] font-semibold tracking-wide text-primary ring-1 ring-inset ring-blue-200/70">
                                            {{ $epicProject->key }}
                                        </span>
                                    @endif
                                    <span class="rounded bg-indigo-100/80 px-1.5 py-0.5 text-[11px] font-semibold tracking-wide text-accent">
                                        {{ $epic->item_key }}
                                    </span>
                                </div>

                                <button
                                    type="button"
                                    @click="$dispatch('open-work-item-drawer', { url: @js($epicDetailUrl) })"
                                    class="min-w-0 flex-1 truncate text-left text-sm font-semibold text-text-primary transition-colors duration-150 hover:text-primary focus:rounded focus:outline-none focus:ring-2 focus:ring-blue-200"
                                >
                                    {{ $epic->title }}
                                </button>
                            </div>

                            <div class="flex flex-wrap items-center gap-2 sm:shrink-0 sm:flex-nowrap">
                                <x-work-item.type-badge :type="$epic->type" />
                                <x-work-item.priority-badge :priority="$epic->priority" />
                                <x-work-item.status-badge :status="$epic->status" />
                                @php
                                    $epicBlockedAge = $blockedAges[$epic->id] ?? null;
                                    $epicBlockedState = $epicBlockedAge['state'] ?? 'blocked';
                                    $epicBlockedLabel = $epicBlockedAge['label'] ?? '0d';
                                    $epicBlockedLongLabel = $epicBlockedAge['long_label'] ?? '0 working days';
                                    $epicBlockedOwnerName = $epic->blockedOwner?->name ?? 'Unassigned';
                                    $epicBlockedReason = trim((string) ($epic->blocked_reason ?? ''));
                                    $epicBlockedTooltipParts = [$epicBlockedAge['tooltip'] ?? 'Blocked work item'];
                                    if ($epic->blockedOwner) {
                                        $epicBlockedTooltipParts[] = 'Owner: '.$epicBlockedOwnerName;
                                    }
                                    if ($epicBlockedReason !== '') {
                                        $epicBlockedTooltipParts[] = 'Reason: '.$epicBlockedReason;
                                    }
                                    $epicBlockedTooltip = implode('. ', $epicBlockedTooltipParts);
                                    $epicBlockedAria = 'Blocked for '.$epicBlockedLongLabel
                                        .($epicBlockedState === 'critical' ? ', over 3 working days' : '')
                                        .($epic->blockedOwner ? ', owner '.$epicBlockedOwnerName : '');
                                    $epicBlockedBadgeClass = $epicBlockedState === 'critical'
                                        ? 'bg-red-100 text-red-900 ring-red-300'
                                        : 'bg-red-50 text-red-700 ring-red-200/80';
                                @endphp
                                <span data-blocked-badge-slot="{{ $epic->id }}" class="inline-flex items-center">
                                    @if ($epic->is_blocked)
                                        <span
                                            data-blocked-badge
                                            data-blocked-state="{{ $epicBlockedState }}"
                                            title="{{ $epicBlockedTooltip }}"
                                            aria-label="{{ $epicBlockedAria }}"
                                            class="inline-flex items-center gap-1 whitespace-nowrap rounded-full px-2 py-0.5 text-[10px] font-semibold tabular-nums ring-1 ring-inset {{ $epicBlockedBadgeClass }}"
                                        >
                                            <svg class="h-3 w-3 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                <path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3" />
                                                <path d="M12 9v4" />
                                                <path d="M12 17h.01" />
                                            </svg>
                                            <span data-blocked-label>Blocked {{ $epicBlockedLabel }}</span>
                                        </span>
                                    @endif
                                </span>

                                <span class="rounded-md border border-indigo-200/70 bg-surface px-2 py-0.5 text-[11px] font-medium tabular-nums text-text-secondary">
                                    @if ($hasActiveFilters && $group['matchingChildrenCount'] !== $group['totalChildrenCount'])
                                        {{ $group['matchingChildrenCount'] }}/{{ $group['totalChildrenCount'] }} {{ $group['totalChildrenCount'] === 1 ? 'item' : 'items' }}
                                    @else
                                        {{ $group['totalChildrenCount'] }} {{ $group['totalChildrenCount'] === 1 ? 'item' : 'items' }}
                                    @endif
                                </span>

                                <span class="rounded-md border border-border bg-surface px-2 py-0.5 text-[11px] font-semibold tabular-nums text-text-primary">
                                    {{ $group['totalPoints'] }} pt
                                </span>

                                @can('create', [\App\Models\WorkItem::class, $epicProject])
                                    <a
                                        href="{{ route('projects.work-items.create', [$epicProject, 'parent_id' => $epic->id]) }}"
                                        title="Add child item to {{ $epic->item_key }}"
                                        aria-label="Add child item to {{ $epic->item_key }}"
                                        class="inline-flex h-7 items-center gap-1 rounded-md border border-border bg-surface px-2 text-[11px] font-medium text-text-primary transition-colors duration-150 hover:border-primary/40 hover:text-primary focus:outline-none focus:ring-2 focus:ring-blue-200"
                                    >
                                        <i data-lucide="plus" class="h-3 w-3" aria-hidden="true"></i>
                                        <span>Child</span>
                                    </a>
                                @endcan
                            </div>
                        </div>

                        <div
                            x-show="!isCollapsed({{ $epic->id }})"
                            class="divide-y divide-border"
                            @if ($canReorderEpicChildren)
                                data-backlog-sortable-group="epic_children"
                                data-parent-id="{{ $epic->id }}"
                            @endif
                        >
                            @if ($epicItems->isEmpty())
                                <div class="px-5 py-4 text-xs italic text-text-secondary">
                                    @if ($group['matchesEpicDirectly'] && $group['totalChildrenCount'] === 0)
                                        No child work items linked to this Epic yet.
                                    @elseif ($hasActiveFilters)
                                        Epic matches current filters; no child items match.
                                    @else
                                        No backlog child items in this Epic.
                                    @endif
                                </div>
                            @else
                                @foreach ($epicItems as $childItem)
                                    @include('backlog.partials.item-row', [
                                        'item' => $childItem,
                                        'showProject' => $showProjectChip,
                                        'canDrag' => $canReorderEpicChildren,
                                        'blockedAge' => $blockedAges[$childItem->id] ?? null,
                                    ])
                                @endforeach
                            @endif
                        </div>
                    </section>
                @endforeach
                </div>

                {{-- Standalone Items (No Epic) --}}
                @if ($standaloneItems->isNotEmpty())
                    @php
                        $canReorderStandalone = $canReorderBacklog && $standaloneItems->count() > 1;
                    @endphp
                    <section class="overflow-hidden rounded-xl border border-border bg-surface shadow-xs">
                        <div class="flex items-center justify-between gap-3 border-b border-border bg-background/80 px-4 py-3 sm:px-5">
                            <div class="flex items-center gap-2">
                                <span class="inline-flex h-6 w-6 items-center justify-center rounded-md bg-slate-200/70 text-text-secondary" aria-hidden="true">
                                    <i data-lucide="list-todo" class="h-3.5 w-3.5"></i>
                                </span>
                                <h2 class="text-sm font-semibold text-text-primary">No Epic</h2>
                            </div>
                            <span class="rounded-md border border-border bg-surface px-2 py-0.5 text-[11px] font-medium tabular-nums text-text-secondary">
                                {{ $standaloneItems->count() }} {{ $standaloneItems->count() === 1 ? 'item' : 'items' }}
                            </span>
                        </div>

                        <div
                            class="divide-y divide-border"
                            @if ($canReorderStandalone)
                                data-backlog-sortable-group="standalone"
                            @endif
                        >
                            @foreach ($standaloneItems as $standaloneItem)
                                @include('backlog.partials.item-row', [
                                    'item' => $standaloneItem,
                                    'showProject' => $showProjectChip,
                                    'canDrag' => $canReorderStandalone,
                                    'blockedAge' => $blockedAges[$standaloneItem->id] ?? null,
                                ])
                            @endforeach
                        </div>
                    </section>
                @endif
            </div>
        @endif
    @endif
@endsection

@push('modals')
    @include('backlog.partials.detail-drawer')
    @if ($canDeleteAny)
        @include('work-items.partials.delete-modal')
    @endif
@endpush
