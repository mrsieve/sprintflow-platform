const WARNING_ICON_SVG = '<svg class="h-3 w-3 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3" /><path d="M12 9v4" /><path d="M12 17h.01" /></svg>';

const BLOCKED_BADGE_BASE = 'inline-flex items-center gap-1 whitespace-nowrap rounded-full px-2 py-0.5 text-[10px] font-semibold tabular-nums ring-1 ring-inset';

const BLOCKED_BADGE_STATES = {
    critical: 'bg-red-100 text-red-900 ring-red-300',
    blocked: 'bg-red-50 text-red-700 ring-red-200/80',
};

const CARD_BORDER_CLASSES = [
    'border-border',
    'hover:border-primary/40',
    'border-red-200',
    'hover:border-red-300',
    'border-red-300/90',
    'hover:border-red-400',
];

let blockingListenerRegistered = false;

function buildBlockedMetadata(detail) {
    const blockedAge = detail?.blockedAge && typeof detail.blockedAge === 'object'
        ? detail.blockedAge
        : null;
    const state = String(blockedAge?.state ?? 'blocked');
    const label = String(blockedAge?.label ?? '0d');
    const longLabel = String(blockedAge?.long_label ?? '0 working days');
    const ownerName = detail?.blockedOwner?.name ? String(detail.blockedOwner.name) : '';
    const reason = detail?.blockedReason ? String(detail.blockedReason).trim() : '';

    const tooltipParts = [String(blockedAge?.tooltip ?? 'Blocked work item')];
    if (ownerName !== '') {
        tooltipParts.push(`Owner: ${ownerName}`);
    }
    if (reason !== '') {
        tooltipParts.push(`Reason: ${reason}`);
    }

    const ariaParts = [`Blocked for ${longLabel}`];
    if (state === 'critical') {
        ariaParts.push('over 3 working days');
    }
    if (ownerName !== '') {
        ariaParts.push(`owner ${ownerName}`);
    }

    return {
        state,
        label,
        tooltip: tooltipParts.join('. '),
        ariaLabel: ariaParts.join(', '),
    };
}

function createBlockedBadgeElement(meta) {
    const stateClasses = BLOCKED_BADGE_STATES[meta.state] ?? BLOCKED_BADGE_STATES.blocked;
    const badge = document.createElement('span');
    badge.setAttribute('data-blocked-badge', '');
    badge.dataset.blockedState = meta.state;
    badge.setAttribute('title', meta.tooltip);
    badge.setAttribute('aria-label', meta.ariaLabel);
    badge.className = `${BLOCKED_BADGE_BASE} ${stateClasses}`;
    badge.insertAdjacentHTML('beforeend', WARNING_ICON_SVG);

    const labelSpan = document.createElement('span');
    labelSpan.setAttribute('data-blocked-label', '');
    labelSpan.textContent = `Blocked ${meta.label}`;
    badge.appendChild(labelSpan);

    return badge;
}

function updateBoardCard(workItemId, isBlocked, meta) {
    const article = document.querySelector(`article[data-work-item-id="${workItemId}"]`);
    if (!(article instanceof HTMLElement)) {
        return;
    }

    article.dataset.blocked = isBlocked ? 'true' : 'false';
    CARD_BORDER_CLASSES.forEach((cls) => article.classList.remove(cls));

    if (isBlocked) {
        if (meta.state === 'critical') {
            article.classList.add('border-red-300/90', 'hover:border-red-400');
        } else {
            article.classList.add('border-red-200', 'hover:border-red-300');
        }
    } else {
        article.classList.add('border-border', 'hover:border-primary/40');
    }

    const badgeContainer = article.querySelector('[data-card-header-badges]');
    if (!(badgeContainer instanceof HTMLElement)) {
        return;
    }

    const existing = badgeContainer.querySelector('[data-blocked-badge]');
    if (existing) {
        existing.remove();
    }

    if (isBlocked) {
        badgeContainer.appendChild(createBlockedBadgeElement(meta));
    }
}

function updateBacklogSlots(workItemId, isBlocked, meta) {
    document.querySelectorAll(`[data-work-item-id="${workItemId}"]`).forEach((el) => {
        if (el instanceof HTMLElement && el.tagName !== 'ARTICLE' && el.hasAttribute('data-blocked')) {
            el.dataset.blocked = isBlocked ? 'true' : 'false';
        }
    });

    document.querySelectorAll(`[data-blocked-badge-slot="${workItemId}"]`).forEach((slot) => {
        if (!(slot instanceof HTMLElement)) {
            return;
        }

        slot.textContent = '';
        if (isBlocked) {
            slot.appendChild(createBlockedBadgeElement(meta));
        }
    });
}

function updateBoardBlockedSummary(blockedCount, delta) {
    const cardEl = document.querySelector('[data-board-summary-card="total"]');
    const badgeEl = cardEl?.querySelector('[data-board-blocked-summary]');
    const textEl = cardEl?.querySelector('[data-board-blocked-text]');
    if (!(cardEl instanceof HTMLElement) || !(badgeEl instanceof HTMLElement) || !(textEl instanceof HTMLElement)) {
        return;
    }

    const scope = cardEl.dataset.boardScope ?? 'all';
    let nextCount = null;

    if (scope === 'project' && typeof blockedCount === 'number' && Number.isFinite(blockedCount)) {
        nextCount = Math.max(0, blockedCount);
    } else if (typeof delta === 'number' && Number.isFinite(delta)) {
        const currentCount = Number(cardEl.dataset.boardBlockedCount ?? '0');
        nextCount = Math.max(0, (Number.isFinite(currentCount) ? currentCount : 0) + delta);
    }

    if (nextCount === null) {
        return;
    }

    cardEl.dataset.boardBlockedCount = String(nextCount);
    textEl.textContent = `${nextCount} blocked`;
    badgeEl.setAttribute('aria-label', `${nextCount} blocked work ${nextCount === 1 ? 'item' : 'items'}`);

    if (nextCount > 0) {
        badgeEl.classList.remove('hidden');
        badgeEl.classList.add('inline-flex');
    } else {
        badgeEl.classList.remove('inline-flex');
        badgeEl.classList.add('hidden');
    }
}

function announce(message) {
    const liveRegion = document.querySelector('[data-board-live-region]');
    if (!(liveRegion instanceof HTMLElement) || typeof message !== 'string' || message.trim() === '') {
        return;
    }

    liveRegion.textContent = '';
    window.requestAnimationFrame(() => {
        liveRegion.textContent = message;
    });
}

export function initWorkItemBlocking() {
    if (blockingListenerRegistered) {
        return;
    }

    blockingListenerRegistered = true;

    window.addEventListener('work-item-blocked-updated', (event) => {
        const detail = event?.detail;
        const workItemId = Number(detail?.workItemId);
        if (!Number.isFinite(workItemId) || workItemId <= 0) {
            return;
        }

        const isBlocked = Boolean(detail?.isBlocked);
        const meta = buildBlockedMetadata(detail);

        updateBoardCard(workItemId, isBlocked, meta);
        updateBacklogSlots(workItemId, isBlocked, meta);
        updateBoardBlockedSummary(detail?.blockedCount, detail?.delta);

        if (typeof detail?.message === 'string') {
            announce(detail.message);
        }
    });
}
