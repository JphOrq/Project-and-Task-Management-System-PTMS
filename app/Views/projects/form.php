<?php $editing = isset($project['id']); ?>
<a class="back-link" href="<?= esc(site_url($editing ? 'projects/' . $project['id'] : 'projects')) ?>">←
    <?= $editing ? 'Project' : 'Projects' ?></a>
<header class="page-heading">
    <h1><?= esc($title) ?></h1>
</header>
<section class="panel form-panel">
    <?php if ($editing && \App\Libraries\Deadline::isOverdue($currentItem)): ?>
        <p class="deadline-notice">
            <?= view('components/deadline_status', ['item' => $currentItem]) ?>
            Members can’t change this project while it’s overdue.
        </p>
    <?php endif ?>
    <?= view('components/errors', ['errors' => $errors]) ?>
    <form class="form-stack" method="post" enctype="multipart/form-data"
        action="<?= esc(site_url($editing ? 'projects/' . $project['id'] . '/update' : 'projects')) ?>">
        <?= csrf_field() ?>
        <label>Project name<input name="title" maxlength="150" value="<?= esc($project['title'] ?? '') ?>"
                required></label>
        <label>Description<textarea name="description" maxlength="4000"
                rows="5"><?= esc($project['description'] ?? '') ?></textarea></label>
        <div class="form-grid">
            <label>Status
                <select name="status" required>
                    <?php foreach (\App\Models\ProjectModel::STATUSES as $value => $label): ?>
                        <option value="<?= esc($value) ?>" <?= $value === $project['status'] ? ' selected' : '' ?>>
                            <?= esc($label) ?>
                        </option>
                    <?php endforeach ?>
                </select>
            </label>
            <label>Due date<input name="due_date" type="date" value="<?= esc($project['due_date'] ?? '') ?>"></label>
        </div>
        <?php if ($account['role'] === 'admin'): ?>
            <label>Assignee
                <select name="assignee_id">
                    <option value="">Unassigned</option>
                    <?php foreach ($assignees as $assignee): ?>
                        <option value="<?= esc($assignee['id']) ?>"<?= (int) $assignee['id'] === (int) ($project['assignee_id'] ?? 0) ? ' selected' : '' ?>>
                            <?= esc($assignee['name']) ?>
                        </option>
                    <?php endforeach ?>
                </select>
            </label>
        <?php endif ?>
        <?= view('components/document_upload', ['errors' => $errors, 'documents' => $documents]) ?>
        <div class="actions">
            <button class="button button-primary"
                type="submit"><?= $editing ? 'Save changes' : 'Create project' ?></button>
            <a class="button button-quiet"
                href="<?= esc(site_url($editing ? 'projects/' . $project['id'] : 'projects')) ?>">Cancel</a>
        </div>
    </form>
</section>
