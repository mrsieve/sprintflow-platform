@extends('layouts.guest')

@section('title', 'Dashboard - '.config('app.name', 'SprintFlow'))

@section('content')
@php
    $user = auth()->user();
    $initials = collect(explode(' ', trim($user->name)))
        ->filter()
        ->take(2)
        ->map(fn (string $part) => strtoupper(substr($part, 0, 1)))
        ->implode('');
@endphp

<div class="min-h-screen bg-background">
    <header class="border-b border-border bg-surface">
        <div class="mx-auto flex h-16 max-w-6xl items-center justify-between gap-4 px-4 sm:px-6 lg:px-8">
            <a href="{{ route('dashboard') }}" class="inline-flex items-center gap-2.5">
                <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-sidebar text-white">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <rect x="3" y="4" width="6" height="16" rx="1.5" />
                        <rect x="11" y="4" width="10" height="7" rx="1.5" />
                        <rect x="11" y="13" width="10" height="7" rx="1.5" />
                    </svg>
                </span>
                <span class="text-base font-semibold tracking-tight text-text-primary">{{ config('app.name', 'SprintFlow') }}</span>
            </a>

            <div class="flex items-center gap-3 sm:gap-4">
                <div class="hidden items-center gap-2.5 sm:flex">
                    <span class="flex h-8 w-8 items-center justify-center rounded-full bg-primary text-xs font-semibold text-white">
                        {{ $initials }}
                    </span>
                    <div class="text-right leading-tight">
                        <p class="text-sm font-medium text-text-primary">{{ $user->name }}</p>
                        <p class="text-xs text-text-secondary">{{ $user->role->label() }}</p>
                    </div>
                </div>

                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button
                        type="submit"
                        class="inline-flex items-center gap-2 rounded-lg border border-border bg-surface px-3 py-2 text-sm font-medium text-text-primary transition-colors duration-150 hover:bg-background focus:outline-none focus:ring-2 focus:ring-blue-200"
                    >
                        <i data-lucide="log-out" class="h-4 w-4 text-text-secondary" aria-hidden="true"></i>
                        <span>Sign Out</span>
                    </button>
                </form>
            </div>
        </div>
    </header>

    <main class="mx-auto max-w-6xl px-4 py-8 sm:px-6 lg:px-8">
        <div class="rounded-xl border border-border bg-surface p-6 shadow-xs sm:p-8">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-text-primary sm:text-[26px]">
                        Welcome back, {{ $user->name }}
                    </h1>
                    <p class="mt-2 text-sm text-text-secondary">
                        You are signed in to your SprintFlow workspace.
                    </p>
                </div>
                <span class="inline-flex items-center gap-1.5 rounded-full bg-blue-50 px-3 py-1 text-xs font-medium text-primary">
                    <i data-lucide="shield-check" class="h-3.5 w-3.5" aria-hidden="true"></i>
                    {{ $user->role->label() }}
                </span>
            </div>

            <dl class="mt-6 grid gap-4 border-t border-border pt-6 sm:grid-cols-2">
                <div class="rounded-lg bg-background p-4">
                    <dt class="flex items-center gap-1.5 text-xs font-medium uppercase tracking-wide text-text-secondary">
                        <i data-lucide="user" class="h-3.5 w-3.5" aria-hidden="true"></i>
                        Email
                    </dt>
                    <dd class="mt-1.5 text-sm font-medium text-text-primary">{{ $user->email }}</dd>
                </div>
                <div class="rounded-lg bg-background p-4">
                    <dt class="flex items-center gap-1.5 text-xs font-medium uppercase tracking-wide text-text-secondary">
                        <i data-lucide="shield-check" class="h-3.5 w-3.5" aria-hidden="true"></i>
                        Role
                    </dt>
                    <dd class="mt-1.5 text-sm font-medium text-text-primary">{{ $user->role->label() }}</dd>
                </div>
            </dl>
        </div>
    </main>
</div>
@endsection
