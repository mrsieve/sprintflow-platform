@extends('layouts.app')

@php
    $breadcrumbs = [
        ['label' => 'Dashboard', 'url' => route('dashboard')],
        ['label' => 'Projects'],
    ];
    $canCreate = Gate::allows('create', \App\Models\Project::class);
@endphp

@section('title', 'Projects - '.config('app.name', 'SprintFlow'))
@section('page-title', 'Projects')
@section('page-subtitle', 'Browse, search, and manage your authorized workspace projects.')

@if ($canCreate)
    @section('page-actions')
        <x-button :href="route('projects.create')">
            <i data-lucide="plus" class="h-4 w-4" aria-hidden="true"></i>
            <span>New Project</span>
        </x-button>
    @endsection
@endif

@section('content')
    {{-- Search and Filter Bar --}}
    <x-card padding="p-4 sm:p-5" class="mb-6">
        <form method="GET" action="{{ route('projects.index') }}" class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-12">
            <div class="sm:col-span-2 lg:col-span-4">
                <label for="filter-search" class="sr-only">Search projects</label>
                <div class="relative">
                    <i data-lucide="search" class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-text-secondary" aria-hidden="true"></i>
                    <input
                        id="filter-search"
                        name="search"
                        type="search"
                        value="{{ $filters['search'] }}"
                        placeholder="Search by key, name, or objective..."
                        class="block w-full rounded-lg border border-border bg-surface py-2 pr-3 pl-9 text-sm text-text-primary placeholder:text-slate-400 focus:border-primary focus:outline-none focus:ring-2 focus:ring-blue-200"
                    >
                </div>
            </div>

            <div class="lg:col-span-2">
                <label for="filter-status" class="sr-only">Filter by status</label>
                <select
                    id="filter-status"
                    name="status"
                    class="block w-full rounded-lg border border-border bg-surface px-3 py-2 text-sm text-text-primary focus:border-primary focus:outline-none focus:ring-2 focus:ring-blue-200"
                >
                    <option value="">All Statuses</option>
                    @foreach ($statuses as $status)
                        <option value="{{ $status->value }}" @selected($filters['status'] === $status->value)>
                            {{ $status->label() }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="lg:col-span-2">
                <label for="filter-profile" class="sr-only">Filter by profile</label>
                <select
                    id="filter-profile"
                    name="profile"
                    class="block w-full rounded-lg border border-border bg-surface px-3 py-2 text-sm text-text-primary focus:border-primary focus:outline-none focus:ring-2 focus:ring-blue-200"
                >
                    <option value="">All Profiles</option>
                    @foreach ($profiles as $profile)
                        <option value="{{ $profile->value }}" @selected($filters['profile'] === $profile->value)>
                            {{ $profile->label() }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="lg:col-span-2">
                <label for="filter-criticality" class="sr-only">Filter by criticality</label>
                <select
                    id="filter-criticality"
                    name="criticality"
                    class="block w-full rounded-lg border border-border bg-surface px-3 py-2 text-sm text-text-primary focus:border-primary focus:outline-none focus:ring-2 focus:ring-blue-200"
                >
                    <option value="">All Criticalities</option>
                    @foreach ($criticalities as $criticality)
                        <option value="{{ $criticality->value }}" @selected($filters['criticality'] === $criticality->value)>
                            {{ $criticality->label() }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="flex items-center gap-2 sm:col-span-2 lg:col-span-2 lg:justify-end">
                <x-button type="submit" size="md" class="flex-1 lg:flex-none">
                    <i data-lucide="filter" class="h-4 w-4" aria-hidden="true"></i>
                    <span>Apply</span>
                </x-button>

                @if ($hasActiveFilters)
                    <x-button variant="secondary" size="md" :href="route('projects.index')" title="Clear filters" aria-label="Clear filters">
                        <i data-lucide="rotate-ccw" class="h-4 w-4" aria-hidden="true"></i>
                    </x-button>
                @endif
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-border pt-3 sm:col-span-2 lg:col-span-12">
                <p class="text-xs text-text-secondary">
                    Showing <span class="font-semibold text-text-primary tabular-nums">{{ $projects->count() }}</span>
                    of <span class="font-semibold text-text-primary tabular-nums">{{ $projects->total() }}</span>
                    {{ $projects->total() === 1 ? 'project' : 'projects' }}
                </p>

                <div class="flex items-center gap-2">
                    <label for="filter-sort" class="text-xs font-medium text-text-secondary">Sort by</label>
                    <select
                        id="filter-sort"
                        name="sort"
                        onchange="this.form.submit()"
                        class="rounded-lg border border-border bg-surface px-2.5 py-1.5 text-xs font-medium text-text-primary focus:border-primary focus:outline-none focus:ring-2 focus:ring-blue-200"
                    >
                        <option value="updated_desc" @selected($filters['sort'] === 'updated_desc')>Recently Updated</option>
                        <option value="name_asc" @selected($filters['sort'] === 'name_asc')>Name (A to Z)</option>
                        <option value="key_asc" @selected($filters['sort'] === 'key_asc')>Key (A to Z)</option>
                        <option value="duration_desc" @selected($filters['sort'] === 'duration_desc')>Longest Duration</option>
                    </select>
                </div>
            </div>
        </form>
    </x-card>

    {{-- Project Listing Table --}}
    <x-card padding="p-0">
        @if ($projects->isEmpty())
            @if ($hasActiveFilters)
                <x-empty-state
                    icon="search"
                    title="No matching projects"
                    description="No projects match your current search or filter criteria. Try adjusting or clearing the filters."
                >
                    <x-slot:action>
                        <x-button variant="secondary" :href="route('projects.index')">
                            <i data-lucide="rotate-ccw" class="h-4 w-4" aria-hidden="true"></i>
                            <span>Clear Filters</span>
                        </x-button>
                    </x-slot:action>
                </x-empty-state>
            @else
                <x-empty-state
                    icon="folder-open"
                    title="No projects yet"
                    :description="$canCreate
                        ? 'Create your first project to define scope, ownership, and planning details.'
                        : 'You are not assigned to any projects yet. Contact a Project Manager or Admin for access.'"
                >
                    @if ($canCreate)
                        <x-slot:action>
                            <x-button :href="route('projects.create')">
                                <i data-lucide="plus" class="h-4 w-4" aria-hidden="true"></i>
                                <span>New Project</span>
                            </x-button>
                        </x-slot:action>
                    @endif
                </x-empty-state>
            @endif
        @else
            {{-- Mobile and Tablet Stacked Cards --}}
            <div class="divide-y divide-border lg:hidden" data-projects-mobile>
                @foreach ($projects as $project)
                    @php
                        $profileVariant = match ($project->profile) {
                            \App\Enums\ProjectProfile::Formal => 'indigo',
                            \App\Enums\ProjectProfile::Standard => 'primary',
                            \App\Enums\ProjectProfile::Lite => 'success',
                        };
                        $statusVariant = match ($project->status) {
                            \App\Enums\ProjectStatus::Active => 'success',
                            \App\Enums\ProjectStatus::Draft => 'warning',
                        };
                        $criticalityVariant = match ($project->criticality) {
                            \App\Enums\ProjectCriticality::High => 'danger',
                            \App\Enums\ProjectCriticality::Medium => 'warning',
                            \App\Enums\ProjectCriticality::Low => 'neutral',
                        };
                        $evaluatedProfile = $profileEvaluations[$project->id]['profile'] ?? $project->suggested_profile;
                        $hasSuggestionDrift = $project->suggested_profile !== $evaluatedProfile;
                        $isProfileOverridden = ! $hasSuggestionDrift && $project->profile !== $project->suggested_profile;
                    @endphp
                    <div class="space-y-3 p-4 transition-colors duration-150 hover:bg-background/60">
                        <div class="flex items-start justify-between gap-3">
                            <a href="{{ route('projects.show', $project) }}" class="group min-w-0 flex-1 focus:outline-none">
                                <span class="block truncate text-sm font-semibold text-text-primary transition-colors duration-150 group-hover:text-primary group-focus:text-primary">
                                    {{ $project->name }}
                                </span>
                                <span class="mt-0.5 block truncate text-xs text-text-secondary">
                                    <span class="font-medium text-text-primary">{{ $project->key }}</span>
                                    @if ($project->manager)
                                        | Manager: {{ $project->manager->name }}
                                    @endif
                                </span>
                            </a>

                            <div class="shrink-0">
                                <x-badge :variant="$statusVariant" size="sm" :dot="true">
                                    {{ $project->status->label() }}
                                </x-badge>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-1.5">
                            <x-badge :variant="$profileVariant" size="sm">
                                {{ $project->profile->label() }}
                            </x-badge>
                            <x-badge :variant="$criticalityVariant" size="sm">
                                {{ $project->criticality->label() }}
                            </x-badge>
                            @if ($hasSuggestionDrift)
                                <span class="inline-flex items-center gap-1 text-[11px] font-medium text-warning">
                                    <i data-lucide="alert-triangle" class="h-3 w-3 shrink-0" aria-hidden="true"></i>
                                    <span>Recommended: {{ $evaluatedProfile->label() }}</span>
                                </span>
                            @elseif ($isProfileOverridden)
                                <span class="text-[11px] text-text-secondary">
                                    Suggested: {{ $project->suggested_profile->label() }}
                                </span>
                            @endif
                        </div>

                        <dl class="grid grid-cols-3 gap-2 border-t border-border/80 pt-2.5 text-xs">
                            <div>
                                <dt class="text-[11px] text-text-secondary">Team</dt>
                                <dd class="mt-0.5 font-medium tabular-nums text-text-primary">{{ $project->team_size }}</dd>
                            </div>
                            <div>
                                <dt class="text-[11px] text-text-secondary">Duration</dt>
                                <dd class="mt-0.5 font-medium tabular-nums text-text-primary">
                                    {{ $project->duration_weeks }} {{ $project->duration_weeks === 1 ? 'wk' : 'wks' }}
                                </dd>
                            </div>
                            <div class="text-right">
                                <dt class="text-[11px] text-text-secondary">Members</dt>
                                <dd class="mt-0.5 font-medium tabular-nums">
                                    <a
                                        href="{{ route('members.index', ['project' => $project->key]) }}"
                                        title="View {{ $project->key }} members"
                                        class="inline-flex items-center gap-1 rounded-md text-primary hover:underline focus:outline-none focus:ring-2 focus:ring-blue-200"
                                    >
                                        <i data-lucide="users" class="h-3.5 w-3.5" aria-hidden="true"></i>
                                        <span>{{ $project->memberships_count }}</span>
                                    </a>
                                </dd>
                            </div>
                        </dl>

                        <div class="flex items-center justify-end gap-2 border-t border-border/80 pt-2.5">
                            <a
                                href="{{ route('projects.show', $project) }}"
                                title="View project"
                                aria-label="View {{ $project->name }}"
                                class="inline-flex h-11 w-11 items-center justify-center rounded-lg border border-border bg-surface text-text-secondary transition-colors duration-150 hover:bg-background hover:text-text-primary focus:outline-none focus:ring-2 focus:ring-blue-200"
                            >
                                <i data-lucide="eye" class="h-4 w-4" aria-hidden="true"></i>
                            </a>

                            @can('update', $project)
                                <a
                                    href="{{ route('projects.edit', $project) }}"
                                    title="Edit project"
                                    aria-label="Edit {{ $project->name }}"
                                    class="inline-flex h-11 w-11 items-center justify-center rounded-lg border border-border bg-surface text-text-secondary transition-colors duration-150 hover:bg-background hover:text-primary focus:outline-none focus:ring-2 focus:ring-blue-200"
                                >
                                    <i data-lucide="pencil" class="h-4 w-4" aria-hidden="true"></i>
                                </a>
                            @endcan

                            @can('delete', $project)
                                <button
                                    type="button"
                                    title="Delete project"
                                    aria-label="Delete {{ $project->name }}"
                                    x-data
                                    @click="$dispatch('prepare-delete-project', { url: @js(route('projects.destroy', $project)), key: @js($project->key), name: @js($project->name) }); $dispatch('open-modal', 'delete-project')"
                                    class="inline-flex h-11 w-11 items-center justify-center rounded-lg border border-border bg-surface text-text-secondary transition-colors duration-150 hover:border-red-200 hover:bg-red-50 hover:text-danger focus:outline-none focus:ring-2 focus:ring-red-200"
                                >
                                    <i data-lucide="trash-2" class="h-4 w-4" aria-hidden="true"></i>
                                </button>
                            @endcan
                        </div>
                    </div>
                @endforeach
            </div>

            {{-- Desktop Table --}}
            <div class="hidden overflow-x-auto lg:block" data-projects-desktop>
                <table class="min-w-full divide-y divide-border text-left text-sm">
                    <thead class="bg-background/80 text-xs font-semibold uppercase tracking-wide text-text-secondary">
                        <tr>
                            <th scope="col" class="px-5 py-3 sm:px-6">Project</th>
                            <th scope="col" class="px-4 py-3">Profile</th>
                            <th scope="col" class="px-4 py-3">Status</th>
                            <th scope="col" class="px-4 py-3">Criticality</th>
                            <th scope="col" class="px-4 py-3 text-right">Team</th>
                            <th scope="col" class="px-4 py-3 text-right">Members</th>
                            <th scope="col" class="px-4 py-3 text-right">Duration</th>
                            <th scope="col" class="px-5 py-3 text-right sm:px-6">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border bg-surface">
                        @foreach ($projects as $project)
                            @php
                                $profileVariant = match ($project->profile) {
                                    \App\Enums\ProjectProfile::Formal => 'indigo',
                                    \App\Enums\ProjectProfile::Standard => 'primary',
                                    \App\Enums\ProjectProfile::Lite => 'success',
                                };
                                $statusVariant = match ($project->status) {
                                    \App\Enums\ProjectStatus::Active => 'success',
                                    \App\Enums\ProjectStatus::Draft => 'warning',
                                };
                                $criticalityVariant = match ($project->criticality) {
                                    \App\Enums\ProjectCriticality::High => 'danger',
                                    \App\Enums\ProjectCriticality::Medium => 'warning',
                                    \App\Enums\ProjectCriticality::Low => 'neutral',
                                };
                            @endphp
                            <tr class="transition-colors duration-150 hover:bg-background/60">
                                <td class="px-5 py-3.5 sm:px-6">
                                    <a href="{{ route('projects.show', $project) }}" class="group block focus:outline-none">
                                        <span class="block font-semibold text-text-primary transition-colors duration-150 group-hover:text-primary group-focus:text-primary">
                                            {{ $project->name }}
                                        </span>
                                        <span class="mt-0.5 block text-xs text-text-secondary">
                                            <span class="font-medium text-text-primary">{{ $project->key }}</span>
                                            @if ($project->manager)
                                                | Manager: {{ $project->manager->name }}
                                            @endif
                                        </span>
                                    </a>
                                </td>
                                <td class="px-4 py-3.5">
                                    @php
                                        $evaluatedProfile = $profileEvaluations[$project->id]['profile'] ?? $project->suggested_profile;
                                        $hasSuggestionDrift = $project->suggested_profile !== $evaluatedProfile;
                                        $isProfileOverridden = ! $hasSuggestionDrift && $project->profile !== $project->suggested_profile;
                                    @endphp
                                    <div class="flex flex-col items-start gap-0.5">
                                        <x-badge :variant="$profileVariant" size="sm">
                                            {{ $project->profile->label() }}
                                        </x-badge>
                                        @if ($hasSuggestionDrift)
                                            <span class="inline-flex items-center gap-1 text-[11px] font-medium text-warning">
                                                <i data-lucide="alert-triangle" class="h-3 w-3 shrink-0" aria-hidden="true"></i>
                                                <span>Recommended: {{ $evaluatedProfile->label() }}</span>
                                            </span>
                                        @elseif ($isProfileOverridden)
                                            <span class="text-[11px] text-text-secondary">
                                                Suggested: {{ $project->suggested_profile->label() }}
                                            </span>
                                        @endif
                                    </div>
                                </td>
                                <td class="px-4 py-3.5">
                                    <x-badge :variant="$statusVariant" size="sm" :dot="true">
                                        {{ $project->status->label() }}
                                    </x-badge>
                                </td>
                                <td class="px-4 py-3.5">
                                    <x-badge :variant="$criticalityVariant" size="sm">
                                        {{ $project->criticality->label() }}
                                    </x-badge>
                                </td>
                                <td class="px-4 py-3.5 text-right tabular-nums text-text-secondary">
                                    {{ $project->team_size }}
                                </td>
                                <td class="px-4 py-3.5 text-right tabular-nums">
                                    <a
                                        href="{{ route('members.index', ['project' => $project->key]) }}"
                                        title="View {{ $project->key }} members"
                                        class="inline-flex items-center gap-1 rounded-md px-2 py-0.5 text-xs font-medium text-primary transition-colors duration-150 hover:bg-blue-50 hover:underline focus:outline-none focus:ring-2 focus:ring-blue-200"
                                    >
                                        <i data-lucide="users" class="h-3.5 w-3.5" aria-hidden="true"></i>
                                        <span>{{ $project->memberships_count }}</span>
                                    </a>
                                </td>
                                <td class="px-4 py-3.5 text-right tabular-nums text-text-secondary">
                                    {{ $project->duration_weeks }} {{ $project->duration_weeks === 1 ? 'wk' : 'wks' }}
                                </td>
                                <td class="px-5 py-3.5 sm:px-6">
                                    <div class="flex items-center justify-end gap-1.5">
                                        <a
                                            href="{{ route('projects.show', $project) }}"
                                            title="View project"
                                            aria-label="View {{ $project->name }}"
                                            class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-border bg-surface text-text-secondary transition-colors duration-150 hover:bg-background hover:text-text-primary focus:outline-none focus:ring-2 focus:ring-blue-200"
                                        >
                                            <i data-lucide="eye" class="h-4 w-4" aria-hidden="true"></i>
                                        </a>

                                        @can('update', $project)
                                            <a
                                                href="{{ route('projects.edit', $project) }}"
                                                title="Edit project"
                                                aria-label="Edit {{ $project->name }}"
                                                class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-border bg-surface text-text-secondary transition-colors duration-150 hover:bg-background hover:text-primary focus:outline-none focus:ring-2 focus:ring-blue-200"
                                            >
                                                <i data-lucide="pencil" class="h-4 w-4" aria-hidden="true"></i>
                                            </a>
                                        @endcan

                                        @can('delete', $project)
                                            <button
                                                type="button"
                                                title="Delete project"
                                                aria-label="Delete {{ $project->name }}"
                                                x-data
                                                @click="$dispatch('prepare-delete-project', { url: @js(route('projects.destroy', $project)), key: @js($project->key), name: @js($project->name) }); $dispatch('open-modal', 'delete-project')"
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

            @if ($projects->hasPages())
                <div class="border-t border-border px-5 py-3.5 sm:px-6">
                    {{ $projects->links() }}
                </div>
            @endif
        @endif
    </x-card>
@endsection

@if ($user->isAdmin())
    @push('modals')
        <div
            x-data="{ deleteUrl: '', deleteKey: '', deleteName: '', deleting: false }"
            @prepare-delete-project.window="deleteUrl = $event.detail.url; deleteKey = $event.detail.key; deleteName = $event.detail.name; deleting = false;"
        >
            <x-modal name="delete-project" title="Delete Project" maxWidth="max-w-md">
                <p class="text-sm text-text-secondary">
                    Are you sure you want to permanently delete
                    <span class="font-semibold text-text-primary" x-text="deleteName"></span>
                    (<span class="font-semibold text-text-primary" x-text="deleteKey"></span>)?
                    This will also remove all associated project memberships. This action cannot be undone.
                </p>

                <x-slot:footer>
                    <x-button variant="secondary" @click="$dispatch('close-modal', 'delete-project')">
                        Cancel
                    </x-button>

                    <form method="POST" :action="deleteUrl" @submit="deleting = true">
                        @csrf
                        @method('DELETE')
                        <button
                            type="submit"
                            :disabled="deleting"
                            class="inline-flex items-center justify-center gap-2 rounded-lg bg-danger px-4 py-2 text-sm font-medium text-white transition-colors duration-150 hover:bg-red-700 focus:outline-none focus:ring-2 focus:ring-red-300 focus:ring-offset-1 disabled:cursor-not-allowed disabled:opacity-60"
                        >
                            <span x-show="!deleting">Delete Project</span>
                            <span x-show="deleting" x-cloak class="inline-flex items-center gap-1.5">
                                <i data-lucide="loader-2" class="h-4 w-4 animate-spin" aria-hidden="true"></i>
                                <span>Deleting...</span>
                            </span>
                        </button>
                    </form>
                </x-slot:footer>
            </x-modal>
        </div>
    @endpush
@endif
