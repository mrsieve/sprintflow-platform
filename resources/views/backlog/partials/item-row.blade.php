@props([
    'item',
    'showProject' => false,
    'canDrag' => false,
])

@php
    $rowProject = $item->project;
    $detailUrl = route('projects.work-items.detail', [$rowProject, $item]);
@endphp

<div
    data-work-item-id="{{ $item->id }}"
    data-backlog-position="{{ $item->backlog_position ?? '' }}"
    class="group flex flex-col gap-3 px-4 py-3 transition-colors duration-150 hover:bg-background/70 sm:flex-row sm:items-center sm:justify-between sm:gap-4 sm:px-5"
>
    {{-- Left: Drag Handle, Key, Project Chip, Title --}}
    <div class="flex min-w-0 flex-1 items-start gap-2.5 sm:items-center">
        @if ($canDrag)
            <button
                type="button"
                data-drag-handle="item"
                title="Drag to reorder or use ArrowUp/ArrowDown"
                aria-label="Reorder {{ $item->item_key }}. Use ArrowUp and ArrowDown keys to move."
                class="inline-flex h-7 w-7 shrink-0 cursor-grab items-center justify-center rounded-md text-slate-400 transition-colors duration-150 hover:bg-slate-100 hover:text-text-primary focus:outline-none focus:ring-2 focus:ring-blue-200 active:cursor-grabbing"
            >
                <i data-lucide="grip-vertical" class="h-4 w-4" aria-hidden="true"></i>
            </button>
        @endif

        <div class="flex shrink-0 items-center gap-1.5">
            @if ($showProject && $rowProject)
                <span class="rounded bg-blue-50 px-1.5 py-0.5 text-[11px] font-semibold tracking-wide text-primary ring-1 ring-inset ring-blue-200/70">
                    {{ $rowProject->key }}
                </span>
            @endif
            <span class="rounded bg-slate-100 px-1.5 py-0.5 text-[11px] font-semibold tracking-wide text-text-secondary">
                {{ $item->item_key }}
            </span>
        </div>

        <button
            type="button"
            @click="$dispatch('open-work-item-drawer', { url: @js($detailUrl) })"
            class="min-w-0 flex-1 text-left text-sm font-medium text-text-primary transition-colors duration-150 hover:text-primary focus:rounded focus:outline-none focus:ring-2 focus:ring-blue-200"
        >
            <span class="block truncate">{{ $item->title }}</span>
        </button>
    </div>

    {{-- Right: Badges, Assignee, Points, Estimate, Quick Actions --}}
    <div class="flex flex-wrap items-center gap-2 sm:shrink-0 sm:flex-nowrap sm:gap-3">
        <div class="flex flex-wrap items-center gap-1.5">
            <x-work-item.type-badge :type="$item->type" />
            <x-work-item.priority-badge :priority="$item->priority" />
            <x-work-item.status-badge :status="$item->status" />
        </div>

        <div class="flex items-center gap-2.5 text-xs text-text-secondary">
            @if ($item->assignee)
                <div class="flex items-center gap-1.5" title="Assigned to {{ $item->assignee->name }}">
                    <x-avatar :user="$item->assignee" size="sm" tone="primary" />
                    <span class="hidden max-w-[100px] truncate font-medium text-text-primary xl:inline">
                        {{ $item->assignee->name }}
                    </span>
                </div>
            @else
                <span class="hidden text-[11px] text-slate-400 xl:inline">Unassigned</span>
            @endif

            <span
                class="inline-flex min-w-[2.25rem] items-center justify-center rounded-md border border-border bg-background px-1.5 py-0.5 text-[11px] font-semibold tabular-nums text-text-primary"
                title="Story points"
            >
                {{ $item->story_points }} pt
            </span>

            @if ($item->estimated_minutes !== null)
                <span class="hidden tabular-nums text-[11px] text-text-secondary md:inline" title="Estimated working time">
                    {{ $item->formattedEstimatedTime() }}
                </span>
            @endif
        </div>

        <div class="flex items-center gap-1">
            <button
                type="button"
                @click="$dispatch('open-work-item-drawer', { url: @js($detailUrl) })"
                title="View details"
                aria-label="Open details for {{ $item->item_key }}"
                class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-border bg-surface text-text-secondary transition-colors duration-150 hover:bg-background hover:text-primary focus:outline-none focus:ring-2 focus:ring-blue-200"
            >
                <i data-lucide="eye" class="h-4 w-4" aria-hidden="true"></i>
            </button>

            @can('delete', $item)
                <button
                    type="button"
                    title="Delete work item"
                    aria-label="Delete {{ $item->item_key }}"
                    @click="$dispatch('prepare-delete-work-item', {
                        url: @js(route('projects.work-items.destroy', [$rowProject, $item])),
                        key: @js($item->item_key),
                        title: @js($item->title),
                        isEpic: @js($item->isEpic()),
                        childCount: {{ (int) ($item->children_count ?? 0) }}
                    }); $dispatch('open-modal', 'delete-work-item')"
                    class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-border bg-surface text-text-secondary transition-colors duration-150 hover:border-red-200 hover:bg-red-50 hover:text-danger focus:outline-none focus:ring-2 focus:ring-red-200"
                >
                    <i data-lucide="trash-2" class="h-4 w-4" aria-hidden="true"></i>
                </button>
            @endcan
        </div>
    </div>
</div>
