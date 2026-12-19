<?php

namespace App\Models;

use CodeIgniter\Model;

class TaskUpdateModel extends Model
{
    private const PAGE_SIZE = 30;
    protected $table = 'ptms_task_updates';
    protected $allowedFields = ['project_id', 'task_id', 'author_id', 'message', 'status', 'created_at'];

    public function record(int $projectId, int $taskId, int $authorId, string $message, ?string $status): int|false
    {
        $id = $this->insert([
            'project_id' => $projectId,
            'task_id' => $taskId,
            'author_id' => $authorId,
            'message' => $message,
            'status' => $status,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        return $id === false ? false : (int) $id;
    }

    /** Fetch the latest page, an older page, or the next batch of new messages. */
    public function history(int $taskId, int $after = 0, int $before = 0): array
    {
        $this->select('ptms_task_updates.*, ptms_users.name AS author_name')
            ->join('ptms_users', 'ptms_users.id = ptms_task_updates.author_id', 'left')
            ->where('ptms_task_updates.task_id', $taskId);
        if ($after > 0) {
            $this->where('ptms_task_updates.id >', $after);
        } elseif ($before > 0) {
            $this->where('ptms_task_updates.id <', $before);
        }

        $updates = $this->orderBy('ptms_task_updates.id', $after > 0 ? 'ASC' : 'DESC')
            ->findAll(self::PAGE_SIZE + 1);
        $more = count($updates) > self::PAGE_SIZE;
        if ($more) {
            array_pop($updates);
        }
        if ($after === 0) {
            $updates = array_reverse($updates);
        }

        $documents = [];
        if ($updates !== []) {
            $files = (new DocumentModel())->select('id, original_name, size_bytes, task_update_id')
                ->where('task_id', $taskId)->whereIn('task_update_id', array_column($updates, 'id'))
                ->orderBy('id')->findAll();
            foreach ($files as $file) {
                $documents[$file['task_update_id']][] = $file;
            }
        }
        foreach ($updates as $index => $update) {
            $updates[$index]['documents'] = $documents[$update['id']] ?? [];
        }

        return ['updates' => $updates, 'hasOlder' => $after === 0 && $more, 'hasNewer' => $after > 0 && $more];
    }
}
