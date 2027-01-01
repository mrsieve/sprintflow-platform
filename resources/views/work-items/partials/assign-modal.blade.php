@php
    $currentAssigneeId = (string) old('assignee_id', $workItem->assignee_id ?? '');
    $openAssignModalOnLoad = $errors->has('assignee_id');
@endphp

<div
    x-data="{ assigning: false }"
    @if ($openAssignModalOnLoad)
        x-init="$nextTick(() => $dispatch('open-modal', 'assign-work-item'))"
    @endif
    @pageshow.window="assigning = false"
>
    <x-modal name="assign-work-item" title="Assign Work Item" maxWidth="max-w-md">
        <form
            id="assign-work-item-form"
            method="POST"
            action="{{ route('projects.work-items.assign', [$project, $workItem]) }}"
            novalidate
            @submit="assigning = true"
            class="space-y-4"
        >
            @csrf
            @method('PATCH')

            <p class="text-sm text-text-secondary">
                Choose an active project member to assign to
                <span class="font-semibold text-text-primary">{{ $workItem->item_key }}</span>.
            </p>

            <div>
                <label for="modal-work-item-assignee" class="block text-sm font-medium text-text-primary">
                    Assignee
                </label>
                <select
                    id="modal-work-item-assignee"
                    name="assignee_id"
                    @error('assignee_id') aria-invalid="true" aria-describedby="modal-work-item-assignee-error" @enderror
                    class="mt-1.5 block w-full rounded-lg border bg-surface px-3 py-2 text-sm text-text-primary focus:outline-none focus:ring-2 {{ $errors->has('assignee_id') ? 'border-danger focus:border-danger focus:ring-red-200' : 'border-border focus:border-primary focus:ring-blue-200' }}"
                >
                    <option value="">Unassigned</option>
                    @foreach ($eligibleAssignees as $member)
                        <option value="{{ $member->id }}" @selected($currentAssigneeId === (string) $member->id)>
                            {{ $member->name }} ({{ $member->role->label() }})
                        </option>
                    @endforeach
                </select>
                <p class="mt-1 text-xs text-text-secondary">
                    Only active users with explicit membership in {{ $project->key }} can be assigned.
                </p>
                @error('assignee_id')
                    <p id="modal-work-item-assignee-error" class="mt-1.5 text-xs font-medium text-danger" role="alert">{{ $message }}</p>
                @enderror
            </div>
        </form>

        <x-slot:footer>
            <x-button variant="secondary" @click="$dispatch('close-modal', 'assign-work-item')">
                Cancel
            </x-button>

            <button
                type="submit"
                form="assign-work-item-form"
                :disabled="assigning"
                class="inline-flex items-center justify-center gap-2 rounded-lg bg-primary px-4 py-2 text-sm font-medium text-white shadow-xs transition-colors duration-150 hover:bg-primary-hover focus:outline-none focus:ring-2 focus:ring-blue-300 focus:ring-offset-1 disabled:cursor-not-allowed disabled:opacity-60"
            >
                <span x-show="!assigning">Save Assignment</span>
                <span x-show="assigning" x-cloak class="inline-flex items-center gap-1.5">
                    <i data-lucide="loader-2" class="h-4 w-4 animate-spin" aria-hidden="true"></i>
                    <span>Saving...</span>
                </span>
            </button>
        </x-slot:footer>
    </x-modal>
</div>
