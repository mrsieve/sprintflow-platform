<div
    x-data="{
        open: false,
        loading: false,
        error: null,
        lastUrl: null,
        item: null,
        previousFocus: null,
        selectedParentId: '',
        savingParent: false,
        parentError: null,
        parentSuccess: null,
        parentChanged: false,
        selectedStatus: '',
        savingStatus: false,
        statusError: null,
        statusSuccess: null,
        statusWarning: null,
        stateChanged: false,
        pendingReloadOnDeleteCancel: false,
        editingBlock: false,
        blockReason: '',
        blockOwnerId: '',
        savingBlock: false,
        blockError: null,
        blockSuccess: null,
        confirmingUnblock: false,
        csrfToken: document.querySelector('meta[name=\'csrf-token\']')?.getAttribute('content') ?? '',

        async openDrawer(url) {
            if (!url) return;

            this.pendingReloadOnDeleteCancel = false;

            if (!this.open) {
                this.previousFocus = document.activeElement instanceof HTMLElement ? document.activeElement : null;
                this.open = true;
                document.body.classList.add('overflow-hidden');
            }

            this.lastUrl = url;
            this.loading = true;
            this.error = null;
            this.parentError = null;
            this.parentSuccess = null;
            this.statusError = null;
            this.statusSuccess = null;
            this.statusWarning = null;
            this.editingBlock = false;
            this.blockError = null;
            this.blockSuccess = null;
            this.confirmingUnblock = false;

            try {
                const response = await fetch(url, {
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });

                if (response.status === 403) {
                    throw new Error('You do not have permission to view this work item.');
                }

                if (response.status === 404) {
                    throw new Error('This work item could not be found or has been deleted.');
                }

                if (!response.ok) {
                    throw new Error('Unable to load work item details. Please try again.');
                }

                const payload = await response.json();
                this.item = payload;
                this.selectedParentId = payload.parent ? String(payload.parent.id) : '';
                this.selectedStatus = payload.status?.value ?? '';
                this.blockReason = payload.blocked_reason ?? '';
                this.blockOwnerId = payload.blocked_owner ? String(payload.blocked_owner.id) : '';
                this.$nextTick(() => {
                    this.$refs.closeBtn?.focus();
                });
            } catch (err) {
                this.item = null;
                this.error = err instanceof Error ? err.message : 'Unable to load work item details.';
            } finally {
                this.loading = false;
            }
        },

        close() {
            if (!this.open) return;

            const shouldReload = this.parentChanged || this.stateChanged;
            this.open = false;
            this.error = null;
            this.parentError = null;
            this.parentSuccess = null;
            this.parentChanged = false;
            this.statusError = null;
            this.statusSuccess = null;
            this.statusWarning = null;
            this.stateChanged = false;
            this.pendingReloadOnDeleteCancel = false;
            this.editingBlock = false;
            this.blockError = null;
            this.blockSuccess = null;
            this.confirmingUnblock = false;
            document.body.classList.remove('overflow-hidden');

            if (shouldReload) {
                window.location.reload();
                return;
            }

            const target = this.previousFocus;
            this.previousFocus = null;
            if (target && document.contains(target)) {
                this.$nextTick(() => target.focus());
            }
        },

        async saveParent() {
            if (!this.item || !this.item.urls?.parent_update) return;

            this.savingParent = true;
            this.parentError = null;
            this.parentSuccess = null;

            try {
                const response = await fetch(this.item.urls.parent_update, {
                    method: 'PATCH',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({
                        parent_id: this.selectedParentId === '' ? null : Number(this.selectedParentId),
                    }),
                });

                const data = await response.json().catch(() => ({}));

                if (response.status === 422) {
                    const messages = data?.errors?.parent_id;
                    this.parentError = Array.isArray(messages) && messages.length > 0
                        ? messages[0]
                        : (data?.message ?? 'Invalid parent Epic selection.');
                    return;
                }

                if (response.status === 403) {
                    this.parentError = 'You do not have permission to change the parent Epic.';
                    return;
                }

                if (!response.ok) {
                    this.parentError = 'Unable to update parent Epic. Please try again.';
                    return;
                }

                if (data?.item) {
                    this.item = data.item;
                    this.selectedParentId = data.item.parent ? String(data.item.parent.id) : '';
                }

                this.parentChanged = true;
                this.parentSuccess = data?.message ?? 'Parent Epic updated.';
            } catch {
                this.parentError = 'Network error while updating parent Epic. Please try again.';
            } finally {
                this.savingParent = false;
            }
        },

        async saveStatus() {
            if (!this.item || !this.item.urls?.transition) return;

            if (this.selectedStatus === this.item.status?.value) {
                return;
            }

            const previousStatus = this.item.status?.value ?? '';
            this.savingStatus = true;
            this.statusError = null;
            this.statusSuccess = null;
            this.statusWarning = null;

            try {
                const response = await fetch(this.item.urls.transition, {
                    method: 'PATCH',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({
                        from_status: previousStatus,
                        to_status: this.selectedStatus,
                    }),
                });

                const data = await response.json().catch(() => ({}));

                if (response.status === 409) {
                    this.selectedStatus = previousStatus;
                    this.statusError = data?.message ?? 'This work item was already moved. Refresh and try again.';
                    return;
                }

                if (response.status === 422) {
                    this.selectedStatus = previousStatus;
                    const messages = data?.errors?.to_status;
                    this.statusError = Array.isArray(messages) && messages.length > 0
                        ? messages[0]
                        : (data?.message ?? 'Invalid status selection.');
                    return;
                }

                if (response.status === 403) {
                    this.selectedStatus = previousStatus;
                    this.statusError = 'You do not have permission to change the status of this work item.';
                    return;
                }

                if (!response.ok) {
                    this.selectedStatus = previousStatus;
                    this.statusError = 'Unable to update status. Please try again.';
                    return;
                }

                if (data?.item) {
                    this.item = data.item;
                    this.selectedStatus = data.item.status?.value ?? previousStatus;
                }

                this.stateChanged = true;
                if (data?.summary || data?.wip) {
                    window.dispatchEvent(new CustomEvent('board-wip-counts-updated', {
                        detail: {
                            summary: data.summary,
                            wip: data.wip,
                        },
                    }));
                }
                if (data?.item?.card_age) {
                    window.dispatchEvent(new CustomEvent('board-card-age-updated', {
                        detail: {
                            workItemId: data.item.id,
                            cardAge: data.item.card_age,
                            statusChanged: Boolean(data.status_changed),
                        },
                    }));
                }
                if (data?.wip_warning?.message) {
                    this.statusWarning = data?.message ?? ('Status updated. Warning: ' + data.wip_warning.message);
                    window.dispatchEvent(new CustomEvent('toast', {
                        detail: { message: this.statusWarning, type: 'warning' },
                    }));
                } else {
                    this.statusSuccess = data?.message ?? 'Status updated.';
                    window.dispatchEvent(new CustomEvent('toast', {
                        detail: { message: this.statusSuccess, type: 'success' },
                    }));
                }
            } catch {
                this.selectedStatus = previousStatus;
                this.statusError = 'Network error while updating status. Please try again.';
            } finally {
                this.savingStatus = false;
            }
        },

        startBlockForm() {
            if (!this.item) return;

            this.blockReason = this.item.blocked_reason ?? '';
            this.blockOwnerId = this.item.blocked_owner ? String(this.item.blocked_owner.id) : '';
            this.blockError = null;
            this.blockSuccess = null;
            this.confirmingUnblock = false;
            this.editingBlock = true;
        },

        cancelBlockForm() {
            this.editingBlock = false;
            this.blockError = null;
            this.blockReason = this.item?.blocked_reason ?? '';
            this.blockOwnerId = this.item?.blocked_owner ? String(this.item.blocked_owner.id) : '';
        },

        async saveBlock() {
            if (!this.item || !this.item.urls?.block) return;

            const wasBlocked = Boolean(this.item.is_blocked);
            const trimmedReason = String(this.blockReason ?? '').trim();

            if (trimmedReason === '') {
                this.blockError = 'Please provide a reason for blocking this work item.';
                return;
            }

            if (this.blockOwnerId === '') {
                this.blockError = 'Please select a responsible owner for this blocked work item.';
                return;
            }

            this.savingBlock = true;
            this.blockError = null;
            this.blockSuccess = null;

            try {
                const response = await fetch(this.item.urls.block, {
                    method: 'PATCH',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({
                        blocked_reason: trimmedReason,
                        blocked_owner_id: Number(this.blockOwnerId),
                    }),
                });

                const data = await response.json().catch(() => ({}));

                if (response.status === 422) {
                    const reasonErrors = data?.errors?.blocked_reason;
                    const ownerErrors = data?.errors?.blocked_owner_id;
                    if (Array.isArray(reasonErrors) && reasonErrors.length > 0) {
                        this.blockError = reasonErrors[0];
                    } else if (Array.isArray(ownerErrors) && ownerErrors.length > 0) {
                        this.blockError = ownerErrors[0];
                    } else {
                        this.blockError = data?.message ?? 'Invalid blocking details.';
                    }
                    return;
                }

                if (response.status === 403) {
                    this.blockError = 'You do not have permission to block this work item.';
                    return;
                }

                if (!response.ok) {
                    this.blockError = 'Unable to save blocking details. Please try again.';
                    return;
                }

                if (data?.item) {
                    this.item = data.item;
                    this.blockReason = data.item.blocked_reason ?? '';
                    this.blockOwnerId = data.item.blocked_owner ? String(data.item.blocked_owner.id) : '';
                }

                this.editingBlock = false;
                this.confirmingUnblock = false;
                this.blockSuccess = data?.message ?? 'Work item blocked.';

                window.dispatchEvent(new CustomEvent('work-item-blocked-updated', {
                    detail: {
                        workItemId: this.item.id,
                        isBlocked: true,
                        blockedReason: this.item.blocked_reason,
                        blockedOwner: this.item.blocked_owner,
                        blockedAt: this.item.blocked_at,
                        blockedAge: this.item.blocked_age,
                        blockedCount: typeof data?.blocked_count === 'number' ? data.blocked_count : null,
                        delta: wasBlocked ? 0 : 1,
                        message: this.blockSuccess,
                    },
                }));

                window.dispatchEvent(new CustomEvent('toast', {
                    detail: { message: this.blockSuccess, type: 'success' },
                }));
            } catch {
                this.blockError = 'Network error while saving blocking details. Please try again.';
            } finally {
                this.savingBlock = false;
            }
        },

        async confirmUnblock() {
            if (!this.item || !this.item.urls?.unblock) return;

            const wasBlocked = Boolean(this.item.is_blocked);
            this.savingBlock = true;
            this.blockError = null;
            this.blockSuccess = null;

            try {
                const response = await fetch(this.item.urls.unblock, {
                    method: 'PATCH',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });

                const data = await response.json().catch(() => ({}));

                if (response.status === 403) {
                    this.blockError = 'You do not have permission to unblock this work item.';
                    return;
                }

                if (!response.ok) {
                    this.blockError = 'Unable to unblock this work item. Please try again.';
                    return;
                }

                if (data?.item) {
                    this.item = data.item;
                    this.blockReason = '';
                    this.blockOwnerId = '';
                }

                this.editingBlock = false;
                this.confirmingUnblock = false;
                this.blockSuccess = data?.message ?? 'Work item unblocked.';

                window.dispatchEvent(new CustomEvent('work-item-blocked-updated', {
                    detail: {
                        workItemId: this.item.id,
                        isBlocked: false,
                        blockedReason: null,
                        blockedOwner: null,
                        blockedAt: null,
                        blockedAge: null,
                        blockedCount: typeof data?.blocked_count === 'number' ? data.blocked_count : null,
                        delta: wasBlocked ? -1 : 0,
                        message: this.blockSuccess,
                    },
                }));

                window.dispatchEvent(new CustomEvent('toast', {
                    detail: { message: this.blockSuccess, type: 'success' },
                }));
            } catch {
                this.blockError = 'Network error while unblocking work item. Please try again.';
            } finally {
                this.savingBlock = false;
            }
        },

        blockedBadgeClass(state) {
            return {
                critical: 'bg-red-100 text-red-900 ring-red-300',
                blocked: 'bg-red-50 text-red-700 ring-red-200/80',
            }[state] ?? 'bg-red-50 text-red-700 ring-red-200/80';
        },

        typeBadgeClass(value) {
            return {
                epic: 'bg-indigo-50 text-accent ring-indigo-200/70',
                story: 'bg-blue-50 text-primary ring-blue-200/70',
                task: 'bg-green-50 text-green-700 ring-green-200/80',
                bug: 'bg-red-50 text-red-700 ring-red-200/80',
            }[value] ?? 'bg-slate-100 text-slate-700 ring-slate-200/80';
        },

        priorityBadgeClass(value) {
            return {
                low: 'bg-slate-100 text-slate-700 ring-slate-200/80',
                medium: 'bg-sky-50 text-sky-700 ring-sky-200/80',
                high: 'bg-amber-50 text-amber-700 ring-amber-200/80',
                urgent: 'bg-red-50 text-red-700 ring-red-200/80',
            }[value] ?? 'bg-slate-100 text-slate-700 ring-slate-200/80';
        },

        statusBadgeClass(value) {
            return {
                todo: 'bg-slate-100 text-slate-700 ring-slate-200/80',
                in_progress: 'bg-blue-50 text-primary ring-blue-200/70',
                review: 'bg-amber-50 text-amber-700 ring-amber-200/80',
                done: 'bg-green-50 text-green-700 ring-green-200/80',
            }[value] ?? 'bg-slate-100 text-slate-700 ring-slate-200/80';
        },

        cardAgeBadgeClass(state) {
            return {
                critical: 'bg-red-50 text-red-800 ring-red-200/80',
                warning: 'bg-amber-50 text-amber-800 ring-amber-200/80',
                neutral: 'bg-slate-100 text-text-secondary ring-slate-200/80',
            }[state] ?? 'bg-slate-100 text-text-secondary ring-slate-200/80';
        },

        focusableElements() {
            const panel = this.$refs.panel;
            if (!panel) return [];

            const selector = 'a[href], button:not([disabled]), textarea:not([disabled]), input:not([disabled]):not([type=\'hidden\']), select:not([disabled]), [tabindex]:not([tabindex=\'-1\'])';

            return Array.from(panel.querySelectorAll(selector)).filter((el) => {
                const style = window.getComputedStyle(el);
                return style.display !== 'none' && style.visibility !== 'hidden' && el.getClientRects().length > 0;
            });
        },

        handleTab(event) {
            if (!this.open || !this.$refs.panel) return;

            const elements = this.focusableElements();
            if (elements.length === 0) {
                event.preventDefault();
                this.$refs.panel.focus();
                return;
            }

            const first = elements[0];
            const last = elements[elements.length - 1];
            const active = document.activeElement;

            if (event.shiftKey) {
                if (active === first || !this.$refs.panel.contains(active)) {
                    event.preventDefault();
                    last.focus();
                }
            } else if (active === last || !this.$refs.panel.contains(active)) {
                event.preventDefault();
                first.focus();
            }
        },

        requestDelete() {
            if (!this.item || !this.item.permissions?.can_delete) return;

            this.pendingReloadOnDeleteCancel = this.parentChanged || this.stateChanged;
            this.open = false;
            document.body.classList.remove('overflow-hidden');
            this.$dispatch('prepare-delete-work-item', {
                url: this.item.urls.delete,
                key: this.item.item_key,
                title: this.item.title,
                isEpic: Boolean(this.item.is_epic),
                childCount: Number(this.item.children_count ?? 0),
            });
            this.$dispatch('open-modal', 'delete-work-item');
        }
    }"
    @open-work-item-drawer.window="openDrawer($event.detail.url)"
    @modal-closed.window="if ($event.detail === 'delete-work-item' && pendingReloadOnDeleteCancel) { pendingReloadOnDeleteCancel = false; window.location.reload(); }"
    @keydown.escape.window="if (open) close()"
    @keydown.tab.window="if (open) handleTab($event)"
    x-show="open"
    x-cloak
    class="fixed inset-0 z-50 flex justify-end"
    role="dialog"
    aria-modal="true"
    aria-labelledby="backlog-drawer-title"
>
    {{-- Backdrop --}}
    <div
        x-show="open"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        @click="close()"
        class="fixed inset-0 bg-slate-900/45 backdrop-blur-[1px]"
        aria-hidden="true"
    ></div>

    {{-- Slide-over Panel --}}
    <aside
        x-ref="panel"
        tabindex="-1"
        x-show="open"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="translate-x-full"
        x-transition:enter-end="translate-x-0"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="translate-x-0"
        x-transition:leave-end="translate-x-full"
        class="relative z-10 flex h-full w-full max-w-lg flex-col border-l border-border bg-surface shadow-2xl"
    >
        {{-- Header --}}
        <div class="flex shrink-0 items-start justify-between gap-3 border-b border-border px-5 py-4">
            <div class="min-w-0 flex-1">
                <template x-if="item">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <span class="rounded bg-blue-50 px-1.5 py-0.5 text-[11px] font-semibold tracking-wide text-primary ring-1 ring-inset ring-blue-200/70" x-text="item.project.key"></span>
                        <span class="rounded bg-slate-100 px-1.5 py-0.5 text-[11px] font-semibold tracking-wide text-text-primary" x-text="item.item_key"></span>
                        <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-medium ring-1 ring-inset" :class="typeBadgeClass(item.type.value)" x-text="item.type.label"></span>
                        <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-medium ring-1 ring-inset" :class="priorityBadgeClass(item.priority.value)" x-text="item.priority.label"></span>
                        <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-medium ring-1 ring-inset" :class="statusBadgeClass(item.status.value)" x-text="item.status.label"></span>
                        <span
                            x-show="item.is_blocked"
                            data-drawer-header-blocked-badge
                            class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-semibold tabular-nums ring-1 ring-inset"
                            :class="blockedBadgeClass(item.blocked_age?.state)"
                            :title="item.blocked_age?.tooltip"
                        >
                            <svg class="h-3 w-3 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3" />
                                <path d="M12 9v4" />
                                <path d="M12 17h.01" />
                            </svg>
                            <span x-text="item.blocked_age ? ('Blocked ' + item.blocked_age.label) : 'Blocked'"></span>
                        </span>
                    </div>
                </template>
                <h2 id="backlog-drawer-title" class="mt-2 text-base font-semibold leading-snug text-text-primary">
                    <span x-show="loading && !item">Loading work item...</span>
                    <span x-show="!loading && error">Work item unavailable</span>
                    <span x-show="item" x-text="item?.title"></span>
                </h2>
            </div>

            <button
                type="button"
                x-ref="closeBtn"
                @click="close()"
                aria-label="Close work item details"
                class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-text-secondary transition-colors duration-150 hover:bg-slate-100 hover:text-text-primary focus:outline-none focus:ring-2 focus:ring-blue-200"
            >
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M18 6 6 18" />
                    <path d="m6 6 12 12" />
                </svg>
            </button>
        </div>

        {{-- Body --}}
        <div class="flex-1 overflow-y-auto px-5 py-5">
            {{-- Loading State --}}
            <div x-show="loading" class="flex flex-col items-center justify-center py-14 text-center" role="status" aria-live="polite">
                <svg class="h-7 w-7 animate-spin text-primary" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
                    <path class="opacity-90" fill="currentColor" d="M4 12a8 8 0 0 1 8-8V1a11 11 0 0 0-11 11h3z"></path>
                </svg>
                <p class="mt-3 text-sm font-medium text-text-secondary">Loading work item details...</p>
            </div>

            {{-- Error State --}}
            <div x-show="!loading && error" class="rounded-xl border border-red-200 bg-red-50/70 p-4 text-center" role="alert">
                <p class="text-sm font-medium text-danger" x-text="error"></p>
                <button
                    type="button"
                    @click="openDrawer(lastUrl)"
                    class="mt-3 inline-flex items-center justify-center rounded-lg border border-red-200 bg-surface px-3 py-1.5 text-xs font-medium text-text-primary transition-colors duration-150 hover:bg-background focus:outline-none focus:ring-2 focus:ring-red-200"
                >
                    Retry
                </button>
            </div>

            {{-- Item Details --}}
            <div x-show="!loading && !error && item" class="space-y-5">
                {{-- Status Transition Control --}}
                <template x-if="item && item.permissions?.can_transition && Array.isArray(item.status_options)">
                    <section class="rounded-lg border border-border bg-background/60 p-4">
                        <div class="flex items-center justify-between gap-2">
                            <h3 class="text-xs font-semibold uppercase tracking-wide text-text-secondary">Board Status</h3>
                            <span
                                x-show="item.reopened_count > 0"
                                class="inline-flex items-center rounded-full bg-amber-50 px-2 py-0.5 text-[10px] font-semibold text-amber-800 ring-1 ring-inset ring-amber-200/80"
                                x-text="'Reopened ' + item.reopened_count + 'x'"
                            ></span>
                        </div>
                        <form @submit.prevent="saveStatus()" class="mt-2.5 space-y-2">
                            <label for="drawer-status-select" class="sr-only">Change board status</label>
                            <div class="flex flex-col gap-2 sm:flex-row">
                                <select
                                    id="drawer-status-select"
                                    x-model="selectedStatus"
                                    :disabled="savingStatus"
                                    class="block w-full flex-1 rounded-lg border border-border bg-surface px-2.5 py-1.5 text-xs text-text-primary focus:border-primary focus:outline-none focus:ring-2 focus:ring-blue-200 disabled:opacity-60"
                                >
                                    <template x-for="statusOption in item.status_options" :key="statusOption.value">
                                        <option :value="statusOption.value" x-text="statusOption.label"></option>
                                    </template>
                                </select>
                                <button
                                    type="submit"
                                    :disabled="savingStatus || selectedStatus === item.status?.value"
                                    class="inline-flex shrink-0 items-center justify-center rounded-lg bg-primary px-3 py-1.5 text-xs font-medium text-white transition-colors duration-150 hover:bg-primary-hover focus:outline-none focus:ring-2 focus:ring-blue-300 disabled:cursor-not-allowed disabled:opacity-60"
                                >
                                    <span x-show="!savingStatus">Update Status</span>
                                    <span x-show="savingStatus">Updating...</span>
                                </button>
                            </div>
                            <p x-show="statusError" class="text-xs font-medium text-danger" role="alert" x-text="statusError"></p>
                            <div x-show="statusSuccess" class="flex items-center justify-between gap-2 text-xs text-green-700" role="status">
                                <span x-text="statusSuccess"></span>
                                <button
                                    type="button"
                                    @click="window.location.reload()"
                                    class="font-semibold underline hover:text-green-900 focus:outline-none"
                                >
                                    Refresh view
                                </button>
                            </div>
                            <div x-show="statusWarning" class="flex flex-wrap items-center justify-between gap-2 rounded-md border border-red-200 bg-red-50 px-2.5 py-2 text-xs font-medium text-red-800" role="alert">
                                <span x-text="statusWarning"></span>
                                <button
                                    type="button"
                                    @click="window.location.reload()"
                                    class="shrink-0 font-semibold underline hover:text-red-950 focus:outline-none"
                                >
                                    Refresh view
                                </button>
                            </div>
                        </form>
                    </section>
                </template>

                {{-- Blocking Status Section --}}
                <template x-if="item">
                    <section
                        data-drawer-blocking-section
                        class="rounded-lg border p-4"
                        :class="item.is_blocked ? (item.blocked_age?.exceeds_attention_threshold ? 'border-red-300 bg-red-50/80' : 'border-red-200 bg-red-50/60') : 'border-border bg-background/60'"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <h3 class="text-xs font-semibold uppercase tracking-wide" :class="item.is_blocked ? 'text-red-900' : 'text-text-secondary'">
                                    Blocking Status
                                </h3>
                                <span
                                    x-show="item.is_blocked && item.blocked_age?.exceeds_attention_threshold"
                                    class="inline-flex items-center rounded-full bg-red-200/90 px-2 py-0.5 text-[10px] font-semibold text-red-950"
                                >
                                    Over 3 working days
                                </span>
                            </div>

                            <div class="flex items-center gap-1.5" x-show="!editingBlock && !confirmingUnblock">
                                <template x-if="!item.is_blocked && item.permissions?.can_start_block">
                                    <button
                                        type="button"
                                        data-drawer-block-trigger
                                        @click="startBlockForm()"
                                        class="inline-flex items-center justify-center rounded-md border border-red-200 bg-surface px-2.5 py-1 text-[11px] font-medium text-danger transition-colors duration-150 hover:bg-red-50 focus:outline-none focus:ring-2 focus:ring-red-200"
                                    >
                                        Block Item
                                    </button>
                                </template>

                                <template x-if="item.is_blocked && item.permissions?.can_block">
                                    <button
                                        type="button"
                                        data-drawer-edit-block-trigger
                                        @click="startBlockForm()"
                                        class="inline-flex items-center justify-center rounded-md border border-red-200 bg-surface px-2.5 py-1 text-[11px] font-medium text-red-800 transition-colors duration-150 hover:bg-red-100/70 focus:outline-none focus:ring-2 focus:ring-red-200"
                                    >
                                        Edit Block
                                    </button>
                                </template>

                                <template x-if="item.is_blocked && item.permissions?.can_unblock">
                                    <button
                                        type="button"
                                        data-drawer-unblock-trigger
                                        @click="confirmingUnblock = true; blockError = null; blockSuccess = null"
                                        class="inline-flex items-center justify-center rounded-md bg-primary px-2.5 py-1 text-[11px] font-medium text-white transition-colors duration-150 hover:bg-primary-hover focus:outline-none focus:ring-2 focus:ring-blue-300"
                                    >
                                        Unblock
                                    </button>
                                </template>
                            </div>
                        </div>

                        {{-- Blocked Read-Only Summary --}}
                        <div x-show="item.is_blocked && !editingBlock" class="mt-2.5 space-y-2 text-xs text-red-900">
                            <p class="whitespace-pre-line font-medium text-red-950" x-text="item.blocked_reason"></p>
                            <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-[11px] text-red-800">
                                <span>
                                    Owner:
                                    <span class="font-semibold text-red-950" x-text="item.blocked_owner ? (item.blocked_owner.name + ' (' + item.blocked_owner.role_label + ')') : 'Unassigned'"></span>
                                </span>
                                <span x-show="item.blocked_age">
                                    Duration:
                                    <span class="font-semibold tabular-nums text-red-950" :title="item.blocked_age?.tooltip" x-text="item.blocked_age?.long_label"></span>
                                </span>
                                <span x-show="item.blocked_at">
                                    Since:
                                    <span class="font-medium tabular-nums" x-text="item.blocked_at"></span>
                                </span>
                            </div>
                        </div>

                        {{-- Unblocked Summary --}}
                        <p x-show="!item.is_blocked && !editingBlock" class="mt-1.5 text-xs text-text-secondary">
                            <span x-show="!(item.permissions?.can_block && item.status?.value === 'done')">Not blocked.</span>
                            <span x-show="item.permissions?.can_block && item.status?.value === 'done'">Not blocked. Completed work items must be reopened before blocking.</span>
                        </p>

                        {{-- Inline Unblock Confirmation --}}
                        <div x-show="confirmingUnblock" class="mt-3 flex flex-wrap items-center justify-between gap-2 rounded-md border border-red-200 bg-surface px-3 py-2 text-xs">
                            <span class="font-medium text-text-primary">Confirm resolving this blocker?</span>
                            <div class="flex items-center gap-1.5">
                                <button
                                    type="button"
                                    @click="confirmingUnblock = false"
                                    :disabled="savingBlock"
                                    class="rounded-md border border-border bg-surface px-2.5 py-1 text-[11px] font-medium text-text-primary hover:bg-background focus:outline-none focus:ring-2 focus:ring-blue-200 disabled:opacity-60"
                                >
                                    Cancel
                                </button>
                                <button
                                    type="button"
                                    data-drawer-confirm-unblock
                                    @click="confirmUnblock()"
                                    :disabled="savingBlock"
                                    class="rounded-md bg-primary px-2.5 py-1 text-[11px] font-medium text-white hover:bg-primary-hover focus:outline-none focus:ring-2 focus:ring-blue-300 disabled:opacity-60"
                                >
                                    <span x-show="!savingBlock">Confirm Unblock</span>
                                    <span x-show="savingBlock">Unblocking...</span>
                                </button>
                            </div>
                        </div>

                        {{-- Inline Block / Edit Block Form --}}
                        <form x-show="editingBlock" @submit.prevent="saveBlock()" class="mt-3 space-y-2.5 border-t border-red-200/70 pt-3">
                            <div>
                                <label for="drawer-blocked-reason" class="block text-xs font-medium text-text-primary">
                                    Blocking Reason <span class="text-danger">*</span>
                                </label>
                                <textarea
                                    id="drawer-blocked-reason"
                                    x-model="blockReason"
                                    :disabled="savingBlock"
                                    rows="2"
                                    maxlength="1000"
                                    placeholder="Describe what is blocking this work item."
                                    class="mt-1 block w-full rounded-lg border border-border bg-surface px-2.5 py-1.5 text-xs text-text-primary placeholder:text-slate-400 focus:border-primary focus:outline-none focus:ring-2 focus:ring-blue-200 disabled:opacity-60"
                                ></textarea>
                            </div>

                            <div>
                                <label for="drawer-blocked-owner" class="block text-xs font-medium text-text-primary">
                                    Responsible Owner <span class="text-danger">*</span>
                                </label>
                                <select
                                    id="drawer-blocked-owner"
                                    x-model="blockOwnerId"
                                    :disabled="savingBlock"
                                    class="mt-1 block w-full rounded-lg border border-border bg-surface px-2.5 py-1.5 text-xs text-text-primary focus:border-primary focus:outline-none focus:ring-2 focus:ring-blue-200 disabled:opacity-60"
                                >
                                    <option value="">Select responsible owner</option>
                                    <template x-for="member in (item.eligible_blocked_owners ?? [])" :key="member.id">
                                        <option :value="String(member.id)" x-text="member.name + ' (' + member.role_label + ')'"></option>
                                    </template>
                                </select>
                            </div>

                            <div class="flex items-center justify-end gap-2">
                                <button
                                    type="button"
                                    @click="cancelBlockForm()"
                                    :disabled="savingBlock"
                                    class="rounded-md border border-border bg-surface px-2.5 py-1 text-xs font-medium text-text-primary hover:bg-background focus:outline-none focus:ring-2 focus:ring-blue-200 disabled:opacity-60"
                                >
                                    Cancel
                                </button>
                                <button
                                    type="submit"
                                    data-drawer-save-block
                                    :disabled="savingBlock"
                                    class="rounded-md bg-danger px-3 py-1 text-xs font-medium text-white hover:bg-red-700 focus:outline-none focus:ring-2 focus:ring-red-300 disabled:opacity-60"
                                >
                                    <span x-show="!savingBlock" x-text="item.is_blocked ? 'Save Changes' : 'Save Block'"></span>
                                    <span x-show="savingBlock">Saving...</span>
                                </button>
                            </div>
                        </form>

                        <p x-show="blockError" class="mt-2 text-xs font-medium text-danger" role="alert" x-text="blockError"></p>
                        <p x-show="blockSuccess" class="mt-2 text-xs font-medium text-green-700" role="status" x-text="blockSuccess"></p>
                    </section>
                </template>

                {{-- Parent Epic Relationship --}}
                <template x-if="item && !item.is_epic">
                    <section class="rounded-lg border border-border bg-background/60 p-4">
                        <h3 class="text-xs font-semibold uppercase tracking-wide text-text-secondary">Parent Epic</h3>

                        <div class="mt-2" x-show="item.parent">
                            <button
                                type="button"
                                @click="openDrawer(item.parent.detail_url)"
                                class="flex w-full items-center justify-between gap-2 rounded-lg border border-border bg-surface px-3 py-2 text-left transition-colors duration-150 hover:border-primary/40 hover:bg-blue-50/40 focus:outline-none focus:ring-2 focus:ring-blue-200"
                            >
                                <span class="min-w-0">
                                    <span class="block text-[11px] font-semibold text-accent" x-text="item.parent?.item_key"></span>
                                    <span class="block truncate text-sm font-medium text-text-primary" x-text="item.parent?.title"></span>
                                </span>
                                <span class="shrink-0 text-[11px] font-medium text-text-secondary" x-text="item.parent?.status_label"></span>
                            </button>
                        </div>

                        <p x-show="!item.parent" class="mt-1.5 text-xs italic text-text-secondary">
                            Not linked to an Epic.
                        </p>

                        <template x-if="item.permissions?.can_update">
                            <form @submit.prevent="saveParent()" class="mt-3 space-y-2 border-t border-border pt-3">
                                <label for="drawer-parent-epic" class="block text-xs font-medium text-text-primary">
                                    Change Parent Epic (same project only)
                                </label>
                                <div class="flex flex-col gap-2 sm:flex-row">
                                    <select
                                        id="drawer-parent-epic"
                                        x-model="selectedParentId"
                                        :disabled="savingParent"
                                        class="block w-full flex-1 rounded-lg border border-border bg-surface px-2.5 py-1.5 text-xs text-text-primary focus:border-primary focus:outline-none focus:ring-2 focus:ring-blue-200 disabled:opacity-60"
                                    >
                                        <option value="">No Parent Epic</option>
                                        <template x-for="epic in item.available_epics" :key="epic.id">
                                            <option :value="String(epic.id)" x-text="epic.item_key + ' - ' + epic.title"></option>
                                        </template>
                                    </select>
                                    <button
                                        type="submit"
                                        :disabled="savingParent"
                                        class="inline-flex shrink-0 items-center justify-center rounded-lg bg-primary px-3 py-1.5 text-xs font-medium text-white transition-colors duration-150 hover:bg-primary-hover focus:outline-none focus:ring-2 focus:ring-blue-300 disabled:cursor-not-allowed disabled:opacity-60"
                                    >
                                        <span x-show="!savingParent">Save</span>
                                        <span x-show="savingParent">Saving...</span>
                                    </button>
                                </div>
                                <p x-show="parentError" class="text-xs font-medium text-danger" role="alert" x-text="parentError"></p>
                                <div x-show="parentSuccess" class="flex items-center justify-between gap-2 text-xs text-green-700" role="status">
                                    <span x-text="parentSuccess"></span>
                                    <button
                                        type="button"
                                        @click="window.location.reload()"
                                        class="font-semibold underline hover:text-green-900 focus:outline-none"
                                    >
                                        Refresh list
                                    </button>
                                </div>
                            </form>
                        </template>
                    </section>
                </template>

                {{-- Description --}}
                <section>
                    <h3 class="text-xs font-semibold uppercase tracking-wide text-text-secondary">Description</h3>
                    <p
                        x-show="item && item.description"
                        class="mt-1.5 whitespace-pre-line text-sm leading-relaxed text-text-primary"
                        x-text="item?.description"
                    ></p>
                    <p x-show="item && !item.description" class="mt-1.5 text-sm italic text-text-secondary">
                        No description provided.
                    </p>
                </section>

                {{-- Acceptance Criteria --}}
                <section class="border-t border-border pt-4">
                    <h3 class="text-xs font-semibold uppercase tracking-wide text-text-secondary">Acceptance Criteria</h3>
                    <p
                        x-show="item && item.acceptance_criteria"
                        class="mt-1.5 whitespace-pre-line text-sm leading-relaxed text-text-primary"
                        x-text="item?.acceptance_criteria"
                    ></p>
                    <p x-show="item && !item.acceptance_criteria" class="mt-1.5 text-sm italic text-text-secondary">
                        No acceptance criteria specified.
                    </p>
                </section>

                {{-- Child Work Items (when viewing an Epic) --}}
                <template x-if="item && item.is_epic">
                    <section class="border-t border-border pt-4">
                        <div class="flex items-center justify-between gap-2">
                            <h3 class="text-xs font-semibold uppercase tracking-wide text-text-secondary">Child Work Items</h3>
                            <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold tabular-nums text-text-secondary" x-text="item.children.length"></span>
                        </div>

                        <p x-show="item.children.length === 0" class="mt-2 text-xs italic text-text-secondary">
                            No child work items linked to this Epic yet.
                        </p>

                        <ul x-show="item.children.length > 0" class="mt-2 divide-y divide-border rounded-lg border border-border bg-background/40">
                            <template x-for="child in item.children" :key="child.id">
                                <li>
                                    <button
                                        type="button"
                                        @click="openDrawer(child.detail_url)"
                                        class="flex w-full items-center justify-between gap-2 px-3 py-2.5 text-left transition-colors duration-150 hover:bg-surface focus:outline-none focus:ring-2 focus:ring-inset focus:ring-blue-200"
                                    >
                                        <span class="min-w-0">
                                            <span class="block text-[11px] font-semibold text-text-secondary" x-text="child.item_key"></span>
                                            <span class="block truncate text-xs font-medium text-text-primary" x-text="child.title"></span>
                                        </span>
                                        <span class="flex shrink-0 items-center gap-1.5">
                                            <span class="rounded-full px-2 py-0.5 text-[10px] font-medium ring-1 ring-inset" :class="priorityBadgeClass(child.priority.value)" x-text="child.priority.label"></span>
                                            <span class="rounded-full px-2 py-0.5 text-[10px] font-medium ring-1 ring-inset" :class="statusBadgeClass(child.status.value)" x-text="child.status.label"></span>
                                        </span>
                                    </button>
                                </li>
                            </template>
                        </ul>
                    </section>
                </template>

                {{-- Planning and People Metadata --}}
                <section class="border-t border-border pt-4">
                    <h3 class="text-xs font-semibold uppercase tracking-wide text-text-secondary">Details</h3>
                    <dl class="mt-2.5 divide-y divide-border rounded-lg border border-border bg-background/40 px-3.5 text-xs">
                        <div class="flex items-center justify-between gap-3 py-2.5">
                            <dt class="text-text-secondary">Project</dt>
                            <dd>
                                <a :href="item?.project?.url" class="font-semibold text-primary hover:underline" x-text="item ? (item.project.key + ' - ' + item.project.name) : ''"></a>
                            </dd>
                        </div>
                        <div class="flex items-center justify-between gap-3 py-2.5">
                            <dt class="text-text-secondary">Assignee</dt>
                            <dd class="font-medium text-text-primary" x-text="item?.assignee ? (item.assignee.name + ' (' + item.assignee.role_label + ')') : 'Unassigned'"></dd>
                        </div>
                        <div class="flex items-center justify-between gap-3 py-2.5">
                            <dt class="text-text-secondary">Reporter</dt>
                            <dd class="font-medium text-text-primary" x-text="item?.reporter ? item.reporter.name : 'Unknown'"></dd>
                        </div>
                        <div class="flex items-center justify-between gap-3 py-2.5">
                            <dt class="text-text-secondary">Story Points</dt>
                            <dd class="font-semibold tabular-nums text-text-primary" x-text="item?.story_points ?? 0"></dd>
                        </div>
                        <div class="flex items-center justify-between gap-3 py-2.5">
                            <dt class="text-text-secondary">Estimated Time</dt>
                            <dd class="font-medium tabular-nums text-text-primary" x-text="item?.estimated_time ?? 'Not set'"></dd>
                        </div>
                        <div class="flex items-center justify-between gap-3 py-2.5">
                            <dt class="text-text-secondary">Due Date</dt>
                            <dd class="font-medium tabular-nums text-text-primary" x-text="item?.due_date ?? 'Not set'"></dd>
                        </div>
                        <div class="flex items-center justify-between gap-3 py-2.5" x-show="item && item.card_age">
                            <dt class="text-text-secondary">Status Age</dt>
                            <dd>
                                <span
                                    data-drawer-card-age
                                    class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-semibold tabular-nums ring-1 ring-inset"
                                    :class="cardAgeBadgeClass(item?.card_age?.state)"
                                    :data-card-age-state="item?.card_age?.state"
                                    :title="item?.card_age?.tooltip"
                                    :aria-label="item?.card_age?.aria_label"
                                >
                                    <svg class="h-3 w-3 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <circle cx="12" cy="12" r="10" />
                                        <polyline points="12 6 12 12 16 14" />
                                    </svg>
                                    <span x-text="item?.card_age?.long_label"></span>
                                </span>
                            </dd>
                        </div>
                        <div class="flex items-center justify-between gap-3 py-2.5" x-show="item && item.is_blocked && item.blocked_age">
                            <dt class="text-text-secondary">Blocked Duration</dt>
                            <dd>
                                <span
                                    data-drawer-blocked-duration
                                    class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-semibold tabular-nums ring-1 ring-inset"
                                    :class="blockedBadgeClass(item?.blocked_age?.state)"
                                    :title="item?.blocked_age?.tooltip"
                                    :aria-label="item?.blocked_age?.aria_label"
                                    x-text="item?.blocked_age?.long_label"
                                ></span>
                            </dd>
                        </div>
                        <div class="flex items-center justify-between gap-3 py-2.5">
                            <dt class="text-text-secondary">Started At</dt>
                            <dd class="font-medium tabular-nums text-text-primary" x-text="item?.started_at ?? 'Not started'"></dd>
                        </div>
                        <div class="flex items-center justify-between gap-3 py-2.5">
                            <dt class="text-text-secondary">Done At</dt>
                            <dd class="font-medium tabular-nums text-text-primary" x-text="item?.done_at ?? 'Not completed'"></dd>
                        </div>
                        <div class="flex items-center justify-between gap-3 py-2.5" x-show="item && item.reopened_count > 0">
                            <dt class="text-text-secondary">Reopened</dt>
                            <dd class="font-semibold tabular-nums text-amber-700" x-text="item?.reopened_count + (item?.reopened_count === 1 ? ' time' : ' times')"></dd>
                        </div>
                        <div class="flex items-center justify-between gap-3 py-2.5">
                            <dt class="text-text-secondary">Updated</dt>
                            <dd class="font-medium tabular-nums text-text-primary" x-text="item?.updated_at ?? 'N/A'"></dd>
                        </div>
                    </dl>
                </section>

                {{-- Status Transition History --}}
                <section class="border-t border-border pt-4">
                    <div class="flex items-center justify-between gap-2">
                        <h3 class="text-xs font-semibold uppercase tracking-wide text-text-secondary">Status History</h3>
                        <span
                            class="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold tabular-nums text-text-secondary"
                            x-text="Array.isArray(item?.status_history) ? item.status_history.length : 0"
                        ></span>
                    </div>

                    <p
                        x-show="!Array.isArray(item?.status_history) || item.status_history.length === 0"
                        class="mt-2 text-xs italic text-text-secondary"
                    >
                        No status transitions recorded yet.
                    </p>

                    <ul
                        x-show="Array.isArray(item?.status_history) && item.status_history.length > 0"
                        class="mt-2 divide-y divide-border rounded-lg border border-border bg-background/40"
                    >
                        <template x-for="entry in (item?.status_history ?? [])" :key="entry.id">
                            <li class="px-3 py-2.5 text-xs">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[10px] font-medium ring-1 ring-inset" :class="statusBadgeClass(entry.from_status.value)" x-text="entry.from_status.label"></span>
                                    <svg class="h-3 w-3 shrink-0 text-text-secondary" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M5 12h14" />
                                        <path d="m12 5 7 7-7 7" />
                                    </svg>
                                    <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[10px] font-medium ring-1 ring-inset" :class="statusBadgeClass(entry.to_status.value)" x-text="entry.to_status.label"></span>
                                </div>
                                <div class="mt-1.5 flex items-center justify-between gap-2 text-[11px] text-text-secondary">
                                    <span class="truncate font-medium text-text-primary" x-text="entry.changed_by"></span>
                                    <span class="shrink-0 tabular-nums" x-text="entry.changed_at"></span>
                                </div>
                            </li>
                        </template>
                    </ul>
                </section>
            </div>
        </div>

        {{-- Footer Actions --}}
        <div x-show="item && !loading" class="flex shrink-0 flex-wrap items-center justify-between gap-2 border-t border-border bg-background/60 px-5 py-3.5">
            <div class="flex items-center gap-2">
                <a
                    :href="item?.urls?.show"
                    class="inline-flex items-center justify-center rounded-lg border border-border bg-surface px-3 py-1.5 text-xs font-medium text-text-primary transition-colors duration-150 hover:bg-background focus:outline-none focus:ring-2 focus:ring-blue-200"
                >
                    Open Full Page
                </a>

                <template x-if="item?.permissions?.can_update">
                    <a
                        :href="item?.urls?.edit"
                        class="inline-flex items-center justify-center rounded-lg bg-primary px-3 py-1.5 text-xs font-medium text-white transition-colors duration-150 hover:bg-primary-hover focus:outline-none focus:ring-2 focus:ring-blue-300"
                    >
                        Edit
                    </a>
                </template>
            </div>

            <template x-if="item?.permissions?.can_delete">
                <button
                    type="button"
                    @click="requestDelete()"
                    class="inline-flex items-center justify-center rounded-lg border border-red-200 bg-surface px-3 py-1.5 text-xs font-medium text-danger transition-colors duration-150 hover:bg-red-50 focus:outline-none focus:ring-2 focus:ring-red-200"
                >
                    Delete
                </button>
            </template>
        </div>
    </aside>
</div>
