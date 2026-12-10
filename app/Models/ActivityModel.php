<?php

namespace App\Models;

use CodeIgniter\Model;
use RuntimeException;

class ActivityModel extends Model
{
    protected $table = 'ptms_activity';
    protected $allowedFields = ['actor_id', 'action', 'subject_type', 'subject_id', 'description', 'created_at'];

    public function record(?int $actorId, string $action, string $type, ?int $subjectId, string $description): void
    {
        if (
            $this->insert([
                'actor_id' => $actorId,
                'action' => $action,
                'subject_type' => $type,
                'subject_id' => $subjectId,
                'description' => mb_substr($description, 0, 255),
                'created_at' => date('Y-m-d H:i:s'),
            ]) === false
        ) {
            throw new RuntimeException('Unable to record activity.');
        }
    }

    public function withActor(): self
    {
        return $this->select('ptms_activity.*, ptms_users.name AS actor_name')
            ->join('ptms_users', 'ptms_users.id = ptms_activity.actor_id', 'left');
    }
}
