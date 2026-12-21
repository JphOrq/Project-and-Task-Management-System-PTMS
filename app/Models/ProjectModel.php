<?php

namespace App\Models;

use App\Libraries\Deadline;
use CodeIgniter\Model;

class ProjectModel extends Model
{
    public const COMPLETED = 'completed';
    public const OPEN_STATUSES = ['planned', 'active'];
    public const STATUSES = ['planned' => 'Planned', 'active' => 'In progress', self::COMPLETED => 'Completed', 'archived' => 'Archived'];

    protected $table = 'ptms_projects';
    protected $allowedFields = ['owner_id', 'assignee_id', 'title', 'description', 'status', 'due_date'];
    protected $useTimestamps = true;

    public function visibleTo(array $account): self
    {
        if ($account['role'] !== 'admin') {
            $accountId = (int) $account['id'];
            $this->groupStart()
                ->where('ptms_projects.owner_id', $accountId)
                ->orWhere('ptms_projects.assignee_id', $accountId)
                ->groupEnd();
        }

        return $this;
    }

    public function withAssignee(): self
    {
        return $this->select('ptms_projects.*, ptms_users.name AS assignee_name')
            ->join('ptms_users', 'ptms_users.id = ptms_projects.assignee_id', 'left');
    }

    public function dueForReminder(string $today, bool $todayOnly = false): array
    {
        return $this->select('id, owner_id, assignee_id, title, status, due_date')
            ->whereIn('status', self::OPEN_STATUSES)
            ->where($todayOnly ? 'due_date' : 'due_date <=', $today)
            ->findAll();
    }

    public static function canManage(array $project, array $account): bool
    {
        return $account['role'] === 'admin' || (int) $project['owner_id'] === (int) $account['id'];
    }

    public function lockForUpdate(int $id): ?array
    {
        $table = $this->db->protectIdentifiers($this->table, true);

        return $this->db->query("SELECT id, owner_id, status, due_date FROM {$table} WHERE id = ? FOR UPDATE", [$id])->getRowArray();
    }

    public function filtered(string $query, string $status): self
    {
        if ($query !== '') {
            $this->groupStart()->like('ptms_projects.title', $query)->orLike('ptms_projects.description', $query)->groupEnd();
        }
        if ($status === 'overdue') {
            $this->whereIn('ptms_projects.status', self::OPEN_STATUSES)
                ->where('ptms_projects.due_date <', Deadline::today());
        } elseif (isset(self::STATUSES[$status])) {
            $this->where('ptms_projects.status', $status);
        }

        return $this;
    }
}
