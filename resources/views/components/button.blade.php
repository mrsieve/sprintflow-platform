@props([
    'variant' => 'primary',
    'size' => 'md',
    'href' => null,
    'type' => 'button',
])

@php
    $baseClasses = 'inline-flex items-center justify-center gap-2 rounded-lg font-medium transition-colors duration-150 focus:outline-none focus:ring-2 focus:ring-offset-1 disabled:cursor-not-allowed disabled:opacity-60';

    $variantClasses = match ($variant) {
        'secondary' => 'border border-border bg-surface text-text-primary hover:bg-background focus:ring-blue-200',
        'ghost' => 'bg-transparent text-text-secondary hover:bg-slate-100 hover:text-text-primary focus:ring-blue-200',
        'danger' => 'bg-danger text-white hover:bg-red-700 focus:ring-red-300',
        default => 'bg-primary text-white shadow-xs hover:bg-primary-hover focus:ring-blue-300',
    };

    $sizeClasses = match ($size) {
        'sm' => 'px-3 py-1.5 text-xs',
        'lg' => 'px-5 py-2.5 text-sm font-semibold',
        default => 'px-4 py-2 text-sm',
    };

    $classes = "{$baseClasses} {$variantClasses} {$sizeClasses}";
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>
        {{ $slot }}
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => $classes]) }}>
        {{ $slot }}
    </button>
@endif
