@extends('layouts.app')

@php
    $pageTitle = $currentProject ? $currentProject->name : 'Dashboard';
    $breadcrumbs = $currentProject
        ? [
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => $currentProject->key.' - '.$currentProject->name],
        ]
        : [
            ['label' => 'Dashboard'],
        ];

    $roleVariant = match ($user->role) {
        \App\Enums\UserRole::Admin => 'indigo',
        \App\Enums\UserRole::ProjectManager => 'primary',
        \App\Enums\UserRole::ProductOwner => 'info',
        \App\Enums\UserRole::Developer => 'success',
        \App\Enums\UserRole::QA => 'warning',
    };
@endphp

@section('title', $pageTitle.' - '.config('app.name', 'SprintFlow'))

@section('page-title', $currentProject ? $currentProject->name.' Overview' : 'Dashboard')

@section('page-subtitle')
    @if ($currentProject)
        Viewing {{ $currentProject->key }} ({{ $currentProject->profile->label() }} profile, {{ $currentProject->status->label() }} status).
    @else
        Welcome back, {{ $user->name }}. Here is an overview of your authorized projects.
    @endif
@endsection

@if ($currentProject)
    @section('page-actions')
        <x-button variant="secondary" size="sm" :href="route('dashboard')">
            <i data-lucide="x" class="h-3.5 w-3.5" aria-hidden="true"></i>
            <span>Show all projects</span>
        </x-button>
    @endsection
@endif

@section('content')
    {{-- KPI Summary Grid (Real Database Totals Only) --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 sm:gap-5 xl:grid-cols-4">
        <x-stat-card
            :label="$currentProject ? 'Project Scope' : 'Total Projects'"
            :value="$stats['total_projects']"
            :description="$currentProject ? 'Filtered to '.$currentProject->key : 'Projects you can access'"
            icon="folder-kanban"
            tone="primary"
        />

        <x-stat-card
            label="Active Projects"
            :value="$stats['active_projects']"
            description="Currently active in workspace"
            icon="folder-check"
            tone="success"
        />

        <x-stat-card
            label="Draft Projects"
            :value="$stats['draft_projects']"
            description="Awaiting activation"
            icon="file-text"
            tone="warning"
        />

        <x-stat-card
            label="Assigned Members"
            :value="$stats['assigned_members']"
            :description="$currentProject ? 'Members assigned to '.$currentProject->key : 'Distinct users across accessible projects'"
            icon="users"
            tone="indigo"
        />
    </div>

    {{-- Main Dashboard Grid --}}
    <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-3">
        {{-- Recent Projects Table --}}
        <x-card
            class="lg:col-span-2"
            title="Recent Projects"
            :subtitle="$currentProject ? 'Details for selected project' : 'Latest authorized projects in your workspace'"
            padding="p-0"
        >
            @if ($recentProjects->isEmpty())
                <x-empty-state
                    icon="folder-open"
                    title="No projects to display"
                    :description="Gate::allows('create-projects')
                        ? 'No projects have been created yet. Projects you create or manage will appear here.'
                        : 'You are not assigned to any projects yet. Contact a Project Manager or Admin to be added.'"
                />
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-border text-left text-sm">
                        <thead class="bg-background/80 text-xs font-semibold uppercase tracking-wide text-text-secondary">
                            <tr>
                                <th scope="col" class="px-5 py-3 sm:px-6">Project</th>
                                <th scope="col" class="px-4 py-3">Profile</th>
                                <th scope="col" class="px-4 py-3">Status</th>
                                <th scope="col" class="px-4 py-3 text-right">Team</th>
                                <th scope="col" class="px-4 py-3 text-right">Duration</th>
                                <th scope="col" class="px-5 py-3 text-right sm:px-6">Members</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border bg-surface">
                            @foreach ($recentProjects as $project)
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
                                @endphp
                                <tr class="transition-colors duration-150 hover:bg-background/60">
                                    <td class="px-5 py-3.5 sm:px-6">
                                        <a
                                            href="{{ route('dashboard', ['project' => $project->key]) }}"
                                            class="group block focus:outline-none"
                                        >
                                            <span class="block font-semibold text-text-primary transition-colors duration-150 group-hover:text-primary group-focus:text-primary">
                                                {{ $project->name }}
                                            </span>
                                            <span class="mt-0.5 block text-xs text-text-secondary">
                                                {{ $project->key }}
                                                @if ($project->manager)
                                                    | Manager: {{ $project->manager->name }}
                                                @endif
                                            </span>
                                        </a>
                                    </td>
                                    <td class="px-4 py-3.5">
                                        <x-badge :variant="$profileVariant" size="sm">
                                            {{ $project->profile->label() }}
                                        </x-badge>
                                    </td>
                                    <td class="px-4 py-3.5">
                                        <x-badge :variant="$statusVariant" size="sm" :dot="true">
                                            {{ $project->status->label() }}
                                        </x-badge>
                                    </td>
                                    <td class="px-4 py-3.5 text-right tabular-nums text-text-secondary">
                                        {{ $project->team_size }}
                                    </td>
                                    <td class="px-4 py-3.5 text-right tabular-nums text-text-secondary">
                                        {{ $project->duration_weeks }} {{ $project->duration_weeks === 1 ? 'wk' : 'wks' }}
                                    </td>
                                    <td class="px-5 py-3.5 text-right tabular-nums font-medium text-text-primary sm:px-6">
                                        <a
                                            href="{{ route('members.index', ['project' => $project->key]) }}"
                                            class="text-primary hover:underline"
                                        >
                                            {{ $project->memberships_count }}
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-card>

        {{-- Right Sidebar Column --}}
        <div class="space-y-6">
            {{-- Projects by Profile Breakdown --}}
            <x-card
                title="Projects by Profile"
                subtitle="Distribution across authorized scope"
            >
                <div class="space-y-4">
                    @foreach ($profileBreakdown as $entry)
                        <div>
                            <div class="flex items-center justify-between text-sm">
                                <span class="font-medium text-text-primary">{{ $entry['label'] }}</span>
                                <span class="tabular-nums text-xs text-text-secondary">
                                    {{ $entry['count'] }} ({{ $entry['percentage'] }}%)
                                </span>
                            </div>
                            <div class="mt-2 h-2 w-full overflow-hidden rounded-full bg-slate-100">
                                <div
                                    class="h-full rounded-full {{ $entry['bar_class'] }} transition-all duration-200"
                                    style="width: {{ $entry['percentage'] }}%"
                                    role="progressbar"
                                    aria-label="{{ $entry['label'] }} projects"
                                    aria-valuenow="{{ $entry['percentage'] }}"
                                    aria-valuemin="0"
                                    aria-valuemax="100"
                                ></div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </x-card>

            {{-- Workspace Access Card --}}
            <x-card title="Workspace Access" subtitle="Your active account and permissions">
                <div class="flex items-center gap-3">
                    <x-avatar :user="$user" size="lg" tone="primary" />
                    <div class="min-w-0">
                        <p class="truncate text-sm font-semibold text-text-primary">{{ $user->name }}</p>
                        <p class="truncate text-xs text-text-secondary">{{ $user->email }}</p>
                        <div class="mt-1.5">
                            <x-badge :variant="$roleVariant" size="sm">
                                {{ $user->role->label() }}
                            </x-badge>
                        </div>
                    </div>
                </div>

                <dl class="mt-4 space-y-2 border-t border-border pt-4 text-xs">
                    <div class="flex items-center justify-between gap-2">
                        <dt class="text-text-secondary">Create projects</dt>
                        <dd class="font-medium {{ Gate::allows('create-projects') ? 'text-success' : 'text-text-secondary' }}">
                            {{ Gate::allows('create-projects') ? 'Allowed' : 'Restricted' }}
                        </dd>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <dt class="text-text-secondary">Manage sprints</dt>
                        <dd class="font-medium {{ Gate::allows('manage-sprints') ? 'text-success' : 'text-text-secondary' }}">
                            {{ Gate::allows('manage-sprints') ? 'Allowed (non-Lite)' : 'Restricted' }}
                        </dd>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <dt class="text-text-secondary">Manage users</dt>
                        <dd class="font-medium {{ Gate::allows('manage-users') ? 'text-success' : 'text-text-secondary' }}">
                            {{ Gate::allows('manage-users') ? 'Allowed' : 'Restricted' }}
                        </dd>
                    </div>
                </dl>
            </x-card>
        </div>
    </div>
@endsection
