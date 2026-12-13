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
                        <th scope="col">Status</th>
                        <th scope="col">Role and actions</th>
                        <th scope="col">Account Created</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $user): ?>
                        <?php
                        $isSelf = (int) $user['id'] === (int) $account['id'];
                        $isActive = (int) $user['status'] === \App\Models\UserModel::ACTIVE;
                        $userPath = 'admin/users/' . $user['id'];
                        ?>
                        <tr>
                            <td>
                                <div class="user-cell">
                                    <span class="avatar" aria-hidden="true">
                                        <?php if ($user['photo_format'] !== null): ?>
                                            <img src="<?= esc(site_url($userPath . '/photo')) ?>" alt="" loading="lazy">
                                        <?php else: ?>
                                            <?= esc(mb_strtoupper(mb_substr($user['name'], 0, 1))) ?>
                                        <?php endif ?>
                                    </span>
                                    <div>
                                        <strong><?= esc($user['name']) ?></strong>
                                        <small><?= esc($user['username']) ?>
                                            <br>
                                            <?= esc($user['email']) ?></small>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <?php if ($isSelf): ?>
                                    <span class="badge status-active">Active</span>
                                <?php else: ?>
                                    <form method="post" action="<?= esc(site_url($userPath . '/status')) ?>">
                                        <?= csrf_field() ?>
                                        <button class="button button-small account-status" type="submit" name="status"
                                            value="<?= $isActive ? \App\Models\UserModel::INACTIVE : \App\Models\UserModel::ACTIVE ?>"
                                            role="switch" aria-checked="<?= $isActive ? 'true' : 'false' ?>"
                                            aria-label="Account status for <?= esc($user['name'], 'attr') ?>">
                                            <span class="account-status-track" aria-hidden="true"></span>
                                            <?= $isActive ? 'Active' : 'Inactive' ?>
                                        </button>
                                    </form>
                                <?php endif ?>
                            </td>
                            <td>
                                <?php if ($isSelf): ?>
                                    <?= esc(\App\Models\UserModel::ROLES[$user['role']]) ?>
                                <?php else: ?>
                                    <div class="actions user-actions">
                                        <form class="inline-form role-form" method="post"
                                            action="<?= esc(site_url($userPath . '/role')) ?>">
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
                                        <a class="button button-small" href="<?= esc(site_url($userPath . '/edit')) ?>"
                                            aria-label="Edit <?= esc($user['name']) ?>">Edit</a>
                                        <a class="button button-small button-danger" href="<?= esc(site_url($userPath . '/delete')) ?>"
                                            aria-label="Delete <?= esc($user['name']) ?>">Delete</a>
                                    </div>
                                <?php endif ?>
                            </td>
                            <td>
                                <?= esc($user['created_at']) ?>
                            </td>
                        </tr>
                    <?php endforeach ?>
                </tbody>
            </table>
        </div>
    <?php endif ?>
    <?= $pager->links() ?>
</section>
