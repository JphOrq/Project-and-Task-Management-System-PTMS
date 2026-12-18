<section class="auth-panel panel">
    <h1><?= esc($title) ?></h1>
    <?php if (session()->getFlashdata('rejectedAuthForm') === $mode): ?>
        <?php
        [$warningTitle, $retryMessage] = match ($mode) {
            'login' => ['Login not submitted', 'We’ve refreshed the form so you can sign in again.'],
            'register' => ['Registration not submitted', 'Please enter your details again to create your account.'],
            'forgot-password' => ['Reset request not submitted', 'Please enter your username and email again to request a reset code.'],
        };
        ?>
        <dialog class="auth-token-dialog" aria-labelledby="auth-token-title" aria-describedby="auth-token-message">
            <svg width="52" height="52" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M12 2 3.5 5.5V11c0 5.2 3.3 8.8 8.5 11 5.2-2.2 8.5-5.8 8.5-11V5.5L12 2Z" />
                <path d="M12 7.5v5M12 16h.01" />
            </svg>
            <h2 id="auth-token-title"><?= esc($warningTitle) ?></h2>
            <p id="auth-token-message">The security token was missing, expired, or invalid. <?= esc($retryMessage) ?></p>
            <button type="button" class="button button-primary" autofocus>Try again</button>
        </dialog>
        <noscript>
            <p class="notice notice-error" role="alert"><?= esc($warningTitle) ?>. The security token was missing,
                expired, or invalid. <?= esc($retryMessage) ?></p>
        </noscript>
    <?php endif ?>
    <?php if ($mode === 'forgot-password'): ?>
        <p class="muted">Enter your username and account email to request a password reset code.</p>
    <?php elseif ($mode === 'reset-password'): ?>
        <p class="muted">Use the reset code from your email to choose a new password.</p>
    <?php endif ?>
    <?= view('components/errors', ['errors' => $errors]) ?>
    <form class="form-stack" method="post" action="<?= esc(site_url($mode)) ?>"<?= $mode === 'register' ? ' data-password-validation' : '' ?>>
        <?= csrf_field() ?>
        <?php if ($mode === 'register'): ?>
            <div>
                <div class="form-grid">
                    <label>First name(s)<input name="first_name" value="<?= esc($values['first_name'] ?? '') ?>" maxlength="100"
                            autocomplete="given-name" required></label>
                    <label>Last name<input name="last_name" value="<?= esc($values['last_name'] ?? '') ?>" maxlength="100"
                            autocomplete="family-name" aria-describedby="last-name-hint" required></label>
                </div>
                <small class="muted" id="last-name-hint">Include any suffix, such as Jr. or III, in Last name.</small>
            </div>
        <?php endif ?>
        <?php if ($mode === 'login'): ?>
            <label>Username<input name="username" value="<?= esc($values['username'] ?? '') ?>" maxlength="64"
                    autocomplete="username" required></label>
        <?php elseif ($mode === 'forgot-password'): ?>
            <label>Username<input name="username" value="<?= esc($values['username'] ?? '') ?>" maxlength="64"
                    autocomplete="username" required></label>
            <label>Email<input name="email" type="email" value="<?= esc($values['email'] ?? '') ?>" maxlength="254"
                    autocomplete="email" required></label>
        <?php elseif ($mode === 'register'): ?>
            <label>Email<input name="email" type="email" value="<?= esc($values['email'] ?? '') ?>" maxlength="254"
                    autocomplete="email" required></label>
        <?php else: ?>
            <label>Reset code<input name="token" id="reset-code" minlength="64" maxlength="64" pattern="[a-f0-9]{64}"
                    autocomplete="one-time-code" spellcheck="false" required></label>
        <?php endif ?>
        <?php if ($mode === 'login'): ?>
            <label>Password<input name="password" type="password" maxlength="128" autocomplete="current-password"
                    required></label>
        <?php elseif ($mode === 'register'): ?>
            <?= view('components/password_fields', ['changingPassword' => false]) ?>
        <?php elseif ($mode !== 'forgot-password'): ?>
            <label>Password <span class="muted">At least 12 characters</span><input name="password" type="password"
                    minlength="12" maxlength="128" autocomplete="new-password" required></label>
            <label>Confirm password<input name="confirmation" type="password" minlength="12" maxlength="128"
                    autocomplete="new-password" required></label>
        <?php endif ?>
        <button type="submit" class="button button-primary"><?= esc(match ($mode) {
            'register' => 'Create account',
            'forgot-password' => 'Send reset instructions',
            'reset-password' => 'Update password',
            default => 'Sign in',
        }) ?></button>
    </form>
    <div class="auth-links">
        <?php if ($mode === 'login'): ?>
            <a href="<?= esc(site_url('register')) ?>">Create an account</a>
            <a href="<?= esc(site_url('forgot-password')) ?>">Forgot password?</a>
        <?php else: ?>
            <a href="<?= esc(site_url('login')) ?>">Back to sign in</a>
            <?php if ($mode === 'forgot-password'): ?>
                <a href="<?= esc(site_url('reset-password')) ?>">Enter a reset code</a>
            <?php endif ?>
        <?php endif ?>
    </div>
</section>
