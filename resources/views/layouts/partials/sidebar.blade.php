<aside
    id="app-sidebar"
    aria-label="Primary navigation"
    :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'"
    class="fixed inset-y-0 left-0 z-50 flex w-[248px] -translate-x-full flex-col bg-sidebar text-white transition-transform duration-200 ease-out lg:z-30 lg:translate-x-0"
>
    {{-- Brand Header --}}
    <div class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-white/10 px-5">
        <a
            href="{{ route('dashboard') }}"
            class="inline-flex items-center rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-400"
        >
            <x-app-logo variant="dark" size="sm" />
        </a>

        <button
            type="button"
            @click="closeSidebar()"
            aria-label="Close navigation menu"
            class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-slate-300 transition-colors duration-150 hover:bg-sidebar-hover hover:text-white focus:outline-none focus:ring-2 focus:ring-blue-400 lg:hidden"
        >
            <i data-lucide="x" class="h-4 w-4" aria-hidden="true"></i>
        </button>
    </div>

    {{-- Navigation Groups --}}
    <nav class="flex-1 overflow-y-auto px-3 py-5" aria-label="Workspace modules">
        <div class="space-y-6">
            @foreach ($navigationGroups as $group)
                <div>
                    <p class="mb-2 px-3 text-[11px] font-semibold uppercase tracking-wider text-slate-400">
                        {{ $group['label'] }}
                    </p>

                    <ul class="space-y-1">
                        @foreach ($group['items'] as $item)
                            <li>
                                @if ($item['enabled'] && $item['url'])
                                    <a
                                        href="{{ $item['url'] }}"
                                        @if ($item['active']) aria-current="page" @endif
                                        class="group flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition-colors duration-150 focus:outline-none focus:ring-2 focus:ring-blue-400 {{ $item['active'] ? 'bg-primary text-white shadow-xs' : 'text-slate-300 hover:bg-sidebar-hover hover:text-white' }}"
                                    >
                                        <i
                                            data-lucide="{{ $item['icon'] }}"
                                            class="h-[18px] w-[18px] shrink-0 {{ $item['active'] ? 'text-white' : 'text-slate-400 group-hover:text-white' }}"
                                            aria-hidden="true"
                                        ></i>
                                        <span class="truncate">{{ $item['label'] }}</span>
                                    </a>
                                @else
                                    <span
                                        aria-disabled="true"
                                        class="flex cursor-not-allowed items-center justify-between gap-2 rounded-lg px-3 py-2 text-sm font-medium text-slate-400/75"
                                    >
                                        <span class="flex min-w-0 items-center gap-3">
                                            <i
                                                data-lucide="{{ $item['icon'] }}"
                                                class="h-[18px] w-[18px] shrink-0 text-slate-500"
                                                aria-hidden="true"
                                            ></i>
                                            <span class="truncate">{{ $item['label'] }}</span>
                                        </span>
                                        <span class="shrink-0 rounded bg-white/10 px-1.5 py-0.5 text-[10px] font-medium uppercase tracking-wide text-slate-300">
                                            Soon
                                        </span>
                                    </span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </div>
    </nav>

    {{-- User Footer --}}
    @if ($authUser)
        <div class="shrink-0 border-t border-white/10 p-3">
            <div class="flex items-center gap-2.5 rounded-lg bg-white/5 px-2.5 py-2.5">
                <x-avatar :user="$authUser" size="md" tone="primary" />

                <div class="min-w-0 flex-1 leading-tight">
                    <p class="truncate text-sm font-medium text-white">{{ $authUser->name }}</p>
                    <p class="mt-0.5 truncate text-xs text-slate-400">{{ $authUser->role->label() }}</p>
                </div>

                <form method="POST" action="{{ route('logout') }}" class="shrink-0">
                    @csrf
                    <button
                        type="submit"
                        title="Sign out"
                        aria-label="Sign out"
                        class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-slate-400 transition-colors duration-150 hover:bg-sidebar-hover hover:text-white focus:outline-none focus:ring-2 focus:ring-blue-400"
                    >
                        <i data-lucide="log-out" class="h-4 w-4" aria-hidden="true"></i>
                    </button>
                </form>
            </div>
        </div>
    @endif
</aside>
