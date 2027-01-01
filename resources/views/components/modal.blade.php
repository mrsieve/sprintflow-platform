@props([
    'name',
    'title',
    'maxWidth' => 'max-w-lg',
])

<div
    x-data="{
        open: false,
        modalName: @js($name),
        show() {
            this.open = true;
            document.body.classList.add('overflow-hidden');
        },
        close() {
            this.open = false;
            document.body.classList.remove('overflow-hidden');
        }
    }"
    x-on:open-modal.window="if ($event.detail === modalName) show()"
    x-on:close-modal.window="if ($event.detail === modalName) close()"
    x-on:keydown.escape.window="if (open) close()"
    x-show="open"
    x-cloak
    class="fixed inset-0 z-50 flex items-center justify-center p-4"
    role="dialog"
    aria-modal="true"
    aria-labelledby="{{ $name }}-modal-title"
>
    <div
        x-show="open"
        x-transition:enter="transition ease-out duration-150"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-100"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        @click="close()"
        class="fixed inset-0 bg-slate-900/50 backdrop-blur-[1px]"
        aria-hidden="true"
    ></div>

    <div
        x-show="open"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0 translate-y-2 sm:scale-95"
        x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
        x-transition:leave-end="opacity-0 translate-y-2 sm:scale-95"
        class="relative z-10 w-full {{ $maxWidth }} overflow-hidden rounded-xl border border-border bg-surface shadow-xl"
    >
        <div class="flex items-center justify-between gap-4 border-b border-border px-5 py-4 sm:px-6">
            <h2 id="{{ $name }}-modal-title" class="text-base font-semibold text-text-primary">
                {{ $title }}
            </h2>
            <button
                type="button"
                @click="close()"
                aria-label="Close dialog"
                class="rounded-lg p-1 text-text-secondary transition-colors duration-150 hover:bg-slate-100 hover:text-text-primary focus:outline-none focus:ring-2 focus:ring-blue-200"
            >
                <i data-lucide="x" class="h-4 w-4" aria-hidden="true"></i>
            </button>
        </div>

        <div class="px-5 py-4 sm:px-6">
            {{ $slot }}
        </div>

        @isset($footer)
            <div class="flex items-center justify-end gap-2.5 border-t border-border bg-background/60 px-5 py-3.5 sm:px-6">
                {{ $footer }}
            </div>
        @endisset
    </div>
</div>
