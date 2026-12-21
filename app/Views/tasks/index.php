<?php $exportQuery = http_build_query(array_filter(['q' => $query, 'status' => $status, 'priority' => $priority], static fn($value) => $value !== '')); ?>
<header class="page-heading">
    <div>
        <h1>Tasks</h1>
        <p class="muted">
            <?= $account['role'] === 'admin' ? 'Tasks across all projects' : 'Tasks in your projects and tasks assigned to you' ?>
        </p>
    </div>
    <div class="actions">
        <a class="button"
            href="<?= esc(site_url('reports/tasks/pdf') . ($exportQuery === '' ? '' : '?' . $exportQuery)) ?>">Export
            PDF</a>
        <a class="button"
            href="<?= esc(site_url('reports/tasks/excel') . ($exportQuery === '' ? '' : '?' . $exportQuery)) ?>">Export
            Excel</a>
    </div>
</header>
<section class="panel">
    <?= view('components/filters', [
        'path' => 'tasks',
        'query' => $query,
        'placeholder' => 'Search tasks or projects',
        'selects' => [
            'status' => ['Status', \App\Models\TaskModel::STATUSES + ['overdue' => 'Overdue'], $status],
            'priority' => ['Priority', \App\Models\TaskModel::PRIORITIES, $priority],
        ],
    ]) ?>
    <?= view('components/tasks', ['tasks' => $tasks]) ?>
    <?= $pager->links() ?>
</section>
