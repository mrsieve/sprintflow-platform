import Sortable from 'sortablejs';

function dispatchToast(message, type = 'info') {
    window.dispatchEvent(new CustomEvent('toast', {
        detail: { message, type },
    }));
}

function idsEqual(left, right) {
    if (left.length !== right.length) {
        return false;
    }

    for (let i = 0; i < left.length; i += 1) {
        if (left[i] !== right[i]) {
            return false;
        }
    }

    return true;
}

function resolveErrorMessage(status, data) {
    if (status === 401) {
        return 'Your session has expired. Please sign in again.';
    }

    if (status === 403) {
        return 'You do not have permission to reorder this backlog.';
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

        return 'Invalid backlog reorder request. Previous order has been restored.';
    }

    return 'Unable to save backlog order. Previous order has been restored.';
}

function setupSortableContainer(container, reorderUrl, csrfToken, reducedMotion) {
    const scope = container.dataset.backlogSortableGroup;
    if (!scope) {
        return;
    }

    const rawParentId = container.dataset.parentId;
    const parentId = scope === 'epic_children' && rawParentId ? Number(rawParentId) : null;
    const handleType = scope === 'epics' ? 'epic' : 'item';
    const handleSelector = `[data-drag-handle="${handleType}"]`;
    const groupName = scope === 'epic_children'
        ? `backlog-epic-${parentId}`
        : `backlog-${scope}`;

    const getDraggableNodes = () => Array.from(container.children)
        .filter((el) => el instanceof HTMLElement && el.hasAttribute('data-work-item-id'));

    const getOrderedIds = () => getDraggableNodes()
        .map((el) => Number(el.dataset.workItemId))
        .filter((id) => Number.isInteger(id) && id > 0);

    if (getDraggableNodes().length < 2) {
        return;
    }

    const state = {
        saving: false,
        snapshotNodes: getDraggableNodes(),
        snapshotIds: getOrderedIds(),
        sortable: null,
    };

    const restoreSnapshot = () => {
        state.snapshotNodes.forEach((node) => {
            container.appendChild(node);
        });
    };

    const applyPositions = (positions) => {
        if (!Array.isArray(positions)) {
            return;
        }

        const nodesById = new Map(
            getDraggableNodes().map((el) => [Number(el.dataset.workItemId), el])
        );

        positions.forEach((entry) => {
            const node = nodesById.get(Number(entry?.id));
            if (node && entry?.backlog_position !== undefined && entry?.backlog_position !== null) {
                node.dataset.backlogPosition = String(entry.backlog_position);
            }
        });
    };

    const persistOrder = async (newIds, focusHandle = null) => {
        if (state.saving || idsEqual(newIds, state.snapshotIds)) {
            return;
        }

        state.saving = true;
        container.setAttribute('aria-busy', 'true');
        container.dataset.saving = 'true';
        if (state.sortable) {
            state.sortable.option('disabled', true);
        }

        try {
            const response = await fetch(reorderUrl, {
                method: 'PATCH',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({
                    scope,
                    parent_id: parentId,
                    item_ids: newIds,
                }),
            });

            const data = await response.json().catch(() => ({}));

            if (!response.ok) {
                restoreSnapshot();
                dispatchToast(resolveErrorMessage(response.status, data), 'error');
                return;
            }

            applyPositions(data?.positions);
            state.snapshotNodes = getDraggableNodes();
            state.snapshotIds = getOrderedIds();
            dispatchToast(data?.message ?? 'Backlog order saved.', 'success');
        } catch {
            restoreSnapshot();
            dispatchToast('Unable to save backlog order. Previous order has been restored.', 'error');
        } finally {
            state.saving = false;
            container.setAttribute('aria-busy', 'false');
            delete container.dataset.saving;
            if (state.sortable) {
                state.sortable.option('disabled', false);
            }
            if (focusHandle instanceof HTMLElement && document.contains(focusHandle)) {
                focusHandle.focus();
            }
        }
    };

    state.sortable = Sortable.create(container, {
        group: {
            name: groupName,
            pull: false,
            put: false,
        },
        draggable: '[data-work-item-id]',
        handle: handleSelector,
        animation: reducedMotion ? 0 : 150,
        delay: 120,
        delayOnTouchOnly: true,
        ghostClass: 'backlog-drag-ghost',
        chosenClass: 'backlog-drag-chosen',
        onStart: () => {
            state.snapshotNodes = getDraggableNodes();
            state.snapshotIds = getOrderedIds();
        },
        onEnd: () => {
            const newIds = getOrderedIds();
            if (idsEqual(newIds, state.snapshotIds)) {
                return;
            }

            persistOrder(newIds);
        },
    });

    container.addEventListener('keydown', (event) => {
        if (event.key !== 'ArrowUp' && event.key !== 'ArrowDown') {
            return;
        }

        const target = event.target;
        if (!(target instanceof Element)) {
            return;
        }

        const handle = target.closest(handleSelector);
        if (!(handle instanceof HTMLElement) || handle.dataset.dragHandle !== handleType) {
            return;
        }

        const itemEl = handle.closest('[data-work-item-id]');
        if (!(itemEl instanceof HTMLElement) || itemEl.parentElement !== container) {
            return;
        }

        event.preventDefault();

        if (state.saving) {
            return;
        }

        const sibling = event.key === 'ArrowUp'
            ? itemEl.previousElementSibling
            : itemEl.nextElementSibling;

        if (!(sibling instanceof HTMLElement) || !sibling.hasAttribute('data-work-item-id')) {
            return;
        }

        state.snapshotNodes = getDraggableNodes();
        state.snapshotIds = getOrderedIds();

        if (event.key === 'ArrowUp') {
            container.insertBefore(itemEl, sibling);
        } else {
            container.insertBefore(sibling, itemEl);
        }

        handle.focus();
        persistOrder(getOrderedIds(), handle);
    });
}

export function initBacklogOrdering() {
    const root = document.querySelector('[data-backlog-reorder-root]');
    if (!(root instanceof HTMLElement)) {
        return;
    }

    const reorderUrl = root.dataset.reorderUrl;
    if (!reorderUrl) {
        return;
    }

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    root.querySelectorAll('[data-backlog-sortable-group]').forEach((container) => {
        if (container instanceof HTMLElement) {
            setupSortableContainer(container, reorderUrl, csrfToken, reducedMotion);
        }
    });
}
