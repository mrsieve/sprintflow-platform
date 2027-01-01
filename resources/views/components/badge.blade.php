@props([
    'variant' => 'neutral',
    'size' => 'sm',
    'dot' => false,
])

@php
    $variantClasses = match ($variant) {
        'primary' => 'bg-blue-50 text-primary ring-blue-200/70',
        'indigo' => 'bg-indigo-50 text-accent ring-indigo-200/70',
        'success' => 'bg-green-50 text-green-700 ring-green-200/80',
        'warning' => 'bg-amber-50 text-amber-700 ring-amber-200/80',
        'danger' => 'bg-red-50 text-red-700 ring-red-200/80',
        'info' => 'bg-sky-50 text-sky-700 ring-sky-200/80',
        default => 'bg-slate-100 text-slate-700 ring-slate-200/80',
    };

    $dotClasses = match ($variant) {
        'primary' => 'bg-primary',
        'indigo' => 'bg-accent',
        'success' => 'bg-success',
        'warning' => 'bg-warning',
        'danger' => 'bg-danger',
        'info' => 'bg-sky-500',
        default => 'bg-slate-500',
    };

    $sizeClasses = match ($size) {
        'md' => 'px-2.5 py-1 text-xs',
        default => 'px-2 py-0.5 text-[11px]',
    };
@endphp

<span {{ $attributes->merge(['class' => "inline-flex items-center gap-1.5 whitespace-nowrap rounded-full font-medium ring-1 ring-inset {$sizeClasses} {$variantClasses}"]) }}>
    @if ($dot)
        <span class="h-1.5 w-1.5 shrink-0 rounded-full {{ $dotClasses }}" aria-hidden="true"></span>
    @endif
    {{ $slot }}
</span>
