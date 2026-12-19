<header class="page-heading">
    <h1>Projects</h1>
    <a class="button button-primary" href="<?= esc(site_url('projects/new')) ?>">New project</a>
</header>
<section class="panel">
    <?= view('components/filters', [
        'path' => 'projects',
        'query' => $query,
        'placeholder' => 'Search projects',
        'selects' => ['status' => ['Status', \App\Models\ProjectModel::STATUSES, $status]],
    ]) ?>
    <?php if ($projects === []): ?>
        <p class="empty">No projects found.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Project</th>
                        <th scope="col">Status</th>
                        <th scope="col">Assignee</th>
                        <th scope="col">Date created</th>
                        <th scope="col">Due date</th>
                        <th scope="col">Updated</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($projects as $project): ?>
                        <tr>
                            <td><a class="item-link"
                                    href="<?= esc(site_url('projects/' . $project['id'])) ?>"><?= esc($project['title']) ?></a>
                            </td>
                            <td><span
                                    class="badge status-<?= esc($project['status']) ?>"><?= esc(\App\Models\ProjectModel::STATUSES[$project['status']]) ?></span>
                            </td>
                            <td><?= esc($project['assignee_name'] ?? 'Unassigned') ?></td>
                            <td><?= esc(substr($project['created_at'], 0, 10)) ?></td>
                            <td><?= esc($project['due_date'] ?? '—') ?></td>
                            <td><?= esc(substr($project['updated_at'], 0, 10)) ?></td>
                        </tr>
                    <?php endforeach ?>
                </tbody>
            </table>
        </div>
    <?php endif ?>
    <?= $pager->links() ?>
</section>
