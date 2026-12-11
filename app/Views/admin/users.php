<header class="page-heading">
    <h1>Manage users</h1>
</header>
<section class="panel">
    <?= view('components/filters', ['path' => 'admin/users', 'query' => $query, 'placeholder' => 'Search name or email']) ?>
    <?php if ($users === []): ?>
        <p class="empty">No users found.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th scope="col">User</th>
                        <th scope="col">Role</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $user): ?>
                        <tr>
                            <td>
                                <div class="user-cell">
                                    <span class="avatar" aria-hidden="true">
                                        <?php if ($user['photo_format'] !== null): ?>
                                            <img src="<?= esc(site_url('admin/users/' . $user['id'] . '/photo')) ?>" alt="" loading="lazy">
                                        <?php else: ?>
                                            <?= esc(mb_strtoupper(mb_substr($user['name'], 0, 1))) ?>
                                        <?php endif ?>
                                    </span>
                                    <div><strong><?= esc($user['name']) ?></strong><small><?= esc($user['email']) ?></small></div>
                                </div>
                            </td>
                            <td>
                                <?php if ((int) $user['id'] === (int) $account['id']): ?>
                                    <?= esc(\App\Models\UserModel::ROLES[$user['role']]) ?>
                                <?php else: ?>
                                    <form class="inline-form role-form" method="post"
                                        action="<?= esc(site_url('admin/users/' . $user['id'] . '/role')) ?>">
                                        <?= csrf_field() ?>
                                        <label><span class="sr-only">Role for <?= esc($user['name']) ?></span>
                                            <select name="role">
                                                <?php foreach (\App\Models\UserModel::ROLES as $value => $label): ?>
                                                    <option value="<?= esc($value) ?>" <?= $value === $user['role'] ? ' selected' : '' ?>>
                                                        <?= esc($label) ?>
                                                    </option>
                                                <?php endforeach ?>
                                            </select>
                                        </label>
                                        <button class="button button-small" type="submit">Save role</button>
                                    </form>
                                <?php endif ?>
                            </td>
                        </tr>
                    <?php endforeach ?>
                </tbody>
            </table>
        </div>
    <?php endif ?>
    <?= $pager->links() ?>
</section>
