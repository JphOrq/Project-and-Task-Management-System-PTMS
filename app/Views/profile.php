<header class="page-heading">
    <h1>Profile</h1>
</header>

<section class="panel form-panel">
    <dl class="details">
        <div>
            <dt>First name</dt>
            <dd><?= esc($firstName) ?></dd>
        </div>
        <div>
            <dt>Last name</dt>
            <dd><?= esc($lastName) ?></dd>
        </div>
    </dl>
</section>

<section class="panel form-panel">
    <div class="panel-heading">
        <h2>Email address</h2>
    </div>
    <?= view('components/errors', ['errors' => $emailErrors]) ?>
    <form class="form-stack" method="post" action="<?= esc(site_url('profile/email')) ?>">
        <?= csrf_field() ?>
        <label>Email address
            <input type="email" name="email" value="<?= esc($email) ?>" maxlength="254" autocomplete="email" required>
        </label>
        <label>Current password
            <input type="password" name="current_password" maxlength="512" autocomplete="current-password" required>
        </label>
        <div class="actions"><button type="submit" class="button button-primary">Save email</button></div>
    </form>
</section>

<section class="panel form-panel">
    <div class="panel-heading">
        <h2>Change password</h2>
    </div>
    <?= view('components/errors', ['errors' => $passwordErrors]) ?>
    <form class="form-stack" method="post" action="<?= esc(site_url('profile/password')) ?>">
        <?= csrf_field() ?>
        <label>Current password
            <input type="password" name="current_password" maxlength="512" autocomplete="current-password" required>
        </label>
        <label>New password <span class="muted">At least 12 characters</span>
            <input type="password" name="password" minlength="12" maxlength="128" autocomplete="new-password" required>
        </label>
        <label>Confirm new password
            <input type="password" name="confirmation" minlength="12" maxlength="128" autocomplete="new-password"
                required>
        </label>
        <div class="actions"><button type="submit" class="button button-primary">Update password</button></div>
    </form>
</section>