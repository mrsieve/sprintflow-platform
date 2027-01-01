@props([
    'priority',
    'size' => 'sm',
])

@php
    $resolvedPriority = $priority instanceof \App\Enums\WorkItemPriority
        ? $priority
        : \App\Enums\WorkItemPriority::from((string) $priority);

    $variant = match ($resolvedPriority) {
        \App\Enums\WorkItemPriority::Low => 'neutral',
        \App\Enums\WorkItemPriority::Medium => 'info',
        \App\Enums\WorkItemPriority::High => 'warning',
        \App\Enums\WorkItemPriority::Urgent => 'danger',
    };
@endphp

<x-badge :variant="$variant" :size="$size" {{ $attributes }}>
    <span>{{ $resolvedPriority->label() }}</span>
</x-badge>
