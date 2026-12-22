<?php

namespace App\Models;

use App\Libraries\Deadline;
use CodeIgniter\Model;

class TaskModel extends Model
{
    public const CLOSED = 'closed';
    public const OPEN_STATUSES = ['todo', 'in_progress'];
    public const PROGRESS_STATUSES = ['todo' => 'To do', 'in_progress' => 'In progress', 'done' => 'Done'];
    public const STATUSES = self::PROGRESS_STATUSES + [self::CLOSED => 'Closed'];
    public const PRIORITIES = ['low' => 'Low', 'normal' => 'Normal', 'high' => 'High'];

    protected $table = 'ptms_tasks';
    protected $allowedFields = ['project_id', 'assignee_id', 'title', 'description', 'status', 'priority', 'due_date'];
    protected $useTimestamps = true;

    public static function canClose(?array $task, array $account): bool
    {
        return $account['role'] === 'admin' && ($task['status'] ?? null) === 'done';
    }

    public static function locked(array $task, array $account): bool
    {
        return $task['status'] === self::CLOSED || Deadline::locked($task, $account);
    }

    public function lockForUpdate(int $id): ?array
    {
        $table = $this->db->protectIdentifiers($this->table, true);
        // SQLite transactions do not support row-level FOR UPDATE syntax.
        $lock = $this->db->DBDriver === 'SQLite3' ? '' : ' FOR UPDATE';

        return $this->db->query("SELECT * FROM {$table} WHERE id = ?{$lock}", [$id])->getRowArray();
    }

    public function withContext(): self
    {
        return $this->select('ptms_tasks.*, ptms_projects.title AS project_title, ptms_projects.owner_id, ptms_users.name AS assignee_name')
            ->join('ptms_projects', 'ptms_projects.id = ptms_tasks.project_id')
            ->join('ptms_users', 'ptms_users.id = ptms_tasks.assignee_id', 'left');
    }

    public function dueForReminder(string $today, bool $todayOnly = false): array
    {
        return $this->select('ptms_tasks.id, ptms_tasks.title, ptms_tasks.status, ptms_tasks.priority,
                ptms_tasks.due_date, ptms_tasks.assignee_id, ptms_projects.owner_id, ptms_projects.title AS project_title')
            ->join('ptms_projects', 'ptms_projects.id = ptms_tasks.project_id')
            ->whereIn('ptms_projects.status', ProjectModel::OPEN_STATUSES)
            ->whereIn('ptms_tasks.status', self::OPEN_STATUSES)
            ->where($todayOnly ? 'ptms_tasks.due_date' : 'ptms_tasks.due_date <=', $today)
            ->findAll();
    }

    public function visibleTo(array $account): self
    {
        if ($account['role'] !== 'admin') {
            $this->groupStart()
                ->where('ptms_projects.owner_id', (int) $account['id'])
                ->orWhere('ptms_tasks.assignee_id', (int) $account['id'])
                ->groupEnd();
        }

        return $this;
    }

    public function overdue(): self
    {
        return $this->whereIn('ptms_tasks.status', self::OPEN_STATUSES)
            ->where('ptms_tasks.due_date <', Deadline::today());
    }

    public function filtered(string $query, string $status, string $priority): self
    {
        if ($query !== '') {
            $this->groupStart()->like('ptms_tasks.title', $query)->orLike('ptms_projects.title', $query)->groupEnd();
        }
        if ($status === 'overdue') {
            $this->overdue();
        } elseif ($status === 'done') {
            $this->whereIn('ptms_tasks.status', ['done', self::CLOSED]);
        } elseif (isset(self::STATUSES[$status])) {
            $this->where('ptms_tasks.status', $status);
        }
        if (isset(self::PRIORITIES[$priority])) {
            $this->where('ptms_tasks.priority', $priority);
        }

        return $this;
    }
}
