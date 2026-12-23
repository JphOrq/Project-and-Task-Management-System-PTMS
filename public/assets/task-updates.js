(() => {
    const thread = document.querySelector('#task-updates');
    const form = thread.querySelector('[data-update-form]');
    const messages = thread.querySelector('[data-messages]');
    const older = thread.querySelector('[data-older]');
    const error = form.querySelector('[data-update-error]');
    const submit = form.querySelector('button[type="submit"]');
    const controls = form.querySelector('[data-update-controls]');
    const lockNotice = thread.querySelector('[data-lock-notice]');
    const initiallyLocked = thread.dataset.locked === '1';
    let locked = initiallyLocked;
    const editStatus = document.querySelector('[data-edit-status]');
    const editForm = editStatus?.form;
    const updateSelect = form.elements.status;
    const token = form.querySelector('input[type="hidden"]');
    let timer;
    let pendingRead;
    let stopped = false;

    function showError(text) {
        error.textContent = text;
        error.hidden = !text;
    }

    function showSubmitAction() {
        submit.textContent = updateSelect.value === 'closed' ? 'Close task' : 'Post update';
        if (editForm) {
            editForm.querySelector('button[type="submit"]').textContent =
                editStatus.value === 'closed' ? 'Close task' : 'Save changes';
        }
    }

    function syncReview(data) {
        const closed = data.status === 'closed';
        controls.hidden = closed;
        lockNotice.hidden = !locked || closed;
        if (editForm) {
            editForm.hidden = closed;
        }
        document.querySelectorAll('[data-closed-notice]').forEach((notice) => {
            notice.hidden = !closed;
        });
        document.querySelectorAll('[data-close-hint]').forEach((hint) => {
            hint.hidden = !data.canClose;
        });
        for (const select of [updateSelect, editStatus]) {
            if (!select) continue;
            const option = select.querySelector('option[value="closed"]');
            if (data.canClose && !option) {
                select.add(new Option('Closed', 'closed'));
            } else if (!data.canClose && option) {
                if (option.selected) {
                    select.value = select === editStatus ? data.status : '';
                }
                option.remove();
            }
        }
        showSubmitAction();
    }

    function updateStatus(data) {
        // A date extension or midnight rollover can change access without a status change.
        if (data.locked !== locked) {
            locked = data.locked;
            if (!locked && initiallyLocked) {
                // Editing and deletion controls were omitted on the read-only page.
                window.location.reload();
                return;
            }
            thread.dataset.locked = locked ? '1' : '0';
            controls.disabled = locked;
            if (locked) {
                document.querySelector('[data-delete-task] dialog[open]')?.close();
            }
            document.querySelectorAll('[data-edit-task], [data-delete-task]').forEach((element) => {
                element.hidden = locked;
            });
            if (editForm) {
                for (const field of editForm.elements) {
                    field.disabled = locked;
                }
                if (!locked) {
                    editForm.elements.due_date.value = data.dueDate ?? '';
                }
            }
            showError('');
        }
        const due = document.querySelector('[data-task-due]');
        if (due) {
            due.textContent = data.dueDate ?? 'No due date';
        }
        const editDeadline = document.querySelector('[data-edit-deadline]');
        if (editDeadline) {
            editDeadline.hidden = !data.overdue;
        }
        document.querySelectorAll('[data-task-status], [data-current-status]').forEach((badge) => {
            badge.className = 'badge status-' + (data.overdue ? 'overdue' : data.status);
            badge.textContent = data.label;
        });
        if (editStatus && data.status !== thread.dataset.status) {
            const original = editStatus.form.elements.original_status;
            if (editStatus.value === original.value) {
                editStatus.value = data.status;
            }
            original.value = data.status;
        }
        syncReview(data);
        thread.dataset.status = data.status;
    }

    function displayUpdates(data, mode) {
        const previousHeight = messages.scrollHeight;
        const nearEnd = previousHeight - messages.scrollTop - messages.clientHeight < 60;
        if (data.html) {
            messages.querySelector('[data-empty]')?.remove();
            messages.insertAdjacentHTML(mode === 'older' ? 'afterbegin' : 'beforeend', data.html);
            if (mode === 'older') {
                messages.scrollTop += messages.scrollHeight - previousHeight;
            } else if (nearEnd || mode === 'post') {
                messages.scrollTop = messages.scrollHeight;
            }
        }
        if (mode === 'older' || data.hasOlder) {
            older.hidden = !data.hasOlder;
        }
        updateStatus(data);
    }

    function setPosting(busy) {
        form.setAttribute('aria-busy', String(busy));
        if (busy) {
            submit.textContent = updateSelect.value === 'closed' ? 'Closing…' : 'Posting…';
        } else {
            showSubmitAction();
        }
        controls.disabled = busy || locked;
    }

    async function sync(mode) {
        const posting = mode === 'post';
        if (stopped || form.getAttribute('aria-busy') === 'true' || (posting && locked) || (pendingRead && !posting)) {
            return;
        }
        clearTimeout(timer);
        const options = { headers: { 'X-Requested-With': 'XMLHttpRequest' }, cache: 'no-store' };
        const after = messages.lastElementChild?.dataset.updateId ?? '0';
        const url = new URL(posting ? form.action : thread.dataset.feed);
        if (posting) {
            pendingRead?.abort();
            options.method = 'POST';
            options.body = new FormData(form);
            options.body.set('after', after);
            setPosting(true);
            showError('');
        } else {
            pendingRead = new AbortController();
            options.signal = pendingRead.signal;
            if (mode === 'older') {
                url.searchParams.set('before', messages.firstElementChild.dataset.updateId);
            } else {
                url.searchParams.set('after', after);
            }
        }
        older.disabled = true;
        let delay = 5000;
        try {
            const response = await fetch(url, options);
            const nextToken = response.headers.get('X-CSRF-TOKEN');
            if (response.status === 403 && !nextToken) {
                const restriction = await response.json().catch(() => null);
                if (restriction?.passwordChangeRequired) {
                    stopped = true;
                    window.location.replace(restriction.url);
                    return;
                }
            }
            if (response.redirected || [401, 404].includes(response.status) || (response.status === 403 && !nextToken)) {
                stopped = true;
                showError('The conversation is unavailable. Refresh this page to check your access.');
                return;
            }
            // CSRF rotates on verified submissions, including validation failures.
            if (posting && nextToken) {
                document.getElementsByName(token.name).forEach((field) => {
                    field.value = nextToken;
                });
            }
            const data = await response.json();
            if (!response.ok) {
                if (data.locked) {
                    updateStatus(data);
                }
                showError(data.error || 'Could not update the conversation. Please try again.');
                return;
            }
            displayUpdates(data, mode);
            if (posting) {
                form.reset();
                form.elements.message.value = '';
                form.elements.status.value = '';
            }
            if (data.hasNewer) {
                delay = 0;
            }
        } catch (exception) {
            if (exception.name !== 'AbortError' && mode !== 'poll') {
                showError('Could not confirm the update. Check your connection and refresh the conversation.');
            }
        } finally {
            if (posting) {
                setPosting(false);
                if (!locked) form.elements.message.focus({ preventScroll: true });
            } else {
                pendingRead = null;
            }
            if (!options.signal?.aborted && !stopped) {
                older.disabled = false;
                if (!document.hidden) {
                    timer = setTimeout(() => sync('poll'), delay);
                }
            }
        }
    }

    updateSelect.addEventListener('change', showSubmitAction);
    editStatus?.addEventListener('change', showSubmitAction);
    showSubmitAction();
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        sync('post');
    });
    older.addEventListener('click', () => sync('older'));
    document.addEventListener('visibilitychange', () => {
        clearTimeout(timer);
        if (!document.hidden) {
            sync('poll');
        }
    });
    messages.scrollTop = messages.scrollHeight;
    timer = setTimeout(() => sync('poll'), 5000);
})();
