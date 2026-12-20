<?php

namespace App\Libraries;

use App\Models\ProjectModel;
use App\Models\TaskModel;
use App\Models\UserModel;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

final class DueReminders
{
    public function __construct(
        private readonly BaseConnection $db,
        private readonly Notifications $notifications,
    ) {
    }

    public static function today(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone(config('App')->appTimezone)))->format('Y-m-d');
    }

    /** Serialize sends from the scheduler and the admin page on the same database. */
    public function withLock(callable $work): mixed
    {
        $lock = 'ptms-reminders-' . substr(hash('sha256', $this->db->getDatabase()), 0, 32);
        if ((int) $this->db->query('SELECT GET_LOCK(?, 0) AS acquired', [$lock])->getRow()->acquired !== 1) {
            return null;
        }
        try {
            return $work();
        } finally {
            $this->db->query('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }

    /** @return array{emails:int, items:int, failed:int} */
    public function run(string $today, bool $dryRun = false): array
    {
        $counts = ['emails' => 0, 'items' => 0, 'failed' => 0];
        foreach ($this->pending($today, false) as $group) {
            $counts['items'] += count($group['items']);
            if (!$dryRun && !$this->deliver($group)) {
                $counts['failed']++;
                continue;
            }
            $counts['emails']++;
        }

        return $counts;
    }

    public function pendingToday(string $day): array
    {
        $groups = $this->pending($day, true);
        foreach ($groups as $id => $group) {
            // A change to the recipient, destination or items requires a fresh preview.
            ksort($group['items']);
            $group['version'] = hash('sha256', json_encode($group, JSON_THROW_ON_ERROR));
            $groups[$id] = $group;
        }

        return $groups;
    }

    public function recordedToday(string $day): array
    {
        return $this->db->table('ptms_due_reminders r')
            ->select('u.username, u.name, COUNT(*) AS item_count, MAX(r.sent_at) AS last_sent')
            ->join('ptms_users u', 'u.id = r.user_id')
            ->like('r.delivery_key', ':' . $day . ':today', 'before')
            ->groupBy(['r.user_id', 'u.username', 'u.name'])->orderBy('last_sent', 'DESC')
            ->get()->getResultArray();
    }

    public function sendToday(string $day, int $userId, string $version): string
    {
        $group = $this->pendingToday($day)[$userId] ?? null;
        if ($group === null || $group['version'] !== $version) {
            return 'changed';
        }

        return $this->deliver($group) ? 'sent' : 'failed';
    }

    private function pending(string $today, bool $todayOnly): array
    {
        $rows = array_merge(
            (new ProjectModel($this->db))->dueForReminder($today, $todayOnly),
            (new TaskModel($this->db))->dueForReminder($today, $todayOnly)
        );
        if ($rows === []) {
            return [];
        }

        $ids = array_unique(array_filter(array_merge(array_column($rows, 'assignee_id'), array_column($rows, 'owner_id'))));
        if ($ids === []) {
            return [];
        }
        $accounts = (new UserModel($this->db))->select('id, name, username, email')
            ->where('status', UserModel::ACTIVE)->whereIn('id', $ids)->findAll();
        $users = [];
        foreach ($accounts as $account) {
            if (filter_var($account['email'], FILTER_VALIDATE_EMAIL)) {
                $users[$account['id']] = $account;
            }
        }

        // Keep account boundaries even when two users share an email address.
        $pending = [];
        foreach ($rows as $row) {
            $recipient = $users[$row['assignee_id']] ?? $users[$row['owner_id']] ?? null;
            if ($recipient === null) {
                continue;
            }
            $kind = isset($row['project_title']) ? 'Task' : 'Project';
            $phase = $row['due_date'] < $today ? 'overdue' : 'today';
            $key = implode(':', [$recipient['id'], $kind, $row['id'], $row['due_date'], $phase]);
            $pending[$key] = $row + ['user_id' => $recipient['id'], 'kind' => $kind, 'overdue' => $phase === 'overdue'];
        }
        foreach (array_chunk(array_keys($pending), 500) as $keys) {
            $sent = $this->db->table('ptms_due_reminders')->select('delivery_key')
                ->whereIn('delivery_key', $keys)->get()->getResultArray();
            foreach ($sent as $record) {
                unset($pending[$record['delivery_key']]);
            }
        }

        uasort($pending, static fn(array $a, array $b): int => $a['due_date'] <=> $b['due_date']);
        $byUser = [];
        foreach ($pending as $key => $row) {
            $task = $row['kind'] === 'Task';
            $byUser[$row['user_id']]['user'] = $users[$row['user_id']];
            $byUser[$row['user_id']]['items'][$key] = [
                'kind' => $row['kind'],
                'title' => $row['title'],
                'project' => $row['project_title'] ?? null,
                'dueDate' => (new DateTimeImmutable($row['due_date']))->format('M j, Y'),
                'overdue' => $row['overdue'],
                'url' => site_url(($task ? 'tasks/' : 'projects/') . $row['id']),
                'status' => $task ? TaskModel::STATUSES[$row['status']] : ProjectModel::STATUSES[$row['status']],
                'priority' => $task ? TaskModel::PRIORITIES[$row['priority']] : null,
            ];
        }

        return $byUser;
    }

    private function deliver(array $group): bool
    {
        if (!$this->notifications->sendDueReminder($group['user'], array_values($group['items']))) {
            return false;
        }
        $records = [];
        $sentAt = date('Y-m-d H:i:s');
        foreach (array_keys($group['items']) as $key) {
            $records[] = ['delivery_key' => $key, 'user_id' => $group['user']['id'], 'sent_at' => $sentAt];
        }
        if ($this->db->table('ptms_due_reminders')->insertBatch($records) !== count($records)) {
            throw new RuntimeException('Unable to record deadline reminders.');
        }

        return true;
    }
}
