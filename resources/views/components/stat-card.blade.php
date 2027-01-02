@props([
    'label',
    'value',
    'description' => null,
    'icon' => null,
    'tone' => 'primary',
])

@php
    $iconToneClasses = match ($tone) {
        'success' => 'bg-green-50 text-success',
        'warning' => 'bg-amber-50 text-warning',
        'danger' => 'bg-red-50 text-danger',
        'indigo' => 'bg-indigo-50 text-accent',
        'neutral' => 'bg-slate-100 text-text-secondary',
        default => 'bg-blue-50 text-primary',
    };
@endphp

<div {{ $attributes->merge(['class' => 'rounded-xl border border-border bg-surface p-5 shadow-xs transition-colors duration-150']) }}>
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <p class="text-xs font-medium uppercase tracking-wide text-text-secondary">
                {{ $label }}
            </p>
            <p data-stat-value class="mt-2 text-[28px] font-bold leading-none tracking-tight text-text-primary tabular-nums">
                {{ $value }}
            </p>
        </div>

        @if ($icon)
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg {{ $iconToneClasses }}" aria-hidden="true">
                <i data-lucide="{{ $icon }}" class="h-5 w-5"></i>
            </span>
        @endif
    </div>

    @if ($description instanceof \Illuminate\View\ComponentSlot)
        <div data-stat-description class="mt-3 text-xs text-text-secondary">
            {{ $description }}
        </div>
    @elseif ($description)
        <p data-stat-description class="mt-3 text-xs text-text-secondary">
            {{ $description }}
        </p>
    @endif
</div>
