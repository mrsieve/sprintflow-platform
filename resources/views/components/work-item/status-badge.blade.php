@props([
    'status',
    'size' => 'sm',
])

@php
    $resolvedStatus = $status instanceof \App\Enums\WorkItemStatus
        ? $status
        : \App\Enums\WorkItemStatus::from((string) $status);

    $variant = match ($resolvedStatus) {
        \App\Enums\WorkItemStatus::Todo => 'neutral',
        \App\Enums\WorkItemStatus::InProgress => 'primary',
        \App\Enums\WorkItemStatus::Review => 'warning',
        \App\Enums\WorkItemStatus::Done => 'success',
    };
@endphp

<x-badge :variant="$variant" :size="$size" :dot="true" {{ $attributes }}>
    <span>{{ $resolvedStatus->label() }}</span>
</x-badge>
