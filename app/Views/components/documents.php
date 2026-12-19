<?php if ($documents !== []): ?>
    <section>
        <h2>Supporting documents</h2>
        <ul class="record-list document-list">
            <?php foreach ($documents as $document): ?>
                <li>
                    <div>
                        <bdi><?= esc($document['original_name']) ?></bdi>
                        <small><?= number_format(ceil($document['size_bytes'] / 1024)) ?> KB</small>
                    </div>
                    <a class="button button-small" href="<?= esc(site_url('documents/' . $document['id'])) ?>" download
                        aria-label="Download <?= esc($document['original_name']) ?>">Download</a>
                </li>
            <?php endforeach ?>
        </ul>
    </section>
<?php endif ?>