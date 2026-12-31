@extends('layouts.guest')

@section('title', 'Sign In - '.config('app.name', 'SprintFlow'))

@section('content')
<div class="grid min-h-screen lg:grid-cols-12">
    {{-- Left Branding Panel (Desktop) --}}
    <section
        aria-label="SprintFlow overview"
        class="relative hidden flex-col justify-between overflow-hidden bg-gradient-to-br from-[#0F172A] via-[#132245] to-[#1E3A8A] p-10 text-white lg:col-span-6 lg:flex xl:col-span-7 xl:p-14"
    >
        <div
            aria-hidden="true"
            class="pointer-events-none absolute inset-0 opacity-20"
            style="background-image: radial-gradient(rgba(148, 163, 184, 0.35) 1px, transparent 1px); background-size: 24px 24px;"
        ></div>
        <div
            aria-hidden="true"
            class="pointer-events-none absolute -right-24 -top-24 h-80 w-80 rounded-full bg-[#2563EB]/25 blur-3xl"
        ></div>
        <div
            aria-hidden="true"
            class="pointer-events-none absolute -bottom-24 left-12 h-72 w-72 rounded-full bg-[#4F46E5]/20 blur-3xl"
        ></div>

        <div class="relative z-10">
            <div class="inline-flex items-center gap-3">
                <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-[#2563EB] shadow-lg shadow-blue-950/40">
                    <svg class="h-5 w-5 text-white" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <rect x="3" y="4" width="6" height="16" rx="1.5" />
                        <rect x="11" y="4" width="10" height="7" rx="1.5" />
                        <rect x="11" y="13" width="10" height="7" rx="1.5" />
                    </svg>
                </span>
                <span class="text-xl font-semibold tracking-tight text-white">SprintFlow</span>
            </div>
        </div>

        <div class="relative z-10 my-auto max-w-xl py-10">
            <h1 class="text-3xl font-bold leading-tight tracking-tight text-white xl:text-[34px]">
                Plan sprints, track work, and deliver with clarity.
            </h1>
            <p class="mt-4 max-w-lg text-[15px] leading-relaxed text-slate-300">
                A focused agile workspace for organizing backlogs, running Kanban boards, triaging bugs, and keeping every team role aligned.
            </p>

            {{-- Original CSS/HTML Project Management Preview Illustration --}}
            <div
                aria-hidden="true"
                class="mt-10 rounded-xl border border-white/10 bg-[#0F172A]/70 p-4 shadow-2xl shadow-slate-950/50 backdrop-blur-sm"
            >
                <div class="mb-3 flex items-center justify-between border-b border-white/10 pb-3">
                    <div class="flex items-center gap-2">
                        <span class="h-2.5 w-2.5 rounded-full bg-slate-500"></span>
                        <span class="h-2.5 w-2.5 rounded-full bg-slate-500"></span>
                        <span class="h-2.5 w-2.5 rounded-full bg-slate-500"></span>
                        <span class="ml-2 text-xs font-medium text-slate-300">Sprint Board Preview</span>
                    </div>
                    <span class="rounded-md bg-blue-500/20 px-2 py-0.5 text-[11px] font-medium text-blue-200">
                        Active Sprint
                    </span>
                </div>

                <div class="grid grid-cols-3 gap-3">
                    <div class="rounded-lg bg-white/5 p-2.5">
                        <div class="mb-2 flex items-center justify-between">
                            <span class="text-[11px] font-semibold uppercase tracking-wide text-slate-300">To do</span>
                            <span class="rounded bg-white/10 px-1.5 py-0.5 text-[10px] text-slate-300">2</span>
                        </div>
                        <div class="space-y-2">
                            <div class="rounded-md border border-white/10 bg-slate-900/80 p-2.5">
                                <span class="inline-block rounded bg-indigo-500/25 px-1.5 py-0.5 text-[10px] font-medium text-indigo-200">Story</span>
                                <div class="mt-2 h-2 w-4/5 rounded bg-slate-500/60"></div>
                                <div class="mt-1.5 h-2 w-3/5 rounded bg-slate-600/50"></div>
                                <div class="mt-3 flex items-center justify-between">
                                    <span class="h-1.5 w-6 rounded-full bg-amber-400/80"></span>
                                    <span class="flex h-5 w-5 items-center justify-center rounded-full bg-blue-600 text-[9px] font-semibold text-white">EP</span>
                                </div>
                            </div>
                            <div class="rounded-md border border-white/10 bg-slate-900/80 p-2.5">
                                <span class="inline-block rounded bg-slate-500/30 px-1.5 py-0.5 text-[10px] font-medium text-slate-200">Task</span>
                                <div class="mt-2 h-2 w-3/4 rounded bg-slate-500/60"></div>
                                <div class="mt-3 flex items-center justify-between">
                                    <span class="h-1.5 w-6 rounded-full bg-slate-400/70"></span>
                                    <span class="flex h-5 w-5 items-center justify-center rounded-full bg-slate-600 text-[9px] font-semibold text-white">SC</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="rounded-lg bg-white/5 p-2.5">
                        <div class="mb-2 flex items-center justify-between">
                            <span class="text-[11px] font-semibold uppercase tracking-wide text-blue-200">In progress</span>
                            <span class="rounded bg-blue-500/20 px-1.5 py-0.5 text-[10px] text-blue-200">2/5</span>
                        </div>
                        <div class="space-y-2">
                            <div class="rounded-md border border-blue-400/30 bg-slate-900/90 p-2.5">
                                <span class="inline-block rounded bg-blue-500/25 px-1.5 py-0.5 text-[10px] font-medium text-blue-200">Feature</span>
                                <div class="mt-2 h-2 w-full rounded bg-slate-400/70"></div>
                                <div class="mt-1.5 h-2 w-2/3 rounded bg-slate-600/60"></div>
                                <div class="mt-3 h-1.5 w-full overflow-hidden rounded-full bg-slate-700">
                                    <div class="h-full w-2/3 rounded-full bg-blue-500"></div>
                                </div>
                            </div>
                            <div class="rounded-md border border-white/10 bg-slate-900/80 p-2.5">
                                <span class="inline-block rounded bg-red-500/25 px-1.5 py-0.5 text-[10px] font-medium text-red-200">Bug</span>
                                <div class="mt-2 h-2 w-4/5 rounded bg-slate-500/60"></div>
                                <div class="mt-3 flex items-center justify-between">
                                    <span class="h-1.5 w-6 rounded-full bg-red-400/80"></span>
                                    <span class="flex h-5 w-5 items-center justify-center rounded-full bg-indigo-600 text-[9px] font-semibold text-white">OD</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="rounded-lg bg-white/5 p-2.5">
                        <div class="mb-2 flex items-center justify-between">
                            <span class="text-[11px] font-semibold uppercase tracking-wide text-emerald-200">Review</span>
                            <span class="rounded bg-emerald-500/20 px-1.5 py-0.5 text-[10px] text-emerald-200">1/3</span>
                        </div>
                        <div class="space-y-2">
                            <div class="rounded-md border border-emerald-400/25 bg-slate-900/80 p-2.5">
                                <span class="inline-block rounded bg-emerald-500/25 px-1.5 py-0.5 text-[10px] font-medium text-emerald-200">Story</span>
                                <div class="mt-2 h-2 w-5/6 rounded bg-slate-500/60"></div>
                                <div class="mt-1.5 h-2 w-1/2 rounded bg-slate-600/50"></div>
                                <div class="mt-3 flex items-center justify-between">
                                    <span class="h-1.5 w-6 rounded-full bg-emerald-400/80"></span>
                                    <span class="flex h-5 w-5 items-center justify-center rounded-full bg-emerald-600 text-[9px] font-semibold text-white">DW</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="relative z-10 flex items-center justify-between text-xs text-slate-400">
            <span>{{ config('app.name', 'SprintFlow') }} Agile Project Management</span>
            <span>Role-based workspace</span>
        </div>
    </section>

    {{-- Right Authentication Form Panel --}}
    <main class="flex min-h-screen flex-col items-center justify-center bg-surface px-5 py-10 sm:px-8 lg:col-span-6 lg:px-12 xl:col-span-5">
        <div
            class="w-full max-w-md"
            x-data="{
                email: @js(old('email', '')),
                password: '',
                showPassword: false,
                submitting: false,
                fillDemo(demoEmail, demoPassword) {
                    this.email = demoEmail;
                    this.password = demoPassword;
                }
            }"
            @pageshow.window="submitting = false"
        >
            {{-- Mobile and Tablet Brand Header --}}
            <div class="mb-8 flex items-center gap-3 lg:hidden">
                <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-primary text-white">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <rect x="3" y="4" width="6" height="16" rx="1.5" />
                        <rect x="11" y="4" width="10" height="7" rx="1.5" />
                        <rect x="11" y="13" width="10" height="7" rx="1.5" />
                    </svg>
                </span>
                <span class="text-xl font-semibold tracking-tight text-text-primary">SprintFlow</span>
            </div>

            <div>
                <h2 class="text-[26px] font-bold tracking-tight text-text-primary sm:text-[28px]">
                    Sign in to SprintFlow
                </h2>
                <p class="mt-2 text-sm text-text-secondary">
                    Enter your email address and password to continue.
                </p>
            </div>

            @if (session('status'))
                <div
                    role="status"
                    class="mt-6 flex items-start gap-2.5 rounded-lg border border-green-200 bg-green-50 px-3.5 py-3 text-sm text-green-800"
                >
                    <i data-lucide="check-circle-2" class="mt-0.5 h-4 w-4 shrink-0 text-success" aria-hidden="true"></i>
                    <span>{{ session('status') }}</span>
                </div>
            @endif

            @if ($errors->any())
                <div
                    role="alert"
                    class="mt-6 flex items-start gap-2.5 rounded-lg border border-red-200 bg-red-50 px-3.5 py-3 text-sm text-red-800"
                >
                    <i data-lucide="alert-circle" class="mt-0.5 h-4 w-4 shrink-0 text-danger" aria-hidden="true"></i>
                    <span>{{ $errors->first() }}</span>
                </div>
            @endif

            <form
                method="POST"
                action="{{ route('login.store') }}"
                novalidate
                class="mt-6 space-y-5"
                @submit="submitting = true"
            >
                @csrf

                <div>
                    <label for="email" class="block text-sm font-medium text-text-primary">
                        Email address
                    </label>
                    <div class="relative mt-1.5">
                        <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-text-secondary">
                            <i data-lucide="mail" class="h-4 w-4" aria-hidden="true"></i>
                        </span>
                        <input
                            id="email"
                            name="email"
                            type="email"
                            x-model="email"
                            autocomplete="username"
                            autofocus
                            placeholder="name@company.com"
                            aria-invalid="{{ $errors->has('email') ? 'true' : 'false' }}"
                            @error('email') aria-describedby="email-error" @enderror
                            class="block w-full rounded-lg border bg-surface py-2.5 pl-10 pr-3.5 text-sm text-text-primary placeholder:text-slate-400 transition-colors duration-150 focus:outline-none focus:ring-2 {{ $errors->has('email') ? 'border-danger focus:border-danger focus:ring-red-200' : 'border-border focus:border-primary focus:ring-blue-100' }}"
                        >
                    </div>
                    @error('email')
                        <p id="email-error" class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="password" class="block text-sm font-medium text-text-primary">
                        Password
                    </label>
                    <div class="relative mt-1.5">
                        <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-text-secondary">
                            <i data-lucide="lock" class="h-4 w-4" aria-hidden="true"></i>
                        </span>
                        <input
                            id="password"
                            name="password"
                            x-model="password"
                            :type="showPassword ? 'text' : 'password'"
                            type="password"
                            autocomplete="current-password"
                            placeholder="Enter your password"
                            aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}"
                            @error('password') aria-describedby="password-error" @enderror
                            class="block w-full rounded-lg border bg-surface py-2.5 pl-10 pr-11 text-sm text-text-primary placeholder:text-slate-400 transition-colors duration-150 focus:outline-none focus:ring-2 {{ $errors->has('password') ? 'border-danger focus:border-danger focus:ring-red-200' : 'border-border focus:border-primary focus:ring-blue-100' }}"
                        >
                        <button
                            type="button"
                            @click="showPassword = !showPassword"
                            :aria-label="showPassword ? 'Hide password' : 'Show password'"
                            :aria-pressed="showPassword.toString()"
                            class="absolute inset-y-0 right-0 flex items-center px-3.5 text-text-secondary transition-colors duration-150 hover:text-text-primary focus:outline-none focus:text-primary"
                        >
                            <span x-show="!showPassword">
                                <i data-lucide="eye" class="h-4 w-4" aria-hidden="true"></i>
                            </span>
                            <span x-show="showPassword" x-cloak>
                                <i data-lucide="eye-off" class="h-4 w-4" aria-hidden="true"></i>
                            </span>
                        </button>
                    </div>
                    @error('password')
                        <p id="password-error" class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex items-center justify-between">
                    <label for="remember" class="inline-flex cursor-pointer items-center gap-2 text-sm text-text-secondary">
                        <input
                            id="remember"
                            name="remember"
                            type="checkbox"
                            value="1"
                            @checked(old('remember'))
                            class="h-4 w-4 rounded border-border text-primary focus:ring-2 focus:ring-blue-200"
                        >
                        <span>Remember me</span>
                    </label>
                </div>

                <button
                    type="submit"
                    :disabled="submitting"
                    class="flex w-full items-center justify-center gap-2 rounded-lg bg-primary px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition-colors duration-150 hover:bg-primary-hover focus:outline-none focus:ring-2 focus:ring-blue-300 focus:ring-offset-1 disabled:cursor-not-allowed disabled:opacity-75"
                >
                    <span x-show="submitting" x-cloak class="inline-flex">
                        <i data-lucide="loader-2" class="h-4 w-4 animate-spin" aria-hidden="true"></i>
                    </span>
                    <span x-text="submitting ? 'Signing in...' : 'Sign In'">Sign In</span>
                </button>
            </form>

            @if (app()->environment('local'))
                @php
                    $demoPassword = \Database\Seeders\DemoDataSeeder::DEMO_PASSWORD;
                    $demoAccounts = [
                        ['name' => 'Alex Morgan', 'role' => 'Admin', 'email' => 'admin@sprintflow.test'],
                        ['name' => 'Daniel Wilson', 'role' => 'Project Manager', 'email' => 'pm@sprintflow.test'],
                        ['name' => 'Sophia Carter', 'role' => 'Product Owner', 'email' => 'po@sprintflow.test'],
                        ['name' => 'Ethan Parker', 'role' => 'Developer', 'email' => 'dev@sprintflow.test'],
                        ['name' => 'Olivia Davis', 'role' => 'QA', 'email' => 'qa@sprintflow.test'],
                    ];
                @endphp

                <section
                    aria-label="Development demo accounts"
                    class="mt-8 rounded-xl border border-border bg-background p-4"
                >
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-border pb-2.5">
                        <h3 class="text-xs font-semibold uppercase tracking-wide text-text-primary">
                            Demo Accounts (Local Only)
                        </h3>
                        <span class="text-xs text-text-secondary">
                            Password: <code class="rounded bg-surface px-1.5 py-0.5 font-mono text-[11px] font-medium text-text-primary">{{ $demoPassword }}</code>
                        </span>
                    </div>

                    <ul class="mt-2.5 divide-y divide-border/70">
                        @foreach ($demoAccounts as $account)
                            <li class="flex items-center justify-between gap-3 py-2 text-xs">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="font-medium text-text-primary">{{ $account['name'] }}</span>
                                        <span class="rounded bg-surface px-1.5 py-0.5 text-[10px] font-medium text-text-secondary border border-border">
                                            {{ $account['role'] }}
                                        </span>
                                    </div>
                                    <p class="mt-0.5 truncate text-text-secondary">{{ $account['email'] }}</p>
                                </div>
                                <button
                                    type="button"
                                    @click="fillDemo(@js($account['email']), @js($demoPassword))"
                                    class="shrink-0 rounded-md border border-border bg-surface px-2.5 py-1 text-xs font-medium text-primary transition-colors duration-150 hover:border-primary hover:bg-blue-50 focus:outline-none focus:ring-2 focus:ring-blue-200"
                                >
                                    Use
                                </button>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>
    </main>
</div>
@endsection
