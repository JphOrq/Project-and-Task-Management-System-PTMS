<header class="page-heading">
    <h1>Profile</h1>
</header>

<section class="panel form-panel">
    <dl class="details">
        <div>
            <dt>Username</dt>
            <dd><?= esc($account['username']) ?></dd>
        </div>
    </dl>
</section>

<section class="panel form-panel">
    <div class="panel-heading">
        <h2>Profile photo</h2>
        <?php if ($account['photo_format'] !== null): ?>
            <div class="avatar profile-photo"><img src="<?= esc(site_url('profile/photo')) ?>" alt="Current profile photo"></div>
        <?php endif ?>
    </div>
    <?= view('components/errors', ['errors' => $photoErrors]) ?>
    <form class="form-stack" method="post" action="<?= esc(site_url('profile/photo')) ?>" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <label>Choose photo
            <input type="file" name="profile_photo" accept="image/jpeg,image/png,image/webp" aria-describedby="profile-photo-hint" required>
            <span class="muted" id="profile-photo-hint">JPEG, PNG, or WebP. 50 KB to 1 MB, up to 16 megapixels.</span>
        </label>
        <div class="actions"><button type="submit" class="button button-primary">Upload photo</button></div>
    </form>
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
        <div class="actions"><button type="submit" class="button button-primary">Save email</button></div>
    </form>
</section>

<section class="panel form-panel">
    <div class="panel-heading">
        <h2>Change password</h2>
    </div>
    <?= view('components/errors', ['errors' => $passwordErrors]) ?>
    <?php
    $minLength = \App\Models\UserModel::PASSWORD_MIN_LENGTH;
    $maxLength = \App\Models\UserModel::PASSWORD_MAX_LENGTH;
    ?>
    <form class="form-stack" id="profile-password-form" method="post" action="<?= esc(site_url('profile/password')) ?>">
        <?= csrf_field() ?>
        <label>Current password
            <input type="password" name="current_password" maxlength="512" autocomplete="current-password" required>
        </label>
        <div>
            <label>New password
                <input type="password" name="password" minlength="<?= $minLength ?>" autocomplete="new-password"
                    data-min-length="<?= $minLength ?>" data-max-length="<?= $maxLength ?>"
                    aria-describedby="password-requirements" required>
            </label>
            <div class="password-requirements" id="password-requirements">
                <p>New password requirements</p>
                <ul>
                    <li data-password-rule="length"><span class="sr-only"></span>Use <?= $minLength ?> to <?= $maxLength ?> characters.</li>
                    <?php foreach ($passwordPatterns as $message => $pattern): ?>
                        <li data-password-rule="<?= esc($pattern, 'attr') ?>"><span class="sr-only"></span><?= esc($message) ?></li>
                    <?php endforeach ?>
                    <li data-password-rule="different"><span class="sr-only"></span>Use a different password from your current one.</li>
                </ul>
            </div>
        </div>
        <div>
            <label>Confirm new password
                <input type="password" name="confirmation" autocomplete="new-password" aria-describedby="password-match" required>
            </label>
            <p id="password-match" class="password-match" role="status"></p>
        </div>
        <div class="actions"><button type="submit" class="button button-primary">Update password</button></div>
    </form>
</section>
