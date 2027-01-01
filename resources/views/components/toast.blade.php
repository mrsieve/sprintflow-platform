@php
    $initialToasts = [];

    if (session('success')) {
        $initialToasts[] = ['type' => 'success', 'message' => (string) session('success')];
    } elseif (session('status')) {
        $initialToasts[] = ['type' => 'success', 'message' => (string) session('status')];
    }

    if (session('warning')) {
        $initialToasts[] = ['type' => 'warning', 'message' => (string) session('warning')];
    }

    if (session('error')) {
        $initialToasts[] = ['type' => 'error', 'message' => (string) session('error')];
    }
@endphp

<div
    x-data="{
        toasts: [],
        nextId: 1,
        init() {
            const initial = @js($initialToasts);
            initial.forEach(item => this.add(item.message, item.type));
        },
        add(message, type = 'info') {
            if (!message) return;
            const id = this.nextId++;
            this.toasts.push({ id, message, type });
            setTimeout(() => this.remove(id), 5000);
        },
        remove(id) {
            this.toasts = this.toasts.filter(toast => toast.id !== id);
        },
        borderClass(type) {
            if (type === 'success') return 'border-green-200 bg-green-50 text-green-900';
            if (type === 'error') return 'border-red-200 bg-red-50 text-red-900';
            if (type === 'warning') return 'border-amber-200 bg-amber-50 text-amber-900';
            return 'border-blue-200 bg-blue-50 text-blue-900';
        }
    }"
    @toast.window="add($event.detail?.message ?? '', $event.detail?.type ?? 'info')"
    aria-live="polite"
    aria-atomic="true"
    class="pointer-events-none fixed right-4 bottom-4 z-50 flex w-full max-w-sm flex-col gap-2 sm:right-6 sm:bottom-6"
>
    <template x-for="toast in toasts" :key="toast.id">
        <div
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0 translate-y-2"
            x-transition:enter-end="opacity-100 translate-y-0"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100 translate-y-0"
            x-transition:leave-end="opacity-0 translate-y-2"
            :class="borderClass(toast.type)"
            class="pointer-events-auto flex items-start gap-2.5 rounded-xl border px-4 py-3 text-sm shadow-lg shadow-slate-900/10"
            role="status"
        >
            <p class="min-w-0 flex-1 font-medium" x-text="toast.message"></p>
            <button
                type="button"
                @click="remove(toast.id)"
                aria-label="Dismiss notification"
                class="shrink-0 rounded p-0.5 opacity-70 transition-opacity duration-150 hover:opacity-100 focus:outline-none focus:ring-2 focus:ring-current"
            >
                <span aria-hidden="true" class="block text-base leading-none">&times;</span>
            </button>
        </div>
    </template>
</div>
