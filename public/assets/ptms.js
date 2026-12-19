(() => {
    const preferences = document.querySelector('#appearance-menu');
    const systemTheme = window.matchMedia('(prefers-color-scheme: dark)');

    function readPreference(key, fallback) {
        try {
            return localStorage.getItem(key) ?? fallback;
        } catch {
            return fallback;
        }
    }

    function savePreference(key, value) {
        try {
            localStorage.setItem(key, value);
        } catch {
            // Appearance can still be changed for the current page.
        }
    }

    function applyAppearance() {
        const mode = preferences.querySelector('[name="theme-mode"]:checked').value;
        const color = preferences.querySelector('[name="theme-color"]:checked').value;
        document.documentElement.dataset.scheme = mode === 'system'
            ? (systemTheme.matches ? 'dark' : 'light')
            : mode;
        document.documentElement.dataset.color = color;
    }

    if (preferences) {
        for (const [group, fallback] of [['mode', 'system'], ['color', 'indigo']]) {
            const choices = Array.from(preferences.querySelectorAll('[name="theme-' + group + '"]'));
            const key = 'ptms-' + group;
            const saved = readPreference(key, fallback);
            const initial = choices.find((choice) => choice.value === saved)
                ?? choices.find((choice) => choice.value === fallback);
            initial.checked = true;

            for (const choice of choices) {
                choice.addEventListener('change', () => {
                    savePreference(key, choice.value);
                    applyAppearance();
                });
            }
        }
        preferences.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && preferences.open) {
                event.preventDefault();
                preferences.open = false;
                preferences.querySelector('summary').focus();
            }
        });
        document.addEventListener('click', (event) => {
            if (preferences.open && !preferences.contains(event.target)) {
                preferences.open = false;
            }
        });
        systemTheme.addEventListener('change', applyAppearance);
        applyAppearance();
    }

    const footer = document.querySelector('.main-footer.reveal');
    if (footer && 'IntersectionObserver' in window) {
        const footerObserver = new IntersectionObserver(([entry]) => {
            if (entry.isIntersecting) {
                footer.classList.add('is-revealed');
                footerObserver.disconnect();
            }
        });
        footerObserver.observe(footer);
    }

    const backToTop = document.querySelector('#back-to-top');
    if (backToTop) {
        const composer = document.querySelector('[data-update-form]');
        const scrollRoot = document.scrollingElement ?? document.documentElement;
        const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
        const updateBackToTop = () => {
            const scrollRange = scrollRoot.scrollHeight - scrollRoot.clientHeight;
            const scrollTop = scrollRoot.scrollTop;
            const progress = scrollRange > 0 ? Math.max(0, Math.min(100, scrollTop / scrollRange * 100)) : 0;
            const bounds = composer?.getBoundingClientRect();
            const coversComposer = bounds && bounds.right > window.innerWidth - 72
                && bounds.top < window.innerHeight && bounds.bottom > window.innerHeight - 72;
            backToTop.hidden = scrollRange <= 0 || scrollTop < 250 || Boolean(coversComposer);
            backToTop.style.setProperty('--scroll-progress', `${Math.round(progress)}%`);
        };

        window.addEventListener('scroll', updateBackToTop, {passive: true});
        window.addEventListener('resize', updateBackToTop);
        window.addEventListener('pageshow', updateBackToTop);
        if ('ResizeObserver' in window) {
            new ResizeObserver(updateBackToTop).observe(document.body);
        }
        backToTop.addEventListener('click', (event) => {
            if (event.detail === 0) {
                document.querySelector('.skip-link').focus({preventScroll: true});
            }
            window.scrollTo({top: 0, behavior: reducedMotion.matches ? 'instant' : 'smooth'});
        });
        updateBackToTop();
    }

    const resetCode = document.querySelector('#reset-code');
    if (resetCode && window.location.hash) {
        const code = new URLSearchParams(window.location.hash.slice(1)).get('token');
        if (code && /^[a-f0-9]{64}$/.test(code)) {
            resetCode.value = code;
            window.history.replaceState(null, '', window.location.pathname + window.location.search);
        }
    }

    const passwordForm = document.querySelector('[data-password-validation]');
    if (passwordForm) {
        const currentPassword = passwordForm.elements.namedItem('current_password');
        const password = passwordForm.elements.namedItem('password');
        const confirmation = passwordForm.elements.namedItem('confirmation');
        const requirements = passwordForm.querySelector('#password-requirements');
        const feedback = passwordForm.querySelector('#password-match');
        const minLength = Number(password.dataset.minLength);
        const maxLength = Number(password.dataset.maxLength);
        const fieldChecks = {
            length: (value) => {
                const length = [...value].length;
                return length >= minLength && length <= maxLength;
            },
            different: (value) => value !== currentPassword?.value,
        };
        const rules = Array.from(requirements.querySelectorAll('[data-password-rule]'), (item) => {
            const rule = item.dataset.passwordRule;
            let check = fieldChecks[rule];
            if (!check) {
                const pattern = new RegExp(rule, 'us');
                check = (value) => pattern.test(value);
            }
            return {item, status: item.querySelector('.sr-only'), check};
        });

        function validatePasswords() {
            const value = password.value;
            const hasPassword = value !== '';
            let ready = hasPassword;
            for (const {item, status, check} of rules) {
                const met = hasPassword && check(value);
                item.dataset.met = hasPassword ? String(met) : '';
                status.textContent = hasPassword ? (met ? 'Met. ' : 'Not met. ') : '';
                ready = ready && met;
            }

            password.setCustomValidity(hasPassword && !ready ? 'Meet the password requirements.' : '');
            confirmation.disabled = !ready;
            const hasConfirmation = ready && confirmation.value !== '';
            const matches = hasConfirmation && confirmation.value === value;
            confirmation.setCustomValidity(hasConfirmation && !matches ? 'Passwords do not match.' : '');
            confirmation.setAttribute('aria-invalid', String(hasConfirmation && !matches));
            feedback.dataset.match = hasConfirmation ? String(matches) : '';
            const message = hasConfirmation ? (matches ? 'Passwords match.' : 'Passwords do not match.') : '';
            if (feedback.textContent !== message) {
                feedback.textContent = message;
            }
        }

        requirements.hidden = document.activeElement !== password;
        password.addEventListener('focus', () => {
            requirements.hidden = false;
            validatePasswords();
        });
        password.addEventListener('blur', () => {
            requirements.hidden = true;
        });
        for (const input of passwordForm.querySelectorAll('input[type="password"]')) {
            input.addEventListener('input', validatePasswords);
            input.addEventListener('change', validatePasswords);
        }
        window.addEventListener('pageshow', validatePasswords);
        validatePasswords();
    }

    const otpInput = document.querySelector('#otp');
    const otpDigits = Array.from(document.querySelectorAll('.otp-digit'));
    if (otpInput && otpDigits.length === 6) {
        const syncOtp = () => {
            otpInput.value = otpDigits.map((digit) => digit.value).join('');
        };

        otpDigits.forEach((digit, index) => {
            digit.addEventListener('input', () => {
                digit.value = digit.value.replace(/\D/g, '').slice(-1);
                syncOtp();
                if (digit.value && index < otpDigits.length - 1) {
                    otpDigits[index + 1].focus();
                }
            });

            digit.addEventListener('keydown', (event) => {
                if (event.key === 'Backspace' && !digit.value && index > 0) {
                    otpDigits[index - 1].value = '';
                    otpDigits[index - 1].focus();
                    syncOtp();
                }
                if (event.key === 'ArrowLeft' && index > 0) {
                    event.preventDefault();
                    otpDigits[index - 1].focus();
                }
                if (event.key === 'ArrowRight' && index < otpDigits.length - 1) {
                    event.preventDefault();
                    otpDigits[index + 1].focus();
                }
            });

            digit.addEventListener('paste', (event) => {
                event.preventDefault();
                const pasted = (event.clipboardData?.getData('text') ?? '').replace(/\D/g, '').slice(0, 6);
                if (!pasted) {
                    return;
                }
                otpDigits.forEach((box, boxIndex) => {
                    box.value = pasted[boxIndex] ?? '';
                });
                syncOtp();
                otpDigits[Math.min(pasted.length, 6) - 1]?.focus();
            });
        });

        otpDigits[0].focus();
    }

    const otpForm = document.querySelector('#otp-verification-form');
    const otpAction = document.querySelector('#otp-action');
    const otpExpiry = document.querySelector('#otp-expiry');
    const otpExpiryText = document.querySelector('#otp-expiry-text');
    if (otpForm && otpAction && otpExpiry && otpExpiryText) {
        let expiresAt = Number(otpExpiry.dataset.expiresAt || 0) * 1000;
        let resendAt = Number(otpExpiry.dataset.resendAt || 0) * 1000;
        let expired = false;

        const formatTime = (milliseconds) => {
            const totalSeconds = Math.max(0, Math.ceil(milliseconds / 1000));
            const minutes = Math.floor(totalSeconds / 60);
            const seconds = totalSeconds % 60;
            return `${minutes}:${String(seconds).padStart(2, '0')}`;
        };

        const updateOtpTimers = () => {
            const now = Date.now();
            const remainingExpiry = expiresAt - now;
            otpDigits.forEach((digit) => {
                digit.disabled = false;
            });
            otpAction.disabled = false;

            if (remainingExpiry > 0) {
                expired = false;
                otpExpiryText.textContent = `Code expires in ${formatTime(remainingExpiry)}`;
                otpAction.textContent = 'Verify and sign in';
                otpForm.action = otpForm.dataset.verifyUrl || otpForm.action;
                otpInput.required = true;
            } else {
                expired = true;
                const remainingResend = resendAt - now;
                otpExpiryText.textContent = 'Code expired';
                otpDigits.forEach((digit) => {
                    digit.disabled = true;
                    digit.required = false;
                });
                otpInput.required = false;

                if (remainingResend > 0) {
                    otpAction.disabled = true;
                    otpAction.textContent = `Resend in ${formatTime(remainingResend)}`;
                    otpForm.action = otpForm.dataset.verifyUrl;
                } else {
                    otpAction.disabled = false;
                    otpAction.textContent = 'Resend OTP';
                    otpForm.action = otpForm.dataset.resendUrl;
                }
            }
        };

        otpForm.dataset.verifyUrl = otpForm.action;
        updateOtpTimers();
        window.setInterval(updateOtpTimers, 1000);

        otpForm.addEventListener('submit', (event) => {
            if (expired) {
                otpInput.value = '';
            }
        });
    }

    for (const upload of document.querySelectorAll('.document-upload')) {
        if (typeof DataTransfer !== 'function') {
            break;
        }
        const input = upload.querySelector('input');
        const list = upload.querySelector('ul');
        const template = upload.querySelector('template');
        const status = upload.querySelector('[role="status"]');
        const extensions = input.accept.split(',');
        const { maxFiles, maxBytes, maxTotal } = input.dataset;
        const files = Array.from(input.files);

        function selectionError() {
            if (files.length > Number(maxFiles)) {
                return `Select up to ${maxFiles} files.`;
            }
            let total = 0;
            for (const file of files) {
                if (!extensions.includes(file.name.slice(file.name.lastIndexOf('.')).toLowerCase())) {
                    return `Choose a supported file type instead of “${file.name}”.`;
                }
                if (file.size === 0 || file.size > Number(maxBytes)) {
                    return `“${file.name}” must be a nonempty file up to ${maxBytes / 1048576} MB.`;
                }
                total += file.size;
            }
            return total > Number(maxTotal) ? `Files must total ${maxTotal / 1048576} MB or less.` : '';
        }

        function updateDocuments() {
            // Keep the native multipart submission in sync across selections and removals.
            const transfer = new DataTransfer();
            list.replaceChildren();
            files.forEach((file, index) => {
                transfer.items.add(file);
                const row = template.content.firstElementChild.cloneNode(true);
                row.querySelector('bdi').textContent = file.name;
                row.querySelector('small').textContent = Math.ceil(file.size / 1024).toLocaleString() + ' KB';
                const remove = row.querySelector('button');
                remove.setAttribute('aria-label', 'Remove ' + file.name);
                remove.addEventListener('click', () => {
                    files.splice(index, 1);
                    updateDocuments();
                    (list.children[Math.min(index, files.length - 1)]?.querySelector('button') ?? input).focus();
                });
                list.append(row);
            });
            input.files = transfer.files;
            const error = selectionError();
            input.setCustomValidity(error);
            input.setAttribute('aria-invalid', String(Boolean(error)));
            status.classList.toggle('document-error', Boolean(error));
            status.textContent = error || (files.length ? `${files.length} of ${maxFiles} files selected` : '');
        }

        input.addEventListener('change', () => {
            files.push(...input.files);
            updateDocuments();
        });
        input.form.addEventListener('reset', () => {
            files.length = 0;
            updateDocuments();
        });
        updateDocuments();
        input.classList.add('sr-only');
        upload.querySelector('.button').hidden = false;
    }

    const tokenDialog = document.querySelector('.auth-token-dialog');
    if (tokenDialog) {
        tokenDialog.querySelector('button').addEventListener('click', () => tokenDialog.close());
        tokenDialog.addEventListener('close', () => {
            document.querySelector('.auth-panel form input:not([type="hidden"])')?.focus();
        });
        tokenDialog.showModal();
    }

    for (const deleteDialog of document.querySelectorAll('.delete-dialog')) {
        const trigger = document.getElementById('open-' + deleteDialog.id);
        trigger.addEventListener('click', () => deleteDialog.showModal());
        deleteDialog.querySelector('button[type="button"]').addEventListener('click', () => deleteDialog.close());
        deleteDialog.querySelector('form').addEventListener('submit', () => deleteDialog.close());
    }

    const indicator = document.querySelector('#page-loading');
    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (event.defaultPrevented || !(form instanceof HTMLFormElement)) {
            return;
        }
        if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) {
            event.preventDefault();
            return;
        }
        if (form.getAttribute('aria-busy') === 'true') {
            event.preventDefault();
            return;
        }
        form.setAttribute('aria-busy', 'true');
        indicator.hidden = false;
    });

    window.addEventListener('pageshow', () => {
        indicator.hidden = true;
        document.querySelectorAll('form[aria-busy]').forEach((form) => form.removeAttribute('aria-busy'));
    });

    document.querySelectorAll('[data-dismiss]').forEach((button) => {
        button.addEventListener('click', () => button.closest('.notice')?.remove());
    });
})();
