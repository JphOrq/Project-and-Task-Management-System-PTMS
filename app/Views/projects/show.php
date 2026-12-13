<?php $completed = $project['status'] === \App\Models\ProjectModel::COMPLETED; ?>
<a class="back-link" href="<?= esc(site_url('projects')) ?>">← Projects</a>
<header class="page-heading">
    <h1><?= esc($project['title']) ?></h1>
    <?php if ($canManage): ?>
        <div class="actions">
            <?php if ($completed): ?>
                <button class="button" type="button" disabled>Edit project</button>
                <button class="button" type="button" disabled>New task</button>
            <?php else: ?>
                <a class="button" href="<?= esc(site_url('projects/' . $project['id'] . '/edit')) ?>">Edit project</a>
                <a class="button button-primary" href="<?= esc(site_url('projects/' . $project['id'] . '/tasks/new')) ?>">New task</a>
            <?php endif ?>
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
    <?php if ($completed && $canManage): ?>
        <p class="muted">Editing and adding tasks are locked for this completed project.</p>
    <?php endif ?>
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
        <button type="button" class="button button-danger" id="open-project-delete" aria-haspopup="dialog"
            aria-controls="project-delete">Delete project</button>
        <dialog id="project-delete" class="delete-dialog" aria-labelledby="project-delete-title"
            aria-describedby="project-delete-question project-delete-warning">
            <svg aria-hidden="true" width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M10.3 4a2 2 0 0 1 3.4 0l8 14a2 2 0 0 1-1.7 3H4a2 2 0 0 1-1.7-3z" />
                <path d="M12 9v4m0 4h.01" />
            </svg>
            <h2 id="project-delete-title">Delete project?</h2>
            <p id="project-delete-question">Are you sure you want to delete <strong>“<?= esc($project['title']) ?>”</strong>?
        </p>
        <p id="project-delete-warning">You’ll lose access to all tasks in this project. You can’t undo this action.</p>
        <form method="post" action="<?= esc(site_url('projects/' . $project['id'] . '/delete')) ?>">
            <?= csrf_field() ?>
            <button type="button" class="button" autofocus>Cancel</button>
            <button type="submit" class="button">Delete project</button>
            </form>
    </dialog>
<?php endif ?>
