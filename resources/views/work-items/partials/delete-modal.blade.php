<div
    x-data="{
        deleting: false,
        actionUrl: '',
        itemKey: '',
        itemTitle: '',
        isEpic: false,
        childCount: 0
    }"
    @prepare-delete-work-item.window="
        deleting = false;
        actionUrl = $event.detail.url;
        itemKey = $event.detail.key;
        itemTitle = $event.detail.title;
        isEpic = Boolean($event.detail.isEpic);
        childCount = Number($event.detail.childCount ?? 0);
    "
    @pageshow.window="deleting = false"
>
    <x-modal name="delete-work-item" title="Delete Work Item" maxWidth="max-w-md">
        <div class="space-y-3 text-sm text-text-secondary">
            <p>
                Are you sure you want to delete
                <span class="font-semibold text-text-primary" x-text="itemKey"></span>:
                <span class="font-semibold text-text-primary" x-text="itemTitle"></span>?
            </p>
            <p class="text-xs">
                Work items are soft-deleted to preserve historical records. Item keys are never reused.
            </p>
            <div
                x-show="isEpic && childCount > 0"
                x-cloak
                class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800"
            >
                This Epic currently has
                <span class="font-semibold" x-text="childCount"></span>
                active child <span x-text="childCount === 1 ? 'item' : 'items'"></span>.
                Detach or reassign child items before deleting it.
            </div>
        </div>

        <x-slot:footer>
            <x-button variant="secondary" @click="$dispatch('close-modal', 'delete-work-item')">
                Cancel
            </x-button>

            <form method="POST" :action="actionUrl" @submit="deleting = true">
                @csrf
                @method('DELETE')
                <button
                    type="submit"
                    :disabled="deleting"
                    class="inline-flex items-center justify-center gap-2 rounded-lg bg-danger px-4 py-2 text-sm font-medium text-white transition-colors duration-150 hover:bg-red-700 focus:outline-none focus:ring-2 focus:ring-red-300 focus:ring-offset-1 disabled:cursor-not-allowed disabled:opacity-60"
                >
                    <span x-show="!deleting">Delete Work Item</span>
                    <span x-show="deleting" x-cloak class="inline-flex items-center gap-1.5">
                        <i data-lucide="loader-2" class="h-4 w-4 animate-spin" aria-hidden="true"></i>
                        <span>Deleting...</span>
                    </span>
                </button>
            </form>
        </x-slot:footer>
    </x-modal>
</div>
