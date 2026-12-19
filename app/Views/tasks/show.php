<a class="back-link" href="<?= esc(site_url($canEdit ? 'projects/' . $task['project_id'] : 'tasks')) ?>">←
    <?= esc($canEdit ? $task['project_title'] : 'Tasks') ?></a>
<header class="page-heading">
    <div>
        <h1><?= esc($task['title']) ?></h1>
        <p class="muted"><?= esc($task['project_title']) ?></p>
    </div>
    <?php if ($canEdit): ?>
        <a class="button" href="<?= esc(site_url('tasks/' . $task['id'] . '/edit')) ?>">Edit task</a>
    <?php endif ?>
</header>
<section class="panel detail-panel">
    <dl class="details">
        <div>
            <dt>Status</dt>
            <dd><span
                    class="badge status-<?= esc($task['status']) ?>"><?= esc(\App\Models\TaskModel::STATUSES[$task['status']]) ?></span>
            </dd>
        </div>
        <div>
            <dt>Priority</dt>
            <dd><?= esc(\App\Models\TaskModel::PRIORITIES[$task['priority']]) ?></dd>
        </div>
        <div>
            <dt>Assignee</dt>
            <dd><?= esc($task['assignee_name'] ?? 'Unassigned') ?></dd>
        </div>
        <div>
            <dt>Due date</dt>
            <dd><?= esc($task['due_date'] ?? 'No due date') ?></dd>
        </div>
    </dl>
    <?php if ($task['description'] !== ''): ?>
        <p class="description"><?= esc($task['description']) ?></p>
    <?php endif ?>
    <?= view('components/documents', ['documents' => $documents ?? []]) ?>
    <form class="inline-form" method="post" action="<?= esc(site_url('tasks/' . $task['id'] . '/status')) ?>">
        <?= csrf_field() ?>
        <label>Change status
            <select name="status" required>
                <?php foreach (\App\Models\TaskModel::STATUSES as $value => $label): ?>
                    <option value="<?= esc($value) ?>" <?= $value === $task['status'] ? ' selected' : '' ?>><?= esc($label) ?>
                    </option>
                <?php endforeach ?>
            </select>
        </label>
        <button type="submit" class="button button-primary">Update status</button>
    </form>
</section>
<?php if ($canEdit): ?>
    <?= view('components/delete_dialog', [
        'itemType' => 'task',
        'itemTitle' => $task['title'],
        'deletePath' => 'tasks/' . $task['id'] . '/delete',
        'warning' => 'This task and its attachments will be permanently deleted. You can’t undo this action.',
    ]) ?>
<?php endif ?>
