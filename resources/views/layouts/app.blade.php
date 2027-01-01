@php
    $authUser = $user ?? auth()->user();
    $layoutAccessibleProjects = $accessibleProjects ?? collect();
    $layoutCurrentProject = $currentProject ?? null;
    $layoutNavigationGroups = $navigationGroups
        ?? ($authUser ? app(\App\Services\NavigationService::class)->forUser($authUser, $layoutCurrentProject, $layoutAccessibleProjects) : []);
    $layoutBreadcrumbs = $breadcrumbs ?? [
        ['label' => 'Dashboard', 'url' => route('dashboard')],
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', config('app.name', 'SprintFlow'))</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-background font-sans text-text-primary antialiased">
    <a
        href="#main-content"
        class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-[60] focus:rounded-lg focus:bg-primary focus:px-4 focus:py-2 focus:text-sm focus:font-medium focus:text-white focus:shadow-lg focus:outline-none focus:ring-2 focus:ring-blue-200"
    >
        Skip to main content
    </a>

    <div
        class="min-h-screen"
        x-data="{
            sidebarOpen: false,
            openSidebar() {
                this.sidebarOpen = true;
                document.body.classList.add('overflow-hidden');
            },
            closeSidebar() {
                this.sidebarOpen = false;
                document.body.classList.remove('overflow-hidden');
            }
        }"
        @keydown.escape.window="if (sidebarOpen) closeSidebar()"
        @resize.window="if (window.innerWidth >= 1024 && sidebarOpen) closeSidebar()"
    >
        {{-- Mobile and Tablet Backdrop --}}
        <div
            x-show="sidebarOpen"
            x-cloak
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            @click="closeSidebar()"
            class="fixed inset-0 z-40 bg-slate-900/50 backdrop-blur-[1px] lg:hidden"
            aria-hidden="true"
        ></div>

        {{-- Sidebar (Fixed 248px on Desktop, Slide-over Drawer on Mobile/Tablet) --}}
        @include('layouts.partials.sidebar', [
            'authUser' => $authUser,
            'navigationGroups' => $layoutNavigationGroups,
        ])

        {{-- Content Column --}}
        <div class="flex min-h-screen flex-col lg:pl-[248px]">
            @include('layouts.partials.header', [
                'authUser' => $authUser,
                'breadcrumbs' => $layoutBreadcrumbs,
                'accessibleProjects' => $layoutAccessibleProjects,
                'currentProject' => $layoutCurrentProject,
            ])

            <main id="main-content" class="flex-1 px-4 py-6 sm:px-6 lg:px-8">
                <div class="mx-auto w-full max-w-7xl">
                    @if (View::hasSection('page-header'))
                        @yield('page-header')
                    @elseif (View::hasSection('page-title'))
                        <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
                            <div class="min-w-0">
                                <h1 class="text-[26px] font-bold leading-tight tracking-tight text-text-primary sm:text-[28px]">
                                    @yield('page-title')
                                </h1>
                                @hasSection('page-subtitle')
                                    <p class="mt-1 text-sm text-text-secondary">
                                        @yield('page-subtitle')
                                    </p>
                                @endif
                            </div>
                            @hasSection('page-actions')
                                <div class="flex shrink-0 items-center gap-2.5">
                                    @yield('page-actions')
                                </div>
                            @endif
                        </div>
                    @endif

                    @yield('content')
                </div>
            </main>
        </div>
    </div>

    <x-toast />
    @stack('modals')
</body>
</html>
