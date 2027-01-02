<div
    x-data="{ unblocking: false }"
    @pageshow.window="unblocking = false"
>
    <x-modal name="unblock-work-item" title="Unblock Work Item" maxWidth="max-w-md">
        <form
            id="unblock-work-item-form"
            method="POST"
            action="{{ route('projects.work-items.unblock', [$project, $workItem]) }}"
            @submit="unblocking = true"
            class="space-y-4"
        >
            @csrf
            @method('PATCH')

            <p class="text-sm text-text-secondary">
                Confirm that the blocker for
                <span class="font-semibold text-text-primary">{{ $workItem->item_key }}</span>
                has been resolved. This will clear its blocking reason, responsible owner, and blocked timestamp.
            </p>

            @if ($workItem->blocked_reason)
                <div class="rounded-lg border border-red-200 bg-red-50/70 p-3 text-xs text-red-900">
                    <p class="font-semibold">Current Reason</p>
                    <p class="mt-1 whitespace-pre-line">{{ $workItem->blocked_reason }}</p>
                    @if ($workItem->blockedOwner)
                        <p class="mt-2 text-red-800">
                            Responsible owner: <span class="font-medium">{{ $workItem->blockedOwner->name }}</span>
                        </p>
                    @endif
                </div>
            @endif
        </form>

        <x-slot:footer>
            <x-button variant="secondary" @click="$dispatch('close-modal', 'unblock-work-item')">
                Cancel
            </x-button>

            <button
                type="submit"
                form="unblock-work-item-form"
                :disabled="unblocking"
                class="inline-flex items-center justify-center gap-2 rounded-lg bg-primary px-4 py-2 text-sm font-medium text-white shadow-xs transition-colors duration-150 hover:bg-primary-hover focus:outline-none focus:ring-2 focus:ring-blue-300 focus:ring-offset-1 disabled:cursor-not-allowed disabled:opacity-60"
            >
                <span x-show="!unblocking">Confirm Unblock</span>
                <span x-show="unblocking" x-cloak class="inline-flex items-center gap-1.5">
                    <i data-lucide="loader-2" class="h-4 w-4 animate-spin" aria-hidden="true"></i>
                    <span>Unblocking...</span>
                </span>
            </button>
        </x-slot:footer>
    </x-modal>
</div>
