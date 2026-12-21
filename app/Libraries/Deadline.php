<?php

namespace App\Libraries;

use App\Models\ProjectModel;
use App\Models\TaskModel;
use DateTimeImmutable;
use DateTimeZone;

final class Deadline
{
    public static function today(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone(config('App')->appTimezone)))->format('Y-m-d');
    }

    // A deadline affects presentation and permissions, never the saved workflow status.
    public static function isOverdue(array $item): bool
    {
        $due = $item['due_date'] ?? null;

        return $due !== null && $due !== '' && $due < self::today()
            && (in_array($item['status'], ProjectModel::OPEN_STATUSES, true)
                || in_array($item['status'], TaskModel::OPEN_STATUSES, true));
    }

    public static function locked(array $item, array $account): bool
    {
        return $account['role'] !== 'admin' && self::isOverdue($item);
    }

    public static function label(array $item): string
    {
        $label = ProjectModel::STATUSES[$item['status']] ?? TaskModel::STATUSES[$item['status']];

        return self::isOverdue($item) ? $label . ' → Overdue' : $label;
    }
}
