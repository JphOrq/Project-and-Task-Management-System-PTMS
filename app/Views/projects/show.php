<?php $completed = $project['status'] === \App\Models\ProjectModel::COMPLETED; ?>
<a class="back-link" href="<?= esc(site_url('projects')) ?>">← Projects</a>
<header class="page-heading">
    <h1><?= esc($project['title']) ?></h1>
    <?php if ($canManage): ?>
        <div class="actions">
            <?php if ($completed || $locked): ?>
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
            <dd><?= view('components/deadline_status', ['item' => $project]) ?></dd>
        </div>
        <div>
            <dt>Assignee</dt>
            <dd><?= esc($project['assignee_name'] ?? 'Unassigned') ?></dd>
        </div>
        <div>
            <dt>Date created</dt>
            <dd><?= esc(substr($project['created_at'], 0, 10)) ?></dd>
        </div>
        <div>
            <dt>Due date</dt>
            <dd><?= esc($project['due_date'] ?? 'No due date') ?>
            </dd>
        </div>
    </dl>
    <?php if ($locked): ?>
        <p class="deadline-notice">This project is overdue. Ask an administrator to extend the due date. Existing tasks follow
            their own deadlines.</p>
    <?php elseif ($completed && $canManage): ?>
        <p class="muted">Editing and adding tasks are locked for this completed project.</p>
    <?php endif ?>
    <?php if ($project['description'] !== ''): ?>
        <p class="description"><?= esc($project['description']) ?></p>
    <?php endif ?>
    <?= view('components/documents', ['documents' => $documents ?? []]) ?>
</section>
<section class="panel">
    <div class="panel-heading">
        <h2>Project tasks</h2>
    </div>
    <?= view('components/filters', [
        'path' => 'projects/' . $project['id'],
        'query' => $query,
        'placeholder' => 'Search project tasks',
        'selects' => ['status' => ['Status', \App\Models\TaskModel::STATUSES + ['overdue' => 'Overdue'], $status]],
    ]) ?>
    <?= view('components/tasks', ['tasks' => $tasks]) ?>
    <?= $pager->links() ?>
</section>
<?php if ($canManage && !$locked && $deleteLocked): ?>
    <p class="deadline-notice">Only an administrator can delete a project containing overdue or closed tasks.</p>
<?php elseif ($canManage && !$locked): ?>
    <?= view('components/delete_dialog', [
        'itemType' => 'project',
        'itemTitle' => $project['title'],
        'deletePath' => 'projects/' . $project['id'] . '/delete',
        'warning' => 'All task conversations and attachments will be deleted. You’ll lose access to the tasks. You can’t undo this action.',
    ]) ?>
<?php endif ?>
