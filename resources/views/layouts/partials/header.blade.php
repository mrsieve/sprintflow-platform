<header class="sticky top-0 z-20 flex h-16 shrink-0 items-center justify-between gap-3 border-b border-border bg-surface px-4 sm:px-6 lg:px-8">
    {{-- Left: Mobile Menu Toggle and Breadcrumbs --}}
    <div class="flex min-w-0 items-center gap-3">
        <button
            type="button"
            @click="openSidebar()"
            aria-label="Open navigation menu"
            aria-controls="app-sidebar"
            :aria-expanded="sidebarOpen.toString()"
            class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-border bg-surface text-text-secondary transition-colors duration-150 hover:bg-background hover:text-text-primary focus:outline-none focus:ring-2 focus:ring-blue-200 lg:hidden"
        >
            <i data-lucide="menu" class="h-4 w-4" aria-hidden="true"></i>
        </button>

        <x-breadcrumb :items="$breadcrumbs" />
    </div>

    {{-- Right: Project Selector, Notifications, User Profile Dropdown --}}
    <div class="flex shrink-0 items-center gap-2 sm:gap-3">
        {{-- Current Project Selector --}}
        @if ($accessibleProjects->isNotEmpty())
            @php
                $selectorRoute = match (true) {
                    request()->routeIs('members.*') => 'members.index',
                    request()->routeIs('backlog.*') => 'backlog.index',
                    request()->routeIs('board.*') => 'board.index',
                    default => 'dashboard',
                };
            @endphp
            <x-dropdown align="right" width="w-64">
                <x-slot:trigger>
                    <button
                        type="button"
                        aria-haspopup="menu"
                        class="inline-flex h-9 max-w-[140px] min-w-0 items-center gap-2 rounded-lg border border-border bg-surface px-2.5 text-sm font-medium text-text-primary transition-colors duration-150 hover:bg-background focus:outline-none focus:ring-2 focus:ring-blue-200 sm:max-w-[240px] sm:px-3"
                    >
                        <i data-lucide="folder-kanban" class="h-4 w-4 shrink-0 text-text-secondary" aria-hidden="true"></i>
                        <span class="hidden truncate sm:inline">
                            {{ $currentProject ? $currentProject->key.' - '.$currentProject->name : 'All Projects' }}
                        </span>
                        <span class="truncate sm:hidden">
                            {{ $currentProject ? $currentProject->key : 'Projects' }}
                        </span>
                        <i data-lucide="chevrons-up-down" class="h-3.5 w-3.5 shrink-0 text-text-secondary" aria-hidden="true"></i>
                    </button>
                </x-slot:trigger>

                <div class="px-3 py-1.5">
                    <p class="text-[11px] font-semibold uppercase tracking-wide text-text-secondary">
                        Project context
                    </p>
                </div>

                <a
                    href="{{ route($selectorRoute) }}"
                    class="flex items-center justify-between gap-2 px-3 py-2 text-sm transition-colors duration-150 hover:bg-background {{ $currentProject === null ? 'bg-blue-50/70 font-medium text-primary' : 'text-text-primary' }}"
                >
                    <span class="truncate">All Projects</span>
                    @if ($currentProject === null)
                        <i data-lucide="check" class="h-4 w-4 shrink-0 text-primary" aria-hidden="true"></i>
                    @endif
                </a>

                <div class="my-1 border-t border-border"></div>

                <div class="max-h-60 overflow-y-auto">
                    @foreach ($accessibleProjects as $project)
                        @php
                            $isSelected = $currentProject && $currentProject->id === $project->id;
                        @endphp
                        <a
                            href="{{ route($selectorRoute, ['project' => $project->key]) }}"
                            class="flex items-center justify-between gap-2 px-3 py-2 text-sm transition-colors duration-150 hover:bg-background {{ $isSelected ? 'bg-blue-50/70 font-medium text-primary' : 'text-text-primary' }}"
                        >
                            <span class="min-w-0">
                                <span class="block truncate">{{ $project->name }}</span>
                                <span class="block text-[11px] text-text-secondary">
                                    {{ $project->key }} | {{ $project->profile->label() }}
                                </span>
                            </span>
                            @if ($isSelected)
                                <i data-lucide="check" class="h-4 w-4 shrink-0 text-primary" aria-hidden="true"></i>
                            @endif
                        </a>
                    @endforeach
                </div>
            </x-dropdown>
        @else
            <span class="hidden items-center gap-1.5 rounded-lg border border-border bg-background px-2.5 py-1.5 text-xs font-medium text-text-secondary sm:inline-flex">
                <i data-lucide="folder-open" class="h-3.5 w-3.5" aria-hidden="true"></i>
                No projects
            </span>
        @endif

        {{-- Notification Bell (Empty State until Notifications Module) --}}
        <x-dropdown align="right" width="w-72 sm:w-80">
            <x-slot:trigger>
                <button
                    type="button"
                    aria-label="Notifications"
                    aria-haspopup="menu"
                    class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-border bg-surface text-text-secondary transition-colors duration-150 hover:bg-background hover:text-text-primary focus:outline-none focus:ring-2 focus:ring-blue-200"
                >
                    <i data-lucide="bell" class="h-4 w-4" aria-hidden="true"></i>
                </button>
            </x-slot:trigger>

            <div class="border-b border-border px-4 py-2.5">
                <p class="text-sm font-semibold text-text-primary">Notifications</p>
            </div>

            <div class="px-4 py-6 text-center">
                <span class="mx-auto flex h-10 w-10 items-center justify-center rounded-full bg-slate-100 text-text-secondary" aria-hidden="true">
                    <i data-lucide="inbox" class="h-5 w-5"></i>
                </span>
                <p class="mt-3 text-sm font-medium text-text-primary">No notifications yet</p>
                <p class="mt-1 text-xs text-text-secondary">
                    Bug and sprint alerts will appear here when available.
                </p>
            </div>
        </x-dropdown>

        {{-- User Profile Dropdown --}}
        @if ($authUser)
            <x-dropdown align="right" width="w-60">
                <x-slot:trigger>
                    <button
                        type="button"
                        aria-label="User menu"
                        aria-haspopup="menu"
                        class="inline-flex h-9 items-center gap-2 rounded-lg border border-transparent px-1.5 transition-colors duration-150 hover:border-border hover:bg-background focus:outline-none focus:ring-2 focus:ring-blue-200 sm:pr-2.5"
                    >
                        <x-avatar :user="$authUser" size="sm" tone="primary" />
                        <span class="hidden max-w-[130px] truncate text-sm font-medium text-text-primary md:inline">
                            {{ $authUser->name }}
                        </span>
                        <i data-lucide="chevron-down" class="hidden h-3.5 w-3.5 text-text-secondary md:inline" aria-hidden="true"></i>
                    </button>
                </x-slot:trigger>

                <div class="border-b border-border px-4 py-3">
                    <p class="truncate text-sm font-semibold text-text-primary">{{ $authUser->name }}</p>
                    <p class="mt-0.5 truncate text-xs text-text-secondary">{{ $authUser->email }}</p>
                    <div class="mt-2">
                        <x-badge variant="primary" size="sm">{{ $authUser->role->label() }}</x-badge>
                    </div>
                </div>

                <div class="py-1">
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button
                            type="submit"
                            class="flex w-full items-center gap-2.5 px-4 py-2 text-left text-sm font-medium text-text-primary transition-colors duration-150 hover:bg-background focus:bg-background focus:outline-none"
                        >
                            <i data-lucide="log-out" class="h-4 w-4 text-text-secondary" aria-hidden="true"></i>
                            <span>Sign Out</span>
                        </button>
                    </form>
                </div>
            </x-dropdown>
        @endif
    </div>
</header>
