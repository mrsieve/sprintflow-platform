@props([
    'items' => [],
])

<nav aria-label="Breadcrumb" {{ $attributes->merge(['class' => 'hidden min-w-0 items-center text-sm sm:flex']) }}>
    <ol class="flex min-w-0 items-center gap-1.5">
        @foreach ($items as $item)
            <li class="flex min-w-0 items-center gap-1.5">
                @if (! $loop->first)
                    <i data-lucide="chevron-right" class="h-3.5 w-3.5 shrink-0 text-slate-400" aria-hidden="true"></i>
                @endif

                @if (! empty($item['url']) && ! $loop->last)
                    <a
                        href="{{ $item['url'] }}"
                        class="truncate font-medium text-text-secondary transition-colors duration-150 hover:text-text-primary focus:outline-none focus:underline"
                    >
                        {{ $item['label'] }}
                    </a>
                @else
                    <span
                        class="truncate font-semibold text-text-primary"
                        @if ($loop->last) aria-current="page" @endif
                    >
                        {{ $item['label'] }}
                    </span>
                @endif
            </li>
        @endforeach
    </ol>
</nav>
