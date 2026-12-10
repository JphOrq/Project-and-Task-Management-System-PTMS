<a class="back-link" href="<?= esc(site_url('projects')) ?>">← Projects</a>
<header class="page-heading">
    <h1><?= esc($project['title']) ?></h1>
    <?php if ($canManage): ?>
        <div class="actions">
            <a class="button" href="<?= esc(site_url('projects/' . $project['id'] . '/edit')) ?>">Edit project</a>
            <a class="button button-primary" href="<?= esc(site_url('projects/' . $project['id'] . '/tasks/new')) ?>">New task</a>
        </div>
    <?php endif ?>
</header>
<section class="panel detail-panel">
    <dl class="details">
        <div>
            <dt>Status</dt>
            <dd><span
                    class="badge status-<?= esc($project['status']) ?>"><?= esc(\App\Models\ProjectModel::STATUSES[$project['status']]) ?></span>
            </dd>
        </div>
        <div>
            <dt>Due date</dt>
            <dd><?= esc($project['due_date'] ?? 'No due date') ?></dd>
        </div>
        <div>
            <dt>Assignee</dt>
            <dd><?= esc($project['assignee_name'] ?? 'Unassigned') ?></dd>
        </div>
    </dl>
    <?php if ($project['description'] !== ''): ?>
        <p class="description"><?= esc($project['description']) ?></p>
    <?php endif ?>
</section>
<section class="panel">
    <div class="panel-heading">
        <h2>Project tasks</h2>
    </div>
    <?= view('components/filters', [
        'path' => 'projects/' . $project['id'],
        'query' => $query,
        'placeholder' => 'Search project tasks',
        'selects' => ['status' => ['Status', \App\Models\TaskModel::STATUSES, $status]],
    ]) ?>
    <?= view('components/tasks', ['tasks' => $tasks]) ?>
    <?= $pager->links() ?>
</section>
<?php if ($canManage): ?>
    <form method="post" action="<?= esc(site_url('projects/' . $project['id'] . '/delete')) ?>"
        data-confirm="Delete this project and all its tasks?">
        <?= csrf_field() ?>
        <button type="submit" class="button button-danger">Delete project</button>
    </form>
<?php endif ?>
