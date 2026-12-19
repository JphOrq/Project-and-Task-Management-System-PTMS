<?php

namespace App\Libraries;

use App\Models\ProjectModel;
use App\Models\TaskModel;
use App\Models\UserModel;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use RuntimeException;

final class DueReminders
{
    public function __construct(
        private readonly BaseConnection $db,
        private readonly Notifications $notifications,
    ) {
    }

    /** @return array{emails:int, items:int, failed:int} */
    public function run(string $today, bool $dryRun = false): array
    {
        $counts = ['emails' => 0, 'items' => 0, 'failed' => 0];
        $rows = array_merge(
            (new ProjectModel($this->db))->dueForReminder($today),
            (new TaskModel($this->db))->dueForReminder($today)
        );
        if ($rows === []) {
            return $counts;
        }

        $ids = array_unique(array_filter(array_merge(array_column($rows, 'assignee_id'), array_column($rows, 'owner_id'))));
        if ($ids === []) {
            return $counts;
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
            $byUser[$row['user_id']][$key] = [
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

        $counts['items'] = count($pending);
        foreach ($byUser as $userId => $items) {
            if (!$dryRun) {
                if (!$this->notifications->sendDueReminder($users[$userId], array_values($items))) {
                    $counts['failed']++;
                    continue;
                }
                $records = [];
                $sentAt = date('Y-m-d H:i:s');
                foreach (array_keys($items) as $key) {
                    $records[] = ['delivery_key' => $key, 'user_id' => $userId, 'sent_at' => $sentAt];
                }
                if ($this->db->table('ptms_due_reminders')->insertBatch($records) !== count($records)) {
                    throw new RuntimeException('Unable to record deadline reminders.');
                }
            }
            $counts['emails']++;
        }

        return $counts;
    }
}
