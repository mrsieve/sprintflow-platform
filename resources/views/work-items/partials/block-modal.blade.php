@php
    $isEditingBlock = (bool) $workItem->is_blocked;
    $blockErrors = $errors->blockItem;
    $openBlockModalOnLoad = $blockErrors->any();
    $currentBlockReason = old('blocked_reason', $workItem->blocked_reason ?? '');
    $currentBlockOwnerId = (string) old('blocked_owner_id', $workItem->blocked_owner_id ?? '');
    $modalTitle = $isEditingBlock ? 'Edit Blocking Details' : 'Block Work Item';
    $submitLabel = $isEditingBlock ? 'Save Changes' : 'Block Item';
@endphp

<div
    x-data="{ savingBlock: false }"
    @if ($openBlockModalOnLoad)
        x-init="$nextTick(() => $dispatch('open-modal', 'block-work-item'))"
    @endif
    @pageshow.window="savingBlock = false"
>
    <x-modal name="block-work-item" :title="$modalTitle" maxWidth="max-w-md">
        <form
            id="block-work-item-form"
            method="POST"
            action="{{ route('projects.work-items.block', [$project, $workItem]) }}"
            novalidate
            @submit="savingBlock = true"
            class="space-y-4"
        >
            @csrf
            @method('PATCH')

            <p class="text-sm text-text-secondary">
                @if ($isEditingBlock)
                    Update the blocking reason or responsible owner for
                    <span class="font-semibold text-text-primary">{{ $workItem->item_key }}</span>.
                    The original blocked timestamp will be preserved.
                @else
                    Record why
                    <span class="font-semibold text-text-primary">{{ $workItem->item_key }}</span>
                    is blocked and assign an active project member responsible for resolving it.
                @endif
            </p>

            <div>
                <label for="modal-blocked-reason" class="block text-sm font-medium text-text-primary">
                    Blocking Reason <span class="text-danger">*</span>
                </label>
                <textarea
                    id="modal-blocked-reason"
                    name="blocked_reason"
                    rows="3"
                    maxlength="1000"
                    required
                    placeholder="Describe the dependency, issue, or decision blocking this work item."
                    @if ($blockErrors->has('blocked_reason')) aria-invalid="true" aria-describedby="modal-blocked-reason-error" @endif
                    class="mt-1.5 block w-full rounded-lg border bg-surface px-3 py-2 text-sm text-text-primary placeholder:text-slate-400 focus:outline-none focus:ring-2 {{ $blockErrors->has('blocked_reason') ? 'border-danger focus:border-danger focus:ring-red-200' : 'border-border focus:border-primary focus:ring-blue-200' }}"
                >{{ $currentBlockReason }}</textarea>
                @if ($blockErrors->has('blocked_reason'))
                    <p id="modal-blocked-reason-error" class="mt-1.5 text-xs font-medium text-danger" role="alert">
                        {{ $blockErrors->first('blocked_reason') }}
                    </p>
                @endif
            </div>

            <div>
                <label for="modal-blocked-owner" class="block text-sm font-medium text-text-primary">
                    Responsible Owner <span class="text-danger">*</span>
                </label>
                <select
                    id="modal-blocked-owner"
                    name="blocked_owner_id"
                    required
                    @if ($blockErrors->has('blocked_owner_id')) aria-invalid="true" aria-describedby="modal-blocked-owner-error" @endif
                    class="mt-1.5 block w-full rounded-lg border bg-surface px-3 py-2 text-sm text-text-primary focus:outline-none focus:ring-2 {{ $blockErrors->has('blocked_owner_id') ? 'border-danger focus:border-danger focus:ring-red-200' : 'border-border focus:border-primary focus:ring-blue-200' }}"
                >
                    <option value="">Select responsible owner</option>
                    @foreach ($eligibleBlockedOwners as $member)
                        <option value="{{ $member->id }}" @selected($currentBlockOwnerId === (string) $member->id)>
                            {{ $member->name }} ({{ $member->role->label() }})
                        </option>
                    @endforeach
                </select>
                <p class="mt-1 text-xs text-text-secondary">
                    Only active users with explicit membership in {{ $project->key }} can be selected.
                </p>
                @if ($blockErrors->has('blocked_owner_id'))
                    <p id="modal-blocked-owner-error" class="mt-1.5 text-xs font-medium text-danger" role="alert">
                        {{ $blockErrors->first('blocked_owner_id') }}
                    </p>
                @endif
            </div>
        </form>

        <x-slot:footer>
            <x-button variant="secondary" @click="$dispatch('close-modal', 'block-work-item')">
                Cancel
            </x-button>

            <button
                type="submit"
                form="block-work-item-form"
                :disabled="savingBlock"
                class="inline-flex items-center justify-center gap-2 rounded-lg bg-danger px-4 py-2 text-sm font-medium text-white shadow-xs transition-colors duration-150 hover:bg-red-700 focus:outline-none focus:ring-2 focus:ring-red-300 focus:ring-offset-1 disabled:cursor-not-allowed disabled:opacity-60"
            >
                <span x-show="!savingBlock">{{ $submitLabel }}</span>
                <span x-show="savingBlock" x-cloak class="inline-flex items-center gap-1.5">
                    <i data-lucide="loader-2" class="h-4 w-4 animate-spin" aria-hidden="true"></i>
                    <span>Saving...</span>
                </span>
            </button>
        </x-slot:footer>
    </x-modal>
</div>
