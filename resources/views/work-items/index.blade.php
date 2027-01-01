@extends('layouts.app')

@php
    $breadcrumbs = [
        ['label' => 'Dashboard', 'url' => route('dashboard')],
        ['label' => 'Projects', 'url' => route('projects.index')],
        ['label' => $project->key.' - '.$project->name, 'url' => route('projects.show', $project)],
        ['label' => 'Work Items'],
    ];

    $canDeleteAny = $workItems->getCollection()->contains(
        static fn (\App\Models\WorkItem $item): bool => Gate::allows('delete', $item)
    );
@endphp

@section('title', $project->key.' Work Items - '.config('app.name', 'SprintFlow'))
@section('page-title', $project->key.' Work Items')
@section('page-subtitle', 'Create, view, edit, assign, and manage work items for '.$project->name.'.')

@section('page-actions')
    <div class="flex flex-wrap items-center gap-2.5">
        <x-button variant="secondary" size="sm" :href="route('projects.show', $project)">
            <i data-lucide="arrow-left" class="h-4 w-4" aria-hidden="true"></i>
            <span>Back to Project</span>
        </x-button>

        @if ($canCreateWorkItem)
            <x-button size="sm" :href="route('projects.work-items.create', $project)">
                <i data-lucide="plus" class="h-4 w-4" aria-hidden="true"></i>
                <span>New Work Item</span>
            </x-button>
        @endif
    </div>
@endsection

@section('content')
    @error('work_item')
        <x-alert variant="error" class="mb-6" :dismissible="true">
            {{ $message }}
        </x-alert>
    @enderror

    {{-- Summary Counts --}}
    <div class="mb-6 grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-6">
        <x-stat-card
            label="Total"
            :value="$summary['total']"
            icon="list-checks"
            tone="primary"
        />
        <x-stat-card
            label="Epics"
            :value="$summary['epics']"
            icon="layers"
            tone="indigo"
        />
        <x-stat-card
            label="Stories"
            :value="$summary['stories']"
            icon="bookmark"
            tone="primary"
        />
        <x-stat-card
            label="Tasks"
            :value="$summary['tasks']"
            icon="check-square"
            tone="success"
        />
        <x-stat-card
            label="Bugs"
            :value="$summary['bugs']"
            icon="bug"
            tone="warning"
        />
        <x-stat-card
            label="Unassigned"
            :value="$summary['unassigned']"
            icon="user-check"
            tone="neutral"
        />
    </div>

    {{-- Work Items Table --}}
    <x-card padding="p-0">
        @if ($workItems->isEmpty())
            <x-empty-state
                icon="list-checks"
                title="No work items yet"
                :description="'Create the first Epic, Story, Task, or Bug for '.$project->key.'.'"
            >
                @if ($canCreateWorkItem)
                    <x-slot:action>
                        <x-button :href="route('projects.work-items.create', $project)">
                            <i data-lucide="plus" class="h-4 w-4" aria-hidden="true"></i>
                            <span>New Work Item</span>
                        </x-button>
                    </x-slot:action>
                @endif
            </x-empty-state>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-border text-left text-sm">
                    <thead class="bg-background/80 text-xs font-semibold uppercase tracking-wide text-text-secondary">
                        <tr>
                            <th scope="col" class="px-5 py-3 sm:px-6">Item</th>
                            <th scope="col" class="px-4 py-3">Type</th>
                            <th scope="col" class="px-4 py-3">Priority</th>
                            <th scope="col" class="px-4 py-3">Status</th>
                            <th scope="col" class="px-4 py-3">Parent Epic</th>
                            <th scope="col" class="px-4 py-3">Assignee</th>
                            <th scope="col" class="px-4 py-3 text-right">Points</th>
                            <th scope="col" class="px-4 py-3 text-right">Estimate</th>
                            <th scope="col" class="px-5 py-3 text-right sm:px-6">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border bg-surface">
                        @foreach ($workItems as $item)
                            <tr class="transition-colors duration-150 hover:bg-background/60">
                                <td class="max-w-xs px-5 py-3.5 sm:px-6">
                                    <a
                                        href="{{ route('projects.work-items.show', [$project, $item]) }}"
                                        class="group block focus:outline-none"
                                    >
                                        <span class="inline-block rounded bg-slate-100 px-1.5 py-0.5 text-[11px] font-semibold tracking-wide text-text-secondary">
                                            {{ $item->item_key }}
                                        </span>
                                        <span class="mt-1 block truncate font-semibold text-text-primary transition-colors duration-150 group-hover:text-primary group-focus:text-primary">
                                            {{ $item->title }}
                                        </span>
                                    </a>
                                </td>
                                <td class="px-4 py-3.5">
                                    <x-work-item.type-badge :type="$item->type" />
                                </td>
                                <td class="px-4 py-3.5">
                                    <x-work-item.priority-badge :priority="$item->priority" />
                                </td>
                                <td class="px-4 py-3.5">
                                    <x-work-item.status-badge :status="$item->status" />
                                </td>
                                <td class="px-4 py-3.5 text-xs">
                                    @if ($item->parent)
                                        <a
                                            href="{{ route('projects.work-items.show', [$project, $item->parent]) }}"
                                            class="inline-flex max-w-[160px] items-center gap-1 text-text-secondary transition-colors duration-150 hover:text-primary"
                                        >
                                            <i data-lucide="link-2" class="h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>
                                            <span class="truncate">{{ $item->parent->item_key }}</span>
                                        </a>
                                    @else
                                        <span class="text-slate-400">None</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3.5">
                                    @if ($item->assignee)
                                        <div class="flex items-center gap-2">
                                            <x-avatar :user="$item->assignee" size="sm" tone="primary" />
                                            <span class="max-w-[130px] truncate text-xs font-medium text-text-primary">
                                                {{ $item->assignee->name }}
                                            </span>
                                        </div>
                                    @else
                                        <span class="text-xs text-text-secondary">Unassigned</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3.5 text-right text-xs font-semibold tabular-nums text-text-primary">
                                    {{ $item->story_points }}
                                </td>
                                <td class="px-4 py-3.5 text-right text-xs tabular-nums text-text-secondary">
                                    {{ $item->formattedEstimatedTime() ?? 'Not set' }}
                                </td>
                                <td class="px-5 py-3.5 text-right sm:px-6">
                                    <div class="inline-flex items-center justify-end gap-1.5">
                                        <a
                                            href="{{ route('projects.work-items.show', [$project, $item]) }}"
                                            title="View work item"
                                            aria-label="View {{ $item->item_key }}"
                                            class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-border bg-surface text-text-secondary transition-colors duration-150 hover:bg-background hover:text-primary focus:outline-none focus:ring-2 focus:ring-blue-200"
                                        >
                                            <i data-lucide="eye" class="h-4 w-4" aria-hidden="true"></i>
                                        </a>

                                        @can('update', $item)
                                            <a
                                                href="{{ route('projects.work-items.edit', [$project, $item]) }}"
                                                title="Edit work item"
                                                aria-label="Edit {{ $item->item_key }}"
                                                class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-border bg-surface text-text-secondary transition-colors duration-150 hover:bg-background hover:text-primary focus:outline-none focus:ring-2 focus:ring-blue-200"
                                            >
                                                <i data-lucide="pencil" class="h-4 w-4" aria-hidden="true"></i>
                                            </a>
                                        @endcan

                                        @can('delete', $item)
                                            <button
                                                type="button"
                                                title="Delete work item"
                                                aria-label="Delete {{ $item->item_key }}"
                                                x-data
                                                @click="$dispatch('prepare-delete-work-item', {
                                                    url: @js(route('projects.work-items.destroy', [$project, $item])),
                                                    key: @js($item->item_key),
                                                    title: @js($item->title),
                                                    isEpic: @js($item->isEpic()),
                                                    childCount: {{ (int) $item->children_count }}
                                                }); $dispatch('open-modal', 'delete-work-item')"
                                                class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-border bg-surface text-text-secondary transition-colors duration-150 hover:border-red-200 hover:bg-red-50 hover:text-danger focus:outline-none focus:ring-2 focus:ring-red-200"
                                            >
                                                <i data-lucide="trash-2" class="h-4 w-4" aria-hidden="true"></i>
                                            </button>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($workItems->hasPages())
                <div class="border-t border-border px-5 py-3.5 sm:px-6">
                    {{ $workItems->links() }}
                </div>
            @endif
        @endif
    </x-card>
@endsection

@if ($canDeleteAny)
    @push('modals')
        @include('work-items.partials.delete-modal')
    @endpush
@endif
