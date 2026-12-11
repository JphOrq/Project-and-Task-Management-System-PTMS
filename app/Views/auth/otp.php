<section class="auth-panel panel">
    <h1><?= esc($title) ?></h1>
    <p class="otp-description">Enter the 6-digit verification code sent to your account email.</p>
    <div class="otp-expiry" aria-label="Verification code expires after five minutes">
        <span class="otp-expiry-dot"></span>
        Code expires in 5 minutes
    </div>
    <?= view('components/errors', ['errors' => $errors]) ?>
    <form class="form-stack" method="post" action="<?= esc(site_url('verify-otp')) ?>">
        <?= csrf_field() ?>
        <fieldset class="otp-fieldset">
            <legend>Verification code</legend>
            <div class="otp-inputs" role="group" aria-label="Six-digit verification code">
                <?php for ($index = 0; $index < 6; $index++): ?>
                    <input class="otp-digit" type="text" inputmode="numeric" pattern="[0-9]"
                        maxlength="1" autocomplete="<?= $index === 0 ? 'one-time-code' : 'off' ?>"
                        aria-label="Digit <?= $index + 1 ?> of 6" required>
                <?php endfor; ?>
            </div>
            <input id="otp" name="otp" type="hidden" pattern="[0-9]{6}" required>
        </fieldset>
        <button class="button button-primary" type="submit">Verify and sign in</button>
    </form>
    <div class="auth-links">
        <a href="<?= esc(site_url('login')) ?>">Back to sign in</a>
    </div>
</section>