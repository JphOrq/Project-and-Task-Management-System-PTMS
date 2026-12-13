<a class="back-link" href="<?= esc(site_url('admin/users')) ?>">← Manage users</a>
<header class="page-heading">
    <h1>Delete user</h1>
</header>
<section class="panel form-panel">
    <p><strong><?= esc($user['name']) ?></strong> (@<?= esc($user['username']) ?>) · <?= esc($user['email']) ?></p>
    <?php if ($ownsProjects): ?>
        <p class="notice notice-error">This user owns projects and cannot be deleted.</p>
    <?php else: ?>
        <p>This permanently deletes the account and clears its project and task assignments.</p>
        <form class="actions" method="post" action="<?= esc(site_url('admin/users/' . $user['id'] . '/delete')) ?>">
            <?= csrf_field() ?>
            <br><br><br>
            <button class="button button-danger" type="submit">Delete user</button>
            <a class="button button-quiet" href="<?= esc(site_url('admin/users')) ?>">Cancel</a>
        </form>
    <?php endif ?>
</section>
