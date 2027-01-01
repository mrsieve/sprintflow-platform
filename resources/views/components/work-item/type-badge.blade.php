@props([
    'type',
    'size' => 'sm',
])

@php
    $resolvedType = $type instanceof \App\Enums\WorkItemType
        ? $type
        : \App\Enums\WorkItemType::from((string) $type);

    $variant = match ($resolvedType) {
        \App\Enums\WorkItemType::Epic => 'indigo',
        \App\Enums\WorkItemType::Story => 'primary',
        \App\Enums\WorkItemType::Task => 'success',
        \App\Enums\WorkItemType::Bug => 'danger',
    };

    $icon = match ($resolvedType) {
        \App\Enums\WorkItemType::Epic => 'layers',
        \App\Enums\WorkItemType::Story => 'bookmark',
        \App\Enums\WorkItemType::Task => 'check-square',
        \App\Enums\WorkItemType::Bug => 'bug',
    };
@endphp

<x-badge :variant="$variant" :size="$size" {{ $attributes }}>
    <i data-lucide="{{ $icon }}" class="h-3 w-3 shrink-0" aria-hidden="true"></i>
    <span>{{ $resolvedType->label() }}</span>
</x-badge>
