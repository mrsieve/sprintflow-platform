@props([
    'align' => 'right',
    'width' => 'w-56',
])

@php
    $alignmentClasses = match ($align) {
        'left' => 'left-0 origin-top-left',
        default => 'right-0 origin-top-right',
    };
@endphp

<div
    class="relative"
    x-data="{ open: false }"
    @click.outside="open = false"
    @keydown.escape.window="open = false"
>
    <div @click="open = !open" :aria-expanded="open.toString()">
        {{ $trigger }}
    </div>

    <div
        x-show="open"
        x-cloak
        x-transition:enter="transition ease-out duration-150"
        x-transition:enter-start="opacity-0 scale-95"
        x-transition:enter-end="opacity-100 scale-100"
        x-transition:leave="transition ease-in duration-100"
        x-transition:leave-start="opacity-100 scale-100"
        x-transition:leave-end="opacity-0 scale-95"
        class="absolute z-40 mt-2 {{ $width }} rounded-xl border border-border bg-surface py-1.5 shadow-lg shadow-slate-900/10 {{ $alignmentClasses }}"
    >
        {{ $slot }}
    </div>
</div>
