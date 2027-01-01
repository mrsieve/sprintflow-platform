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

export function initBoardTransitions() {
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

                cardMeta.set(node, {
                    status: article instanceof HTMLElement ? (article.dataset.status ?? status) : status,
                    position: article instanceof HTMLElement ? (article.dataset.boardPosition ?? '0') : '0',
                    reopenedText: reopenedBadge instanceof HTMLElement ? reopenedBadge.textContent : null,
                });
            });

            const countEl = root.querySelector(`[data-column-count="${status}"]`);
            const pointsEl = root.querySelector(`[data-column-points="${status}"]`);
            const emptyEl = root.querySelector(`[data-column-empty="${status}"]`);

            headers.set(status, {
                countText: countEl instanceof HTMLElement ? countEl.textContent : null,
                countAria: countEl instanceof HTMLElement ? countEl.getAttribute('aria-label') : null,
                pointsText: pointsEl instanceof HTMLElement ? pointsEl.textContent : null,
                emptyHidden: emptyEl instanceof HTMLElement ? emptyEl.classList.contains('hidden') : null,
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

        return { columns, cardMeta, headers, summaries };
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
        });

        snapshot.summaries.forEach((value, key) => {
            const valueEl = document.querySelector(`[data-board-summary-card="${key}"] [data-stat-value]`);
            if (valueEl instanceof HTMLElement && value !== null) {
                valueEl.textContent = value;
            }
        });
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
            announce(message);
            dispatchToast(message, 'success');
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
