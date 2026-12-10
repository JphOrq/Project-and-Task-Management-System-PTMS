<section class="auth-panel panel">
    <h1><?= esc($title) ?></h1>
    <p class="muted">Enter the six-digit code sent to your account email. It expires after five minutes.</p>
    <?= view('components/errors', ['errors' => $errors]) ?>
    <form class="form-stack" method="post" action="<?= esc(site_url('verify-otp')) ?>">
        <?= csrf_field() ?>
        <label>Verification code
            <input name="otp" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}"
                maxlength="6" required>
        </label>
        <button class="button button-primary" type="submit">Verify and sign in</button>
    </form>
    <div class="auth-links">
        <a href="<?= esc(site_url('login')) ?>">Back to sign in</a>
    </div>
</section>