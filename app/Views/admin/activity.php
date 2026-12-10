<header class="page-heading"><h1>Activity log</h1></header>
<section class="panel">
    <?= view('components/filters', ['path' => 'admin/activity', 'query' => $query, 'placeholder' => 'Search people or activity']) ?>
    <?php if ($entries === []): ?>
        <p class="empty">No activity found.</p>
    <?php else: ?>
                <?php
                $storedTimezone = new DateTimeZone('UTC');
                $displayTimezone = new DateTimeZone('Asia/Manila');
                ?>
        <div class="table-wrap">
            <table>
                <thead><tr><th scope="col">Activity</th><th scope="col">Performed by</th><th scope="col">Time</th></tr></thead>
                <tbody>
                <?php foreach ($entries as $entry): ?>
                    <?php $localTime = (new DateTimeImmutable($entry['created_at'], $storedTimezone))->setTimezone($displayTimezone); ?>
                    <tr>
                        <td><?= esc($entry['description']) ?></td>
                        <td><?= esc($entry['actor_name'] ?? 'System') ?></td>
                        <td><time datetime="<?= esc($localTime->format(DATE_ATOM)) ?>"><?= esc($localTime->format('Y-m-d h:i:s A')) ?></time>
                        </td>
                    </tr>
                <?php endforeach ?>
                </tbody>
            </table>
        </div>
    <?php endif ?>
    <?= $pager->links() ?>
</section>
