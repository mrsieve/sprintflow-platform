@props([
    'title' => null,
    'subtitle' => null,
    'padding' => 'p-5 sm:p-6',
])

<section {{ $attributes->merge(['class' => 'overflow-hidden rounded-xl border border-border bg-surface shadow-xs']) }}>
    @if ($title || $subtitle || isset($actions))
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border px-5 py-4 sm:px-6">
            <div class="min-w-0">
                @if ($title)
                    <h2 class="text-[17px] font-semibold leading-snug text-text-primary">
                        {{ $title }}
                    </h2>
                @endif
                @if ($subtitle)
                    <p class="mt-0.5 text-xs text-text-secondary sm:text-[13px]">
                        {{ $subtitle }}
                    </p>
                @endif
            </div>
            @isset($actions)
                <div class="flex shrink-0 items-center gap-2">
                    {{ $actions }}
                </div>
            @endisset
        </div>
    @endif

    <div class="{{ $padding }}">
        {{ $slot }}
    </div>

    @isset($footer)
        <div class="border-t border-border bg-background/60 px-5 py-3 sm:px-6">
            {{ $footer }}
        </div>
    @endisset
</section>
