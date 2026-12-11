<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="same-origin">
    <title><?= esc($title) ?> · PTMS</title>
    <link rel="icon" href="<?= esc(base_url('assets/img/project-task-logo-2.ico')) ?>" type="image/png">
    <link rel="stylesheet" href="<?= esc(base_url('assets/ptms.css')) ?>">
    <script src="<?= esc(base_url('assets/ptms.js')) ?>" defer></script>
</head>

<body>
    <a class="skip-link" href="#content">Skip to content</a>
    <div id="page-loading" class="page-loading" role="status" hidden><span class="sr-only">Loading</span></div>
    <div class="<?= $account === null ? 'guest-shell' : 'workspace' ?>">
        <?php if ($account !== null): ?>
            <aside class="sidebar">
                <a class="brand" href="<?= esc(site_url('dashboard')) ?>"><span
                        class="brand-mark">P</span><span>PTMS<small>Project workspace</small></span></a>
                <nav aria-label="Workspace">
                    <?php
                    $links = ['dashboard' => ['Dashboard', 'dashboard'], 'projects' => ['Projects', 'projects'], 'tasks' => ['Tasks', 'tasks']];
                    if ($account['role'] === 'admin') {
                        $links += ['activity' => ['Activity log', 'admin/activity'], 'users' => ['Manage users', 'admin/users']];
                    }
                    ?>
                    <?php foreach ($links as $key => [$label, $path]): ?>
                        <a href="<?= esc(site_url($path)) ?>" <?= ($section ?? '') === $key ? ' aria-current="page"' : '' ?>><?= esc($label) ?></a>
                    <?php endforeach ?>
                </nav>
                <div class="account">
                    <a class="avatar" href="<?= esc(site_url('profile')) ?>" aria-label="Open profile"<?= ($section ?? '') === 'profile' ? ' aria-current="page"' : '' ?>>
                        <?php if ($account['photo_format'] !== null): ?>
                            <img src="<?= esc(site_url('profile/photo')) ?>" alt="">
                        <?php else: ?>
                            <?= esc(mb_strtoupper(mb_substr($account['name'], 0, 1))) ?>
                        <?php endif ?>
                    </a>
                    <div>
                        <strong><?= esc($account['name']) ?></strong><small><?= esc(\App\Models\UserModel::ROLES[$account['role']]) ?></small>
                    </div>
                    <form method="post" action="<?= esc(site_url('logout')) ?>">
                        <?= csrf_field() ?>
                        <button class="button button-small button-quiet" type="submit">Sign out</button>
                    </form>
                </div>
            </aside>
        <?php endif ?>
        <div class="workspace-body">
            <header class="topbar">
                <?php if ($account === null): ?>
                    <a class="brand" href="<?= esc(site_url('/')) ?>"><span class="brand-mark">P</span><span>PTMS</span></a>
                <?php else: ?>
                    <span class="topbar-title">Project and Task Management System</span>
                <?php endif ?>
                <details class="preferences">
                    <summary>Appearance</summary>
                    <div class="preferences-panel">
                        <label>Mode
                            <select id="theme-mode">
                                <option value="system">System</option>
                                <option value="light">Light</option>
                                <option value="dark">Dark</option>
                            </select>
                        </label>
                        <label>Color
                            <select id="theme-color">
                                <option value="indigo">Indigo</option>
                                <option value="teal">Teal</option>
                                <option value="amber">Amber</option>
                            </select>
                        </label>
                    </div>
                </details>
            </header>
            <main id="content" class="content">
                <?php foreach (['success' => 'status', 'error' => 'alert'] as $type => $role): ?>
                    <?php if ($message = session()->getFlashdata($type)): ?>
                        <div class="notice notice-<?= esc($type) ?>" role="<?= esc($role) ?>">
                            <span><?= esc($message) ?></span>
                            <button type="button" class="button button-small button-quiet" data-dismiss>Dismiss</button>
                        </div>
                    <?php endif ?>
                <?php endforeach ?>
                <?= $content ?>
            </main>
            <footer class="main-footer reveal">
                <p class="footer-credit">
                    JphOrq
                    <a class="footer-github" href="https://jphorq.github.io/Portfolio-Homepage/contact.html" target="_blank" rel="noopener noreferrer"
                        aria-label="JphOrq on GitHub (opens in a new tab)">
                        <img class="footer-github-light" src="<?= esc(base_url('assets/img/github-mark.png')) ?>" alt="" width="24"
                            height="24">
                        <img class="footer-github-dark" src="<?= esc(base_url('assets/img/GitHub.png')) ?>" alt="" width="24"
                            height="24">
                    </a>
                </p>
                <p class="footer-credit">&copy; 2026 - <?= esc(date('Y')) ?></p>
            </footer>
        </div>
    </div>
    <button type="button" class="button button-primary back-to-top" id="back-to-top" aria-label="Back to top" title="Back to top" hidden>
        <img src="<?= esc(base_url('assets/img/up-arrow.png')) ?>" alt="" width="40" height="40">
    </button>
</body>

</html>
