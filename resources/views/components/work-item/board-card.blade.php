@props([
    'item',
    'showProject' => false,
    'canDrag' => false,
    'cardAge' => null,
])

@php
    $cardProject = $item->project;
    $detailUrl = route('projects.work-items.detail', [$cardProject, $item]);
    $ageBadgeClass = match ($cardAge['state'] ?? 'neutral') {
        'critical' => 'bg-red-50 text-red-800 ring-red-200/80',
        'warning' => 'bg-amber-50 text-amber-800 ring-amber-200/80',
        default => 'bg-slate-100 text-text-secondary ring-slate-200/80',
    };
@endphp

<article
    data-work-item-id="{{ $item->id }}"
    data-status="{{ $item->status->value }}"
    data-board-position="{{ $item->board_position }}"
    class="group flex flex-col gap-3 rounded-xl border border-border bg-surface p-3.5 shadow-xs transition-all duration-150 hover:border-primary/40 hover:shadow-sm"
>
    {{-- Header: Drag handle, Project chip, Item key, Reopened/Blocked badges --}}
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex min-w-0 flex-wrap items-center gap-1.5">
            @if ($canDrag)
                <button
                    type="button"
                    data-board-drag-handle
                    title="Drag to move or use Arrow keys"
                    aria-label="Move {{ $item->item_key }}. Use ArrowUp and ArrowDown to reorder, ArrowLeft and ArrowRight to change column."
                    class="inline-flex h-6 w-6 shrink-0 cursor-grab items-center justify-center rounded text-slate-400 transition-colors duration-150 hover:bg-slate-100 hover:text-text-primary focus:outline-none focus:ring-2 focus:ring-blue-200 active:cursor-grabbing disabled:cursor-wait disabled:opacity-50"
                >
                    <i data-lucide="grip-vertical" class="h-3.5 w-3.5" aria-hidden="true"></i>
                </button>
            @endif
            @if ($showProject && $cardProject)
                <span class="rounded bg-blue-50 px-1.5 py-0.5 text-[11px] font-semibold tracking-wide text-primary ring-1 ring-inset ring-blue-200/70">
                    {{ $cardProject->key }}
                </span>
            @endif
            <span class="rounded bg-slate-100 px-1.5 py-0.5 text-[11px] font-semibold tracking-wide text-text-secondary">
                {{ $item->item_key }}
            </span>
        </div>

        <div data-card-header-badges class="flex flex-wrap items-center gap-1">
            @if ($item->reopened_count > 0)
                <span
                    data-reopened-badge
                    title="Reopened {{ $item->reopened_count }} {{ $item->reopened_count === 1 ? 'time' : 'times' }}"
                    class="inline-flex items-center rounded-full bg-amber-50 px-2 py-0.5 text-[10px] font-semibold text-amber-800 ring-1 ring-inset ring-amber-200/80"
                >
                    Reopened {{ $item->reopened_count }}x
                </span>
            @endif

            @if ($item->is_blocked)
                <x-badge variant="danger" size="sm" title="Blocked work item">
                    <i data-lucide="alert-triangle" class="h-3 w-3 shrink-0" aria-hidden="true"></i>
                    <span>Blocked</span>
                </x-badge>
            @endif
        </div>
    </div>

    {{-- Title (opens shared detail drawer) --}}
    <button
        type="button"
        @click="$dispatch('open-work-item-drawer', { url: @js($detailUrl) })"
        class="w-full text-left text-sm font-semibold leading-snug text-text-primary transition-colors duration-150 hover:text-primary focus:rounded focus:outline-none focus:ring-2 focus:ring-blue-200"
    >
        <span class="line-clamp-2">{{ $item->title }}</span>
    </button>

    {{-- Parent Epic Relationship Chip --}}
    @if ($item->parent)
        <div class="flex items-center gap-1.5">
            <span
                class="inline-flex max-w-full items-center gap-1 rounded-md border border-indigo-200/70 bg-indigo-50/70 px-2 py-0.5 text-[11px] font-medium text-accent"
                title="Parent Epic: {{ $item->parent->item_key }} - {{ $item->parent->title }}"
            >
                <i data-lucide="layers" class="h-3 w-3 shrink-0" aria-hidden="true"></i>
                <span class="truncate">{{ $item->parent->item_key }}</span>
            </span>
        </div>
    @endif

    {{-- Type, Priority, and Working-Day Card Age Badges --}}
    <div class="flex flex-wrap items-center justify-between gap-1.5">
        <div class="flex flex-wrap items-center gap-1.5">
            <x-work-item.type-badge :type="$item->type" />
            <x-work-item.priority-badge :priority="$item->priority" />
        </div>

        @if ($cardAge !== null)
            <span
                data-card-age
                data-card-age-state="{{ $cardAge['state'] }}"
                title="{{ $cardAge['tooltip'] }}"
                aria-label="{{ $cardAge['aria_label'] }}"
                class="inline-flex shrink-0 items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-semibold tabular-nums ring-1 ring-inset transition-colors duration-150 {{ $ageBadgeClass }}"
            >
                <i data-lucide="clock" class="h-3 w-3 shrink-0" aria-hidden="true"></i>
                <span data-card-age-label>{{ $cardAge['label'] }}</span>
            </span>
        @endif
    </div>

    {{-- Footer: Assignee, Story Points, Estimated Time --}}
    <div class="flex items-center justify-between gap-2 border-t border-border/80 pt-2.5 text-xs">
        <div class="flex min-w-0 items-center gap-2">
            @if ($item->assignee)
                <x-avatar :user="$item->assignee" size="sm" tone="primary" />
                <span
                    class="truncate text-xs font-medium text-text-primary"
                    title="Assigned to {{ $item->assignee->name }}"
                >
                    {{ $item->assignee->name }}
                </span>
            @else
                <span class="text-[11px] italic text-slate-400">Unassigned</span>
            @endif
        </div>

        <div class="flex shrink-0 items-center gap-1.5">
            @if ($item->estimated_minutes !== null)
                <span
                    class="inline-flex items-center gap-1 text-[11px] tabular-nums text-text-secondary"
                    title="Estimated working time"
                >
                    <i data-lucide="timer" class="h-3 w-3" aria-hidden="true"></i>
                    <span>{{ $item->formattedEstimatedTime() }}</span>
                </span>
            @endif

            <span
                class="inline-flex min-w-[2.25rem] items-center justify-center rounded-md border border-border bg-background px-1.5 py-0.5 text-[11px] font-semibold tabular-nums text-text-primary"
                title="Story points"
            >
                {{ $item->story_points }} pt
            </span>
        </div>
    </div>
</article>
