<section class="panel auth-panel password-required" aria-labelledby="password-required-title">
    <header>
        <img class="password-logo" src="<?= esc(base_url('assets/img/Project and Task Management Logo-02.png')) ?>"
            width="156" height="104" alt="">
        <h1 id="password-required-title">
            <?php if ($passwordAge !== null): ?>
                You last updated your password
                <strong><?= esc($passwordAge) ?> days ago.</strong>
            <?php else: ?>
                Change your password
            <?php endif ?>
        </h1>
        <p class="muted">Choose a new password for <strong><bdi><?= esc($username) ?></bdi></strong>.
            Then sign in again and enter the verification code we’ll email you.
        </p>
    </header>
    <details class="password-renewal" <?= $passwordErrors !== [] ? ' open' : '' ?>>
        <summary class="button button-primary">
            Update password
        </summary>
        <?= view('components/change_password_form', [
            'passwordErrors' => $passwordErrors,
            'submitLabel' => 'Save new password',
        ], ['saveData' => false]) ?>
    </details>
    <form method="post" class="password-help" action="<?= esc(site_url('logout')) ?>">
        <?= csrf_field() ?>
        <div class="password-recovery">
            <strong>Forgot your current password?</strong>
            <p>Request a reset link with your username and email.</p>
            <button type="submit" name="recover" value="1">Sign out and reset password <span
                    aria-hidden="true">&rarr;</span></button>
        </div>
        <button type="submit" class="button button-quiet">Sign out</button>
    </form>
</section>