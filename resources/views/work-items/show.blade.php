@extends('layouts.app')

@php
    $breadcrumbs = [
        ['label' => 'Dashboard', 'url' => route('dashboard')],
        ['label' => 'Projects', 'url' => route('projects.index')],
        ['label' => $project->key.' - '.$project->name, 'url' => route('projects.show', $project)],
        ['label' => 'Work Items', 'url' => route('projects.work-items.index', $project)],
        ['label' => $workItem->item_key],
    ];
@endphp

@section('title', $workItem->item_key.' - '.$workItem->title.' - '.config('app.name', 'SprintFlow'))

@section('page-header')
    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
                <span class="rounded-md bg-slate-100 px-2 py-0.5 text-xs font-semibold tracking-wide text-text-primary">
                    {{ $workItem->item_key }}
                </span>
                <x-work-item.type-badge :type="$workItem->type" />
                <x-work-item.priority-badge :priority="$workItem->priority" />
                <x-work-item.status-badge :status="$workItem->status" />
                @if ($workItem->is_blocked && $blockedAge !== null)
                    @php
                        $headerBlockedClass = $blockedAge['state'] === 'critical'
                            ? 'bg-red-100 text-red-900 ring-red-300'
                            : 'bg-red-50 text-red-700 ring-red-200/80';
                    @endphp
                    <span
                        data-detail-header-blocked-badge
                        data-blocked-state="{{ $blockedAge['state'] }}"
                        title="{{ $blockedAge['tooltip'] }}"
                        aria-label="{{ $blockedAge['aria_label'] }}"
                        class="inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-semibold tabular-nums ring-1 ring-inset {{ $headerBlockedClass }}"
                    >
                        <i data-lucide="alert-triangle" class="h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>
                        <span>Blocked {{ $blockedAge['label'] }}</span>
                    </span>
                @endif
            </div>
            <h1 class="mt-2.5 text-[24px] font-bold leading-tight tracking-tight text-text-primary sm:text-[28px]">
                {{ $workItem->title }}
            </h1>
        </div>

        <div class="flex shrink-0 flex-wrap items-center gap-2.5">
            <x-button variant="secondary" size="sm" :href="route('projects.work-items.index', $project)">
                <i data-lucide="arrow-left" class="h-4 w-4" aria-hidden="true"></i>
                <span>Back to Work Items</span>
            </x-button>

            @if ($workItem->is_blocked && $canBlock)
                <x-button
                    variant="secondary"
                    size="sm"
                    x-data
                    @click="$dispatch('open-modal', 'block-work-item')"
                >
                    <i data-lucide="pencil" class="h-4 w-4" aria-hidden="true"></i>
                    <span>Edit Block</span>
                </x-button>

                @if ($canUnblock)
                    <x-button
                        size="sm"
                        x-data
                        @click="$dispatch('open-modal', 'unblock-work-item')"
                    >
                        <i data-lucide="check-circle-2" class="h-4 w-4" aria-hidden="true"></i>
                        <span>Unblock</span>
                    </x-button>
                @endif
            @elseif (! $workItem->is_blocked && $canBlock && ! $workItem->isDone())
                <x-button
                    variant="secondary"
                    size="sm"
                    x-data
                    @click="$dispatch('open-modal', 'block-work-item')"
                >
                    <i data-lucide="alert-triangle" class="h-4 w-4 text-danger" aria-hidden="true"></i>
                    <span>Block Item</span>
                </x-button>
            @endif

            @can('update', $workItem)
                <x-button size="sm" :href="route('projects.work-items.edit', [$project, $workItem])">
                    <i data-lucide="pencil" class="h-4 w-4" aria-hidden="true"></i>
                    <span>Edit</span>
                </x-button>
            @endcan

            @can('delete', $workItem)
                <x-button
                    variant="danger"
                    size="sm"
                    x-data
                    @click="$dispatch('prepare-delete-work-item', {
                        url: @js(route('projects.work-items.destroy', [$project, $workItem])),
                        key: @js($workItem->item_key),
                        title: @js($workItem->title),
                        isEpic: @js($workItem->isEpic()),
                        childCount: {{ (int) $workItem->children_count }}
                    }); $dispatch('open-modal', 'delete-work-item')"
                >
                    <i data-lucide="trash-2" class="h-4 w-4" aria-hidden="true"></i>
                    <span>Delete</span>
                </x-button>
            @endcan
        </div>
    </div>
@endsection

@section('content')
    @error('work_item')
        <x-alert variant="error" class="mb-6" :dismissible="true">
            {{ $message }}
        </x-alert>
    @enderror

    @error('assignee_id')
        <x-alert variant="error" class="mb-6" :dismissible="true">
            {{ $message }}
        </x-alert>
    @enderror

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        {{-- Main Content Column --}}
        <div class="space-y-6 lg:col-span-2">
            @if ($workItem->is_blocked)
                @php
                    $isCriticalBlock = $blockedAge['exceeds_attention_threshold'] ?? false;
                    $blockCardClass = $isCriticalBlock
                        ? 'border-red-300 bg-red-50/90 text-red-950'
                        : 'border-red-200 bg-red-50/70 text-red-950';
                @endphp
                <div
                    data-detail-blocked-alert
                    role="alert"
                    class="rounded-xl border p-5 shadow-xs {{ $blockCardClass }}"
                >
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="flex items-start gap-3">
                            <span class="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-red-100 text-danger" aria-hidden="true">
                                <i data-lucide="alert-triangle" class="h-5 w-5"></i>
                            </span>
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <h2 class="text-sm font-semibold text-red-950">This work item is blocked</h2>
                                    @if ($isCriticalBlock)
                                        <span class="inline-flex items-center rounded-full bg-red-200 px-2 py-0.5 text-[11px] font-semibold text-red-950">
                                            Over 3 working days
                                        </span>
                                    @endif
                                </div>
                                <p class="mt-1.5 whitespace-pre-line text-sm leading-relaxed text-red-900">{{ $workItem->blocked_reason }}</p>
                                <div class="mt-3 flex flex-wrap items-center gap-x-5 gap-y-1.5 text-xs text-red-800">
                                    <span>
                                        Responsible owner:
                                        <span class="font-semibold text-red-950">
                                            {{ $workItem->blockedOwner ? $workItem->blockedOwner->name.' ('.$workItem->blockedOwner->role->label().')' : 'Unassigned' }}
                                        </span>
                                    </span>
                                    @if ($blockedAge !== null)
                                        <span>
                                            Blocked duration:
                                            <span class="font-semibold tabular-nums text-red-950" title="{{ $blockedAge['tooltip'] }}">
                                                {{ $blockedAge['long_label'] }}
                                            </span>
                                        </span>
                                    @endif
                                    <span>
                                        Blocked at:
                                        <span class="font-medium tabular-nums text-red-950">
                                            {{ $workItem->blocked_at?->format('Y-m-d H:i') ?? 'N/A' }}
                                        </span>
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            @endif

            <x-card title="Description" subtitle="Detailed context and scope">
                @if ($workItem->description)
                    <p class="whitespace-pre-line text-sm leading-relaxed text-text-primary">{{ $workItem->description }}</p>
                @else
                    <p class="text-sm italic text-text-secondary">No description provided.</p>
                @endif
            </x-card>

            <x-card title="Acceptance Criteria" subtitle="Conditions required for completion">
                @if ($workItem->acceptance_criteria)
                    <p class="whitespace-pre-line text-sm leading-relaxed text-text-primary">{{ $workItem->acceptance_criteria }}</p>
                @else
                    <p class="text-sm italic text-text-secondary">No acceptance criteria specified.</p>
                @endif
            </x-card>

            @if ($workItem->parent)
                <x-card title="Parent Epic" subtitle="Higher-level Epic containing this work item">
                    <a
                        href="{{ route('projects.work-items.show', [$project, $workItem->parent]) }}"
                        class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border bg-background/60 p-4 transition-colors duration-150 hover:border-primary/40 hover:bg-blue-50/40"
                    >
                        <div class="flex min-w-0 items-center gap-3">
                            <span class="rounded bg-indigo-50 px-2 py-0.5 text-xs font-semibold tracking-wide text-accent">
                                {{ $workItem->parent->item_key }}
                            </span>
                            <span class="truncate text-sm font-semibold text-text-primary">
                                {{ $workItem->parent->title }}
                            </span>
                        </div>
                        <x-work-item.status-badge :status="$workItem->parent->status" />
                    </a>
                </x-card>
            @endif

            @if ($workItem->isEpic())
                <x-card
                    title="Child Work Items"
                    :subtitle="$workItem->children_count.' linked '.($workItem->children_count === 1 ? 'item' : 'items').' in '.$project->key"
                    padding="p-0"
                >
                    @can('create', [\App\Models\WorkItem::class, $project])
                        <x-slot:actions>
                            <x-button
                                variant="secondary"
                                size="sm"
                                :href="route('projects.work-items.create', [$project, 'parent_id' => $workItem->id])"
                            >
                                <i data-lucide="plus" class="h-4 w-4" aria-hidden="true"></i>
                                <span>Add Child Item</span>
                            </x-button>
                        </x-slot:actions>
                    @endcan

                    @if ($children->isEmpty())
                        <div class="px-5 py-8 text-center">
                            <p class="text-sm font-medium text-text-primary">No child work items yet</p>
                            <p class="mt-1 text-xs text-text-secondary">
                                Link Stories, Tasks, or Bugs to this Epic to organize related work.
                            </p>
                        </div>
                    @else
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-border text-left text-sm">
                                <thead class="bg-background/80 text-xs font-semibold uppercase tracking-wide text-text-secondary">
                                    <tr>
                                        <th scope="col" class="px-5 py-2.5 sm:px-6">Item</th>
                                        <th scope="col" class="px-4 py-2.5">Type</th>
                                        <th scope="col" class="px-4 py-2.5">Priority</th>
                                        <th scope="col" class="px-4 py-2.5">Status</th>
                                        <th scope="col" class="px-5 py-2.5 text-right sm:px-6">Assignee</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-border bg-surface">
                                    @foreach ($children as $child)
                                        <tr class="transition-colors duration-150 hover:bg-background/60">
                                            <td class="px-5 py-3 sm:px-6">
                                                <a
                                                    href="{{ route('projects.work-items.show', [$project, $child]) }}"
                                                    class="group block focus:outline-none"
                                                >
                                                    <span class="text-[11px] font-semibold text-text-secondary">{{ $child->item_key }}</span>
                                                    <span class="block truncate font-medium text-text-primary transition-colors duration-150 group-hover:text-primary">
                                                        {{ $child->title }}
                                                    </span>
                                                </a>
                                            </td>
                                            <td class="px-4 py-3">
                                                <x-work-item.type-badge :type="$child->type" />
                                            </td>
                                            <td class="px-4 py-3">
                                                <x-work-item.priority-badge :priority="$child->priority" />
                                            </td>
                                            <td class="px-4 py-3">
                                                <x-work-item.status-badge :status="$child->status" />
                                            </td>
                                            <td class="px-5 py-3 text-right text-xs text-text-secondary sm:px-6">
                                                {{ $child->assignee?->name ?? 'Unassigned' }}
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </x-card>
            @endif

            <x-card
                title="Status History"
                :subtitle="$workItem->statusHistories->count().' recorded '.($workItem->statusHistories->count() === 1 ? 'transition' : 'transitions')"
                padding="p-0"
            >
                @if ($workItem->statusHistories->isEmpty())
                    <div class="px-5 py-8 text-center">
                        <p class="text-sm font-medium text-text-primary">No status transitions recorded yet</p>
                        <p class="mt-1 text-xs text-text-secondary">
                            Moving this item across board columns will record each transition here.
                        </p>
                    </div>
                @else
                    <ul class="divide-y divide-border" aria-label="Status transition history">
                        @foreach ($workItem->statusHistories as $entry)
                            <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-3.5 sm:px-6">
                                <div class="flex flex-wrap items-center gap-2">
                                    <x-work-item.status-badge :status="$entry->from_status" />
                                    <i data-lucide="arrow-right" class="h-3.5 w-3.5 text-text-secondary" aria-hidden="true"></i>
                                    <x-work-item.status-badge :status="$entry->to_status" />
                                </div>

                                <div class="flex items-center gap-3 text-xs text-text-secondary">
                                    <span class="font-medium text-text-primary">{{ $entry->changedBy?->name ?? 'Unknown' }}</span>
                                    <span class="tabular-nums">{{ $entry->changed_at?->format('Y-m-d H:i') ?? 'N/A' }}</span>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-card>
        </div>

        {{-- Right Metadata Sidebar --}}
        <div class="space-y-6">
            <x-card title="People" subtitle="Ownership and assignment">
                @if ($canAssign)
                    <x-slot:actions>
                        <x-button
                            variant="secondary"
                            size="sm"
                            x-data
                            @click="$dispatch('open-modal', 'assign-work-item')"
                        >
                            <i data-lucide="user-check" class="h-4 w-4" aria-hidden="true"></i>
                            <span>{{ $workItem->assignee ? 'Reassign' : 'Assign' }}</span>
                        </x-button>
                    </x-slot:actions>
                @endif

                <div class="space-y-4">
                    <div>
                        <p class="text-xs font-medium uppercase tracking-wide text-text-secondary">Assignee</p>
                        @if ($workItem->assignee)
                            <div class="mt-2 flex items-center gap-2.5">
                                <x-avatar :user="$workItem->assignee" size="md" tone="primary" />
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-semibold text-text-primary">{{ $workItem->assignee->name }}</p>
                                    <p class="truncate text-xs text-text-secondary">{{ $workItem->assignee->role->label() }}</p>
                                </div>
                            </div>
                        @else
                            <p class="mt-1.5 text-sm text-text-secondary">Unassigned</p>
                        @endif
                    </div>

                    <div class="border-t border-border pt-4">
                        <p class="text-xs font-medium uppercase tracking-wide text-text-secondary">Reporter</p>
                        @if ($workItem->reporter)
                            <div class="mt-2 flex items-center gap-2.5">
                                <x-avatar :user="$workItem->reporter" size="md" tone="indigo" />
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-semibold text-text-primary">{{ $workItem->reporter->name }}</p>
                                    <p class="truncate text-xs text-text-secondary">{{ $workItem->reporter->role->label() }}</p>
                                </div>
                            </div>
                        @else
                            <p class="mt-1.5 text-sm text-text-secondary">Unknown</p>
                        @endif
                    </div>
                </div>
            </x-card>

            <x-card title="Planning" subtitle="Complexity, time estimate, and target date">
                <dl class="divide-y divide-border text-sm">
                    <div class="flex items-center justify-between gap-4 py-2.5 first:pt-0">
                        <dt class="flex items-center gap-2 text-text-secondary">
                            <i data-lucide="gauge" class="h-4 w-4" aria-hidden="true"></i>
                            <span>Story Points</span>
                        </dt>
                        <dd class="font-semibold tabular-nums text-text-primary">{{ $workItem->story_points }}</dd>
                    </div>

                    <div class="flex items-center justify-between gap-4 py-2.5">
                        <dt class="flex items-center gap-2 text-text-secondary">
                            <i data-lucide="timer" class="h-4 w-4" aria-hidden="true"></i>
                            <span>Estimated Time</span>
                        </dt>
                        <dd class="font-semibold tabular-nums text-text-primary">
                            {{ $workItem->formattedEstimatedTime() ?? 'Not set' }}
                        </dd>
                    </div>

                    <div class="flex items-center justify-between gap-4 py-2.5 last:pb-0">
                        <dt class="flex items-center gap-2 text-text-secondary">
                            <i data-lucide="calendar" class="h-4 w-4" aria-hidden="true"></i>
                            <span>Due Date</span>
                        </dt>
                        <dd class="font-medium tabular-nums text-text-primary">
                            {{ $workItem->due_date ? $workItem->due_date->format('Y-m-d') : 'Not set' }}
                        </dd>
                    </div>
                </dl>
            </x-card>

            <x-card title="Details" subtitle="Project context and timestamps">
                <dl class="space-y-2.5 text-xs">
                    <div class="flex items-center justify-between gap-2">
                        <dt class="text-text-secondary">Project</dt>
                        <dd>
                            <a href="{{ route('projects.show', $project) }}" class="font-semibold text-primary hover:underline">
                                {{ $project->key }}
                            </a>
                        </dd>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <dt class="text-text-secondary">Status</dt>
                        <dd><x-work-item.status-badge :status="$workItem->status" /></dd>
                    </div>
                    @php
                        $detailAgeBadgeClass = match ($cardAge['state']) {
                            'critical' => 'bg-red-50 text-red-800 ring-red-200/80',
                            'warning' => 'bg-amber-50 text-amber-800 ring-amber-200/80',
                            default => 'bg-slate-100 text-text-secondary ring-slate-200/80',
                        };
                    @endphp
                    <div class="flex items-center justify-between gap-2">
                        <dt class="text-text-secondary">Status Age</dt>
                        <dd>
                            <span
                                data-detail-card-age
                                data-card-age-state="{{ $cardAge['state'] }}"
                                title="{{ $cardAge['tooltip'] }}"
                                aria-label="{{ $cardAge['aria_label'] }}"
                                class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-semibold tabular-nums ring-1 ring-inset {{ $detailAgeBadgeClass }}"
                            >
                                <i data-lucide="clock" class="h-3 w-3 shrink-0" aria-hidden="true"></i>
                                <span>{{ $cardAge['long_label'] }}</span>
                            </span>
                        </dd>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <dt class="text-text-secondary">Status Changed</dt>
                        <dd class="font-medium tabular-nums text-text-primary">
                            {{ $workItem->status_changed_at?->format('Y-m-d H:i') ?? 'N/A' }}
                        </dd>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <dt class="text-text-secondary">Blocked</dt>
                        <dd class="font-medium {{ $workItem->is_blocked ? 'text-danger' : 'text-text-primary' }}">
                            {{ $workItem->is_blocked ? 'Yes' : 'No' }}
                        </dd>
                    </div>
                    @if ($workItem->is_blocked)
                        <div class="flex items-center justify-between gap-2">
                            <dt class="text-text-secondary">Blocked Owner</dt>
                            <dd class="truncate font-medium text-text-primary">
                                {{ $workItem->blockedOwner?->name ?? 'Unassigned' }}
                            </dd>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <dt class="text-text-secondary">Blocked At</dt>
                            <dd class="font-medium tabular-nums text-text-primary">
                                {{ $workItem->blocked_at?->format('Y-m-d H:i') ?? 'N/A' }}
                            </dd>
                        </div>
                        @if ($blockedAge !== null)
                            <div class="flex items-center justify-between gap-2">
                                <dt class="text-text-secondary">Blocked Duration</dt>
                                <dd>
                                    <span
                                        data-detail-blocked-duration
                                        data-blocked-state="{{ $blockedAge['state'] }}"
                                        title="{{ $blockedAge['tooltip'] }}"
                                        aria-label="{{ $blockedAge['aria_label'] }}"
                                        class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-semibold tabular-nums ring-1 ring-inset {{ $blockedAge['state'] === 'critical' ? 'bg-red-100 text-red-900 ring-red-300' : 'bg-red-50 text-red-700 ring-red-200/80' }}"
                                    >
                                        {{ $blockedAge['long_label'] }}
                                    </span>
                                </dd>
                            </div>
                        @endif
                    @endif
                    <div class="flex items-center justify-between gap-2">
                        <dt class="text-text-secondary">Started At</dt>
                        <dd class="font-medium tabular-nums text-text-primary">
                            {{ $workItem->started_at?->format('Y-m-d H:i') ?? 'Not started' }}
                        </dd>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <dt class="text-text-secondary">Done At</dt>
                        <dd class="font-medium tabular-nums text-text-primary">
                            {{ $workItem->done_at?->format('Y-m-d H:i') ?? 'Not completed' }}
                        </dd>
                    </div>
                    @if ($workItem->reopened_count > 0)
                        <div class="flex items-center justify-between gap-2">
                            <dt class="text-text-secondary">Reopened</dt>
                            <dd class="font-semibold tabular-nums text-amber-700">
                                {{ $workItem->reopened_count }} {{ $workItem->reopened_count === 1 ? 'time' : 'times' }}
                            </dd>
                        </div>
                    @endif
                    <div class="flex items-center justify-between gap-2">
                        <dt class="text-text-secondary">Created At</dt>
                        <dd class="font-medium tabular-nums text-text-primary">
                            {{ $workItem->created_at?->format('Y-m-d H:i') ?? 'N/A' }}
                        </dd>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <dt class="text-text-secondary">Last Updated</dt>
                        <dd class="font-medium tabular-nums text-text-primary">
                            {{ $workItem->updated_at?->format('Y-m-d H:i') ?? 'N/A' }}
                        </dd>
                    </div>
                </dl>
            </x-card>
        </div>
    </div>
@endsection

@if ($canBlock)
    @push('modals')
        @include('work-items.partials.block-modal')
    @endpush
@endif

@if ($workItem->is_blocked && $canUnblock)
    @push('modals')
        @include('work-items.partials.unblock-modal')
    @endpush
@endif

@if ($canAssign)
    @push('modals')
        @include('work-items.partials.assign-modal')
    @endpush
@endif

@can('delete', $workItem)
    @push('modals')
        @include('work-items.partials.delete-modal')
    @endpush
@endcan
