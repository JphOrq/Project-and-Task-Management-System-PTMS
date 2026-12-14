<?php $dialogId = $itemType . '-delete'; ?>
<button type="button" class="button button-danger" id="open-<?= esc($dialogId, 'attr') ?>" aria-haspopup="dialog"
    aria-controls="<?= esc($dialogId, 'attr') ?>">Delete <?= esc($itemType) ?></button>
<dialog id="<?= esc($dialogId, 'attr') ?>" class="delete-dialog" aria-labelledby="<?= esc($dialogId, 'attr') ?>-title"
    aria-describedby="<?= esc($dialogId, 'attr') ?>-question <?= esc($dialogId, 'attr') ?>-warning">
    <svg aria-hidden="true" width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="currentColor"
        stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
        <path d="M10.3 4a2 2 0 0 1 3.4 0l8 14a2 2 0 0 1-1.7 3H4a2 2 0 0 1-1.7-3z" />
        <path d="M12 9v4m0 4h.01" />
    </svg>
    <h2 id="<?= esc($dialogId, 'attr') ?>-title">Delete <?= esc($itemType) ?>?</h2>
    <p id="<?= esc($dialogId, 'attr') ?>-question">Are you sure you want to delete
        <strong>“<?= esc($itemTitle) ?>”</strong>?</p>
    <p id="<?= esc($dialogId, 'attr') ?>-warning" class="delete-dialog-warning"><?= esc($warning) ?></p>
    <form method="post" action="<?= esc(site_url($deletePath)) ?>">
        <?= csrf_field() ?>
        <button type="button" class="button" autofocus>Cancel</button>
        <button type="submit" class="button">Delete <?= esc($itemType) ?></button>
    </form>
</dialog>