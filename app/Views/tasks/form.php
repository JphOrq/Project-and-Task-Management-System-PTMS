<?php
use App\Models\TaskModel;

$editing = isset($task['id']);
$statuses = $canClose ? TaskModel::STATUSES : TaskModel::PROGRESS_STATUSES;
?>
<a class="back-link" href="<?= esc(site_url($editing ? 'tasks/' . $task['id'] : 'projects/' . $project['id'])) ?>">←
    <?= esc($editing ? 'Task' : $project['title']) ?></a>
<header class="page-heading">
    <h1><?= esc($title) ?></h1>
</header>
<section class="panel form-panel">
    <?php if ($editing): ?>
        <p class="notice notice-success" data-closed-notice role="status" hidden>
            This task was closed. Changes can no longer be saved.
        </p>
        <p class="deadline-notice" data-edit-deadline<?= \App\Libraries\Deadline::isOverdue($currentItem) ? '' : ' hidden' ?>>
            <?= view('components/deadline_status', ['item' => $currentItem, 'marker' => 'conversation'], ['saveData' => false]) ?>
            Members can’t update this task or post messages while it’s overdue.
        </p>
    <?php endif ?>
    <?= view('components/errors', ['errors' => $errors]) ?>
    <form class="form-stack" method="post" enctype="multipart/form-data" <?= $editing ? ' data-task-edit-form' : '' ?>
        action="<?= esc(site_url($editing ? 'tasks/' . $task['id'] . '/update' : 'projects/' . $project['id'] . '/tasks')) ?>">
        <?= csrf_field() ?>
        <?php if ($editing): ?>
                <input type="hidden" name="original_status" value="<?= esc($currentItem['status']) ?>">
        <?php endif ?>
        <label>Task name<input name="title" maxlength="150" value="<?= esc($task['title'] ?? '') ?>" required></label>
        <label>Description<textarea name="description" maxlength="4000"
                rows="5"><?= esc($task['description'] ?? '') ?></textarea></label>
        <div class="form-grid">
            <?php foreach (['status' => ['Status', $statuses], 'priority' => ['Priority', TaskModel::PRIORITIES]] as $name => [$label, $options]): ?>
                <label><?= esc($label) ?>
                        <select name="<?= esc($name) ?>" <?= $editing && $name === 'status' ? ' data-edit-status' : '' ?> required>
                        <?php foreach ($options as $value => $text): ?>
                            <option value="<?= esc($value) ?>" <?= $value === $task[$name] ? ' selected' : '' ?>><?= esc($text) ?>
                            </option>
                        <?php endforeach ?>
                    </select>
                </label>
            <?php endforeach ?>
            <label>Assignee
                <select name="assignee_id">
                    <option value="">Unassigned</option>
                    <?php foreach ($assignees as $assignee): ?>
                        <option value="<?= esc($assignee['id']) ?>" <?= (int) $assignee['id'] === (int) ($task['assignee_id'] ?? 0) ? ' selected' : '' ?>><?= esc($assignee['name']) ?></option>
                    <?php endforeach ?>
                </select>
            </label>
            <label>Due date<input name="due_date" type="date" value="<?= esc($task['due_date'] ?? '') ?>"></label>
        </div>
        <?php if (!$editing): ?>
            <label>Opening message (optional)
                <textarea name="opening_message" rows="3" maxlength="2000"
                    placeholder="Start the conversation about this task…"><?= esc($task['opening_message'] ?? '') ?></textarea>
            </label>
        <?php endif ?>
        <?= view('components/document_upload', ['errors' => $errors, 'documents' => $documents]) ?>
        <?php if ($editing && $account['role'] === 'admin'): ?>
            <p class="deadline-notice" data-close-hint<?= $canClose ? '' : ' hidden' ?>>
                Selecting <strong>Closed</strong> makes this task permanently read-only for everyone.
            </p>
        <?php endif ?>
        <div class="actions">
            <button class="button button-primary"
                type="submit"><?= $editing ? 'Save changes' : 'Create task' ?></button>
            <a class="button button-quiet"
                href="<?= esc(site_url($editing ? 'tasks/' . $task['id'] : 'projects/' . $project['id'])) ?>">Cancel</a>
        </div>
    </form>
</section>
<?php if ($editing): ?>
    <?= view('tasks/updates', compact('updates', 'viewerId', 'hasOlder', 'updateErrors', 'draft', 'canClose', 'account') + [
        'task' => $currentItem,
        'locked' => false,
    ]) ?>
<?php endif ?>
