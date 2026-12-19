<?php
use App\Libraries\SupportingDocuments;

$inputId = $inputId ?? 'documents';
$hintId = $inputId === 'documents' ? 'document-hint' : $inputId . '-hint';
$statusId = $inputId === 'documents' ? 'document-status' : $inputId . '-status';
?>
<?= view('components/documents', ['documents' => $documents]) ?>
<div class="document-upload">
    <label for="<?= esc($inputId) ?>" <?= !empty($compactUpload) ? ' class="sr-only"' : '' ?>>
        <?= $documents === [] ? 'Supporting documents' : 'Add more files' ?>
        <span class="muted">(optional)</span>
    </label>
    <div class="document-picker">
        <input type="file" id="<?= esc($inputId) ?>" name="documents[]" multiple
            aria-describedby="<?= esc($hintId . ' ' . $statusId) ?>"
            accept=".<?= esc(implode(',.', SupportingDocuments::EXTENSIONS)) ?>"
            data-max-files="<?= SupportingDocuments::MAX_FILES ?>"
            data-max-bytes="<?= SupportingDocuments::MAX_BYTES ?>"
            data-max-total="<?= SupportingDocuments::MAX_TOTAL_BYTES ?>">
        <label class="button" for="<?= esc($inputId) ?>" hidden>
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="m21 11-9 9a6 6 0 0 1-8.5-8.5l9-9a4 4 0 0 1 5.7 5.7l-9 9a2 2 0 0 1-2.8-2.8l8-8" />
            </svg>
            Attach files
        </label>
        <small id="<?= esc($hintId) ?>">
            <?= esc(strtoupper(implode(', ', SupportingDocuments::EXTENSIONS))) ?><br>
            Up to <?= SupportingDocuments::MAX_FILES ?> files per <?= !empty($compactUpload) ? 'post' : 'save' ?>,
            <?= SupportingDocuments::MAX_BYTES / 1048576 ?> MB each,
            <?= SupportingDocuments::MAX_TOTAL_BYTES / 1048576 ?> MB total
        </small>
    </div>
    <?php if ($errors !== []): ?>
        <small>If you selected new files, please select them again.</small>
    <?php endif ?>
    <p id="<?= esc($statusId) ?>" class="document-status" role="status"></p>
    <ul class="record-list document-list" aria-label="Selected files"></ul>
    <template>
        <li>
            <div><bdi></bdi> <small></small></div>
            <button type="button" class="button button-small">Remove</button>
        </li>
    </template>
</div>
