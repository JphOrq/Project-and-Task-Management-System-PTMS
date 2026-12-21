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
    <?php $brandLogo = base_url('assets/img/Project and Task Management Logo-02.png'); ?>
    <div class="<?= $account === null ? 'guest-shell' : 'workspace' ?>">
        <?php if ($account !== null): ?>
            <aside class="sidebar">
                <a class="brand" href="<?= esc(site_url('dashboard')) ?>">
                    <img class="brand-mark" src="<?= esc($brandLogo) ?>" alt="">
                    <span>PTMS<small>Project workspace</small></span>
                </a>
                <nav aria-label="Workspace">
                    <?php
                    $links = ['dashboard' => ['Dashboard', 'dashboard'], 'projects' => ['Projects', 'projects'], 'tasks' => ['Tasks', 'tasks']];
                    if ($account['role'] === 'admin') {
                        $links += [
                            'today_reminders' => ['Due today', 'admin/reminders/today'],
                            'activity' => ['Activity log', 'admin/activity'],
                            'users' => ['Manage users', 'admin/users'],
                        ];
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
                        <a class="brand" href="<?= esc(site_url('/')) ?>">
                        <img class="brand-mark" src="<?= esc($brandLogo) ?>" alt="">
                        <span>PTMS</span>
                    </a>
                <?php else: ?>
                    <span class="topbar-title">Project and Task Management System</span>
                <?php endif ?>
                <details class="preferences" id="appearance-menu">
                    <summary class="preferences-trigger">
                        <span class="preferences-mark" aria-hidden="true"></span>
                        Appearance
                        <span class="preferences-chevron" aria-hidden="true"></span>
                    </summary>
                    <div class="preferences-panel">
                        <fieldset class="preferences-group">
                            <legend>Mode</legend>
                            <div class="preferences-options">
                                <?php foreach (['system' => 'System', 'light' => 'Light', 'dark' => 'Dark'] as $value => $label): ?>
                                    <label class="preference-choice">
                                        <input class="sr-only" type="radio" name="theme-mode" value="<?= esc($value) ?>"<?= $value === 'system' ? ' checked' : '' ?>>
                                        <span class="preference-card">
                                            <span class="preference-preview" data-mode="<?= esc($value) ?>" aria-hidden="true"></span>
                                            <?= esc($label) ?>
                                        </span>
                                    </label>
                                <?php endforeach ?>
                            </div>
                        </fieldset>
                        <fieldset class="preferences-group">
                            <legend>Accent color</legend>
                            <div class="preferences-options">
                                <?php foreach ([
                                    'indigo' => 'Indigo', 'teal' => 'Teal', 'amber' => 'Amber',
                                    'blue' => 'Blue', 'rose' => 'Rose', 'violet' => 'Violet',
                                ] as $value => $label): ?>
                                    <label class="preference-choice">
                                        <input class="sr-only" type="radio" name="theme-color" value="<?= esc($value) ?>"<?= $value === 'indigo' ? ' checked' : '' ?>>
                                        <span class="preference-card">
                                            <span class="preference-swatch" data-swatch="<?= esc($value) ?>" aria-hidden="true"></span>
                                            <?= esc($label) ?>
                                        </span>
                                    </label>
                                <?php endforeach ?>
                            </div>
                        </fieldset>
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
                        <img class="footer-github-light" src="<?= esc(base_url('assets/img/whiteumbrella_dark_Badge.png')) ?>" alt="" width="24"
                            height="24">
                        <img class="footer-github-dark" src="<?= esc(base_url('assets/img/whiteumbrella_light_Emblem.png')) ?>" alt=""
                            width="24"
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
