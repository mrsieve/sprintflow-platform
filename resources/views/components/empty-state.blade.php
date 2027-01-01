@props([
    'icon' => 'inbox',
    'title',
    'description' => null,
])

<div {{ $attributes->merge(['class' => 'flex flex-col items-center justify-center px-6 py-10 text-center']) }}>
    <span class="flex h-12 w-12 items-center justify-center rounded-xl bg-slate-100 text-text-secondary" aria-hidden="true">
        <i data-lucide="{{ $icon }}" class="h-6 w-6"></i>
    </span>
    <h3 class="mt-4 text-sm font-semibold text-text-primary">
        {{ $title }}
    </h3>
    @if ($description)
        <p class="mt-1.5 max-w-sm text-sm text-text-secondary">
            {{ $description }}
        </p>
    @endif
    @isset($action)
        <div class="mt-5">
            {{ $action }}
        </div>
    @endisset
</div>
