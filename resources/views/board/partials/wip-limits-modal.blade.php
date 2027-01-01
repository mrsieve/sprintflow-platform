@php
    $hasWipErrors = $errors->wipLimits->any();
    $initialModalCounts = [];
    foreach ($columns as $column) {
        $initialModalCounts[$column['status']->value] = (int) $column['total_count'];
    }
@endphp

<div
    x-data="{
        submitting: false,
        counts: @js($initialModalCounts),
        itemLabel(count) {
            return Number(count) === 1 ? 'item' : 'items';
        },
        syncCounts(detail) {
            const summary = detail?.summary;
            const wip = detail?.wip;
            Object.keys(this.counts).forEach((status) => {
                if (wip?.[status] && wip[status].count !== undefined) {
                    const nextCount = Number(wip[status].count);
                    if (Number.isFinite(nextCount)) {
                        this.counts[status] = nextCount;
                    }
                } else if (summary && summary[status] !== undefined) {
                    const nextCount = Number(summary[status]);
                    if (Number.isFinite(nextCount)) {
                        this.counts[status] = nextCount;
                    }
                }
            });
        },
        init() {
            @if ($hasWipErrors)
                this.$nextTick(() => this.$dispatch('open-modal', 'configure-wip-limits'));
            @endif
        }
    }"
    @board-wip-counts-updated.window="syncCounts($event.detail)"
>
    <x-modal name="configure-wip-limits" title="Configure WIP Limits" maxWidth="max-w-lg">
        <form
            id="wip-limits-form"
            method="POST"
            action="{{ route('projects.board.wip-limits.update', $currentProject) }}"
            @submit="submitting = true"
            class="space-y-4"
        >
            @csrf
            @method('PATCH')

            <p class="text-sm text-text-secondary">
                Set the maximum number of work items per column for
                <span class="font-semibold text-text-primary">{{ $currentProject->key }}</span>.
                Leave a field blank for unlimited capacity. Reaching or exceeding a limit displays warnings without blocking card movement.
            </p>

            @if ($errors->wipLimits->has('wip_limits'))
                <x-alert variant="error">
                    {{ $errors->wipLimits->first('wip_limits') }}
                </x-alert>
            @endif

            <div class="divide-y divide-border rounded-lg border border-border bg-background/40">
                @foreach ($columns as $column)
                    @php
                        $statusValue = $column['status']->value;
                        $inputId = 'wip-limit-'.$statusValue;
                        $fieldError = $errors->wipLimits->first('wip_limits.'.$statusValue);
                        $currentValue = old('wip_limits.'.$statusValue, $column['wip_limit']);
                        $totalItems = (int) $column['total_count'];
                    @endphp

                    <div
                        class="flex flex-col gap-2 px-4 py-3 sm:flex-row sm:items-start sm:justify-between"
                        x-data="{ clearLimit() { this.$refs.input.value = ''; this.$refs.input.focus(); } }"
                    >
                        <div class="min-w-0">
                            <label for="{{ $inputId }}" class="block text-sm font-medium text-text-primary">
                                {{ $column['name'] }}
                            </label>
                            <p class="mt-0.5 text-xs text-text-secondary" data-wip-modal-current="{{ $statusValue }}">
                                Current: <span
                                    data-wip-modal-count="{{ $statusValue }}"
                                    x-text="counts['{{ $statusValue }}']"
                                    class="font-semibold tabular-nums text-text-primary"
                                >{{ $totalItems }}</span>
                                <span
                                    data-wip-modal-count-unit="{{ $statusValue }}"
                                    x-text="itemLabel(counts['{{ $statusValue }}'])"
                                >{{ $totalItems === 1 ? 'item' : 'items' }}</span>
                            </p>
                        </div>

                        <div class="w-full sm:w-44">
                            <div class="flex items-center gap-2">
                                <input
                                    x-ref="input"
                                    id="{{ $inputId }}"
                                    name="wip_limits[{{ $statusValue }}]"
                                    type="number"
                                    inputmode="numeric"
                                    min="{{ \App\Models\BoardColumn::WIP_MIN }}"
                                    max="{{ \App\Models\BoardColumn::WIP_MAX }}"
                                    step="1"
                                    value="{{ $currentValue }}"
                                    placeholder="Unlimited"
                                    aria-invalid="{{ $fieldError ? 'true' : 'false' }}"
                                    @if ($fieldError) aria-describedby="{{ $inputId }}-error" @endif
                                    class="block w-full rounded-lg border {{ $fieldError ? 'border-danger focus:border-danger focus:ring-red-200' : 'border-border focus:border-primary focus:ring-blue-200' }} bg-surface px-3 py-1.5 text-sm tabular-nums text-text-primary placeholder:text-slate-400 focus:outline-none focus:ring-2"
                                >
                                <button
                                    type="button"
                                    @click="clearLimit()"
                                    title="Set {{ $column['name'] }} to unlimited"
                                    aria-label="Set {{ $column['name'] }} to unlimited"
                                    class="shrink-0 rounded-lg border border-border bg-surface px-2 py-1.5 text-[11px] font-medium text-text-secondary transition-colors duration-150 hover:bg-slate-100 hover:text-text-primary focus:outline-none focus:ring-2 focus:ring-blue-200"
                                >
                                    Clear
                                </button>
                            </div>

                            @if ($fieldError)
                                <p id="{{ $inputId }}-error" class="mt-1 text-xs font-medium text-danger" role="alert">
                                    {{ $fieldError }}
                                </p>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </form>

        <x-slot:footer>
            <x-button
                type="button"
                variant="secondary"
                size="sm"
                @click="$dispatch('close-modal', 'configure-wip-limits')"
            >
                Cancel
            </x-button>
            <x-button
                type="submit"
                form="wip-limits-form"
                size="sm"
                x-bind:disabled="submitting"
            >
                <span x-show="!submitting">Save Limits</span>
                <span x-show="submitting" x-cloak>Saving...</span>
            </x-button>
        </x-slot:footer>
    </x-modal>
</div>
