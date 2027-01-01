@extends('layouts.app')

@php
    $breadcrumbs = [
        ['label' => 'Dashboard', 'url' => route('dashboard')],
        ['label' => 'Projects', 'url' => route('projects.index')],
        ['label' => $project->key.' - '.$project->name],
    ];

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

    $suggestedVariant = match ($project->suggested_profile) {
        \App\Enums\ProjectProfile::Formal => 'indigo',
        \App\Enums\ProjectProfile::Standard => 'primary',
        \App\Enums\ProjectProfile::Lite => 'success',
    };

    $evaluatedVariant = match ($profileEvaluation['profile']) {
        \App\Enums\ProjectProfile::Formal => 'indigo',
        \App\Enums\ProjectProfile::Standard => 'primary',
        \App\Enums\ProjectProfile::Lite => 'success',
    };

    $isProfileOverridden = $project->profile !== $project->suggested_profile;
    $hasStoredSuggestionDrift = $project->suggested_profile !== $profileEvaluation['profile'];
@endphp

@section('title', $project->key.' - '.$project->name.' - '.config('app.name', 'SprintFlow'))

@section('page-header')
    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
                <span class="rounded-md bg-slate-100 px-2 py-0.5 text-xs font-semibold tracking-wide text-text-primary">
                    {{ $project->key }}
                </span>
                <x-badge :variant="$statusVariant" size="sm" :dot="true">
                    {{ $project->status->label() }}
                </x-badge>
                <x-badge :variant="$profileVariant" size="sm">
                    {{ $project->profile->label() }} Profile
                </x-badge>
                <x-badge :variant="$criticalityVariant" size="sm">
                    {{ $project->criticality->label() }} Criticality
                </x-badge>
            </div>
            <h1 class="mt-2.5 text-[26px] font-bold leading-tight tracking-tight text-text-primary sm:text-[28px]">
                {{ $project->name }}
            </h1>
        </div>

        <div class="flex shrink-0 flex-wrap items-center gap-2.5">
            <x-button variant="secondary" size="sm" :href="route('projects.index')">
                <i data-lucide="arrow-left" class="h-4 w-4" aria-hidden="true"></i>
                <span>Back to Projects</span>
            </x-button>

            @can('activate', $project)
                <x-button
                    variant="secondary"
                    size="sm"
                    x-data
                    @click="$dispatch('open-modal', 'activate-project')"
                    class="border-green-200 bg-green-50 text-green-700 hover:bg-green-100 focus:ring-green-200"
                >
                    <i data-lucide="rocket" class="h-4 w-4" aria-hidden="true"></i>
                    <span>Activate Project</span>
                </x-button>
            @endcan

            @can('update', $project)
                <x-button size="sm" :href="route('projects.edit', $project)">
                    <i data-lucide="pencil" class="h-4 w-4" aria-hidden="true"></i>
                    <span>Edit Project</span>
                </x-button>
            @endcan

            @can('delete', $project)
                <x-button
                    variant="danger"
                    size="sm"
                    x-data
                    @click="$dispatch('open-modal', 'delete-project-detail')"
                >
                    <i data-lucide="trash-2" class="h-4 w-4" aria-hidden="true"></i>
                    <span>Delete</span>
                </x-button>
            @endcan
        </div>
    </div>
@endsection

@section('content')
    @error('activation')
        <x-alert variant="error" class="mb-6" :dismissible="true">
            {{ $message }}
        </x-alert>
    @enderror

    @error('member')
        <x-alert variant="error" class="mb-6" :dismissible="true">
            {{ $message }}
        </x-alert>
    @enderror

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        {{-- Main Details Column --}}
        <div class="space-y-6 lg:col-span-2">
            <x-card title="Objective and Description" subtitle="Project purpose and background">
                <div class="space-y-5">
                    <div>
                        <h3 class="text-xs font-semibold uppercase tracking-wide text-text-secondary">Objective</h3>
                        <p class="mt-1.5 whitespace-pre-line text-sm leading-relaxed text-text-primary">{{ $project->objective }}</p>
                    </div>

                    <div class="border-t border-border pt-4">
                        <h3 class="text-xs font-semibold uppercase tracking-wide text-text-secondary">Description</h3>
                        @if ($project->description)
                            <p class="mt-1.5 whitespace-pre-line text-sm leading-relaxed text-text-primary">{{ $project->description }}</p>
                        @else
                            <p class="mt-1.5 text-sm italic text-text-secondary">No additional description provided.</p>
                        @endif
                    </div>
                </div>
            </x-card>

            <x-card title="Planning and Schedule" subtitle="Planned team sizing and timeline">
                <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div class="rounded-lg border border-border bg-background/60 p-4">
                        <dt class="text-xs font-medium uppercase tracking-wide text-text-secondary">Team Size</dt>
                        <dd class="mt-1 text-xl font-bold tabular-nums text-text-primary">
                            {{ $project->team_size }}
                            <span class="text-xs font-normal text-text-secondary">{{ $project->team_size === 1 ? 'member' : 'members' }}</span>
                        </dd>
                    </div>

                    <div class="rounded-lg border border-border bg-background/60 p-4">
                        <dt class="text-xs font-medium uppercase tracking-wide text-text-secondary">Duration</dt>
                        <dd class="mt-1 text-xl font-bold tabular-nums text-text-primary">
                            {{ $project->duration_weeks }}
                            <span class="text-xs font-normal text-text-secondary">{{ $project->duration_weeks === 1 ? 'week' : 'weeks' }}</span>
                        </dd>
                    </div>

                    <div class="rounded-lg border border-border bg-background/60 p-4">
                        <dt class="flex items-center gap-1.5 text-xs font-medium uppercase tracking-wide text-text-secondary">
                            <i data-lucide="calendar" class="h-3.5 w-3.5" aria-hidden="true"></i>
                            Start Date
                        </dt>
                        <dd class="mt-1 text-sm font-semibold text-text-primary">
                            {{ $project->start_date ? $project->start_date->format('Y-m-d') : 'Not set' }}
                        </dd>
                    </div>

                    <div class="rounded-lg border border-border bg-background/60 p-4">
                        <dt class="flex items-center gap-1.5 text-xs font-medium uppercase tracking-wide text-text-secondary">
                            <i data-lucide="calendar" class="h-3.5 w-3.5" aria-hidden="true"></i>
                            End Date
                        </dt>
                        <dd class="mt-1 text-sm font-semibold text-text-primary">
                            {{ $project->end_date ? $project->end_date->format('Y-m-d') : 'Not set' }}
                        </dd>
                    </div>
                </dl>
            </x-card>

            <x-card title="Project Attributes" subtitle="Delivery characteristics and profile recommendation">
                @can('overrideProfile', $project)
                    <x-slot:actions>
                        <x-button
                            variant="secondary"
                            size="sm"
                            x-data
                            @click="$dispatch('open-modal', 'override-project-profile')"
                        >
                            <i data-lucide="sliders-horizontal" class="h-4 w-4" aria-hidden="true"></i>
                            <span>Change Profile</span>
                        </x-button>
                    </x-slot:actions>
                @endcan

                <dl class="divide-y divide-border text-sm">
                    <div class="flex items-center justify-between gap-4 py-3 first:pt-0">
                        <dt class="flex items-center gap-2 text-text-secondary">
                            <i data-lucide="shield-alert" class="h-4 w-4" aria-hidden="true"></i>
                            <span>Criticality</span>
                        </dt>
                        <dd>
                            <x-badge :variant="$criticalityVariant" size="sm">
                                {{ $project->criticality->label() }}
                            </x-badge>
                        </dd>
                    </div>

                    <div class="flex items-center justify-between gap-4 py-3">
                        <dt class="flex items-center gap-2 text-text-secondary">
                            <i data-lucide="building-2" class="h-4 w-4" aria-hidden="true"></i>
                            <span>External Customer</span>
                        </dt>
                        <dd class="font-medium text-text-primary">
                            {{ $project->has_external_customer ? 'Yes' : 'No' }}
                        </dd>
                    </div>

                    <div class="flex items-center justify-between gap-4 py-3">
                        <dt class="flex items-center gap-2 text-text-secondary">
                            <i data-lucide="file-signature" class="h-4 w-4" aria-hidden="true"></i>
                            <span>Requires Contract</span>
                        </dt>
                        <dd class="font-medium text-text-primary">
                            {{ $project->requires_contract ? 'Yes' : 'No' }}
                        </dd>
                    </div>

                    <div class="flex items-center justify-between gap-4 py-3">
                        <dt class="flex items-center gap-2 text-text-secondary">
                            <i data-lucide="sliders-horizontal" class="h-4 w-4" aria-hidden="true"></i>
                            <span>Current Profile</span>
                        </dt>
                        <dd class="flex flex-wrap items-center justify-end gap-1.5">
                            <x-badge :variant="$profileVariant" size="sm">
                                {{ $project->profile->label() }}
                            </x-badge>
                            @if ($isProfileOverridden)
                                <x-badge variant="warning" size="sm">
                                    Overridden
                                </x-badge>
                            @endif
                        </dd>
                    </div>

                    <div class="flex items-center justify-between gap-4 py-3 last:pb-0">
                        <dt class="text-text-secondary">Suggested Profile</dt>
                        <dd>
                            <x-badge :variant="$suggestedVariant" size="sm">
                                {{ $project->suggested_profile->label() }}
                            </x-badge>
                        </dd>
                    </div>
                </dl>

                @if ($hasStoredSuggestionDrift)
                    <x-alert variant="info" class="mt-4 text-xs">
                        Based on current project attributes, the recommended profile is <strong>{{ $profileEvaluation['label'] }}</strong>. Existing saved values are preserved until updated.
                    </x-alert>
                @endif

                <div class="mt-4 rounded-lg border border-border bg-background/60 p-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="text-xs font-semibold uppercase tracking-wide text-text-secondary">
                            Recommendation Explanation
                        </p>
                        <x-badge :variant="$evaluatedVariant" size="sm">
                            {{ $profileEvaluation['label'] }}
                        </x-badge>
                    </div>
                    <p class="mt-1.5 text-sm text-text-primary">{{ $profileEvaluation['summary'] }}</p>
                    <ul class="mt-2 space-y-1 text-xs text-text-secondary">
                        @foreach ($profileEvaluation['reasons'] as $reason)
                            <li class="flex items-start gap-2">
                                <span class="mt-1.5 h-1.5 w-1.5 shrink-0 rounded-full bg-slate-400" aria-hidden="true"></span>
                                <span>{{ $reason }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>

                @if ($project->profile_override_reason)
                    <div class="mt-4 rounded-lg border border-amber-200 bg-amber-50/70 p-3.5 text-sm">
                        <p class="text-xs font-semibold uppercase tracking-wide text-amber-800">Override Reason</p>
                        <p class="mt-1 whitespace-pre-line text-amber-950">{{ $project->profile_override_reason }}</p>
                    </div>
                @endif

                @if (! $project->supportsSprints())
                    <x-alert variant="warning" class="mt-4 text-xs">
                        Lite projects hide the Sprints page and prevent sprint operations.
                    </x-alert>
                @endif
            </x-card>
        </div>

        {{-- Right Sidebar Column --}}
        <div class="space-y-6">
            <x-card title="Ownership and Status" subtitle="Assigned leads and lifecycle state">
                <div class="space-y-4">
                    <div>
                        <p class="text-xs font-medium uppercase tracking-wide text-text-secondary">Project Manager</p>
                        @if ($project->manager)
                            <div class="mt-2 flex items-center gap-2.5">
                                <x-avatar :user="$project->manager" size="md" tone="primary" />
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-semibold text-text-primary">{{ $project->manager->name }}</p>
                                    <p class="truncate text-xs text-text-secondary">{{ $project->manager->email }}</p>
                                </div>
                            </div>
                        @endif
                    </div>

                    <div class="border-t border-border pt-4">
                        <p class="text-xs font-medium uppercase tracking-wide text-text-secondary">Product Owner</p>
                        @if ($project->productOwner)
                            <div class="mt-2 flex items-center gap-2.5">
                                <x-avatar :user="$project->productOwner" size="md" tone="indigo" />
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-semibold text-text-primary">{{ $project->productOwner->name }}</p>
                                    <p class="truncate text-xs text-text-secondary">{{ $project->productOwner->email }}</p>
                                </div>
                            </div>
                        @else
                            <p class="mt-1.5 text-sm text-text-secondary">Unassigned</p>
                        @endif
                    </div>

                    <dl class="space-y-2.5 border-t border-border pt-4 text-xs">
                        <div class="flex items-center justify-between gap-2">
                            <dt class="text-text-secondary">Status</dt>
                            <dd>
                                <x-badge :variant="$statusVariant" size="sm" :dot="true">
                                    {{ $project->status->label() }}
                                </x-badge>
                            </dd>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <dt class="text-text-secondary">Activated</dt>
                            <dd class="font-medium text-text-primary">
                                {{ $project->activated_at ? $project->activated_at->format('Y-m-d H:i') : 'Awaiting activation' }}
                            </dd>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <dt class="text-text-secondary">Assigned Members</dt>
                            <dd class="font-medium tabular-nums text-text-primary">
                                <a
                                    href="{{ route('members.index', ['project' => $project->key]) }}"
                                    class="text-primary hover:underline"
                                >
                                    {{ $project->memberships_count }}
                                </a>
                            </dd>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <dt class="text-text-secondary">Created By</dt>
                            <dd class="font-medium text-text-primary">{{ $project->creator?->name ?? 'Unknown' }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <dt class="text-text-secondary">Created At</dt>
                            <dd class="font-medium tabular-nums text-text-primary">{{ $project->created_at?->format('Y-m-d H:i') }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <dt class="text-text-secondary">Last Updated</dt>
                            <dd class="font-medium tabular-nums text-text-primary">{{ $project->updated_at?->format('Y-m-d H:i') }}</dd>
                        </div>
                    </dl>
                </div>
            </x-card>

            @php
                $canManageProjectMembers = Gate::allows('manageMembers', $project);
                $memberRoleVariant = static fn (\App\Enums\UserRole $role): string => match ($role) {
                    \App\Enums\UserRole::Admin => 'indigo',
                    \App\Enums\UserRole::ProjectManager => 'primary',
                    \App\Enums\UserRole::ProductOwner => 'info',
                    \App\Enums\UserRole::Developer => 'success',
                    \App\Enums\UserRole::QA => 'warning',
                };
            @endphp
            <x-card title="Project Members" :subtitle="$project->memberships_count.' assigned (planned team size: '.$project->team_size.')'">
                @can('manageMembers', $project)
                    <x-slot:actions>
                        <x-button
                            variant="secondary"
                            size="sm"
                            x-data
                            @click="$dispatch('open-modal', 'add-project-member')"
                        >
                            <i data-lucide="user-plus" class="h-4 w-4" aria-hidden="true"></i>
                            <span>Add</span>
                        </x-button>
                    </x-slot:actions>
                @endcan

                @if ($projectMembers->isEmpty())
                    <div class="rounded-lg border border-dashed border-border bg-background/50 px-4 py-5 text-center">
                        <p class="text-sm font-medium text-text-primary">No members assigned yet</p>
                        <p class="mt-1 text-xs text-text-secondary">
                            Explicit project memberships will appear here.
                        </p>
                    </div>
                @else
                    <ul class="divide-y divide-border">
                        @foreach ($projectMembers as $membership)
                            @php $memberUser = $membership->user; @endphp
                            @if ($memberUser)
                                <li class="flex items-center justify-between gap-2.5 py-2.5 first:pt-0 last:pb-0">
                                    <div class="flex min-w-0 items-center gap-2.5">
                                        <x-avatar :user="$memberUser" size="sm" tone="primary" />
                                        <div class="min-w-0">
                                            <p class="truncate text-sm font-medium text-text-primary">{{ $memberUser->name }}</p>
                                            <p class="truncate text-xs text-text-secondary">{{ $memberUser->email }}</p>
                                        </div>
                                    </div>
                                    <div class="flex shrink-0 items-center gap-1.5">
                                        <x-badge :variant="$memberRoleVariant($memberUser->role)" size="sm">
                                            {{ $memberUser->role->label() }}
                                        </x-badge>
                                        @can('delete', $membership)
                                            <button
                                                type="button"
                                                title="Remove member"
                                                aria-label="Remove {{ $memberUser->name }} from {{ $project->key }}"
                                                x-data
                                                @click="$dispatch('prepare-remove-member', {
                                                    url: @js(route('projects.members.destroy', [$project, $membership])),
                                                    name: @js($memberUser->name),
                                                    email: @js($memberUser->email),
                                                    projectKey: @js($project->key)
                                                }); $dispatch('open-modal', 'remove-project-member')"
                                                class="inline-flex h-7 w-7 items-center justify-center rounded-lg border border-border bg-surface text-text-secondary transition-colors duration-150 hover:border-red-200 hover:bg-red-50 hover:text-danger focus:outline-none focus:ring-2 focus:ring-red-200"
                                            >
                                                <i data-lucide="user-minus" class="h-3.5 w-3.5" aria-hidden="true"></i>
                                            </button>
                                        @endcan
                                    </div>
                                </li>
                            @endif
                        @endforeach
                    </ul>
                @endif

                <div class="mt-4 border-t border-border pt-3.5">
                    <x-button variant="secondary" size="sm" :href="route('members.index', ['project' => $project->key])" class="w-full">
                        <i data-lucide="users" class="h-4 w-4" aria-hidden="true"></i>
                        <span>{{ $project->memberships_count > 6 ? 'View All Members ('.$project->memberships_count.')' : 'Manage Members' }}</span>
                    </x-button>
                </div>
            </x-card>

            <x-card title="Work Items" :subtitle="$workItemSummary['total'].' total '.($workItemSummary['total'] === 1 ? 'item' : 'items').' in '.$project->key">
                @can('create', [\App\Models\WorkItem::class, $project])
                    <x-slot:actions>
                        <x-button variant="secondary" size="sm" :href="route('projects.work-items.create', $project)">
                            <i data-lucide="plus" class="h-4 w-4" aria-hidden="true"></i>
                            <span>New Item</span>
                        </x-button>
                    </x-slot:actions>
                @endcan

                <dl class="mb-4 grid grid-cols-4 gap-2 text-center text-xs">
                    <div class="rounded-lg border border-border bg-background/60 py-2">
                        <dt class="text-[11px] text-text-secondary">Epics</dt>
                        <dd class="mt-0.5 font-semibold tabular-nums text-text-primary">{{ $workItemSummary['epics'] }}</dd>
                    </div>
                    <div class="rounded-lg border border-border bg-background/60 py-2">
                        <dt class="text-[11px] text-text-secondary">Stories</dt>
                        <dd class="mt-0.5 font-semibold tabular-nums text-text-primary">{{ $workItemSummary['stories'] }}</dd>
                    </div>
                    <div class="rounded-lg border border-border bg-background/60 py-2">
                        <dt class="text-[11px] text-text-secondary">Tasks</dt>
                        <dd class="mt-0.5 font-semibold tabular-nums text-text-primary">{{ $workItemSummary['tasks'] }}</dd>
                    </div>
                    <div class="rounded-lg border border-border bg-background/60 py-2">
                        <dt class="text-[11px] text-text-secondary">Bugs</dt>
                        <dd class="mt-0.5 font-semibold tabular-nums text-text-primary">{{ $workItemSummary['bugs'] }}</dd>
                    </div>
                </dl>

                @if ($recentWorkItems->isEmpty())
                    <div class="rounded-lg border border-dashed border-border bg-background/50 px-4 py-5 text-center">
                        <p class="text-sm font-medium text-text-primary">No work items yet</p>
                        <p class="mt-1 text-xs text-text-secondary">
                            Track Epics, Stories, Tasks, and Bugs for {{ $project->key }}.
                        </p>
                    </div>
                @else
                    <ul class="divide-y divide-border">
                        @foreach ($recentWorkItems as $recentItem)
                            <li class="py-2.5 first:pt-0 last:pb-0">
                                <a
                                    href="{{ route('projects.work-items.show', [$project, $recentItem]) }}"
                                    class="group flex items-center justify-between gap-2 focus:outline-none"
                                >
                                    <div class="min-w-0">
                                        <span class="text-[11px] font-semibold text-text-secondary">{{ $recentItem->item_key }}</span>
                                        <span class="block truncate text-sm font-medium text-text-primary transition-colors duration-150 group-hover:text-primary">
                                            {{ $recentItem->title }}
                                        </span>
                                    </div>
                                    <x-work-item.type-badge :type="$recentItem->type" />
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif

                <div class="mt-4 flex flex-wrap gap-2 border-t border-border pt-3.5">
                    <x-button variant="secondary" size="sm" :href="route('backlog.index', ['project' => $project->key])" class="flex-1 whitespace-nowrap">
                        <i data-lucide="list-todo" class="h-4 w-4" aria-hidden="true"></i>
                        <span>Backlog</span>
                    </x-button>
                    <x-button variant="secondary" size="sm" :href="route('board.index', ['project' => $project->key])" class="flex-1 whitespace-nowrap">
                        <i data-lucide="kanban" class="h-4 w-4" aria-hidden="true"></i>
                        <span>Board</span>
                    </x-button>
                    <x-button variant="secondary" size="sm" :href="route('projects.work-items.index', $project)" class="w-full whitespace-nowrap">
                        <i data-lucide="list-checks" class="h-4 w-4" aria-hidden="true"></i>
                        <span>{{ $workItemSummary['total'] > 5 ? 'All Items ('.$workItemSummary['total'].')' : 'Work Items' }}</span>
                    </x-button>
                </div>
            </x-card>
        </div>
    </div>
@endsection

@can('overrideProfile', $project)
    @push('modals')
        @php
            $modalRecommendedProfile = $profileEvaluation['profile']->value;
            $modalSelectedProfile = (string) old('profile', $project->profile->value);
            $modalOverrideReason = (string) old('profile_override_reason', $project->profile_override_reason ?? '');
            $openProfileModalOnLoad = $errors->hasAny(['profile', 'profile_override_reason']);
        @endphp
        <div
            x-data="{
                submitting: false,
                recommendedProfile: @js($modalRecommendedProfile),
                selectedProfile: @js($modalSelectedProfile),
                overrideReason: @js($modalOverrideReason),
                get isOverride() {
                    return this.selectedProfile !== this.recommendedProfile;
                }
            }"
            @if ($openProfileModalOnLoad)
                x-init="$nextTick(() => $dispatch('open-modal', 'override-project-profile'))"
            @endif
            @pageshow.window="submitting = false"
        >
            <x-modal name="override-project-profile" title="Change Project Profile" maxWidth="max-w-lg">
                <form
                    id="override-project-profile-form"
                    method="POST"
                    action="{{ route('projects.profile.update', $project) }}"
                    novalidate
                    @submit="submitting = true"
                    class="space-y-4"
                >
                    @csrf
                    @method('PATCH')

                    <div class="rounded-lg border border-border bg-background/70 p-3.5">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-xs font-semibold uppercase tracking-wide text-text-secondary">
                                Recommended Profile
                            </span>
                            <x-badge :variant="$evaluatedVariant" size="sm">
                                {{ $profileEvaluation['label'] }}
                            </x-badge>
                        </div>
                        <ul class="mt-2 space-y-1 text-xs text-text-secondary">
                            @foreach ($profileEvaluation['reasons'] as $reason)
                                <li class="flex items-start gap-2">
                                    <span class="mt-1.5 h-1.5 w-1.5 shrink-0 rounded-full bg-slate-400" aria-hidden="true"></span>
                                    <span>{{ $reason }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>

                    <div>
                        <label for="modal-project-profile" class="block text-sm font-medium text-text-primary">
                            Selected Profile <span class="text-danger" aria-hidden="true">*</span>
                        </label>
                        <select
                            id="modal-project-profile"
                            name="profile"
                            x-model="selectedProfile"
                            @error('profile') aria-invalid="true" aria-describedby="modal-project-profile-error" @enderror
                            class="mt-1.5 block w-full rounded-lg border bg-surface px-3 py-2 text-sm text-text-primary focus:outline-none focus:ring-2 {{ $errors->has('profile') ? 'border-danger focus:border-danger focus:ring-red-200' : 'border-border focus:border-primary focus:ring-blue-200' }}"
                        >
                            @foreach ($profiles as $profileOption)
                                <option value="{{ $profileOption->value }}" @selected($modalSelectedProfile === $profileOption->value)>
                                    {{ $profileOption->label() }}{{ $profileOption->value === $modalRecommendedProfile ? ' (Recommended)' : '' }}
                                </option>
                            @endforeach
                        </select>
                        @error('profile')
                            <p id="modal-project-profile-error" class="mt-1.5 text-xs font-medium text-danger" role="alert">{{ $message }}</p>
                        @enderror
                    </div>

                    <div x-show="isOverride" x-cloak>
                        <label for="modal-override-reason" class="block text-sm font-medium text-text-primary">
                            Override Reason <span class="text-danger" aria-hidden="true">*</span>
                        </label>
                        <textarea
                            id="modal-override-reason"
                            name="profile_override_reason"
                            rows="3"
                            maxlength="1000"
                            x-model="overrideReason"
                            :required="isOverride"
                            placeholder="Explain why you are overriding the recommended profile."
                            @error('profile_override_reason') aria-invalid="true" aria-describedby="modal-override-reason-error" @enderror
                            class="mt-1.5 block w-full rounded-lg border bg-surface px-3 py-2 text-sm text-text-primary placeholder:text-slate-400 focus:outline-none focus:ring-2 {{ $errors->has('profile_override_reason') ? 'border-danger focus:border-danger focus:ring-red-200' : 'border-border focus:border-primary focus:ring-blue-200' }}"
                        >{{ $modalOverrideReason }}</textarea>
                        <p class="mt-1 text-xs text-text-secondary">
                            Required whenever the selected profile differs from the recommended profile.
                        </p>
                        @error('profile_override_reason')
                            <p id="modal-override-reason-error" class="mt-1.5 text-xs font-medium text-danger" role="alert">{{ $message }}</p>
                        @enderror
                    </div>

                    <div x-show="!isOverride" x-cloak class="rounded-lg border border-green-200 bg-green-50/70 px-3.5 py-2.5 text-xs text-green-800">
                        Accepting the recommended profile will clear any previous override reason.
                    </div>

                    <div x-show="selectedProfile === 'lite'" x-cloak>
                        <x-alert variant="warning" class="text-xs">
                            Lite projects hide the Sprints page and prevent sprint operations.
                        </x-alert>
                    </div>
                </form>

                <x-slot:footer>
                    <x-button variant="secondary" @click="$dispatch('close-modal', 'override-project-profile')">
                        Cancel
                    </x-button>

                    <button
                        type="submit"
                        form="override-project-profile-form"
                        :disabled="submitting"
                        class="inline-flex items-center justify-center gap-2 rounded-lg bg-primary px-4 py-2 text-sm font-medium text-white shadow-xs transition-colors duration-150 hover:bg-primary-hover focus:outline-none focus:ring-2 focus:ring-blue-300 focus:ring-offset-1 disabled:cursor-not-allowed disabled:opacity-60"
                    >
                        <span x-show="!submitting" x-text="isOverride ? 'Save Override' : 'Accept Recommendation'">Accept Recommendation</span>
                        <span x-show="submitting" x-cloak class="inline-flex items-center gap-1.5">
                            <i data-lucide="loader-2" class="h-4 w-4 animate-spin" aria-hidden="true"></i>
                            <span>Saving...</span>
                        </span>
                    </button>
                </x-slot:footer>
            </x-modal>
        </div>
    @endpush
@endcan

@can('activate', $project)
    @if ($activationChecklist !== null)
        @push('modals')
            <div x-data="{ activating: false }" @pageshow.window="activating = false">
                <x-modal name="activate-project" title="Activate Project" maxWidth="max-w-lg">
                    <p class="text-sm text-text-secondary">
                        Review the readiness checklist before activating
                        <span class="font-semibold text-text-primary">{{ $project->name }}</span>
                        (<span class="font-semibold text-text-primary">{{ $project->key }}</span>).
                    </p>

                    <ul class="mt-4 space-y-2">
                        @foreach ($activationChecklist['checks'] as $check)
                            <li class="flex items-start gap-2.5 rounded-lg border px-3 py-2 text-xs {{ $check['passed'] ? 'border-green-200 bg-green-50/70 text-green-800' : 'border-red-200 bg-red-50/70 text-red-800' }}">
                                <i
                                    data-lucide="{{ $check['passed'] ? 'check-circle-2' : 'alert-circle' }}"
                                    class="mt-0.5 h-4 w-4 shrink-0 {{ $check['passed'] ? 'text-success' : 'text-danger' }}"
                                    aria-hidden="true"
                                ></i>
                                <div class="min-w-0">
                                    <p class="font-semibold">{{ $check['label'] }}</p>
                                    <p class="mt-0.5 opacity-90">{{ $check['message'] }}</p>
                                </div>
                            </li>
                        @endforeach
                    </ul>

                    <div class="mt-4 flex items-center justify-between rounded-lg border border-border bg-background/70 px-3.5 py-2.5 text-xs">
                        <span class="font-medium text-text-secondary">Assigned Members</span>
                        <span class="font-semibold tabular-nums text-text-primary">
                            {{ $activationChecklist['assigned_members_count'] }} {{ $activationChecklist['assigned_members_count'] === 1 ? 'member' : 'members' }}
                        </span>
                    </div>

                    @if ($activationChecklist['assigned_members_count'] === 0)
                        <p class="mt-2 text-xs text-text-secondary">
                            No explicit members are assigned yet. You can activate this project now and add members at any time.
                        </p>
                    @endif

                    <x-slot:footer>
                        <x-button variant="secondary" @click="$dispatch('close-modal', 'activate-project')">
                            Cancel
                        </x-button>

                        <form method="POST" action="{{ route('projects.activate', $project) }}" @submit="activating = true">
                            @csrf
                            @method('PATCH')
                            <button
                                type="submit"
                                :disabled="activating || ! @js($activationChecklist['can_activate'])"
                                @disabled(! $activationChecklist['can_activate'])
                                class="inline-flex items-center justify-center gap-2 rounded-lg bg-success px-4 py-2 text-sm font-medium text-white shadow-xs transition-colors duration-150 hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-green-300 focus:ring-offset-1 disabled:cursor-not-allowed disabled:opacity-60"
                            >
                                <span x-show="!activating" class="inline-flex items-center gap-1.5">
                                    <i data-lucide="rocket" class="h-4 w-4" aria-hidden="true"></i>
                                    <span>Confirm Activation</span>
                                </span>
                                <span x-show="activating" x-cloak class="inline-flex items-center gap-1.5">
                                    <i data-lucide="loader-2" class="h-4 w-4 animate-spin" aria-hidden="true"></i>
                                    <span>Activating...</span>
                                </span>
                            </button>
                        </form>
                    </x-slot:footer>
                </x-modal>
            </div>
        @endpush
    @endif
@endcan

@can('manageMembers', $project)
    @push('modals')
        @include('members.partials.add-member-modal', [
            'project' => $project,
            'eligibleUsers' => $eligibleUsers,
            'returnTo' => 'project',
        ])
        @include('members.partials.remove-member-modal', [
            'returnTo' => 'project',
        ])
    @endpush
@endcan

@can('delete', $project)
    @push('modals')
        <div x-data="{ deleting: false }">
            <x-modal name="delete-project-detail" title="Delete Project" maxWidth="max-w-md">
                <p class="text-sm text-text-secondary">
                    Are you sure you want to permanently delete
                    <span class="font-semibold text-text-primary">{{ $project->name }}</span>
                    (<span class="font-semibold text-text-primary">{{ $project->key }}</span>)?
                    This will also remove all associated project memberships. This action cannot be undone.
                </p>

                <x-slot:footer>
                    <x-button variant="secondary" @click="$dispatch('close-modal', 'delete-project-detail')">
                        Cancel
                    </x-button>

                    <form method="POST" action="{{ route('projects.destroy', $project) }}" @submit="deleting = true">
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
@endcan
