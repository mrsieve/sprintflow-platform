@props([
    'variant' => 'dark',
    'size' => 'md',
])

@php
    $isDark = $variant === 'dark';
    $boxClasses = match ($size) {
        'sm' => 'h-8 w-8 rounded-lg',
        default => 'h-9 w-9 rounded-lg',
    };
    $iconClasses = match ($size) {
        'sm' => 'h-4 w-4',
        default => 'h-5 w-5',
    };
    $textClasses = match ($size) {
        'sm' => 'text-base',
        default => 'text-[17px]',
    };
    $boxBg = $isDark ? 'bg-primary text-white shadow-sm' : 'bg-sidebar text-white';
    $textColor = $isDark ? 'text-white' : 'text-text-primary';
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-2.5']) }}>
    <span class="flex shrink-0 items-center justify-center {{ $boxClasses }} {{ $boxBg }}">
        <svg class="{{ $iconClasses }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <rect x="3" y="4" width="6" height="16" rx="1.5" />
            <rect x="11" y="4" width="10" height="7" rx="1.5" />
            <rect x="11" y="13" width="10" height="7" rx="1.5" />
        </svg>
    </span>
    <span class="font-semibold tracking-tight {{ $textClasses }} {{ $textColor }}">
        {{ config('app.name', 'SprintFlow') }}
    </span>
</span>
