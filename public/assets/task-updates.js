(() => {
    const thread = document.querySelector('#task-updates');
    const form = thread.querySelector('[data-update-form]');
    const messages = thread.querySelector('[data-messages]');
    const older = thread.querySelector('[data-older]');
    const error = form.querySelector('[data-update-error]');
    const submit = form.querySelector('button[type="submit"]');
    const editStatus = document.querySelector('[data-edit-status]');
    const token = form.querySelector('input[type="hidden"]');
    let timer;
    let pendingRead;
    let stopped = false;

    function showError(text) {
        error.textContent = text;
        error.hidden = !text;
    }

    function updateStatus(data) {
        if (data.status === thread.dataset.status) {
            return;
        }
        document.querySelectorAll('[data-task-status], [data-current-status]').forEach((badge) => {
            badge.className = 'badge status-' + data.status;
            badge.textContent = data.label;
        });
        if (editStatus) {
            const original = editStatus.form.elements.original_status;
            if (editStatus.value === original.value) {
                editStatus.value = data.status;
            }
            original.value = data.status;
        }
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
        submit.textContent = busy ? 'Posting…' : 'Post update';
        for (const control of form.elements) {
            control.disabled = busy;
        }
    }

    async function sync(mode) {
        const posting = mode === 'post';
        if (stopped || submit.disabled || (pendingRead && !posting)) {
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
            if (response.redirected || [401, 403, 404].includes(response.status)) {
                stopped = true;
                showError('The conversation is unavailable. Refresh this page to check your access.');
                return;
            }
            // CSRF rotates on verified submissions, including validation failures.
            const nextToken = response.headers.get('X-CSRF-TOKEN');
            if (posting && nextToken) {
                document.getElementsByName(token.name).forEach((field) => {
                    field.value = nextToken;
                });
            }
            const data = await response.json();
            if (!response.ok) {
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
                form.elements.message.focus({ preventScroll: true });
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
