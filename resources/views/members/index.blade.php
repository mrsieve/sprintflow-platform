@extends('layouts.app')

@php
    $breadcrumbs = $currentProject
        ? [
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'Members', 'url' => route('members.index')],
            ['label' => $currentProject->key.' - '.$currentProject->name],
        ]
        : [
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'Members'],
        ];

    $roleBadgeVariant = static fn (\App\Enums\UserRole $role): string => match ($role) {
        \App\Enums\UserRole::Admin => 'indigo',
        \App\Enums\UserRole::ProjectManager => 'primary',
        \App\Enums\UserRole::ProductOwner => 'info',
        \App\Enums\UserRole::Developer => 'success',
        \App\Enums\UserRole::QA => 'warning',
    };

    $canRemoveAny = $memberships->getCollection()->contains(
        static fn (\App\Models\ProjectMember $membership): bool => Gate::allows('delete', $membership)
    );
@endphp

@section('title', ($currentProject ? $currentProject->key.' Members' : 'Members').' - '.config('app.name', 'SprintFlow'))
@section('page-title', $currentProject ? $currentProject->key.' Members' : 'Members')
@section('page-subtitle')
    @if ($currentProject)
        Manage and review assigned team members for {{ $currentProject->name }}.
    @else
        View project memberships across your authorized workspace projects.
    @endif
@endsection

@section('page-actions')
    <div class="flex flex-wrap items-center gap-2.5">
        @if ($currentProject)
            <x-button variant="secondary" size="sm" :href="route('projects.show', $currentProject)">
                <i data-lucide="arrow-left" class="h-4 w-4" aria-hidden="true"></i>
                <span>View Project</span>
            </x-button>

            <x-button variant="secondary" size="sm" :href="route('members.index')">
                <i data-lucide="users" class="h-4 w-4" aria-hidden="true"></i>
                <span>All Projects</span>
            </x-button>

            @if ($canManageCurrentProject)
                <x-button
                    size="sm"
                    x-data
                    @click="$dispatch('open-modal', 'add-project-member')"
                >
                    <i data-lucide="user-plus" class="h-4 w-4" aria-hidden="true"></i>
                    <span>Add Member</span>
                </x-button>
            @endif
        @endif
    </div>
@endsection

@section('content')
    @error('member')
        <x-alert variant="error" class="mb-6" :dismissible="true">
            {{ $message }}
        </x-alert>
    @enderror

    {{-- Selected Project Summary and Leadership --}}
    @if ($currentProject)
        @php
            $profileVariant = match ($currentProject->profile) {
                \App\Enums\ProjectProfile::Formal => 'indigo',
                \App\Enums\ProjectProfile::Standard => 'primary',
                \App\Enums\ProjectProfile::Lite => 'success',
            };
            $statusVariant = match ($currentProject->status) {
                \App\Enums\ProjectStatus::Active => 'success',
                \App\Enums\ProjectStatus::Draft => 'warning',
            };
        @endphp

        <div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <x-stat-card
                label="Assigned Members"
                :value="$currentProject->memberships_count"
                :description="'Explicit members on '.$currentProject->key"
                icon="users"
                tone="indigo"
            />

            <x-stat-card
                label="Planned Team Size"
                :value="$currentProject->team_size"
                description="Target project team capacity"
                icon="folder-kanban"
                tone="primary"
            />

            <x-card padding="p-5" class="sm:col-span-2 lg:col-span-1">
                <p class="text-xs font-medium uppercase tracking-wide text-text-secondary">Project Context</p>
                <p class="mt-1 truncate text-base font-semibold text-text-primary">{{ $currentProject->name }}</p>
                <div class="mt-2.5 flex flex-wrap items-center gap-1.5">
                    <x-badge :variant="$statusVariant" size="sm" :dot="true">
                        {{ $currentProject->status->label() }}
                    </x-badge>
                    <x-badge :variant="$profileVariant" size="sm">
                        {{ $currentProject->profile->label() }} Profile
                    </x-badge>
                </div>
            </x-card>
        </div>

        <x-card title="Project Leadership" subtitle="Assigned project ownership roles (managed separately from memberships)" class="mb-6" padding="p-5">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div class="flex items-center gap-3 rounded-lg border border-border bg-background/60 p-3.5">
                    @if ($currentProject->manager)
                        <x-avatar :user="$currentProject->manager" size="md" tone="primary" />
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-semibold text-text-primary">{{ $currentProject->manager->name }}</p>
                            <p class="truncate text-xs text-text-secondary">{{ $currentProject->manager->email }}</p>
                            <div class="mt-1">
                                <x-badge :variant="$roleBadgeVariant($currentProject->manager->role)" size="sm">
                                    {{ $currentProject->manager->role->label() }}
                                </x-badge>
                            </div>
                        </div>
                    @endif
                </div>

                <div class="flex items-center gap-3 rounded-lg border border-border bg-background/60 p-3.5">
                    @if ($currentProject->productOwner)
                        <x-avatar :user="$currentProject->productOwner" size="md" tone="indigo" />
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-semibold text-text-primary">{{ $currentProject->productOwner->name }}</p>
                            <p class="truncate text-xs text-text-secondary">{{ $currentProject->productOwner->email }}</p>
                            <div class="mt-1">
                                <x-badge :variant="$roleBadgeVariant($currentProject->productOwner->role)" size="sm">
                                    {{ $currentProject->productOwner->role->label() }}
                                </x-badge>
                            </div>
                        </div>
                    @else
                        <div class="text-sm text-text-secondary">
                            <p class="font-medium text-text-primary">Product Owner</p>
                            <p class="mt-0.5 text-xs">No Product Owner assigned to this project.</p>
                        </div>
                    @endif
                </div>
            </div>

            @if (! $currentProject->supportsSprints())
                <x-alert variant="warning" class="mt-4 text-xs">
                    Lite projects hide the Sprints page and prevent sprint operations.
                </x-alert>
            @endif
        </x-card>
    @elseif ($accessibleProjects->isNotEmpty() && Gate::allows('manage-projects'))
        <x-alert variant="info" class="mb-6">
            Select a project from the header selector or click a project link below to add or manage its members.
        </x-alert>
    @endif

    {{-- Search and Role Filter Bar --}}
    <x-card padding="p-4 sm:p-5" class="mb-6">
        <form method="GET" action="{{ route('members.index') }}" class="grid grid-cols-1 gap-3 sm:grid-cols-12">
            @if ($currentProject)
                <input type="hidden" name="project" value="{{ $currentProject->key }}">
            @endif

            <div class="sm:col-span-6 lg:col-span-6">
                <label for="member-filter-search" class="sr-only">Search members</label>
                <div class="relative">
                    <i data-lucide="search" class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-text-secondary" aria-hidden="true"></i>
                    <input
                        id="member-filter-search"
                        name="search"
                        type="search"
                        value="{{ $filters['search'] }}"
                        placeholder="{{ $currentProject ? 'Search by name or email...' : 'Search by name, email, or project...' }}"
                        class="block w-full rounded-lg border border-border bg-surface py-2 pr-3 pl-9 text-sm text-text-primary placeholder:text-slate-400 focus:border-primary focus:outline-none focus:ring-2 focus:ring-blue-200"
                    >
                </div>
            </div>

            <div class="sm:col-span-4 lg:col-span-3">
                <label for="member-filter-role" class="sr-only">Filter by role</label>
                <select
                    id="member-filter-role"
                    name="role"
                    class="block w-full rounded-lg border border-border bg-surface px-3 py-2 text-sm text-text-primary focus:border-primary focus:outline-none focus:ring-2 focus:ring-blue-200"
                >
                    <option value="">All Roles</option>
                    @foreach ($roles as $role)
                        <option value="{{ $role->value }}" @selected($filters['role'] === $role->value)>
                            {{ $role->label() }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="flex items-center gap-2 sm:col-span-2 lg:col-span-3 lg:justify-end">
                <x-button type="submit" size="md" class="flex-1 lg:flex-none">
                    <i data-lucide="filter" class="h-4 w-4" aria-hidden="true"></i>
                    <span>Apply</span>
                </x-button>

                @if ($hasActiveFilters)
                    <x-button
                        variant="secondary"
                        size="md"
                        :href="$currentProject ? route('members.index', ['project' => $currentProject->key]) : route('members.index')"
                        title="Clear filters"
                        aria-label="Clear filters"
                    >
                        <i data-lucide="rotate-ccw" class="h-4 w-4" aria-hidden="true"></i>
                    </x-button>
                @endif
            </div>

            <div class="border-t border-border pt-3 sm:col-span-12">
                <p class="text-xs text-text-secondary">
                    Showing <span class="font-semibold tabular-nums text-text-primary">{{ $memberships->count() }}</span>
                    of <span class="font-semibold tabular-nums text-text-primary">{{ $memberships->total() }}</span>
                    {{ $memberships->total() === 1 ? 'membership' : 'memberships' }}
                </p>
            </div>
        </form>
    </x-card>

    {{-- Members Table --}}
    <x-card padding="p-0">
        @if ($memberships->isEmpty())
            @if ($hasActiveFilters)
                <x-empty-state
                    icon="search"
                    title="No matching members"
                    description="No project members match your current search or role filter."
                >
                    <x-slot:action>
                        <x-button
                            variant="secondary"
                            :href="$currentProject ? route('members.index', ['project' => $currentProject->key]) : route('members.index')"
                        >
                            <i data-lucide="rotate-ccw" class="h-4 w-4" aria-hidden="true"></i>
                            <span>Clear Filters</span>
                        </x-button>
                    </x-slot:action>
                </x-empty-state>
            @elseif ($currentProject)
                <x-empty-state
                    icon="users"
                    title="No members assigned yet"
                    :description="$canManageCurrentProject
                        ? 'Add active users to '.$currentProject->key.' so they can collaborate and access this project.'
                        : 'No members have been explicitly assigned to '.$currentProject->key.' yet.'"
                >
                    @if ($canManageCurrentProject)
                        <x-slot:action>
                            <x-button
                                x-data
                                @click="$dispatch('open-modal', 'add-project-member')"
                            >
                                <i data-lucide="user-plus" class="h-4 w-4" aria-hidden="true"></i>
                                <span>Add Member</span>
                            </x-button>
                        </x-slot:action>
                    @endif
                </x-empty-state>
            @else
                <x-empty-state
                    icon="users"
                    title="No project memberships to display"
                    :description="$accessibleProjects->isEmpty()
                        ? 'You are not assigned to any projects yet. Contact a Project Manager or Admin for access.'
                        : 'No members have been explicitly assigned to your accessible projects yet.'"
                />
            @endif
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-border text-left text-sm">
                    <thead class="bg-background/80 text-xs font-semibold uppercase tracking-wide text-text-secondary">
                        <tr>
                            <th scope="col" class="px-5 py-3 sm:px-6">Member</th>
                            <th scope="col" class="px-4 py-3">Role</th>
                            @if (! $currentProject)
                                <th scope="col" class="px-4 py-3">Project</th>
                            @endif
                            <th scope="col" class="px-4 py-3">Added By</th>
                            <th scope="col" class="px-4 py-3">Joined</th>
                            @if ($canRemoveAny)
                                <th scope="col" class="px-5 py-3 text-right sm:px-6">Actions</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border bg-surface">
                        @foreach ($memberships as $membership)
                            @php
                                $memberUser = $membership->user;
                                $memberProject = $membership->project;
                            @endphp
                            <tr class="transition-colors duration-150 hover:bg-background/60">
                                <td class="px-5 py-3.5 sm:px-6">
                                    @if ($memberUser)
                                        <div class="flex items-center gap-3">
                                            <x-avatar :user="$memberUser" size="md" tone="primary" />
                                            <div class="min-w-0">
                                                <div class="flex flex-wrap items-center gap-1.5">
                                                    <span class="truncate font-semibold text-text-primary">{{ $memberUser->name }}</span>
                                                    @if (! $memberUser->is_active)
                                                        <x-badge variant="danger" size="sm">Inactive</x-badge>
                                                    @endif
                                                </div>
                                                <span class="block truncate text-xs text-text-secondary">{{ $memberUser->email }}</span>
                                            </div>
                                        </div>
                                    @endif
                                </td>
                                <td class="px-4 py-3.5">
                                    @if ($memberUser)
                                        <x-badge :variant="$roleBadgeVariant($memberUser->role)" size="sm">
                                            {{ $memberUser->role->label() }}
                                        </x-badge>
                                    @endif
                                </td>
                                @if (! $currentProject)
                                    <td class="px-4 py-3.5">
                                        @if ($memberProject)
                                            <a
                                                href="{{ route('members.index', ['project' => $memberProject->key]) }}"
                                                class="group block focus:outline-none"
                                            >
                                                <span class="block font-medium text-text-primary transition-colors duration-150 group-hover:text-primary group-focus:text-primary">
                                                    {{ $memberProject->name }}
                                                </span>
                                                <span class="block text-xs text-text-secondary">{{ $memberProject->key }}</span>
                                            </a>
                                        @endif
                                    </td>
                                @endif
                                <td class="px-4 py-3.5 text-xs text-text-secondary">
                                    {{ $membership->addedBy?->name ?? 'System' }}
                                </td>
                                <td class="px-4 py-3.5 text-xs tabular-nums text-text-secondary">
                                    {{ $membership->joined_at ? $membership->joined_at->format('Y-m-d') : 'N/A' }}
                                </td>
                                @if ($canRemoveAny)
                                    <td class="px-5 py-3.5 text-right sm:px-6">
                                        @can('delete', $membership)
                                            <button
                                                type="button"
                                                title="Remove member"
                                                aria-label="Remove {{ $memberUser?->name }} from {{ $memberProject?->key }}"
                                                x-data
                                                @click="$dispatch('prepare-remove-member', {
                                                    url: @js(route('projects.members.destroy', [$memberProject, $membership])),
                                                    name: @js($memberUser?->name ?? 'Member'),
                                                    email: @js($memberUser?->email ?? ''),
                                                    projectKey: @js($memberProject?->key ?? '')
                                                }); $dispatch('open-modal', 'remove-project-member')"
                                                class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-border bg-surface text-text-secondary transition-colors duration-150 hover:border-red-200 hover:bg-red-50 hover:text-danger focus:outline-none focus:ring-2 focus:ring-red-200"
                                            >
                                                <i data-lucide="user-minus" class="h-4 w-4" aria-hidden="true"></i>
                                            </button>
                                        @endcan
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($memberships->hasPages())
                <div class="border-t border-border px-5 py-3.5 sm:px-6">
                    {{ $memberships->links() }}
                </div>
            @endif
        @endif
    </x-card>
@endsection

@if ($currentProject && $canManageCurrentProject)
    @push('modals')
        @include('members.partials.add-member-modal', [
            'project' => $currentProject,
            'eligibleUsers' => $eligibleUsers,
            'returnTo' => 'members',
        ])
    @endpush
@endif

@if ($canRemoveAny)
    @push('modals')
        @include('members.partials.remove-member-modal', ['returnTo' => 'members'])
    @endpush
@endif
