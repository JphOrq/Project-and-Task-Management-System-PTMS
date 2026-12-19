<?php use App\Models\TaskModel; ?>
<?php foreach ($updates as $update): ?>
    <?php
    $own = (int) $update['author_id'] === $viewerId;
    $author = $update['author_name'] ?? 'Former user';
    $time = new DateTimeImmutable($update['created_at']);
    ?>
    <article class="task-message<?= $own ? ' task-message-own' : '' ?>" data-update-id="<?= (int) $update['id'] ?>">
        <header>
            <strong><bdi><?= esc($author) ?></bdi><?= $own ? ' (you)' : '' ?></strong>
            <time datetime="<?= esc($time->format(DATE_ATOM)) ?>"><?= esc($time->format('M j, Y · g:i A')) ?></time>
        </header>
        <?php if ($update['status'] !== null): ?>
            <div class="update-status">
                <small>Status set to</small>
                <span
                    class="badge status-<?= esc($update['status']) ?>"><?= esc(TaskModel::STATUSES[$update['status']]) ?></span>
            </div>
        <?php endif ?>
        <?php if ((string) $update['message'] !== ''): ?>
            <p dir="auto"><?= esc($update['message']) ?></p>
        <?php endif ?>
        <?php if ($update['documents'] !== []): ?>
            <ul class="message-files" aria-label="Attached files">
                <?php foreach ($update['documents'] as $file): ?>
                    <li>
                        <a href="<?= esc(site_url('documents/' . $file['id'])) ?>" download>
                            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M12 3v12m-5-5 5 5 5-5M4 16v4h16v-4" />
                            </svg>
                            <span class="sr-only">Download</span>
                            <bdi><?= esc($file['original_name']) ?></bdi>
                            <small><?= number_format(ceil($file['size_bytes'] / 1024)) ?> KB</small>
                        </a>
                    </li>
                <?php endforeach ?>
            </ul>
        <?php endif ?>
    </article>
<?php endforeach ?>