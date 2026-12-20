<header class="page-heading">
    <div>
        <h1>Dashboard</h1>
        <p class="muted">Project progress and task workload</p>
    </div>
    <a class="button button-primary" href="<?= esc(site_url('projects/new')) ?>">New project</a>
</header>
<?php
$totalTasks = array_sum($taskCounts);
$progressMax = max(1, $totalTasks);
?>
<div class="stat-grid">
    <div class="panel stat"><span>Projects</span><strong><?= esc($projectCount) ?></strong></div>
    <div class="panel stat"><span>Open tasks</span><strong><?= esc($totalTasks - $taskCounts['done']) ?></strong></div>
    <div class="panel stat"><span>Completed tasks</span><strong><?= esc($taskCounts['done']) ?></strong></div>
    <div class="panel stat"><span>Overdue tasks</span><strong><?= esc($overdue) ?></strong></div>
</div>
<div class="dashboard-grid">
    <section class="panel">
        <div class="panel-heading">
            <h2>Recent projects</h2><a href="<?= esc(site_url('projects')) ?>">View all</a>
        </div>
        <?php if ($recentProjects === []): ?>
            <p class="empty">Create a project to start tracking tasks.</p>
        <?php else: ?>
            <ul class="record-list">
                <?php foreach ($recentProjects as $project): ?>
                    <li><a class="item-link"
                            href="<?= esc(site_url('projects/' . $project['id'])) ?>"><?= esc($project['title']) ?></a>
                        <span
                            class="badge status-<?= esc($project['status']) ?>"><?= esc(\App\Models\ProjectModel::STATUSES[$project['status']]) ?></span>
                    </li>
                <?php endforeach ?>
            </ul>
        <?php endif ?>
    </section>
    <section class="panel">
        <div class="panel-heading">
            <h2>Task breakdown</h2>
        </div>
        <div class="progress-list">
            <?php foreach (\App\Models\TaskModel::STATUSES as $status => $label): ?>
                <label><?= esc($label) ?><strong><?= esc($taskCounts[$status]) ?></strong>
                    <progress value="<?= esc($taskCounts[$status]) ?>" max="<?= esc($progressMax) ?>"></progress>
                </label>
            <?php endforeach ?>
            <label class="progress-overdue">Overdue<strong><?= esc($overdue) ?></strong>
                <progress value="<?= esc($overdue) ?>" max="<?= esc($progressMax) ?>"></progress>
            </label>
        </div>
    </section>
</div>
<section class="panel">
    <div class="panel-heading">
        <h2>Recently updated tasks</h2><a href="<?= esc(site_url('tasks')) ?>">View all</a>
    </div>
    <?= view('components/tasks', ['tasks' => $tasks]) ?>
</section>
<section class="panel">
    <div class="panel-heading">
        <h2>Your recent activity</h2>
    </div>
    <?php if ($activity === []): ?>
        <p class="empty">No activity to show.</p>
    <?php else: ?>
        <ul class="record-list">
            <?php foreach ($activity as $entry): ?>
                <li><span><?= esc($entry['description']) ?></span><small><?= esc($entry['created_at']) ?></small></li>
            <?php endforeach ?>
        </ul>
    <?php endif ?>
</section>
