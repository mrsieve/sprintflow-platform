@props([
    'variant' => 'info',
    'dismissible' => false,
])

@php
    $role = in_array($variant, ['error', 'warning'], true) ? 'alert' : 'status';

    $styles = match ($variant) {
        'success' => 'border-green-200 bg-green-50 text-green-800',
        'error' => 'border-red-200 bg-red-50 text-red-800',
        'warning' => 'border-amber-200 bg-amber-50 text-amber-800',
        default => 'border-blue-200 bg-blue-50 text-blue-800',
    };

    $icon = match ($variant) {
        'success' => 'check-circle-2',
        'error' => 'alert-circle',
        'warning' => 'alert-triangle',
        default => 'info',
    };

    $iconColor = match ($variant) {
        'success' => 'text-success',
        'error' => 'text-danger',
        'warning' => 'text-warning',
        default => 'text-primary',
    };
@endphp

<div
    @if ($dismissible)
        x-data="{ visible: true }"
        x-show="visible"
        x-transition.opacity.duration.150ms
    @endif
    role="{{ $role }}"
    {{ $attributes->merge(['class' => "flex items-start gap-2.5 rounded-lg border px-3.5 py-3 text-sm {$styles}"]) }}
>
    <i data-lucide="{{ $icon }}" class="mt-0.5 h-4 w-4 shrink-0 {{ $iconColor }}" aria-hidden="true"></i>
    <div class="min-w-0 flex-1">{{ $slot }}</div>

    @if ($dismissible)
        <button
            type="button"
            @click="visible = false"
            aria-label="Dismiss message"
            class="shrink-0 rounded p-0.5 opacity-70 transition-opacity duration-150 hover:opacity-100 focus:outline-none focus:ring-2 focus:ring-current"
        >
            <i data-lucide="x" class="h-4 w-4" aria-hidden="true"></i>
        </button>
    @endif
</div>
