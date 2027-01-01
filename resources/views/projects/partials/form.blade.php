@php
    $isEdit = $mode === 'edit';
    $selectedCriticality = (string) old(
        'criticality',
        $project->criticality instanceof \App\Enums\ProjectCriticality
            ? $project->criticality->value
            : ($project->criticality ?? \App\Enums\ProjectCriticality::Medium->value)
    );
    $selectedManagerId = (string) old('manager_id', $project->manager_id ?? '');
    $selectedProductOwnerId = (string) old('product_owner_id', $project->product_owner_id ?? '');
    $startDateValue = (string) old('start_date', $project->start_date?->format('Y-m-d') ?? '');
    $endDateValue = (string) old('end_date', $project->end_date?->format('Y-m-d') ?? '');
    $hasExternalCustomer = (bool) old('has_external_customer', $project->has_external_customer ?? false);
    $requiresContract = (bool) old('requires_contract', $project->requires_contract ?? false);
    $teamSizeValue = old('team_size', $project->team_size ?? 1);
    $durationWeeksValue = old('duration_weeks', $project->duration_weeks ?? 4);
    $currentManagerInList = ! $isEdit
        || $managers->contains('id', $project->manager_id);
    $initialIsOverridden = $isEdit && $project->profile !== $project->suggested_profile;
    $initialOverrideMode = old('override_profile') !== null
        ? old('override_profile') === '1'
        : ($errors->hasAny(['profile', 'profile_override_reason']) || $initialIsOverridden);
    $initialSelectedProfile = (string) old(
        'profile',
        $isEdit ? $project->profile->value : $profileEvaluation['profile']->value
    );
    $initialOverrideReason = (string) old(
        'profile_override_reason',
        $isEdit ? ($project->profile_override_reason ?? '') : ''
    );
    $hasStoredSuggestionDrift = $isEdit && $project->suggested_profile !== $profileEvaluation['profile'];
@endphp

<div
    x-data="{
        submitting: false,
        projectKey: @js((string) old('key', $project->key ?? '')),
        teamSize: @js((string) $teamSizeValue),
        durationWeeks: @js((string) $durationWeeksValue),
        criticality: @js($selectedCriticality),
        hasExternalCustomer: @js($hasExternalCustomer),
        requiresContract: @js($requiresContract),
        overrideProfile: @js($initialOverrideMode),
        selectedProfile: @js($initialSelectedProfile),
        overrideReason: @js($initialOverrideReason),
        maxLiteTeamSize: @js($liteThresholds['max_team_size']),
        maxLiteDurationWeeks: @js($liteThresholds['max_duration_weeks']),
        normalizeKey() {
            this.projectKey = this.projectKey.toUpperCase().replace(/[^A-Z0-9-]/g, '');
        },
        get recommendation() {
            const team = Number.parseInt(this.teamSize, 10);
            const duration = Number.parseInt(this.durationWeeks, 10);
            const formalReasons = [];

            if (this.hasExternalCustomer) {
                formalReasons.push('Has an external customer.');
            }
            if (this.requiresContract) {
                formalReasons.push('Requires a contract.');
            }
            if (this.criticality === 'high') {
                formalReasons.push('Criticality level is High.');
            }

            if (formalReasons.length > 0) {
                return {
                    profile: 'formal',
                    label: 'Formal',
                    summary: 'Formal governance is recommended because one or more Formal conditions apply.',
                    reasons: formalReasons,
                };
            }

            if (! Number.isFinite(team) || team < 1 || ! Number.isFinite(duration) || duration < 1) {
                return {
                    profile: 'standard',
                    label: 'Standard',
                    summary: 'Enter valid positive numbers for team size and duration to calculate the recommendation.',
                    reasons: ['Team size and duration in weeks must each be at least 1.'],
                };
            }

            if (team <= this.maxLiteTeamSize && duration <= this.maxLiteDurationWeeks) {
                const memberWord = team === 1 ? 'member' : 'members';
                const weekWord = duration === 1 ? 'week' : 'weeks';

                return {
                    profile: 'lite',
                    label: 'Lite',
                    summary: 'Lite workflow is recommended for small, short-duration internal projects.',
                    reasons: [
                        'No external customer, contract, or High criticality condition applies.',
                        'Team size is ' + team + ' ' + memberWord + ' (within the ' + this.maxLiteTeamSize + ' member threshold).',
                        'Duration is ' + duration + ' ' + weekWord + ' (within the ' + this.maxLiteDurationWeeks + ' week threshold).',
                    ],
                };
            }

            const standardReasons = ['No external customer, contract, or High criticality condition applies.'];

            if (team > this.maxLiteTeamSize) {
                standardReasons.push('Team size is ' + team + ' members (exceeds the ' + this.maxLiteTeamSize + ' member threshold for Lite).');
            }
            if (duration > this.maxLiteDurationWeeks) {
                standardReasons.push('Duration is ' + duration + ' weeks (exceeds the ' + this.maxLiteDurationWeeks + ' week threshold for Lite).');
            }

            return {
                profile: 'standard',
                label: 'Standard',
                summary: 'Standard workflow is recommended for projects outside Formal and Lite thresholds.',
                reasons: standardReasons,
            };
        },
        get effectiveProfile() {
            return this.overrideProfile ? this.selectedProfile : this.recommendation.profile;
        },
        get requiresOverrideReason() {
            return this.overrideProfile && this.selectedProfile !== this.recommendation.profile;
        },
        badgeClasses(profile) {
            if (profile === 'formal') {
                return 'bg-indigo-50 text-accent ring-indigo-200/70';
            }
            if (profile === 'lite') {
                return 'bg-green-50 text-green-700 ring-green-200/80';
            }
            return 'bg-blue-50 text-primary ring-blue-200/70';
        },
        enableAcceptMode() {
            this.overrideProfile = false;
        },
        enableOverrideMode() {
            if (! this.overrideProfile) {
                this.selectedProfile = this.selectedProfile || this.recommendation.profile;
            }
            this.overrideProfile = true;
        }
    }"
    @pageshow.window="submitting = false"
>
    <form
        method="POST"
        action="{{ $action }}"
        novalidate
        @submit="submitting = true"
        class="space-y-6"
    >
        @csrf
        @if ($isEdit)
            @method('PUT')
        @endif

        @if ($errors->any())
            <x-alert variant="error">
                <p class="font-semibold">Please correct the highlighted fields and try again.</p>
                <p class="mt-0.5 text-xs opacity-90">
                    {{ $errors->count() }} {{ $errors->count() === 1 ? 'validation issue found.' : 'validation issues found.' }}
                </p>
            </x-alert>
        @endif

        <x-alert variant="info">
            @if ($isEdit)
                Project status remains <strong>{{ $project->status->label() }}</strong> on this form. Profile recommendations recalculate automatically from the project attributes below, and you can accept or override the recommendation with a reason.
            @else
                New projects start in <strong>Draft</strong> status. The recommended profile is calculated automatically from team size, duration, criticality, external customer, and contract requirements.
            @endif
        </x-alert>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
            {{-- Main Column --}}
            <div class="space-y-6 lg:col-span-2">
                {{-- Basic Information --}}
                <x-card title="Basic Information" subtitle="Core project identity and objective">
                    <div class="grid grid-cols-1 gap-5 sm:grid-cols-3">
                        <div>
                            <label for="project-key" class="block text-sm font-medium text-text-primary">
                                Project Key <span class="text-danger" aria-hidden="true">*</span>
                            </label>
                            <input
                                id="project-key"
                                name="key"
                                type="text"
                                maxlength="20"
                                required
                                x-model="projectKey"
                                @input="normalizeKey()"
                                placeholder="e.g. WEB"
                                autocomplete="off"
                                @error('key') aria-invalid="true" aria-describedby="project-key-error" @enderror
                                class="mt-1.5 block w-full rounded-lg border bg-surface px-3 py-2 text-sm font-medium uppercase tracking-wide text-text-primary placeholder:font-normal placeholder:normal-case placeholder:tracking-normal placeholder:text-slate-400 focus:outline-none focus:ring-2 {{ $errors->has('key') ? 'border-danger focus:border-danger focus:ring-red-200' : 'border-border focus:border-primary focus:ring-blue-200' }}"
                            >
                            <p class="mt-1 text-xs text-text-secondary">
                                2 to 20 characters: uppercase letters, numbers, or hyphens.
                            </p>
                            @error('key')
                                <p id="project-key-error" class="mt-1.5 text-xs font-medium text-danger" role="alert">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="sm:col-span-2">
                            <label for="project-name" class="block text-sm font-medium text-text-primary">
                                Project Name <span class="text-danger" aria-hidden="true">*</span>
                            </label>
                            <input
                                id="project-name"
                                name="name"
                                type="text"
                                maxlength="255"
                                required
                                value="{{ old('name', $project->name ?? '') }}"
                                placeholder="e.g. Customer Portal Redesign"
                                @error('name') aria-invalid="true" aria-describedby="project-name-error" @enderror
                                class="mt-1.5 block w-full rounded-lg border bg-surface px-3 py-2 text-sm text-text-primary placeholder:text-slate-400 focus:outline-none focus:ring-2 {{ $errors->has('name') ? 'border-danger focus:border-danger focus:ring-red-200' : 'border-border focus:border-primary focus:ring-blue-200' }}"
                            >
                            @error('name')
                                <p id="project-name-error" class="mt-1.5 text-xs font-medium text-danger" role="alert">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="sm:col-span-3">
                            <label for="project-objective" class="block text-sm font-medium text-text-primary">
                                Objective <span class="text-danger" aria-hidden="true">*</span>
                            </label>
                            <textarea
                                id="project-objective"
                                name="objective"
                                rows="3"
                                required
                                placeholder="Describe the primary outcome this project should achieve."
                                @error('objective') aria-invalid="true" aria-describedby="project-objective-error" @enderror
                                class="mt-1.5 block w-full rounded-lg border bg-surface px-3 py-2 text-sm text-text-primary placeholder:text-slate-400 focus:outline-none focus:ring-2 {{ $errors->has('objective') ? 'border-danger focus:border-danger focus:ring-red-200' : 'border-border focus:border-primary focus:ring-blue-200' }}"
                            >{{ old('objective', $project->objective ?? '') }}</textarea>
                            @error('objective')
                                <p id="project-objective-error" class="mt-1.5 text-xs font-medium text-danger" role="alert">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="sm:col-span-3">
                            <label for="project-description" class="block text-sm font-medium text-text-primary">
                                Description <span class="text-xs font-normal text-text-secondary">(optional)</span>
                            </label>
                            <textarea
                                id="project-description"
                                name="description"
                                rows="4"
                                placeholder="Additional scope notes, deliverables, or background context."
                                @error('description') aria-invalid="true" aria-describedby="project-description-error" @enderror
                                class="mt-1.5 block w-full rounded-lg border bg-surface px-3 py-2 text-sm text-text-primary placeholder:text-slate-400 focus:outline-none focus:ring-2 {{ $errors->has('description') ? 'border-danger focus:border-danger focus:ring-red-200' : 'border-border focus:border-primary focus:ring-blue-200' }}"
                            >{{ old('description', $project->description ?? '') }}</textarea>
                            @error('description')
                                <p id="project-description-error" class="mt-1.5 text-xs font-medium text-danger" role="alert">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                </x-card>

                {{-- Planning and Scope --}}
                <x-card title="Planning and Scope" subtitle="Team sizing, timeline, and delivery attributes">
                    <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                        <div>
                            <label for="project-team-size" class="block text-sm font-medium text-text-primary">
                                Team Size <span class="text-danger" aria-hidden="true">*</span>
                            </label>
                            <input
                                id="project-team-size"
                                name="team_size"
                                type="number"
                                min="1"
                                max="500"
                                step="1"
                                required
                                x-model="teamSize"
                                value="{{ $teamSizeValue }}"
                                @error('team_size') aria-invalid="true" aria-describedby="project-team-size-error" @enderror
                                class="mt-1.5 block w-full rounded-lg border bg-surface px-3 py-2 text-sm tabular-nums text-text-primary focus:outline-none focus:ring-2 {{ $errors->has('team_size') ? 'border-danger focus:border-danger focus:ring-red-200' : 'border-border focus:border-primary focus:ring-blue-200' }}"
                            >
                            <p class="mt-1 text-xs text-text-secondary">Number of team members planned for the project.</p>
                            @error('team_size')
                                <p id="project-team-size-error" class="mt-1.5 text-xs font-medium text-danger" role="alert">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="project-duration-weeks" class="block text-sm font-medium text-text-primary">
                                Duration (Weeks) <span class="text-danger" aria-hidden="true">*</span>
                            </label>
                            <input
                                id="project-duration-weeks"
                                name="duration_weeks"
                                type="number"
                                min="1"
                                max="520"
                                step="1"
                                required
                                x-model="durationWeeks"
                                value="{{ $durationWeeksValue }}"
                                @error('duration_weeks') aria-invalid="true" aria-describedby="project-duration-weeks-error" @enderror
                                class="mt-1.5 block w-full rounded-lg border bg-surface px-3 py-2 text-sm tabular-nums text-text-primary focus:outline-none focus:ring-2 {{ $errors->has('duration_weeks') ? 'border-danger focus:border-danger focus:ring-red-200' : 'border-border focus:border-primary focus:ring-blue-200' }}"
                            >
                            <p class="mt-1 text-xs text-text-secondary">Estimated delivery length in weeks.</p>
                            @error('duration_weeks')
                                <p id="project-duration-weeks-error" class="mt-1.5 text-xs font-medium text-danger" role="alert">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="project-start-date" class="block text-sm font-medium text-text-primary">
                                Start Date <span class="text-xs font-normal text-text-secondary">(optional)</span>
                            </label>
                            <input
                                id="project-start-date"
                                name="start_date"
                                type="date"
                                value="{{ $startDateValue }}"
                                @error('start_date') aria-invalid="true" aria-describedby="project-start-date-error" @enderror
                                class="mt-1.5 block w-full rounded-lg border bg-surface px-3 py-2 text-sm text-text-primary focus:outline-none focus:ring-2 {{ $errors->has('start_date') ? 'border-danger focus:border-danger focus:ring-red-200' : 'border-border focus:border-primary focus:ring-blue-200' }}"
                            >
                            @error('start_date')
                                <p id="project-start-date-error" class="mt-1.5 text-xs font-medium text-danger" role="alert">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="project-end-date" class="block text-sm font-medium text-text-primary">
                                End Date <span class="text-xs font-normal text-text-secondary">(optional)</span>
                            </label>
                            <input
                                id="project-end-date"
                                name="end_date"
                                type="date"
                                value="{{ $endDateValue }}"
                                @error('end_date') aria-invalid="true" aria-describedby="project-end-date-error" @enderror
                                class="mt-1.5 block w-full rounded-lg border bg-surface px-3 py-2 text-sm text-text-primary focus:outline-none focus:ring-2 {{ $errors->has('end_date') ? 'border-danger focus:border-danger focus:ring-red-200' : 'border-border focus:border-primary focus:ring-blue-200' }}"
                            >
                            @error('end_date')
                                <p id="project-end-date-error" class="mt-1.5 text-xs font-medium text-danger" role="alert">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="sm:col-span-2">
                            <label for="project-criticality" class="block text-sm font-medium text-text-primary">
                                Criticality <span class="text-danger" aria-hidden="true">*</span>
                            </label>
                            <select
                                id="project-criticality"
                                name="criticality"
                                required
                                x-model="criticality"
                                @error('criticality') aria-invalid="true" aria-describedby="project-criticality-error" @enderror
                                class="mt-1.5 block w-full rounded-lg border bg-surface px-3 py-2 text-sm text-text-primary focus:outline-none focus:ring-2 {{ $errors->has('criticality') ? 'border-danger focus:border-danger focus:ring-red-200' : 'border-border focus:border-primary focus:ring-blue-200' }}"
                            >
                                @foreach ($criticalities as $criticality)
                                    <option value="{{ $criticality->value }}" @selected($selectedCriticality === $criticality->value)>
                                        {{ $criticality->label() }}
                                    </option>
                                @endforeach
                            </select>
                            @error('criticality')
                                <p id="project-criticality-error" class="mt-1.5 text-xs font-medium text-danger" role="alert">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="sm:col-span-2">
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <label
                                    for="project-external-customer"
                                    class="flex cursor-pointer items-start gap-3 rounded-lg border border-border bg-background/60 p-3.5 transition-colors duration-150 hover:bg-background"
                                >
                                    <input
                                        id="project-external-customer"
                                        name="has_external_customer"
                                        type="checkbox"
                                        value="1"
                                        x-model="hasExternalCustomer"
                                        @checked($hasExternalCustomer)
                                        class="mt-0.5 h-4 w-4 rounded border-border text-primary focus:ring-2 focus:ring-blue-200"
                                    >
                                    <span class="min-w-0">
                                        <span class="block text-sm font-medium text-text-primary">External Customer</span>
                                        <span class="mt-0.5 block text-xs text-text-secondary">Delivered for an external client or stakeholder.</span>
                                    </span>
                                </label>

                                <label
                                    for="project-requires-contract"
                                    class="flex cursor-pointer items-start gap-3 rounded-lg border border-border bg-background/60 p-3.5 transition-colors duration-150 hover:bg-background"
                                >
                                    <input
                                        id="project-requires-contract"
                                        name="requires_contract"
                                        type="checkbox"
                                        value="1"
                                        x-model="requiresContract"
                                        @checked($requiresContract)
                                        class="mt-0.5 h-4 w-4 rounded border-border text-primary focus:ring-2 focus:ring-blue-200"
                                    >
                                    <span class="min-w-0">
                                        <span class="block text-sm font-medium text-text-primary">Requires Contract</span>
                                        <span class="mt-0.5 block text-xs text-text-secondary">Governed by a formal agreement or contract.</span>
                                    </span>
                                </label>
                            </div>
                        </div>
                    </div>
                </x-card>
            </div>

            {{-- Right Column: Ownership --}}
            <div class="space-y-6">
                <x-card title="Ownership" subtitle="Project leadership assignment">
                    <div class="space-y-5">
                        <div>
                            <label for="project-manager" class="block text-sm font-medium text-text-primary">
                                Project Manager <span class="text-danger" aria-hidden="true">*</span>
                            </label>

                            @if ($user->isAdmin())
                                @if ($managers->isEmpty())
                                    <div class="mt-1.5 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2.5 text-xs text-amber-800">
                                        No active Project Manager accounts are available. Create or activate a Project Manager before assigning this project.
                                    </div>
                                @else
                                    <select
                                        id="project-manager"
                                        name="manager_id"
                                        required
                                        @error('manager_id') aria-invalid="true" aria-describedby="project-manager-error" @enderror
                                        class="mt-1.5 block w-full rounded-lg border bg-surface px-3 py-2 text-sm text-text-primary focus:outline-none focus:ring-2 {{ $errors->has('manager_id') ? 'border-danger focus:border-danger focus:ring-red-200' : 'border-border focus:border-primary focus:ring-blue-200' }}"
                                    >
                                        <option value="">Select a Project Manager</option>
                                        @foreach ($managers as $manager)
                                            <option value="{{ $manager->id }}" @selected($selectedManagerId === (string) $manager->id)>
                                                {{ $manager->name }} ({{ $manager->email }})
                                            </option>
                                        @endforeach
                                    </select>
                                    @if (! $currentManagerInList && $project->manager)
                                        <p class="mt-1.5 text-xs text-amber-700">
                                            Current manager ({{ $project->manager->name }}) is not an active Project Manager. Please select an active Project Manager to save changes.
                                        </p>
                                    @endif
                                @endif

                                @error('manager_id')
                                    <p id="project-manager-error" class="mt-1.5 text-xs font-medium text-danger" role="alert">{{ $message }}</p>
                                @enderror
                            @else
                                @php
                                    $assignedManager = $isEdit ? $project->manager : $user;
                                @endphp
                                <div class="mt-1.5 flex items-center gap-2.5 rounded-lg border border-border bg-background px-3 py-2.5">
                                    @if ($assignedManager)
                                        <x-avatar :user="$assignedManager" size="sm" tone="primary" />
                                        <div class="min-w-0">
                                            <p class="truncate text-sm font-medium text-text-primary">{{ $assignedManager->name }}</p>
                                            <p class="truncate text-xs text-text-secondary">{{ $assignedManager->email }}</p>
                                        </div>
                                    @endif
                                </div>
                                <p class="mt-1 text-xs text-text-secondary">
                                    Only an Admin can reassign the Project Manager.
                                </p>
                            @endif
                        </div>

                        <div>
                            <label for="project-product-owner" class="block text-sm font-medium text-text-primary">
                                Product Owner <span class="text-xs font-normal text-text-secondary">(optional)</span>
                            </label>
                            <select
                                id="project-product-owner"
                                name="product_owner_id"
                                @error('product_owner_id') aria-invalid="true" aria-describedby="project-product-owner-error" @enderror
                                class="mt-1.5 block w-full rounded-lg border bg-surface px-3 py-2 text-sm text-text-primary focus:outline-none focus:ring-2 {{ $errors->has('product_owner_id') ? 'border-danger focus:border-danger focus:ring-red-200' : 'border-border focus:border-primary focus:ring-blue-200' }}"
                            >
                                <option value="">Unassigned</option>
                                @foreach ($productOwners as $productOwner)
                                    <option value="{{ $productOwner->id }}" @selected($selectedProductOwnerId === (string) $productOwner->id)>
                                        {{ $productOwner->name }} ({{ $productOwner->email }})
                                    </option>
                                @endforeach
                            </select>
                            <p class="mt-1 text-xs text-text-secondary">
                                Only active Product Owner accounts are eligible.
                            </p>
                            @error('product_owner_id')
                                <p id="project-product-owner-error" class="mt-1.5 text-xs font-medium text-danger" role="alert">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                </x-card>

                {{-- Profile Recommendation --}}
                <x-card title="Profile Recommendation" subtitle="Live preview verified server-side on save">
                    <div class="space-y-4">
                        <div class="rounded-lg border border-border bg-background/70 p-3.5">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="text-xs font-medium uppercase tracking-wide text-text-secondary">
                                    Suggested Profile
                                </span>
                                <span
                                    class="inline-flex items-center whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset"
                                    :class="badgeClasses(recommendation.profile)"
                                    x-text="recommendation.label"
                                >{{ $profileEvaluation['label'] }}</span>
                            </div>
                            <p class="mt-2 text-xs leading-relaxed text-text-secondary" x-text="recommendation.summary">
                                {{ $profileEvaluation['summary'] }}
                            </p>
                            <ul class="mt-2.5 space-y-1 text-xs text-text-primary">
                                <template x-for="reason in recommendation.reasons" :key="reason">
                                    <li class="flex items-start gap-1.5">
                                        <span class="mt-1.5 h-1 w-1 shrink-0 rounded-full bg-slate-400" aria-hidden="true"></span>
                                        <span x-text="reason"></span>
                                    </li>
                                </template>
                            </ul>
                        </div>

                        @if ($hasStoredSuggestionDrift)
                            <x-alert variant="info" class="text-xs">
                                Saved profile is <strong>{{ $project->profile->label() }}</strong> (previously suggested: <strong>{{ $project->suggested_profile->label() }}</strong>). Saving in accept mode updates it to the current recommendation.
                            </x-alert>
                        @endif

                        <input type="hidden" name="override_profile" :value="overrideProfile ? '1' : '0'">

                        <fieldset class="space-y-2">
                            <legend class="text-xs font-medium uppercase tracking-wide text-text-secondary">
                                Profile Decision
                            </legend>

                            <label class="flex cursor-pointer items-start gap-2.5 rounded-lg border border-border p-3 text-sm transition-colors duration-150 hover:bg-background/60">
                                <input
                                    type="radio"
                                    name="profile_decision_mode"
                                    value="accept"
                                    :checked="!overrideProfile"
                                    @change="enableAcceptMode()"
                                    class="mt-0.5 h-4 w-4 border-border text-primary focus:ring-2 focus:ring-blue-200"
                                >
                                <span class="min-w-0">
                                    <span class="block font-medium text-text-primary">Accept recommended profile</span>
                                    <span class="mt-0.5 block text-xs text-text-secondary">
                                        Uses <span class="font-medium text-text-primary" x-text="recommendation.label">{{ $profileEvaluation['label'] }}</span> and clears any override reason.
                                    </span>
                                </span>
                            </label>

                            <label class="flex cursor-pointer items-start gap-2.5 rounded-lg border border-border p-3 text-sm transition-colors duration-150 hover:bg-background/60">
                                <input
                                    type="radio"
                                    name="profile_decision_mode"
                                    value="override"
                                    :checked="overrideProfile"
                                    @change="enableOverrideMode()"
                                    class="mt-0.5 h-4 w-4 border-border text-primary focus:ring-2 focus:ring-blue-200"
                                >
                                <span class="min-w-0">
                                    <span class="block font-medium text-text-primary">Override profile</span>
                                    <span class="mt-0.5 block text-xs text-text-secondary">
                                        Choose a different profile and provide a reason.
                                    </span>
                                </span>
                            </label>
                        </fieldset>

                        <div x-show="overrideProfile" x-cloak class="space-y-4 rounded-lg border border-border bg-surface p-3.5">
                            <div>
                                <label for="project-profile" class="block text-sm font-medium text-text-primary">
                                    Selected Profile <span class="text-danger" aria-hidden="true">*</span>
                                </label>
                                <select
                                    id="project-profile"
                                    name="profile"
                                    x-model="selectedProfile"
                                    :disabled="!overrideProfile"
                                    @error('profile') aria-invalid="true" aria-describedby="project-profile-error" @enderror
                                    class="mt-1.5 block w-full rounded-lg border bg-surface px-3 py-2 text-sm text-text-primary focus:outline-none focus:ring-2 {{ $errors->has('profile') ? 'border-danger focus:border-danger focus:ring-red-200' : 'border-border focus:border-primary focus:ring-blue-200' }}"
                                >
                                    @foreach ($profiles as $profileOption)
                                        <option value="{{ $profileOption->value }}" @selected($initialSelectedProfile === $profileOption->value)>
                                            {{ $profileOption->label() }}
                                        </option>
                                    @endforeach
                                </select>
                                @error('profile')
                                    <p id="project-profile-error" class="mt-1.5 text-xs font-medium text-danger" role="alert">{{ $message }}</p>
                                @enderror
                            </div>

                            <div x-show="requiresOverrideReason" x-cloak>
                                <label for="project-profile-override-reason" class="block text-sm font-medium text-text-primary">
                                    Override Reason <span class="text-danger" aria-hidden="true">*</span>
                                </label>
                                <textarea
                                    id="project-profile-override-reason"
                                    name="profile_override_reason"
                                    rows="3"
                                    maxlength="1000"
                                    x-model="overrideReason"
                                    :disabled="!overrideProfile"
                                    :required="requiresOverrideReason"
                                    placeholder="Explain why a different profile is needed for this project."
                                    @error('profile_override_reason') aria-invalid="true" aria-describedby="project-profile-override-reason-error" @enderror
                                    class="mt-1.5 block w-full rounded-lg border bg-surface px-3 py-2 text-sm text-text-primary placeholder:text-slate-400 focus:outline-none focus:ring-2 {{ $errors->has('profile_override_reason') ? 'border-danger focus:border-danger focus:ring-red-200' : 'border-border focus:border-primary focus:ring-blue-200' }}"
                                >{{ $initialOverrideReason }}</textarea>
                                <p class="mt-1 text-xs text-text-secondary">
                                    Required whenever the selected profile differs from the recommended profile.
                                </p>
                                @error('profile_override_reason')
                                    <p id="project-profile-override-reason-error" class="mt-1.5 text-xs font-medium text-danger" role="alert">{{ $message }}</p>
                                @enderror
                            </div>

                            <p x-show="overrideProfile && !requiresOverrideReason" x-cloak class="text-xs text-text-secondary">
                                Your selection matches the recommended profile, so no override reason is needed.
                            </p>
                        </div>

                        <div x-show="effectiveProfile === 'lite'" x-cloak>
                            <x-alert variant="warning" class="text-xs">
                                Lite projects hide the Sprints page and prevent sprint operations.
                            </x-alert>
                        </div>
                    </div>
                </x-card>

                @if ($isEdit)
                    <x-card title="Saved Project State" subtitle="Current database values">
                        <dl class="space-y-3 text-sm">
                            <div class="flex items-center justify-between gap-2">
                                <dt class="text-text-secondary">Status</dt>
                                <dd>
                                    <x-badge :variant="$project->isActive() ? 'success' : 'warning'" size="sm" :dot="true">
                                        {{ $project->status->label() }}
                                    </x-badge>
                                </dd>
                            </div>
                            <div class="flex items-center justify-between gap-2">
                                <dt class="text-text-secondary">Saved Profile</dt>
                                <dd>
                                    @php
                                        $editProfileVariant = match ($project->profile) {
                                            \App\Enums\ProjectProfile::Formal => 'indigo',
                                            \App\Enums\ProjectProfile::Standard => 'primary',
                                            \App\Enums\ProjectProfile::Lite => 'success',
                                        };
                                    @endphp
                                    <x-badge :variant="$editProfileVariant" size="sm">
                                        {{ $project->profile->label() }}
                                    </x-badge>
                                </dd>
                            </div>
                            <div class="flex items-center justify-between gap-2">
                                <dt class="text-text-secondary">Saved Suggestion</dt>
                                <dd class="font-medium text-text-primary">{{ $project->suggested_profile->label() }}</dd>
                            </div>
                        </dl>
                    </x-card>
                @endif
            </div>
        </div>

        {{-- Action Bar --}}
        <div class="flex flex-wrap items-center justify-end gap-3 border-t border-border pt-5">
            <x-button variant="secondary" :href="$cancelUrl">
                Cancel
            </x-button>

            <button
                type="submit"
                :disabled="submitting"
                class="inline-flex items-center justify-center gap-2 rounded-lg bg-primary px-5 py-2 text-sm font-medium text-white shadow-xs transition-colors duration-150 hover:bg-primary-hover focus:outline-none focus:ring-2 focus:ring-blue-300 focus:ring-offset-1 disabled:cursor-not-allowed disabled:opacity-60"
            >
                <span x-show="!submitting" class="inline-flex items-center gap-2">
                    <i data-lucide="{{ $isEdit ? 'check' : 'plus' }}" class="h-4 w-4" aria-hidden="true"></i>
                    <span>{{ $submitLabel }}</span>
                </span>
                <span x-show="submitting" x-cloak class="inline-flex items-center gap-2">
                    <i data-lucide="loader-2" class="h-4 w-4 animate-spin" aria-hidden="true"></i>
                    <span>{{ $isEdit ? 'Saving...' : 'Creating...' }}</span>
                </span>
            </button>
        </div>
    </form>
</div>
