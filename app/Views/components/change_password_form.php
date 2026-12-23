<?= view('components/errors', ['errors' => $passwordErrors]) ?>
<form class="form-stack" id="profile-password-form" method="post" action="<?= esc(site_url('profile/password')) ?>"
    data-password-validation>
    <?= csrf_field() ?>
    <label>Current password
        <input type="password" name="current_password" maxlength="512" autocomplete="current-password" required>
    </label>
    <?= view('components/password_fields', ['changingPassword' => true]) ?>
    <div class="actions"><button type="submit"
            class="button button-primary"><?= esc($submitLabel ?? 'Update password') ?></button></div>
</form>