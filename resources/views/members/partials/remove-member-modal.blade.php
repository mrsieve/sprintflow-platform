@php
    $returnTo = $returnTo ?? 'members';
@endphp

<div
    x-data="{ removeUrl: '', memberName: '', memberEmail: '', projectKey: '', removing: false }"
    @prepare-remove-member.window="removeUrl = $event.detail.url; memberName = $event.detail.name; memberEmail = $event.detail.email; projectKey = $event.detail.projectKey; removing = false;"
>
    <x-modal name="remove-project-member" title="Remove Project Member" maxWidth="max-w-md">
        <p class="text-sm text-text-secondary">
            Are you sure you want to remove
            <span class="font-semibold text-text-primary" x-text="memberName"></span>
            (<span class="font-medium text-text-primary" x-text="memberEmail"></span>)
            from project
            <span class="font-semibold text-text-primary" x-text="projectKey"></span>?
        </p>
        <p class="mt-2.5 text-xs text-text-secondary">
            This removes project membership access only. The user account and project ownership remain unchanged.
        </p>

        <x-slot:footer>
            <x-button variant="secondary" @click="$dispatch('close-modal', 'remove-project-member')">
                Cancel
            </x-button>

            <form method="POST" :action="removeUrl" @submit="removing = true">
                @csrf
                @method('DELETE')
                <input type="hidden" name="return_to" value="{{ $returnTo }}">
                <button
                    type="submit"
                    :disabled="removing"
                    class="inline-flex items-center justify-center gap-2 rounded-lg bg-danger px-4 py-2 text-sm font-medium text-white transition-colors duration-150 hover:bg-red-700 focus:outline-none focus:ring-2 focus:ring-red-300 focus:ring-offset-1 disabled:cursor-not-allowed disabled:opacity-60"
                >
                    <span x-show="!removing">Remove Member</span>
                    <span x-show="removing" x-cloak class="inline-flex items-center gap-1.5">
                        <i data-lucide="loader-2" class="h-4 w-4 animate-spin" aria-hidden="true"></i>
                        <span>Removing...</span>
                    </span>
                </button>
            </form>
        </x-slot:footer>
    </x-modal>
</div>
