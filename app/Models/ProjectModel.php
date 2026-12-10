<?php

namespace App\Models;

use CodeIgniter\Model;

class ProjectModel extends Model
{
    public const STATUSES = ['planned' => 'Planned', 'active' => 'In progress', 'completed' => 'Completed', 'archived' => 'Archived'];

    protected $table = 'ptms_projects';
    protected $allowedFields = ['owner_id', 'title', 'description', 'status', 'due_date'];
    protected $useTimestamps = true;

    public function visibleTo(array $account): self
    {
        return $account['role'] === 'admin' ? $this : $this->where('owner_id', (int) $account['id']);
    }

    public function filtered(string $query, string $status): self
    {
        if ($query !== '') {
            $this->groupStart()->like('title', $query)->orLike('description', $query)->groupEnd();
        }
        if (isset(self::STATUSES[$status])) {
            $this->where('status', $status);
        }

        return $this;
    }
}
