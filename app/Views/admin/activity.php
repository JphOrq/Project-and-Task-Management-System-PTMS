<header class="page-heading"><h1>Activity log</h1></header>
<section class="panel">
    <?= view('components/filters', ['path' => 'admin/activity', 'query' => $query, 'placeholder' => 'Search people or activity']) ?>
    <?php if ($entries === []): ?>
        <p class="empty">No activity found.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead><tr><th scope="col">Activity</th><th scope="col">Performed by</th><th scope="col">Time (UTC)</th></tr></thead>
                <tbody>
                <?php foreach ($entries as $entry): ?>
                    <tr><td><?= esc($entry['description']) ?></td><td><?= esc($entry['actor_name'] ?? 'System') ?></td><td><?= esc($entry['created_at']) ?></td></tr>
                <?php endforeach ?>
                </tbody>
            </table>
        </div>
    <?php endif ?>
    <?= $pager->links() ?>
</section>
