import Sortable from 'sortablejs';

function dispatchToast(message, type = 'info') {
    window.dispatchEvent(new CustomEvent('toast', {
        detail: { message, type },
    }));
}

function resolveErrorMessage(status, data) {
    if (status === 401) {
        return 'Your session has expired. Please sign in again.';
    }

    if (status === 403) {
        return 'You do not have permission to move this work item.';
    }

    if (status === 404) {
        return 'This work item could not be found or was deleted.';
    }

    if (status === 409) {
        if (typeof data?.message === 'string' && data.message.trim() !== '') {
            return data.message;
        }

        return 'This work item was already moved. Previous position has been restored.';
    }

    if (status === 419) {
        return 'Your session expired. Refresh the page and try again.';
    }

    if (status === 422) {
        const errors = data?.errors ?? {};
        const firstKey = Object.keys(errors)[0];
        if (firstKey && Array.isArray(errors[firstKey]) && errors[firstKey].length > 0) {
            return errors[firstKey][0];
        }

        if (typeof data?.message === 'string' && data.message.trim() !== '') {
            return data.message;
        }

        return 'Invalid status transition. Previous state has been restored.';
    }

    return 'Unable to save board move. Previous state has been restored.';
}

function getColumnCardNodes(list) {
    return Array.from(list.children).filter(
        (el) => el instanceof HTMLElement && el.hasAttribute('data-board-card-item')
    );
}

const CARD_AGE_BADGE_CLASSES = {
    critical: 'bg-red-50 text-red-800 ring-red-200/80',
    warning: 'bg-amber-50 text-amber-800 ring-amber-200/80',
    neutral: 'bg-slate-100 text-text-secondary ring-slate-200/80',
};

const CARD_AGE_BASE_CLASSES = 'inline-flex shrink-0 items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-semibold tabular-nums ring-1 ring-inset transition-colors duration-150';

let cardAgeListenerRegistered = false;

function updateCardAgeBadge(container, cardAge) {
    if (!(container instanceof HTMLElement) || !cardAge || typeof cardAge !== 'object') {
        return;
    }

    const badge = container.querySelector('[data-card-age]');
    if (!(badge instanceof HTMLElement)) {
        return;
    }

    const state = String(cardAge.state ?? 'neutral');
    const stateClasses = CARD_AGE_BADGE_CLASSES[state] ?? CARD_AGE_BADGE_CLASSES.neutral;
    badge.dataset.cardAgeState = state;
    badge.className = `${CARD_AGE_BASE_CLASSES} ${stateClasses}`;

    if (typeof cardAge.tooltip === 'string') {
        badge.setAttribute('title', cardAge.tooltip);
    }

    if (typeof cardAge.aria_label === 'string') {
        badge.setAttribute('aria-label', cardAge.aria_label);
    }

    const labelEl = badge.querySelector('[data-card-age-label]');
    if (labelEl instanceof HTMLElement && typeof cardAge.label === 'string') {
        labelEl.textContent = cardAge.label;
    }
}

function registerCardAgeListener() {
    if (cardAgeListenerRegistered) {
        return;
    }

    cardAgeListenerRegistered = true;
    window.addEventListener('board-card-age-updated', (event) => {
        const detail = event?.detail;
        if (!detail?.statusChanged || !detail?.cardAge || !detail?.workItemId) {
            return;
        }

        const article = document.querySelector(`article[data-work-item-id="${Number(detail.workItemId)}"]`);
        if (article instanceof HTMLElement) {
            updateCardAgeBadge(article, detail.cardAge);
        }
    });
}

function updateReopenedBadge(cardItem, reopenedCount) {
    const badgeContainer = cardItem.querySelector('[data-card-header-badges]');
    if (!(badgeContainer instanceof HTMLElement)) {
        return;
    }

    let badge = badgeContainer.querySelector('[data-reopened-badge]');
    const count = Number(reopenedCount ?? 0);

    if (count <= 0) {
        if (badge) {
            badge.remove();
        }
        return;
    }

    if (!badge) {
        badge = document.createElement('span');
        badge.setAttribute('data-reopened-badge', '');
        badge.setAttribute('title', `Reopened ${count} ${count === 1 ? 'time' : 'times'}`);
        badge.className = 'inline-flex items-center rounded-full bg-amber-50 px-2 py-0.5 text-[10px] font-semibold text-amber-800 ring-1 ring-inset ring-amber-200/80';
        badgeContainer.appendChild(badge);
    }

    badge.textContent = `Reopened ${count}x`;
    badge.setAttribute('title', `Reopened ${count} ${count === 1 ? 'time' : 'times'}`);
}

const WIP_WARNING_ICON_SVG = '<svg class="h-3 w-3 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3" /><path d="M12 9v4" /><path d="M12 17h.01" /></svg>';

const WIP_SECTION_CLASSES = {
    exceeded: 'border-red-300 bg-red-50/40 ring-1 ring-red-200/70',
    at_limit: 'border-amber-300 bg-amber-50/25',
    default: 'border-border bg-slate-100/70',
};

const WIP_HEADER_CLASSES = {
    exceeded: 'border-red-200 bg-red-50/80',
    at_limit: 'border-amber-200 bg-amber-50/50',
    default: 'border-border bg-surface/90',
};

const WIP_BADGE_CLASSES = {
    exceeded: 'bg-red-100 text-red-800 ring-red-200',
    at_limit: 'bg-amber-100 text-amber-800 ring-amber-200',
    ok: 'bg-slate-100 text-text-secondary ring-slate-200/80',
    unlimited: 'bg-slate-100/80 text-text-secondary ring-slate-200/70',
};

function applyColumnWipVisuals(root, status, wipInfo) {
    if (!wipInfo || typeof wipInfo !== 'object') {
        return;
    }

    const sectionEl = root.querySelector(`section[data-column-status="${status}"]`);
    const accentEl = root.querySelector(`[data-column-accent="${status}"]`);
    const headerEl = root.querySelector(`[data-column-header="${status}"]`);
    const badgeEl = root.querySelector(`[data-column-wip-badge="${status}"]`);
    const noticeEl = root.querySelector(`[data-column-wip-notice="${status}"]`);

    const state = String(wipInfo.state ?? 'unlimited');
    const count = Number(wipInfo.count ?? 0);
    const limit = wipInfo.limit === null || wipInfo.limit === undefined ? null : Number(wipInfo.limit);
    const columnName = String(wipInfo.name ?? status);

    if (sectionEl instanceof HTMLElement) {
        sectionEl.dataset.wipState = state;
        sectionEl.dataset.wipLimit = limit === null ? '' : String(limit);
        const stateClasses = state === 'exceeded'
            ? WIP_SECTION_CLASSES.exceeded
            : (state === 'at_limit' ? WIP_SECTION_CLASSES.at_limit : WIP_SECTION_CLASSES.default);
        sectionEl.className = `flex min-h-[260px] flex-col overflow-hidden rounded-xl border transition-colors duration-150 ${stateClasses}`;
    }

    if (accentEl instanceof HTMLElement && sectionEl instanceof HTMLElement) {
        const defaultAccent = sectionEl.dataset.columnDefaultAccent ?? 'bg-slate-400';
        const accentClass = state === 'exceeded' ? 'bg-danger' : defaultAccent;
        accentEl.className = `h-1 w-full ${accentClass}`;
    }

    if (headerEl instanceof HTMLElement) {
        const headerClasses = state === 'exceeded'
            ? WIP_HEADER_CLASSES.exceeded
            : (state === 'at_limit' ? WIP_HEADER_CLASSES.at_limit : WIP_HEADER_CLASSES.default);
        headerEl.className = `border-b px-3.5 py-3 transition-colors duration-150 ${headerClasses}`;
    }

    if (badgeEl instanceof HTMLElement) {
        const badgeClasses = WIP_BADGE_CLASSES[state] ?? WIP_BADGE_CLASSES.unlimited;
        badgeEl.className = `inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-semibold tabular-nums ring-1 ring-inset ${badgeClasses}`;

        let badgeText = 'Unlimited';
        let badgeAria = `No WIP limit set for ${columnName}`;

        const limitUnit = limit === 1 ? 'item' : 'items';

        if (state === 'exceeded' && limit !== null) {
            badgeText = `WIP ${count}/${limit} (Over limit)`;
            badgeAria = `WIP limit exceeded: ${count} of ${limit} ${limitUnit} in ${columnName}`;
        } else if (state === 'at_limit' && limit !== null) {
            badgeText = `WIP ${count}/${limit} (At limit)`;
            badgeAria = `WIP limit reached: ${count} of ${limit} ${limitUnit} in ${columnName}`;
        } else if (state === 'ok' && limit !== null) {
            badgeText = `WIP ${count}/${limit}`;
            badgeAria = `WIP count: ${count} of ${limit} ${limitUnit} in ${columnName}`;
        }

        badgeEl.setAttribute('aria-label', badgeAria);
        badgeEl.textContent = '';

        if (state === 'exceeded') {
            badgeEl.insertAdjacentHTML('beforeend', WIP_WARNING_ICON_SVG);
        }

        const labelSpan = document.createElement('span');
        labelSpan.textContent = badgeText;
        badgeEl.appendChild(labelSpan);
    }

    if (noticeEl instanceof HTMLElement) {
        const showNotice = state === 'exceeded' && limit !== null;
        noticeEl.classList.toggle('hidden', !showNotice);
        if (showNotice) {
            noticeEl.textContent = `WIP limit exceeded (${count}/${limit}). Card movement remains allowed.`;
        }
    }
}

function applyBoardWipBanner(exceededColumns) {
    const bannerEl = document.querySelector('[data-board-wip-banner]');
    const textEl = document.querySelector('[data-board-wip-banner-text]');

    if (!(bannerEl instanceof HTMLElement) || !(textEl instanceof HTMLElement)) {
        return;
    }

    const list = Array.isArray(exceededColumns) ? exceededColumns : [];
    if (list.length === 0) {
        bannerEl.classList.add('hidden');
        return;
    }

    const summaryText = list
        .map((col) => `${String(col?.name ?? col?.status ?? '')} (${Number(col?.count ?? 0)}/${Number(col?.limit ?? 0)})`)
        .join(', ');

    textEl.textContent = '';
    const strong = document.createElement('span');
    strong.className = 'font-semibold';
    strong.textContent = 'WIP limit exceeded:';
    textEl.appendChild(strong);
    textEl.appendChild(document.createTextNode(` ${summaryText}. Card movement remains allowed.`));
    bannerEl.classList.remove('hidden');
}

export function initBoardTransitions() {
    registerCardAgeListener();

    const root = document.querySelector('[data-board-drag-root]');
    if (!(root instanceof HTMLElement)) {
        return;
    }

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const liveRegion = document.querySelector('[data-board-live-region]');

    let columnOrder = [];
    try {
        const parsed = JSON.parse(root.dataset.columnOrder ?? '[]');
        if (Array.isArray(parsed)) {
            columnOrder = parsed.map((entry) => String(entry));
        }
    } catch {
        columnOrder = [];
    }

    const listsByStatus = new Map();
    const sortables = [];
    let saving = false;
    let activeSnapshot = null;

    root.querySelectorAll('[data-board-column-list]').forEach((list) => {
        if (list instanceof HTMLElement && list.dataset.boardColumnList) {
            listsByStatus.set(list.dataset.boardColumnList, list);
        }
    });

    if (listsByStatus.size === 0) {
        return;
    }

    const announce = (message) => {
        if (liveRegion instanceof HTMLElement) {
            liveRegion.textContent = '';
            window.requestAnimationFrame(() => {
                liveRegion.textContent = message;
            });
        }
    };

    const syncEmptyStates = () => {
        listsByStatus.forEach((list, status) => {
            const emptyEl = root.querySelector(`[data-column-empty="${status}"]`);
            if (!(emptyEl instanceof HTMLElement)) {
                return;
            }

            const hasCards = getColumnCardNodes(list).length > 0;
            emptyEl.classList.toggle('hidden', hasCards);
        });
    };

    const captureSnapshot = () => {
        const columns = new Map();
        const cardMeta = new Map();
        const headers = new Map();
        const summaries = new Map();

        listsByStatus.forEach((list, status) => {
            const nodes = getColumnCardNodes(list);
            columns.set(status, nodes);

            nodes.forEach((node) => {
                const article = node.querySelector('article[data-work-item-id]');
                const badgeContainer = node.querySelector('[data-card-header-badges]');
                const reopenedBadge = badgeContainer?.querySelector('[data-reopened-badge]');
                const ageBadge = node.querySelector('[data-card-age]');
                const ageLabel = ageBadge?.querySelector('[data-card-age-label]');

                cardMeta.set(node, {
                    status: article instanceof HTMLElement ? (article.dataset.status ?? status) : status,
                    position: article instanceof HTMLElement ? (article.dataset.boardPosition ?? '0') : '0',
                    reopenedText: reopenedBadge instanceof HTMLElement ? reopenedBadge.textContent : null,
                    age: ageBadge instanceof HTMLElement ? {
                        className: ageBadge.className,
                        state: ageBadge.dataset.cardAgeState ?? 'neutral',
                        title: ageBadge.getAttribute('title'),
                        ariaLabel: ageBadge.getAttribute('aria-label'),
                        labelText: ageLabel instanceof HTMLElement ? ageLabel.textContent : null,
                    } : null,
                });
            });

            const countEl = root.querySelector(`[data-column-count="${status}"]`);
            const pointsEl = root.querySelector(`[data-column-points="${status}"]`);
            const emptyEl = root.querySelector(`[data-column-empty="${status}"]`);
            const sectionEl = root.querySelector(`section[data-column-status="${status}"]`);
            const accentEl = root.querySelector(`[data-column-accent="${status}"]`);
            const headerEl = root.querySelector(`[data-column-header="${status}"]`);
            const wipBadgeEl = root.querySelector(`[data-column-wip-badge="${status}"]`);
            const wipNoticeEl = root.querySelector(`[data-column-wip-notice="${status}"]`);

            headers.set(status, {
                countText: countEl instanceof HTMLElement ? countEl.textContent : null,
                countAria: countEl instanceof HTMLElement ? countEl.getAttribute('aria-label') : null,
                pointsText: pointsEl instanceof HTMLElement ? pointsEl.textContent : null,
                emptyHidden: emptyEl instanceof HTMLElement ? emptyEl.classList.contains('hidden') : null,
                sectionClass: sectionEl instanceof HTMLElement ? sectionEl.className : null,
                sectionWipState: sectionEl instanceof HTMLElement ? (sectionEl.dataset.wipState ?? null) : null,
                sectionWipLimit: sectionEl instanceof HTMLElement ? (sectionEl.dataset.wipLimit ?? null) : null,
                accentClass: accentEl instanceof HTMLElement ? accentEl.className : null,
                headerClass: headerEl instanceof HTMLElement ? headerEl.className : null,
                wipBadgeClass: wipBadgeEl instanceof HTMLElement ? wipBadgeEl.className : null,
                wipBadgeHtml: wipBadgeEl instanceof HTMLElement ? wipBadgeEl.innerHTML : null,
                wipBadgeAria: wipBadgeEl instanceof HTMLElement ? wipBadgeEl.getAttribute('aria-label') : null,
                wipNoticeHidden: wipNoticeEl instanceof HTMLElement ? wipNoticeEl.classList.contains('hidden') : null,
                wipNoticeText: wipNoticeEl instanceof HTMLElement ? wipNoticeEl.textContent : null,
            });
        });

        document.querySelectorAll('[data-board-summary-card]').forEach((card) => {
            if (!(card instanceof HTMLElement)) {
                return;
            }

            const key = card.dataset.boardSummaryCard;
            const valueEl = card.querySelector('[data-stat-value]');
            if (key && valueEl instanceof HTMLElement) {
                summaries.set(key, valueEl.textContent);
            }
        });

        const bannerEl = document.querySelector('[data-board-wip-banner]');
        const bannerTextEl = document.querySelector('[data-board-wip-banner-text]');
        const wipBanner = {
            hidden: bannerEl instanceof HTMLElement ? bannerEl.classList.contains('hidden') : null,
            html: bannerTextEl instanceof HTMLElement ? bannerTextEl.innerHTML : null,
        };

        const wipModalCounts = {};
        document.querySelectorAll('[data-wip-modal-count]').forEach((el) => {
            if (!(el instanceof HTMLElement)) {
                return;
            }

            const statusKey = el.dataset.wipModalCount;
            const numericValue = Number(el.textContent?.trim());
            if (statusKey && Number.isFinite(numericValue)) {
                wipModalCounts[statusKey] = numericValue;
            }
        });

        return { columns, cardMeta, headers, summaries, wipBanner, wipModalCounts };
    };

    const restoreSnapshot = (snapshot) => {
        if (!snapshot) {
            return;
        }

        snapshot.columns.forEach((nodes, status) => {
            const list = listsByStatus.get(status);
            if (!(list instanceof HTMLElement)) {
                return;
            }

            nodes.forEach((node) => {
                list.appendChild(node);
                const meta = snapshot.cardMeta.get(node);
                if (!meta) {
                    return;
                }

                const article = node.querySelector('article[data-work-item-id]');
                if (article instanceof HTMLElement) {
                    article.dataset.status = meta.status;
                    article.dataset.boardPosition = meta.position;
                }

                const badgeContainer = node.querySelector('[data-card-header-badges]');
                const existingBadge = badgeContainer?.querySelector('[data-reopened-badge]');
                if (meta.reopenedText === null) {
                    existingBadge?.remove();
                } else if (existingBadge instanceof HTMLElement) {
                    existingBadge.textContent = meta.reopenedText;
                }

                if (meta.age) {
                    const ageBadge = node.querySelector('[data-card-age]');
                    if (ageBadge instanceof HTMLElement) {
                        ageBadge.className = meta.age.className;
                        ageBadge.dataset.cardAgeState = meta.age.state;
                        if (meta.age.title !== null) {
                            ageBadge.setAttribute('title', meta.age.title);
                        }
                        if (meta.age.ariaLabel !== null) {
                            ageBadge.setAttribute('aria-label', meta.age.ariaLabel);
                        }
                        const ageLabel = ageBadge.querySelector('[data-card-age-label]');
                        if (ageLabel instanceof HTMLElement && meta.age.labelText !== null) {
                            ageLabel.textContent = meta.age.labelText;
                        }
                    }
                }
            });
        });

        snapshot.headers.forEach((headerState, status) => {
            const countEl = root.querySelector(`[data-column-count="${status}"]`);
            if (countEl instanceof HTMLElement) {
                if (headerState.countText !== null) {
                    countEl.textContent = headerState.countText;
                }
                if (headerState.countAria !== null) {
                    countEl.setAttribute('aria-label', headerState.countAria);
                }
            }

            const pointsEl = root.querySelector(`[data-column-points="${status}"]`);
            if (pointsEl instanceof HTMLElement && headerState.pointsText !== null) {
                pointsEl.textContent = headerState.pointsText;
            }

            const emptyEl = root.querySelector(`[data-column-empty="${status}"]`);
            if (emptyEl instanceof HTMLElement && headerState.emptyHidden !== null) {
                emptyEl.classList.toggle('hidden', headerState.emptyHidden);
            }

            const sectionEl = root.querySelector(`section[data-column-status="${status}"]`);
            if (sectionEl instanceof HTMLElement) {
                if (headerState.sectionClass !== null) {
                    sectionEl.className = headerState.sectionClass;
                }
                if (headerState.sectionWipState !== null) {
                    sectionEl.dataset.wipState = headerState.sectionWipState;
                }
                if (headerState.sectionWipLimit !== null) {
                    sectionEl.dataset.wipLimit = headerState.sectionWipLimit;
                }
            }

            const accentEl = root.querySelector(`[data-column-accent="${status}"]`);
            if (accentEl instanceof HTMLElement && headerState.accentClass !== null) {
                accentEl.className = headerState.accentClass;
            }

            const headerEl = root.querySelector(`[data-column-header="${status}"]`);
            if (headerEl instanceof HTMLElement && headerState.headerClass !== null) {
                headerEl.className = headerState.headerClass;
            }

            const wipBadgeEl = root.querySelector(`[data-column-wip-badge="${status}"]`);
            if (wipBadgeEl instanceof HTMLElement) {
                if (headerState.wipBadgeClass !== null) {
                    wipBadgeEl.className = headerState.wipBadgeClass;
                }
                if (headerState.wipBadgeHtml !== null) {
                    wipBadgeEl.innerHTML = headerState.wipBadgeHtml;
                }
                if (headerState.wipBadgeAria !== null) {
                    wipBadgeEl.setAttribute('aria-label', headerState.wipBadgeAria);
                }
            }

            const wipNoticeEl = root.querySelector(`[data-column-wip-notice="${status}"]`);
            if (wipNoticeEl instanceof HTMLElement) {
                if (headerState.wipNoticeHidden !== null) {
                    wipNoticeEl.classList.toggle('hidden', headerState.wipNoticeHidden);
                }
                if (headerState.wipNoticeText !== null) {
                    wipNoticeEl.textContent = headerState.wipNoticeText;
                }
            }
        });

        snapshot.summaries.forEach((value, key) => {
            const valueEl = document.querySelector(`[data-board-summary-card="${key}"] [data-stat-value]`);
            if (valueEl instanceof HTMLElement && value !== null) {
                valueEl.textContent = value;
            }
        });

        if (snapshot.wipBanner) {
            const bannerEl = document.querySelector('[data-board-wip-banner]');
            const bannerTextEl = document.querySelector('[data-board-wip-banner-text]');
            if (bannerEl instanceof HTMLElement && snapshot.wipBanner.hidden !== null) {
                bannerEl.classList.toggle('hidden', snapshot.wipBanner.hidden);
            }
            if (bannerTextEl instanceof HTMLElement && snapshot.wipBanner.html !== null) {
                bannerTextEl.innerHTML = snapshot.wipBanner.html;
            }
        }

        if (snapshot.wipModalCounts && Object.keys(snapshot.wipModalCounts).length > 0) {
            window.dispatchEvent(new CustomEvent('board-wip-counts-updated', {
                detail: { summary: snapshot.wipModalCounts },
            }));
        }
    };

    const setSavingState = (isSaving) => {
        saving = isSaving;
        root.setAttribute('aria-busy', isSaving ? 'true' : 'false');
        root.classList.toggle('opacity-90', isSaving);

        sortables.forEach((instance) => {
            instance.option('disabled', isSaving);
        });

        root.querySelectorAll('[data-board-drag-handle]').forEach((handle) => {
            if (handle instanceof HTMLButtonElement) {
                handle.disabled = isSaving;
            }
        });
    };

    const applyServerState = (data, movedCardItem) => {
        const positionsByStatus = data?.column_positions ?? {};
        Object.keys(positionsByStatus).forEach((status) => {
            const entries = positionsByStatus[status];
            if (!Array.isArray(entries)) {
                return;
            }

            entries.forEach((entry) => {
                const article = root.querySelector(`article[data-work-item-id="${Number(entry?.id)}"]`);
                if (article instanceof HTMLElement) {
                    article.dataset.status = status;
                    article.dataset.boardPosition = String(entry?.board_position ?? 0);
                }
            });
        });

        if (movedCardItem && data?.item) {
            updateReopenedBadge(movedCardItem, data.item.reopened_count);
            if (data.status_changed && data.item.card_age) {
                updateCardAgeBadge(movedCardItem, data.item.card_age);
            }
        }

        const summary = data?.summary;
        if (summary && typeof summary === 'object') {
            ['todo', 'in_progress', 'review', 'done'].forEach((status) => {
                const count = Number(summary[status] ?? 0);
                const countEl = root.querySelector(`[data-column-count="${status}"]`);
                if (countEl instanceof HTMLElement) {
                    const headingEl = root.querySelector(`#board-col-${status}-heading`);
                    const columnLabel = headingEl?.textContent?.trim() ?? status;
                    countEl.textContent = String(count);
                    countEl.setAttribute(
                        'aria-label',
                        `${count} ${count === 1 ? 'item' : 'items'} in ${columnLabel}`
                    );
                }

                const points = Number(summary?.column_points?.[status] ?? 0);
                const pointsEl = root.querySelector(`[data-column-points="${status}"]`);
                if (pointsEl instanceof HTMLElement) {
                    pointsEl.textContent = `${points} pt`;
                }

                const summaryValueEl = document.querySelector(`[data-board-summary-card="${status}"] [data-stat-value]`);
                if (summaryValueEl instanceof HTMLElement) {
                    summaryValueEl.textContent = String(count);
                }
            });

            const totalValueEl = document.querySelector('[data-board-summary-card="total"] [data-stat-value]');
            if (totalValueEl instanceof HTMLElement && summary.total !== undefined) {
                totalValueEl.textContent = String(Number(summary.total));
            }
        }

        const wipByStatus = data?.wip;
        if (wipByStatus && typeof wipByStatus === 'object') {
            Object.keys(wipByStatus).forEach((status) => {
                applyColumnWipVisuals(root, status, wipByStatus[status]);
            });
        }

        if (Object.prototype.hasOwnProperty.call(data ?? {}, 'exceeded_columns')) {
            applyBoardWipBanner(data.exceeded_columns);
        }

        if (data?.summary || data?.wip) {
            window.dispatchEvent(new CustomEvent('board-wip-counts-updated', {
                detail: {
                    summary: data?.summary,
                    wip: data?.wip,
                },
            }));
        }

        syncEmptyStates();
    };

    const persistMove = async (cardItem, fromStatus, toStatus, position, snapshot, focusHandle = null) => {
        const transitionUrl = cardItem.dataset.transitionUrl;
        if (!transitionUrl) {
            restoreSnapshot(snapshot);
            dispatchToast('Unable to save board move. Previous state has been restored.', 'error');
            return;
        }

        setSavingState(true);
        syncEmptyStates();

        try {
            const response = await fetch(transitionUrl, {
                method: 'PATCH',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({
                    from_status: fromStatus,
                    to_status: toStatus,
                    position,
                }),
            });

            const data = await response.json().catch(() => ({}));

            if (!response.ok) {
                restoreSnapshot(snapshot);
                const message = resolveErrorMessage(response.status, data);
                announce(message);
                dispatchToast(message, 'error');
                return;
            }

            applyServerState(data, cardItem);
            const message = data?.message ?? 'Board updated.';
            const toastType = data?.wip_warning ? 'warning' : 'success';
            announce(message);
            dispatchToast(message, toastType);
        } catch {
            restoreSnapshot(snapshot);
            const message = 'Unable to save board move. Previous state has been restored.';
            announce(message);
            dispatchToast(message, 'error');
        } finally {
            setSavingState(false);
            if (focusHandle instanceof HTMLElement && document.contains(focusHandle)) {
                focusHandle.focus();
            }
        }
    };

    listsByStatus.forEach((list, status) => {
        const sortable = Sortable.create(list, {
            group: {
                name: 'board-columns',
                pull: true,
                put: true,
            },
            draggable: '[data-board-card-item]',
            handle: '[data-board-drag-handle]',
            animation: reducedMotion ? 0 : 150,
            delay: 120,
            delayOnTouchOnly: true,
            ghostClass: 'board-drag-ghost',
            chosenClass: 'board-drag-chosen',
            onStart: () => {
                activeSnapshot = captureSnapshot();
            },
            onEnd: (evt) => {
                const snapshot = activeSnapshot;
                activeSnapshot = null;

                const cardItem = evt.item;
                if (!(cardItem instanceof HTMLElement)) {
                    restoreSnapshot(snapshot);
                    return;
                }

                const fromList = evt.from;
                const toList = evt.to;
                const fromStatus = fromList instanceof HTMLElement ? fromList.dataset.boardColumnList : status;
                const toStatus = toList instanceof HTMLElement ? toList.dataset.boardColumnList : status;

                if (!fromStatus || !toStatus) {
                    restoreSnapshot(snapshot);
                    return;
                }

                const newCards = getColumnCardNodes(toList);
                const newIndex = newCards.indexOf(cardItem);

                if (fromStatus === toStatus && evt.oldIndex === evt.newIndex) {
                    return;
                }

                if (newIndex < 0) {
                    restoreSnapshot(snapshot);
                    return;
                }

                persistMove(cardItem, fromStatus, toStatus, newIndex, snapshot);
            },
        });

        sortables.push(sortable);
    });

    root.addEventListener('keydown', (event) => {
        if (!['ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight'].includes(event.key)) {
            return;
        }

        const target = event.target;
        if (!(target instanceof Element)) {
            return;
        }

        const handle = target.closest('[data-board-drag-handle]');
        if (!(handle instanceof HTMLElement)) {
            return;
        }

        const cardItem = handle.closest('[data-board-card-item]');
        if (!(cardItem instanceof HTMLElement)) {
            return;
        }

        const currentList = cardItem.parentElement;
        if (!(currentList instanceof HTMLElement) || !currentList.dataset.boardColumnList) {
            return;
        }

        event.preventDefault();

        if (saving) {
            return;
        }

        const fromStatus = currentList.dataset.boardColumnList;
        const snapshot = captureSnapshot();

        if (event.key === 'ArrowUp' || event.key === 'ArrowDown') {
            const sibling = event.key === 'ArrowUp'
                ? cardItem.previousElementSibling
                : cardItem.nextElementSibling;

            if (!(sibling instanceof HTMLElement) || !sibling.hasAttribute('data-board-card-item')) {
                return;
            }

            if (event.key === 'ArrowUp') {
                currentList.insertBefore(cardItem, sibling);
            } else {
                currentList.insertBefore(sibling, cardItem);
            }

            const newIndex = getColumnCardNodes(currentList).indexOf(cardItem);
            handle.focus();
            persistMove(cardItem, fromStatus, fromStatus, newIndex, snapshot, handle);
            return;
        }

        const currentColumnIndex = columnOrder.indexOf(fromStatus);
        if (currentColumnIndex === -1) {
            return;
        }

        const targetColumnIndex = event.key === 'ArrowLeft'
            ? currentColumnIndex - 1
            : currentColumnIndex + 1;

        if (targetColumnIndex < 0 || targetColumnIndex >= columnOrder.length) {
            return;
        }

        const toStatus = columnOrder[targetColumnIndex];
        const targetList = listsByStatus.get(toStatus);
        if (!(targetList instanceof HTMLElement)) {
            return;
        }

        const firstExisting = getColumnCardNodes(targetList)[0] ?? null;
        if (firstExisting) {
            targetList.insertBefore(cardItem, firstExisting);
        } else {
            targetList.appendChild(cardItem);
        }

        syncEmptyStates();
        handle.focus();
        persistMove(cardItem, fromStatus, toStatus, 0, snapshot, handle);
    });
}
