<?php
$manila = new DateTimeZone('Asia/Manila');
$date = new DateTimeImmutable($day, $manila);
?>
<header class="page-heading">
    <div>
        <h1>Today’s reminders</h1>
        <p class="muted"><time datetime="<?= esc($day) ?>"><?= esc($date->format('l, F j, Y')) ?></time> · Manila time
        </p>
    </div>
    <a class="button" href="<?= esc(site_url('admin/reminders/today')) ?>">Refresh</a>
</header>

<?php if ($groups === []): ?>
    <section class="panel">
        <h2>No reminders pending</h2>
        <p class="muted">There are no unsent reminders for projects or tasks due today.</p>
    </section>
<?php else: ?>
    <p class="muted">Review the items due today, then confirm the recipient. PTMS sends one email with all the items listed
        for that account.</p>
    <?php foreach ($groups as $id => $group): ?>
        <?php
        $recipient = $group['user'];
        $count = count($group['items']);
        ?>
        <section class="panel today-reminders" aria-labelledby="recipient-<?= (int) $id ?>">
            <header class="panel-heading">
                <div class="user-cell">
                    <span class="avatar"
                        aria-hidden="true"><?= esc(mb_strtoupper(mb_substr($recipient['name'], 0, 1))) ?></span>
                    <div>
                        <h2 id="recipient-<?= (int) $id ?>"><?= esc($recipient['name']) ?></h2>
                        <small>@<?= esc($recipient['username']) ?> · <?= esc($recipient['email']) ?></small>
                    </div>
                </div>
                <span class="badge status-active"><?= $count ?>         <?= $count === 1 ? 'item' : 'items' ?> due today</span>
            </header>
            <ul class="record-list">
                <?php foreach ($group['items'] as $item): ?>
                    <li>
                        <div>
                            <a class="item-link" href="<?= esc($item['url']) ?>"><?= esc($item['title']) ?></a><br>
                            <small>
                                <?= esc($item['kind']) ?>
                                <?php if ($item['project'] !== null): ?> in <?= esc($item['project']) ?><?php endif ?>
                                <?php if ($item['priority'] !== null): ?> · <?= esc($item['priority']) ?> priority<?php endif ?>
                            </small>
                        </div>
                        <span class="badge"><?= esc($item['status']) ?></span>
                    </li>
                <?php endforeach ?>
            </ul>
            <form method="post" action="<?= esc(site_url('admin/reminders/today/' . (int) $id)) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="day" value="<?= esc($day) ?>">
                <input type="hidden" name="version" value="<?= esc($group['version']) ?>">
                <label>
                    <input type="checkbox" name="confirm" value="yes" required>
                    <span>Confirm sending to @<?= esc($recipient['username']) ?></span>
                </label>
                <button class="button button-primary" type="submit"
                    aria-label="Send reminder to <?= esc($recipient['username']) ?>">Send reminder</button>
            </form>
        </section>
    <?php endforeach ?>
<?php endif ?>

<section class="panel today-reminders">
    <h2>Sent today</h2>
    <?php if ($history === []): ?>
        <p class="muted">No reminders for today’s deadlines have been recorded yet.</p>
    <?php else: ?>
        <ul class="record-list">
            <?php foreach ($history as $entry): ?>
                <?php $sent = new DateTimeImmutable($entry['last_sent'], $manila); ?>
                <li>
                    <div>
                        <strong><?= esc($entry['name']) ?></strong> <small>@<?= esc($entry['username']) ?></small><br>
                        <small>Last sent <time
                                datetime="<?= esc($sent->format(DATE_ATOM)) ?>"><?= esc($sent->format('g:i A')) ?></time></small>
                    </div>
                    <span class="badge status-done"><?= (int) $entry['item_count'] ?>
                        <?= (int) $entry['item_count'] === 1 ? 'item' : 'items' ?></span>
                </li>
            <?php endforeach ?>
        </ul>
    <?php endif ?>
</section>