<?php
use App\Libraries\Deadline;

$state = Deadline::isOverdue($item) ? 'overdue' : $item['status'];
$attribute = match ($marker ?? null) {
    'task' => ' data-task-status',
    'conversation' => ' data-current-status',
    default => '',
};
?>
<span class="badge status-<?= esc($state) ?>" <?= $attribute ?>><?= esc(Deadline::label($item)) ?></span>