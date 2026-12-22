<a class="back-link" href="<?= esc(site_url($canEdit ? 'projects/' . $task['project_id'] : 'tasks')) ?>">←
    <?= esc($canEdit ? $task['project_title'] : 'Tasks') ?></a>
<header class="page-heading">
    <div>
        <h1><?= esc($task['title']) ?></h1>
        <p class="muted"><?= esc($task['project_title']) ?></p>
    </div>
    <?php if ($canEdit && $locked): ?>
        <button type="button" class="button" disabled>Edit task</button>
    <?php elseif ($canEdit): ?>
        <a class="button" data-edit-task href="<?= esc(site_url('tasks/' . $task['id'] . '/edit')) ?>">Edit task</a>
    <?php endif ?>
</header>
<section class="panel detail-panel">
    <dl class="details">
        <div>
            <dt>Status</dt>
            <dd><?= view('components/deadline_status', ['item' => $task, 'marker' => 'task'], ['saveData' => false]) ?></dd>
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
            <dt>Date created</dt>
            <dd><?= esc(substr($task['created_at'], 0, 10)) ?></dd>
        </div>
        <div>
            <dt>Due date</dt>
            <dd data-task-due><?= esc($task['due_date'] ?? 'No due date') ?></dd>
        </div>
    </dl>
    <?php if ($task['description'] !== ''): ?>
        <p class="description"><?= esc($task['description']) ?></p>
    <?php endif ?>
    <?= view('components/documents', ['documents' => $documents ?? []]) ?>
</section>
<?= view('tasks/updates', compact('task', 'updates', 'viewerId', 'hasOlder', 'updateErrors', 'draft', 'locked', 'canClose', 'account')) ?>
<?php if ($canEdit && !$locked): ?>
    <div data-delete-task>
        <?= view('components/delete_dialog', [
            'itemType' => 'task',
            'itemTitle' => $task['title'],
            'deletePath' => 'tasks/' . $task['id'] . '/delete',
            'warning' => 'This task, its conversation and all attachments will be permanently deleted. You can’t undo this action.',
        ]) ?>
    </div>
<?php endif ?>
