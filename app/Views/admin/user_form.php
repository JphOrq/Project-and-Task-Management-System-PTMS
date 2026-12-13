<a class="back-link" href="<?= esc(site_url('admin/users')) ?>">← Manage users</a>
<header class="page-heading">
    <h1>Edit user</h1>
</header>
<section class="panel form-panel">
    <?= view('components/errors', ['errors' => $errors]) ?>
    <form class="form-stack" method="post" action="<?= esc(site_url('admin/users/' . $user['id'] . '/update')) ?>">
        <?= csrf_field() ?>
        <label>Username
            <input value="<?= esc($user['username']) ?>" readonly>
        </label>
        <label>Full name
            <input name="name" maxlength="100" value="<?= esc($user['name']) ?>" required>
        </label>
        <label>Email address
            <input type="email" name="email" maxlength="254" value="<?= esc($user['email']) ?>" required>
        </label>
        <div class="actions">
            <button class="button button-primary" type="submit">Save changes</button>
            <a class="button button-quiet" href="<?= esc(site_url('admin/users')) ?>">Cancel</a>
        </div>
    </form>
</section>
