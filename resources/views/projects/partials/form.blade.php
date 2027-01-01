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
    $currentManagerInList = ! $isEdit
        || $managers->contains('id', $project->manager_id);
@endphp

<div
    x-data="{
        submitting: false,
        projectKey: @js((string) old('key', $project->key ?? '')),
        normalizeKey() {
            this.projectKey = this.projectKey.toUpperCase().replace(/[^A-Z0-9-]/g, '');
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
                Project status and profile settings remain read-only on this form. Current status: <strong>{{ $project->status->label() }}</strong>. Current profile: <strong>{{ $project->profile->label() }}</strong>.
            @else
                New projects start in <strong>Draft</strong> status with the <strong>Standard</strong> profile by default. Automated profile recommendations and activation controls are managed separately.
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
                                value="{{ old('team_size', $project->team_size ?? 1) }}"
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
                                value="{{ old('duration_weeks', $project->duration_weeks ?? 4) }}"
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

                @if ($isEdit)
                    <x-card title="Status and Profile" subtitle="Preserved on edit">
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
                                <dt class="text-text-secondary">Current Profile</dt>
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
                                <dt class="text-text-secondary">Suggested Profile</dt>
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
