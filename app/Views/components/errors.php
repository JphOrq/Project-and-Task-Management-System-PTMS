<?php if ($errors !== []): ?>
    <div class="notice notice-error" role="alert">
        <ul>
            <?php foreach ($errors as $error): ?>
                <li><?= esc($error) ?></li>
            <?php endforeach ?>
        </ul>
    </div>
<?php endif ?>