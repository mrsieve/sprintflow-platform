@props([
    'user' => null,
    'initials' => null,
    'name' => null,
    'size' => 'md',
    'tone' => 'primary',
])

@php
    $displayInitials = $initials
        ?? ($user?->initials() ?? collect(preg_split('/\s+/', trim((string) $name)) ?: [])
            ->filter()
            ->take(2)
            ->map(fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1)))
            ->implode(''));

    $sizeClasses = match ($size) {
        'sm' => 'h-7 w-7 text-[11px]',
        'lg' => 'h-10 w-10 text-sm',
        default => 'h-8 w-8 text-xs',
    };

    $toneClasses = match ($tone) {
        'indigo' => 'bg-accent text-white',
        'slate' => 'bg-slate-600 text-white',
        'dark' => 'bg-sidebar text-white',
        default => 'bg-primary text-white',
    };

    $altText = $name ?? $user?->name ?? 'User avatar';
@endphp

@if ($user?->avatar)
    <img
        src="{{ $user->avatar }}"
        alt="{{ $altText }}"
        {{ $attributes->merge(['class' => "inline-flex shrink-0 rounded-full object-cover {$sizeClasses}"]) }}
    >
@else
    <span
        aria-hidden="true"
        {{ $attributes->merge(['class' => "inline-flex shrink-0 select-none items-center justify-center rounded-full font-semibold {$sizeClasses} {$toneClasses}"]) }}
    >
        {{ $displayInitials !== '' ? $displayInitials : 'U' }}
    </span>
@endif
