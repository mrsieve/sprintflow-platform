@php
    $isEdit = $workItem->exists;
    $selectedType = (string) old('type', $workItem->type instanceof \App\Enums\WorkItemType ? $workItem->type->value : ($workItem->type ?? \App\Enums\WorkItemType::Story->value));
    $selectedPriority = (string) old('priority', $workItem->priority instanceof \App\Enums\WorkItemPriority ? $workItem->priority->value : ($workItem->priority ?? \App\Enums\WorkItemPriority::Medium->value));
    $selectedParentId = (string) old('parent_id', $workItem->parent_id ?? '');
    $selectedAssigneeId = (string) old('assignee_id', $workItem->assignee_id ?? '');
    $estimatedMinutesValue = old('estimated_minutes', $workItem->estimated_minutes);
    $storyPointsValue = old('story_points', $workItem->story_points ?? 0);
    $dueDateValue = old('due_date', $workItem->due_date?->format('Y-m-d') ?? '');
@endphp

<form
    method="POST"
    action="{{ $action }}"
    novalidate
    x-data="{
        submitting: false,
        type: @js($selectedType),
        parentId: @js($selectedParentId),
        estimatedMinutes: @js($estimatedMinutesValue === null ? '' : (string) $estimatedMinutesValue),
        get isEpic() {
            return this.type === 'epic';
        },
        get formattedEstimate() {
            const raw = String(this.estimatedMinutes ?? '').trim();
            if (raw === '' || !/^\d+$/.test(raw)) return '';
            const total = parseInt(raw, 10);
            if (total < 0) return '';
            const hours = Math.floor(total / 60);
            const mins = total % 60;
            if (hours > 0 && mins > 0) return hours + 'h ' + mins + 'm';
            if (hours > 0) return hours + 'h';
            return mins + 'm';
        }
    }"
    x-effect="if (isEpic) { parentId = ''; }"
    @submit="submitting = true"
    @pageshow.window="submitting = false"
    class="space-y-6"
>
    @csrf
    @if ($method !== 'POST')
        @method($method)
    @endif

    @error('status')
        <x-alert variant="error">
            {{ $message }}
        </x-alert>
    @enderror

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        {{-- Main Content Fields --}}
        <div class="space-y-6 lg:col-span-2">
            <x-card title="Work Item Details" subtitle="Core summary, description, and acceptance criteria">
                <div class="space-y-5">
                    <div>
                        <label for="work-item-title" class="block text-sm font-medium text-text-primary">
                            Title <span class="text-danger" aria-hidden="true">*</span>
                        </label>
                        <input
                            id="work-item-title"
                            name="title"
                            type="text"
                            maxlength="255"
                            required
                            value="{{ old('title', $workItem->title) }}"
                            placeholder="Summarize the work to be done"
                            @error('title') aria-invalid="true" aria-describedby="work-item-title-error" @enderror
                            class="mt-1.5 block w-full rounded-lg border bg-surface px-3.5 py-2 text-sm text-text-primary placeholder:text-slate-400 focus:outline-none focus:ring-2 {{ $errors->has('title') ? 'border-danger focus:border-danger focus:ring-red-200' : 'border-border focus:border-primary focus:ring-blue-200' }}"
                        >
                        @error('title')
                            <p id="work-item-title-error" class="mt-1.5 text-xs font-medium text-danger" role="alert">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="work-item-description" class="block text-sm font-medium text-text-primary">
                            Description
                        </label>
                        <textarea
                            id="work-item-description"
                            name="description"
                            rows="5"
                            maxlength="20000"
                            placeholder="Provide context, scope, and implementation notes."
                            @error('description') aria-invalid="true" aria-describedby="work-item-description-error" @enderror
                            class="mt-1.5 block w-full rounded-lg border bg-surface px-3.5 py-2 text-sm text-text-primary placeholder:text-slate-400 focus:outline-none focus:ring-2 {{ $errors->has('description') ? 'border-danger focus:border-danger focus:ring-red-200' : 'border-border focus:border-primary focus:ring-blue-200' }}"
                        >{{ old('description', $workItem->description) }}</textarea>
                        @error('description')
                            <p id="work-item-description-error" class="mt-1.5 text-xs font-medium text-danger" role="alert">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="work-item-acceptance-criteria" class="block text-sm font-medium text-text-primary">
                            Acceptance Criteria
                        </label>
                        <textarea
                            id="work-item-acceptance-criteria"
                            name="acceptance_criteria"
                            rows="4"
                            maxlength="20000"
                            placeholder="List the clear conditions required for this item to be accepted."
                            @error('acceptance_criteria') aria-invalid="true" aria-describedby="work-item-acceptance-criteria-error" @enderror
                            class="mt-1.5 block w-full rounded-lg border bg-surface px-3.5 py-2 text-sm text-text-primary placeholder:text-slate-400 focus:outline-none focus:ring-2 {{ $errors->has('acceptance_criteria') ? 'border-danger focus:border-danger focus:ring-red-200' : 'border-border focus:border-primary focus:ring-blue-200' }}"
                        >{{ old('acceptance_criteria', $workItem->acceptance_criteria) }}</textarea>
                        @error('acceptance_criteria')
                            <p id="work-item-acceptance-criteria-error" class="mt-1.5 text-xs font-medium text-danger" role="alert">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
            </x-card>

            <x-card title="Planning and Estimates" subtitle="Keep story points (complexity) and estimated working time separate">
                <div class="grid grid-cols-1 gap-5 sm:grid-cols-3">
                    <div>
                        <label for="work-item-story-points" class="block text-sm font-medium text-text-primary">
                            Story Points
                        </label>
                        <input
                            id="work-item-story-points"
                            name="story_points"
                            type="number"
                            min="0"
                            max="1000"
                            step="1"
                            value="{{ $storyPointsValue }}"
                            @error('story_points') aria-invalid="true" aria-describedby="work-item-story-points-error" @enderror
                            class="mt-1.5 block w-full rounded-lg border bg-surface px-3.5 py-2 text-sm tabular-nums text-text-primary focus:outline-none focus:ring-2 {{ $errors->has('story_points') ? 'border-danger focus:border-danger focus:ring-red-200' : 'border-border focus:border-primary focus:ring-blue-200' }}"
                        >
                        <p class="mt-1 text-xs text-text-secondary">Estimated complexity (0 or more).</p>
                        @error('story_points')
                            <p id="work-item-story-points-error" class="mt-1.5 text-xs font-medium text-danger" role="alert">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="work-item-estimated-minutes" class="block text-sm font-medium text-text-primary">
                            Estimated Time (Minutes)
                        </label>
                        <input
                            id="work-item-estimated-minutes"
                            name="estimated_minutes"
                            type="number"
                            min="0"
                            max="100000"
                            step="1"
                            x-model="estimatedMinutes"
                            value="{{ $estimatedMinutesValue }}"
                            placeholder="e.g. 150"
                            @error('estimated_minutes') aria-invalid="true" aria-describedby="work-item-estimated-minutes-error" @enderror
                            class="mt-1.5 block w-full rounded-lg border bg-surface px-3.5 py-2 text-sm tabular-nums text-text-primary placeholder:text-slate-400 focus:outline-none focus:ring-2 {{ $errors->has('estimated_minutes') ? 'border-danger focus:border-danger focus:ring-red-200' : 'border-border focus:border-primary focus:ring-blue-200' }}"
                        >
                        <p class="mt-1 text-xs text-text-secondary">
                            <span x-show="formattedEstimate !== ''" x-cloak>
                                Formatted: <span class="font-semibold text-text-primary" x-text="formattedEstimate"></span>
                            </span>
                            <span x-show="formattedEstimate === ''">Optional integer minutes.</span>
                        </p>
                        @error('estimated_minutes')
                            <p id="work-item-estimated-minutes-error" class="mt-1.5 text-xs font-medium text-danger" role="alert">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="work-item-due-date" class="block text-sm font-medium text-text-primary">
                            Due Date
                        </label>
                        <input
                            id="work-item-due-date"
                            name="due_date"
                            type="date"
                            value="{{ $dueDateValue }}"
                            @error('due_date') aria-invalid="true" aria-describedby="work-item-due-date-error" @enderror
                            class="mt-1.5 block w-full rounded-lg border bg-surface px-3.5 py-2 text-sm text-text-primary focus:outline-none focus:ring-2 {{ $errors->has('due_date') ? 'border-danger focus:border-danger focus:ring-red-200' : 'border-border focus:border-primary focus:ring-blue-200' }}"
                        >
                        <p class="mt-1 text-xs text-text-secondary">Optional target date.</p>
                        @error('due_date')
                            <p id="work-item-due-date-error" class="mt-1.5 text-xs font-medium text-danger" role="alert">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
            </x-card>
        </div>

        {{-- Classification and Assignment Sidebar --}}
        <div class="space-y-6">
            <x-card title="Classification" subtitle="Type, priority, hierarchy, and status">
                <div class="space-y-5">
                    @if ($isEdit)
                        <div class="flex items-center justify-between rounded-lg border border-border bg-background/60 px-3.5 py-2.5 text-xs">
                            <span class="font-medium text-text-secondary">Item Key</span>
                            <span class="rounded bg-slate-200/70 px-2 py-0.5 font-semibold tracking-wide text-text-primary">
                                {{ $workItem->item_key }}
                            </span>
                        </div>
                    @endif

                    <div>
                        <label for="work-item-type" class="block text-sm font-medium text-text-primary">
                            Type <span class="text-danger" aria-hidden="true">*</span>
                        </label>
                        <select
                            id="work-item-type"
                            name="type"
                            x-model="type"
                            @error('type') aria-invalid="true" aria-describedby="work-item-type-error" @enderror
                            class="mt-1.5 block w-full rounded-lg border bg-surface px-3 py-2 text-sm text-text-primary focus:outline-none focus:ring-2 {{ $errors->has('type') ? 'border-danger focus:border-danger focus:ring-red-200' : 'border-border focus:border-primary focus:ring-blue-200' }}"
                        >
                            @foreach ($types as $typeOption)
                                <option value="{{ $typeOption->value }}" @selected($selectedType === $typeOption->value)>
                                    {{ $typeOption->label() }}
                                </option>
                            @endforeach
                        </select>
                        @if ($hasActiveChildren)
                            <p class="mt-1.5 text-xs text-amber-700">
                                This Epic has active child items and cannot change type until they are detached or reassigned.
                            </p>
                        @endif
                        @error('type')
                            <p id="work-item-type-error" class="mt-1.5 text-xs font-medium text-danger" role="alert">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="work-item-priority" class="block text-sm font-medium text-text-primary">
                            Priority <span class="text-danger" aria-hidden="true">*</span>
                        </label>
                        <select
                            id="work-item-priority"
                            name="priority"
                            @error('priority') aria-invalid="true" aria-describedby="work-item-priority-error" @enderror
                            class="mt-1.5 block w-full rounded-lg border bg-surface px-3 py-2 text-sm text-text-primary focus:outline-none focus:ring-2 {{ $errors->has('priority') ? 'border-danger focus:border-danger focus:ring-red-200' : 'border-border focus:border-primary focus:ring-blue-200' }}"
                        >
                            @foreach ($priorities as $priorityOption)
                                <option value="{{ $priorityOption->value }}" @selected($selectedPriority === $priorityOption->value)>
                                    {{ $priorityOption->label() }}
                                </option>
                            @endforeach
                        </select>
                        @error('priority')
                            <p id="work-item-priority-error" class="mt-1.5 text-xs font-medium text-danger" role="alert">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="work-item-parent" class="block text-sm font-medium text-text-primary">
                            Parent Epic
                        </label>
                        <select
                            id="work-item-parent"
                            name="parent_id"
                            x-model="parentId"
                            :disabled="isEpic"
                            @error('parent_id') aria-invalid="true" aria-describedby="work-item-parent-error" @enderror
                            class="mt-1.5 block w-full rounded-lg border bg-surface px-3 py-2 text-sm text-text-primary focus:outline-none focus:ring-2 disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-500 {{ $errors->has('parent_id') ? 'border-danger focus:border-danger focus:ring-red-200' : 'border-border focus:border-primary focus:ring-blue-200' }}"
                        >
                            <option value="">No Parent Epic</option>
                            @foreach ($epics as $epic)
                                <option value="{{ $epic->id }}" @selected($selectedParentId === (string) $epic->id)>
                                    {{ $epic->item_key }}: {{ $epic->title }}
                                </option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-xs text-text-secondary" x-show="isEpic" x-cloak>
                            Epics cannot be assigned to a parent Epic.
                        </p>
                        <p class="mt-1 text-xs text-text-secondary" x-show="!isEpic">
                            Only active Epics in {{ $project->key }} can be selected.
                        </p>
                        @error('parent_id')
                            <p id="work-item-parent-error" class="mt-1.5 text-xs font-medium text-danger" role="alert">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="rounded-lg border border-border bg-background/60 p-3.5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-medium uppercase tracking-wide text-text-secondary">Status</span>
                            <x-work-item.status-badge :status="$isEdit ? $workItem->status : \App\Enums\WorkItemStatus::Todo" />
                        </div>
                        <p class="mt-1.5 text-xs text-text-secondary">
                            @if ($isEdit)
                                Status is read-only during editing and changes through board workflow transitions.
                            @else
                                New work items always start in To Do status.
                            @endif
                        </p>
                    </div>
                </div>
            </x-card>

            <x-card title="Assignment" subtitle="Eligible active members of {{ $project->key }}">
                @if ($canAssign)
                    <div>
                        <label for="work-item-assignee" class="block text-sm font-medium text-text-primary">
                            Assignee
                        </label>
                        <select
                            id="work-item-assignee"
                            name="assignee_id"
                            @error('assignee_id') aria-invalid="true" aria-describedby="work-item-assignee-error" @enderror
                            class="mt-1.5 block w-full rounded-lg border bg-surface px-3 py-2 text-sm text-text-primary focus:outline-none focus:ring-2 {{ $errors->has('assignee_id') ? 'border-danger focus:border-danger focus:ring-red-200' : 'border-border focus:border-primary focus:ring-blue-200' }}"
                        >
                            <option value="">Unassigned</option>
                            @foreach ($eligibleAssignees as $member)
                                <option value="{{ $member->id }}" @selected($selectedAssigneeId === (string) $member->id)>
                                    {{ $member->name }} ({{ $member->role->label() }})
                                </option>
                            @endforeach
                        </select>
                        @if ($eligibleAssignees->isEmpty())
                            <p class="mt-1.5 text-xs text-amber-700">
                                No explicit project members are currently available to assign.
                            </p>
                        @else
                            <p class="mt-1 text-xs text-text-secondary">
                                Only active users with explicit membership in {{ $project->key }} are eligible.
                            </p>
                        @endif
                        @error('assignee_id')
                            <p id="work-item-assignee-error" class="mt-1.5 text-xs font-medium text-danger" role="alert">{{ $message }}</p>
                        @enderror
                    </div>
                @else
                    <div class="space-y-2">
                        <p class="text-xs font-medium uppercase tracking-wide text-text-secondary">Current Assignee</p>
                        @if ($isEdit && $workItem->assignee)
                            <div class="flex items-center gap-2.5">
                                <x-avatar :user="$workItem->assignee" size="sm" tone="primary" />
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-medium text-text-primary">{{ $workItem->assignee->name }}</p>
                                    <p class="truncate text-xs text-text-secondary">{{ $workItem->assignee->role->label() }}</p>
                                </div>
                            </div>
                        @else
                            <p class="text-sm text-text-secondary">Unassigned</p>
                        @endif
                        <p class="text-xs text-text-secondary">
                            Only Admin, the managing Project Manager, or the assigned Product Owner can assign work items.
                        </p>
                        @error('assignee_id')
                            <p class="mt-1.5 text-xs font-medium text-danger" role="alert">{{ $message }}</p>
                        @enderror
                    </div>
                @endif
            </x-card>
        </div>
    </div>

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
                <i data-lucide="check" class="h-4 w-4" aria-hidden="true"></i>
                <span>{{ $submitLabel }}</span>
            </span>
            <span x-show="submitting" x-cloak class="inline-flex items-center gap-2">
                <i data-lucide="loader-2" class="h-4 w-4 animate-spin" aria-hidden="true"></i>
                <span>Saving...</span>
            </span>
        </button>
    </div>
</form>
