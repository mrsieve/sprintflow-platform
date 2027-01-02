@extends('layouts.app')

@php
    $breadcrumbs = $currentProject
        ? [
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'Board', 'url' => route('board.index')],
            ['label' => $currentProject->key.' - '.$currentProject->name],
        ]
        : [
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'Board'],
        ];

    $showProjectChip = $currentProject === null;

    $canDeleteAny = collect($columns)->contains(
        static fn (array $column): bool => $column['items']->contains(
            static fn (\App\Models\WorkItem $item): bool => Gate::allows('delete', $item)
        )
    );

    $resetUrl = $currentProject
        ? route('board.index', ['project' => $currentProject->key])
        : route('board.index');
@endphp

@section('title', ($currentProject ? $currentProject->key.' Board' : 'Board').' - '.config('app.name', 'SprintFlow'))
@section('page-title', $currentProject ? $currentProject->key.' Board' : 'Kanban Board')
@section('page-subtitle')
    @if ($currentProject)
        Track work items across To Do, In Progress, Review, and Done for {{ $currentProject->name }}.
    @else
        Track work items across your authorized workspace projects.
    @endif
@endsection

@section('page-actions')
    <div class="flex flex-wrap items-center gap-2.5">
        @if ($currentProject)
            <x-button variant="secondary" size="sm" :href="route('projects.show', $currentProject)">
                <i data-lucide="arrow-left" class="h-4 w-4" aria-hidden="true"></i>
                <span>View Project</span>
            </x-button>

            <x-button variant="secondary" size="sm" :href="route('backlog.index', ['project' => $currentProject->key])">
                <i data-lucide="list-todo" class="h-4 w-4" aria-hidden="true"></i>
                <span>Backlog</span>
            </x-button>

            @if ($canManageBoardSettings)
                <x-button
                    type="button"
                    variant="secondary"
                    size="sm"
                    data-wip-settings-trigger
                    x-data
                    @click="$dispatch('open-modal', 'configure-wip-limits')"
                >
                    <i data-lucide="sliders" class="h-4 w-4" aria-hidden="true"></i>
                    <span>WIP Limits</span>
                </x-button>
            @endif

            @if ($canCreateCurrentProject)
                <x-button size="sm" :href="route('projects.work-items.create', $currentProject)">
                    <i data-lucide="plus" class="h-4 w-4" aria-hidden="true"></i>
                    <span>Create Item</span>
                </x-button>
            @endif
        @elseif ($accessibleProjects->isNotEmpty())
            <x-button variant="secondary" size="sm" :href="route('backlog.index')">
                <i data-lucide="list-todo" class="h-4 w-4" aria-hidden="true"></i>
                <span>Backlog</span>
            </x-button>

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
                description="Once you are assigned to a project or create one, its Kanban board will appear here."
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
                data-board-summary-card="total"
                data-board-scope="{{ $currentProject ? 'project' : 'all' }}"
                data-board-blocked-count="{{ $summary['blocked'] }}"
                label="Total Items"
                :value="$summary['total']"
                icon="kanban"
                tone="primary"
            >
                <x-slot:description>
                    <div class="flex flex-wrap items-center gap-x-1.5 gap-y-0.5">
                        <span data-board-total-meta>{{ $hasActiveFilters ? $matchingCount.' matching' : $summary['total_points'].' total pt' }}</span>
                        <span
                            data-board-blocked-summary
                            class="{{ $summary['blocked'] > 0 ? 'inline-flex ' : 'hidden ' }}items-center gap-1 font-medium text-danger"
                            aria-label="{{ $summary['blocked'] }} blocked work {{ $summary['blocked'] === 1 ? 'item' : 'items' }}"
                        >
                            <span class="text-slate-300" aria-hidden="true">&middot;</span>
                            <svg class="h-3 w-3 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3" />
                                <path d="M12 9v4" />
                                <path d="M12 17h.01" />
                            </svg>
                            <span data-board-blocked-text>{{ $summary['blocked'] }} blocked</span>
                        </span>
                    </div>
                </x-slot:description>
            </x-stat-card>
            <x-stat-card
                data-board-summary-card="todo"
                label="To Do"
                :value="$summary['todo']"
                description="Ready to start"
                icon="list-todo"
                tone="neutral"
            />
            <x-stat-card
                data-board-summary-card="in_progress"
                label="In Progress"
                :value="$summary['in_progress']"
                description="Active work"
                icon="clock"
                tone="indigo"
            />
            <x-stat-card
                data-board-summary-card="review"
                label="Review"
                :value="$summary['review']"
                description="Awaiting check"
                icon="eye"
                tone="warning"
            />
            <x-stat-card
                class="col-span-2 lg:col-span-1"
                data-board-summary-card="done"
                label="Done"
                :value="$summary['done']"
                description="Completed"
                icon="check-circle-2"
                tone="success"
            />
        </div>

        {{-- Search and Filters --}}
        <x-card class="mb-6" padding="p-4 sm:p-5">
            <form method="GET" action="{{ route('board.index') }}" class="space-y-4">
                @if ($currentProject)
                    <input type="hidden" name="project" value="{{ $currentProject->key }}">
                @endif

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-5">
                    {{-- Search --}}
                    <div class="sm:col-span-2 lg:col-span-2">
                        <label for="board-search" class="sr-only">Search board</label>
                        <div class="relative">
                            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-text-secondary" aria-hidden="true">
                                <i data-lucide="search" class="h-4 w-4"></i>
                            </span>
                            <input
                                id="board-search"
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
                        <label for="board-type" class="sr-only">Filter by type</label>
                        <select
                            id="board-type"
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
                        <label for="board-priority" class="sr-only">Filter by priority</label>
                        <select
                            id="board-priority"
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

                    {{-- Assignee --}}
                    <div>
                        <label for="board-assignee" class="sr-only">Filter by assignee</label>
                        <select
                            id="board-assignee"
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
                    <div class="w-full sm:w-64">
                        <label for="board-epic" class="sr-only">Filter by Epic</label>
                        <select
                            id="board-epic"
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

        {{-- WIP Limit Alerts --}}
        @if ($currentProject !== null)
            @php
                $exceededSummaryText = collect($exceededColumns)
                    ->map(static fn (array $col): string => "{$col['name']} ({$col['count']}/{$col['limit']})")
                    ->implode(', ');
            @endphp
            <div
                data-board-wip-banner
                role="alert"
                class="{{ empty($exceededColumns) ? 'hidden ' : '' }}mb-4 flex items-start gap-2.5 rounded-lg border border-red-200 bg-red-50 px-3.5 py-3 text-sm text-red-800"
            >
                <svg class="mt-0.5 h-4 w-4 shrink-0 text-danger" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3" />
                    <path d="M12 9v4" />
                    <path d="M12 17h.01" />
                </svg>
                <div class="min-w-0 flex-1" data-board-wip-banner-text>
                    @if (! empty($exceededColumns))
                        <span class="font-semibold">WIP limit exceeded:</span>
                        {{ $exceededSummaryText }}. Card movement remains allowed.
                    @endif
                </div>
            </div>
        @elseif (! empty($projectWipAlerts))
            <x-alert variant="warning" class="mb-4">
                <div class="space-y-1.5">
                    <p class="font-semibold">WIP limits are exceeded in the following projects:</p>
                    <ul class="flex flex-wrap gap-2">
                        @foreach ($projectWipAlerts as $alert)
                            <li>
                                <a
                                    href="{{ route('board.index', ['project' => $alert['project_key']]) }}"
                                    class="inline-flex items-center gap-1 rounded-md border border-amber-300 bg-surface px-2 py-0.5 text-xs font-medium text-amber-900 transition-colors duration-150 hover:bg-amber-100 focus:outline-none focus:ring-2 focus:ring-amber-300"
                                >
                                    <span class="font-semibold">{{ $alert['project_key'] }}</span>
                                    <span>{{ $alert['column_name'] }} ({{ $alert['count'] }}/{{ $alert['limit'] }})</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </x-alert>
        @endif

        {{-- Board Columns --}}
        @if ($totalBoardCount === 0)
            <x-card padding="p-0">
                <x-empty-state
                    icon="kanban"
                    title="Board is empty"
                    :description="$currentProject ? 'Create the first work item for '.$currentProject->key.' to populate the board.' : 'Create a work item in one of your projects to populate the board.'"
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
        @elseif ($matchingCount === 0)
            <x-card padding="p-0">
                <x-empty-state
                    icon="search"
                    title="No matching board items"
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
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2 text-xs text-text-secondary">
                <p>
                    Showing <span class="font-semibold tabular-nums text-text-primary">{{ $matchingCount }}</span>
                    of <span class="font-semibold tabular-nums text-text-primary">{{ $totalBoardCount }}</span>
                    work {{ $totalBoardCount === 1 ? 'item' : 'items' }} across 4 columns
                </p>
                <p class="text-[11px] text-text-secondary">
                    @if ($canDragBoard)
                        Drag handles or use Arrow keys to move cards. Select any title to inspect details and history.
                    @else
                        Select any card title to inspect details, status history, or manage its parent Epic.
                    @endif
                </p>
            </div>

            @if ($currentProject === null)
                <x-alert variant="info" class="mb-4">
                    Select a specific project to move or reorder board cards. You can still update status inside the detail drawer.
                </x-alert>
            @elseif ($hasActiveFilters)
                <x-alert variant="info" class="mb-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span>Clear search and filters to drag and reorder board cards. You can still update status inside the detail drawer.</span>
                        <a href="{{ $resetUrl }}" class="font-semibold underline hover:opacity-80">Reset Filters</a>
                    </div>
                </x-alert>
            @endif

            <div class="sr-only" aria-live="polite" aria-atomic="true" data-board-live-region></div>

            @php
                $columnOrderValues = array_map(
                    static fn (array $col): string => $col['status']->value,
                    $columns
                );
            @endphp

            <div
                class="overflow-x-auto pb-4"
                role="region"
                aria-label="Kanban board columns"
                @if ($canDragBoard)
                    data-board-drag-root
                    data-column-order='@json($columnOrderValues)'
                @endif
            >
                <div class="grid grid-flow-col auto-cols-[minmax(280px,1fr)] gap-4 xl:grid-flow-row xl:grid-cols-4 xl:auto-cols-auto">
                    @foreach ($columns as $column)
                        @php
                            $columnStatus = $column['status'];
                            $headingId = 'board-col-'.$columnStatus->value.'-heading';
                            $wip = $column['wip'];
                            $wipState = $wip['state'];
                            $showWip = $currentProject !== null;

                            $defaultAccentBarClass = match ($columnStatus) {
                                \App\Enums\WorkItemStatus::Todo => 'bg-slate-400',
                                \App\Enums\WorkItemStatus::InProgress => 'bg-primary',
                                \App\Enums\WorkItemStatus::Review => 'bg-warning',
                                \App\Enums\WorkItemStatus::Done => 'bg-success',
                            };

                            $accentBarClass = ($showWip && $wipState === 'exceeded')
                                ? 'bg-danger'
                                : $defaultAccentBarClass;

                            $sectionStateClass = match ($showWip ? $wipState : 'unlimited') {
                                'exceeded' => 'border-red-300 bg-red-50/40 ring-1 ring-red-200/70',
                                'at_limit' => 'border-amber-300 bg-amber-50/25',
                                default => 'border-border bg-slate-100/70',
                            };

                            $headerStateClass = match ($showWip ? $wipState : 'unlimited') {
                                'exceeded' => 'border-red-200 bg-red-50/80',
                                'at_limit' => 'border-amber-200 bg-amber-50/50',
                                default => 'border-border bg-surface/90',
                            };

                            $wipBadgeClass = match ($wipState) {
                                'exceeded' => 'bg-red-100 text-red-800 ring-red-200',
                                'at_limit' => 'bg-amber-100 text-amber-800 ring-amber-200',
                                'ok' => 'bg-slate-100 text-text-secondary ring-slate-200/80',
                                default => 'bg-slate-100/80 text-text-secondary ring-slate-200/70',
                            };

                            $wipBadgeText = match ($wipState) {
                                'exceeded' => 'WIP '.$wip['count'].'/'.$wip['limit'].' (Over limit)',
                                'at_limit' => 'WIP '.$wip['count'].'/'.$wip['limit'].' (At limit)',
                                'ok' => 'WIP '.$wip['count'].'/'.$wip['limit'],
                                default => 'Unlimited',
                            };

                            $wipBadgeAria = match ($wipState) {
                                'exceeded' => 'WIP limit exceeded: '.$wip['count'].' of '.$wip['limit'].' '.($wip['limit'] === 1 ? 'item' : 'items').' in '.$column['name'],
                                'at_limit' => 'WIP limit reached: '.$wip['count'].' of '.$wip['limit'].' '.($wip['limit'] === 1 ? 'item' : 'items').' in '.$column['name'],
                                'ok' => 'WIP count: '.$wip['count'].' of '.$wip['limit'].' '.($wip['limit'] === 1 ? 'item' : 'items').' in '.$column['name'],
                                default => 'No WIP limit set for '.$column['name'],
                            };

                            $dotClass = match ($columnStatus) {
                                \App\Enums\WorkItemStatus::Todo => 'bg-slate-500',
                                \App\Enums\WorkItemStatus::InProgress => 'bg-primary',
                                \App\Enums\WorkItemStatus::Review => 'bg-warning',
                                \App\Enums\WorkItemStatus::Done => 'bg-success',
                            };
                        @endphp

                        <section
                            aria-labelledby="{{ $headingId }}"
                            data-column-status="{{ $columnStatus->value }}"
                            data-column-default-accent="{{ $defaultAccentBarClass }}"
                            data-wip-state="{{ $showWip ? $wipState : 'none' }}"
                            data-wip-limit="{{ $showWip && $wip['limit'] !== null ? $wip['limit'] : '' }}"
                            class="flex min-h-[260px] flex-col overflow-hidden rounded-xl border transition-colors duration-150 {{ $sectionStateClass }}"
                        >
                            <div
                                data-column-accent="{{ $columnStatus->value }}"
                                class="h-1 w-full {{ $accentBarClass }}"
                                aria-hidden="true"
                            ></div>

                            {{-- Column Header --}}
                            <header
                                data-column-header="{{ $columnStatus->value }}"
                                class="border-b px-3.5 py-3 transition-colors duration-150 {{ $headerStateClass }}"
                            >
                                <div class="flex items-center justify-between gap-2">
                                    <div class="flex min-w-0 items-center gap-2">
                                        <span class="h-2 w-2 shrink-0 rounded-full {{ $dotClass }}" aria-hidden="true"></span>
                                        <h2 id="{{ $headingId }}" class="truncate text-sm font-semibold text-text-primary">
                                            {{ $column['name'] }}
                                        </h2>
                                        <span
                                            data-column-count="{{ $columnStatus->value }}"
                                            class="inline-flex shrink-0 items-center rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold tabular-nums text-text-primary"
                                            aria-label="{{ $column['count'] }} {{ $column['count'] === 1 ? 'item' : 'items' }} in {{ $column['name'] }}"
                                        >
                                            @if ($hasActiveFilters && $column['count'] !== $column['total_count'])
                                                {{ $column['count'] }}/{{ $column['total_count'] }}
                                            @else
                                                {{ $column['count'] }}
                                            @endif
                                        </span>
                                    </div>

                                    <span
                                        data-column-points="{{ $columnStatus->value }}"
                                        class="shrink-0 rounded-md border border-border bg-background px-1.5 py-0.5 text-[11px] font-medium tabular-nums text-text-secondary"
                                        title="Total story points in {{ $column['name'] }}"
                                    >
                                        {{ $column['total_points'] }} pt
                                    </span>
                                </div>

                                @if ($showWip)
                                    <div class="mt-2 flex items-center justify-between gap-2">
                                        <span
                                            data-column-wip-badge="{{ $columnStatus->value }}"
                                            aria-label="{{ $wipBadgeAria }}"
                                            class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-semibold tabular-nums ring-1 ring-inset {{ $wipBadgeClass }}"
                                        >
                                            @if ($wipState === 'exceeded')
                                                <svg class="h-3 w-3 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                    <path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3" />
                                                    <path d="M12 9v4" />
                                                    <path d="M12 17h.01" />
                                                </svg>
                                            @endif
                                            <span>{{ $wipBadgeText }}</span>
                                        </span>
                                    </div>
                                @endif
                            </header>

                            @if ($showWip)
                                <div
                                    data-column-wip-notice="{{ $columnStatus->value }}"
                                    class="{{ $wipState === 'exceeded' ? '' : 'hidden ' }}border-b border-red-200 bg-red-50/90 px-3.5 py-2 text-[11px] font-medium text-red-800"
                                >@if ($wipState === 'exceeded')WIP limit exceeded ({{ $wip['count'] }}/{{ $wip['limit'] }}). Card movement remains allowed.@endif</div>
                            @endif

                            {{-- Column Cards --}}
                            <div class="flex flex-1 flex-col p-3">
                                <ul
                                    data-board-column-list="{{ $columnStatus->value }}"
                                    class="flex flex-1 flex-col space-y-3 {{ $column['items']->isEmpty() ? 'min-h-[140px]' : 'min-h-[60px]' }}"
                                    aria-label="{{ $column['name'] }} work items"
                                >
                                    @foreach ($column['items'] as $item)
                                        @php
                                            $cardCanDrag = $canDragBoard && isset($canTransitionIds[$item->id]);
                                            $transitionUrl = $cardCanDrag && $currentProject
                                                ? route('projects.work-items.transition', [$currentProject, $item])
                                                : null;
                                        @endphp
                                        <li
                                            data-board-card-item
                                            data-work-item-id="{{ $item->id }}"
                                            @if ($transitionUrl)
                                                data-transition-url="{{ $transitionUrl }}"
                                            @endif
                                        >
                                            <x-work-item.board-card
                                                :item="$item"
                                                :show-project="$showProjectChip"
                                                :can-drag="$cardCanDrag"
                                                :card-age="$cardAges[$item->id] ?? null"
                                                :blocked-age="$blockedAges[$item->id] ?? null"
                                            />
                                        </li>
                                    @endforeach
                                </ul>

                                <div
                                    data-column-empty="{{ $columnStatus->value }}"
                                    class="{{ $column['items']->isEmpty() ? '' : 'hidden ' }}flex min-h-[120px] flex-col items-center justify-center rounded-lg border border-dashed border-slate-300/80 bg-surface/50 px-3 py-6 text-center"
                                >
                                    <p class="text-xs font-medium text-text-secondary">
                                        No items in {{ $column['name'] }}
                                    </p>
                                </div>
                            </div>
                        </section>
                    @endforeach
                </div>
            </div>
        @endif
    @endif
@endsection

@push('modals')
    @include('backlog.partials.detail-drawer')
    @if ($canManageBoardSettings)
        @include('board.partials.wip-limits-modal')
    @endif
    @if ($canDeleteAny)
        @include('work-items.partials.delete-modal')
    @endif
@endpush
