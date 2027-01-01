@php
    $returnTo = $returnTo ?? 'members';
    $openAddMemberModalOnLoad = $errors->has('user_id');
@endphp

<div
    x-data="{ submitting: false, selectedUserId: @js((string) old('user_id', '')) }"
    @if ($openAddMemberModalOnLoad)
        x-init="$nextTick(() => $dispatch('open-modal', 'add-project-member'))"
    @endif
    @pageshow.window="submitting = false"
>
    <x-modal name="add-project-member" title="Add Project Member" maxWidth="max-w-md">
        @if ($eligibleUsers->isEmpty())
            <div class="rounded-lg border border-border bg-background/70 px-4 py-5 text-center">
                <span class="mx-auto flex h-10 w-10 items-center justify-center rounded-full bg-slate-100 text-text-secondary" aria-hidden="true">
                    <i data-lucide="users" class="h-5 w-5"></i>
                </span>
                <p class="mt-3 text-sm font-medium text-text-primary">No eligible users available</p>
                <p class="mt-1 text-xs text-text-secondary">
                    All active user accounts are already assigned to {{ $project->key }}.
                </p>
            </div>

            <x-slot:footer>
                <x-button variant="secondary" @click="$dispatch('close-modal', 'add-project-member')">
                    Close
                </x-button>
            </x-slot:footer>
        @else
            <form
                id="add-project-member-form"
                method="POST"
                action="{{ route('projects.members.store', $project) }}"
                novalidate
                @submit="submitting = true"
                class="space-y-4"
            >
                @csrf
                <input type="hidden" name="return_to" value="{{ $returnTo }}">

                <p class="text-sm text-text-secondary">
                    Select an active user to assign to
                    <span class="font-semibold text-text-primary">{{ $project->name }}</span>
                    (<span class="font-semibold text-text-primary">{{ $project->key }}</span>).
                </p>

                <div>
                    <label for="add-member-user-id" class="block text-sm font-medium text-text-primary">
                        User <span class="text-danger" aria-hidden="true">*</span>
                    </label>
                    <select
                        id="add-member-user-id"
                        name="user_id"
                        x-model="selectedUserId"
                        required
                        @error('user_id') aria-invalid="true" aria-describedby="add-member-user-id-error" @enderror
                        class="mt-1.5 block w-full rounded-lg border bg-surface px-3 py-2 text-sm text-text-primary focus:outline-none focus:ring-2 {{ $errors->has('user_id') ? 'border-danger focus:border-danger focus:ring-red-200' : 'border-border focus:border-primary focus:ring-blue-200' }}"
                    >
                        <option value="">Choose a user...</option>
                        @foreach ($eligibleUsers as $eligibleUser)
                            <option value="{{ $eligibleUser->id }}" @selected((string) old('user_id') === (string) $eligibleUser->id)>
                                {{ $eligibleUser->name }} ({{ $eligibleUser->role->label() }}) - {{ $eligibleUser->email }}
                            </option>
                        @endforeach
                    </select>
                    <p class="mt-1 text-xs text-text-secondary">
                        Only active accounts not already assigned to {{ $project->key }} are listed.
                    </p>
                    @error('user_id')
                        <p id="add-member-user-id-error" class="mt-1.5 text-xs font-medium text-danger" role="alert">{{ $message }}</p>
                    @enderror
                </div>
            </form>

            <x-slot:footer>
                <x-button variant="secondary" @click="$dispatch('close-modal', 'add-project-member')">
                    Cancel
                </x-button>

                <button
                    type="submit"
                    form="add-project-member-form"
                    :disabled="submitting"
                    class="inline-flex items-center justify-center gap-2 rounded-lg bg-primary px-4 py-2 text-sm font-medium text-white shadow-xs transition-colors duration-150 hover:bg-primary-hover focus:outline-none focus:ring-2 focus:ring-blue-300 focus:ring-offset-1 disabled:cursor-not-allowed disabled:opacity-60"
                >
                    <span x-show="!submitting" class="inline-flex items-center gap-1.5">
                        <i data-lucide="user-plus" class="h-4 w-4" aria-hidden="true"></i>
                        <span>Add Member</span>
                    </span>
                    <span x-show="submitting" x-cloak class="inline-flex items-center gap-1.5">
                        <i data-lucide="loader-2" class="h-4 w-4 animate-spin" aria-hidden="true"></i>
                        <span>Adding...</span>
                    </span>
                </button>
            </x-slot:footer>
        @endif
    </x-modal>
</div>
