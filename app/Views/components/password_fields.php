<?php

use App\Models\UserModel;

$minLength = UserModel::PASSWORD_MIN_LENGTH;
$maxLength = UserModel::PASSWORD_MAX_LENGTH;
?>
<div>
    <label><?= $changingPassword ? 'New password' : 'Password' ?>
        <input type="password" name="password" minlength="<?= $minLength ?>" autocomplete="new-password"
            data-min-length="<?= $minLength ?>" data-max-length="<?= $maxLength ?>"
            aria-describedby="password-requirements" required>
    </label>
    <div class="password-requirements" id="password-requirements">
        <p><?= $changingPassword ? 'New password requirements' : 'Password requirements' ?></p>
        <ul>
            <li data-password-rule="length"><span class="sr-only"></span>Use <?= $minLength ?> to <?= $maxLength ?> characters.</li>
            <?php foreach (UserModel::PASSWORD_PATTERNS as $message => $pattern): ?>
                <li data-password-rule="<?= esc($pattern, 'attr') ?>"><span class="sr-only"></span><?= esc($message) ?></li>
            <?php endforeach ?>
            <?php if ($changingPassword): ?>
                <li data-password-rule="different"><span class="sr-only"></span>Use a different password from your current one.</li>
            <?php endif ?>
        </ul>
    </div>
</div>
<div>
    <label><?= $changingPassword ? 'Confirm new password' : 'Confirm password' ?>
        <input type="password" name="confirmation" autocomplete="new-password" aria-describedby="password-match" required>
    </label>
    <p id="password-match" class="password-match" role="status"></p>
</div>
