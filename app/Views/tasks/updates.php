<?php
use App\Models\TaskModel;

$closed = $task['status'] === TaskModel::CLOSED;
$statuses = $canClose ? TaskModel::STATUSES : TaskModel::PROGRESS_STATUSES;
?>
<section class="panel task-updates" id="task-updates" aria-labelledby="updates-heading"
    data-feed="<?= esc(site_url('tasks/' . $task['id'] . '/updates')) ?>"
    data-status="<?= esc($task['status']) ?>" data-locked="<?= $locked ? '1' : '0' ?>">
    <div class="panel-heading">
        <h2 id="updates-heading">Task conversation</h2>
        <div class="update-status">
            <small>Current status</small>
            <?= view('components/deadline_status', ['item' => $task, 'marker' => 'conversation'], ['saveData' => false]) ?>
        </div>
    </div>
    <p class="notice notice-success" data-closed-notice role="status"<?= $closed ? '' : ' hidden' ?>>
        This task is closed. You can still read the conversation and download files.
    </p>
    <p class="deadline-notice" data-lock-notice<?= $locked && !$closed ? '' : ' hidden' ?>>
        This task is overdue. You can read messages and download files. Ask an administrator to extend the due date to
        resume updates.
    </p>
    <button class="button button-small" type="button" data-older<?= $hasOlder ? '' : ' hidden' ?>>Load earlier
        updates</button>
    <div class="task-messages" data-messages role="log" aria-label="Task updates" tabindex="0">
        <?php if ($updates === []): ?>
            <div class="updates-empty" data-empty>
                <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"
                    stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M5 3h14a2 2 0 0 1 2 2v11a2 2 0 0 1-2 2H9l-6 4V5a2 2 0 0 1 2-2ZM8 8h8m-8 5h5" />
                </svg>
                <strong>No updates yet</strong>
                <p class="updates-invite">Share progress, attach a file, or change the task status.</p>
            </div>
        <?php endif ?>
        <?= view('tasks/messages', compact('updates', 'viewerId')) ?>
    </div>
    <form class="update-composer" data-update-form method="post" enctype="multipart/form-data"
        action="<?= esc(site_url('tasks/' . $task['id'] . '/status')) ?>">
        <?= csrf_field() ?>
        <div class="notice notice-error" role="alert" data-update-error<?= $updateErrors === [] ? ' hidden' : '' ?>>
            <?= esc(implode(' ', $updateErrors)) ?></div>
        <fieldset data-update-controls<?= $locked ? ' disabled' : '' ?><?= $closed ? ' hidden' : '' ?>>
            <legend class="sr-only">Post a task update</legend>
            <?php if ($account['role'] === 'admin'): ?>
                <p class="deadline-notice" data-close-hint<?= $canClose ? '' : ' hidden' ?>>
                    After review, select <strong>Closed</strong> to make this task permanently read-only for everyone.
                    It will still count as Done.
                </p>
            <?php endif ?>
            <label>
                <span class="sr-only">Message</span>
                <textarea name="message" rows="3" maxlength="2000"
                    placeholder="Write an update…"><?= esc($draft['message'] ?? '') ?></textarea>
            </label>
            <div class="update-controls">
                <?= view('components/document_upload', [
                    'inputId' => 'update-files',
                    'compactUpload' => true,
                    'documents' => [],
                    'errors' => $updateErrors,
                ], ['saveData' => false]) ?>
                <div class="actions">
                    <label>
                        <span class="sr-only">Change task status</span>
                        <select name="status">
                            <option value="">Keep current status</option>
                            <?php foreach ($statuses as $value => $label): ?>
                                <option value="<?= esc($value) ?>" <?= ($draft['status'] ?? '') === $value ? ' selected' : '' ?>>
                                    <?= esc($label) ?>
                                </option>
                            <?php endforeach ?>
                        </select>
                    </label>
                    <button type="submit" class="button button-primary">Post update</button>
                </div>
            </div>
        </fieldset>
    </form>
</section>
<script src="<?= esc(base_url('assets/task-updates.js')) ?>" defer></script>
