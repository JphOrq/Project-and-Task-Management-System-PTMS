<?php

namespace App\Models;

use App\Libraries\SupportingDocuments;
use App\Libraries\Transaction;
use CodeIgniter\Model;
use RuntimeException;

class DocumentModel extends Model
{
    protected $table = 'ptms_documents';
    protected $allowedFields = ['project_id', 'task_id', 'task_update_id', 'original_name', 'stored_name', 'size_bytes'];

    public function forItem(int $projectId, ?int $taskId = null): array
    {
        return $this->select('id, original_name, size_bytes')
            ->where('project_id', $projectId)->where('task_id', $taskId)->where('task_update_id', null)
            ->orderBy('id')->findAll();
    }

    /**
     * Save a parent and its documents together. For a task, pass its project's ID.
     * For a conversation update, supply both IDs. The callback returns the
     * newly saved item ID, or null when the operation is a no-op.
     */
    public function saveWithFiles(array $files, callable $save, ?int $taskProjectId = null, ?int $updateTaskId = null): int|false|null
    {
        try {
            $stored = SupportingDocuments::store($files);
        } catch (RuntimeException $error) {
            log_message('error', 'Unable to store supporting documents: {message}', ['message' => $error->getMessage()]);
            return false;
        }

        $id = null;
        try {
            $id = Transaction::run(function () use ($save, $stored, $taskProjectId, $updateTaskId) {
                $id = $save();
                if ($id === null || $id === false || $stored === []) {
                    return $id;
                }

                $parent = [
                    'project_id' => $taskProjectId ?? $id,
                    'task_id' => $updateTaskId ?? ($taskProjectId === null ? null : $id),
                    'task_update_id' => $updateTaskId === null ? null : $id,
                ];
                $rows = array_map(static fn(array $file): array => $parent + $file, $stored);

                return $this->insertBatch($rows) === count($rows) ? $id : false;
            }, $this->db);

            return $id;
        } finally {
            // File moves are not part of the database transaction.
            if ($id === null) {
                foreach ($stored as $file) {
                    SupportingDocuments::remove($file['stored_name']);
                }
            }
        }
    }

    public function deleteWithFiles(int $projectId, ?int $taskId, callable $delete): void
    {
        $names = Transaction::run(function () use ($projectId, $taskId, $delete) {
            // Wait for concurrent edits to finish adding files before listing them for cleanup.
            if ($taskId === null) {
                (new ProjectModel())->statusForUpdate($projectId);
            } else {
                $tasks = $this->db->protectIdentifiers('ptms_tasks', true);
                $this->db->query("SELECT id FROM {$tasks} WHERE id = ? FOR UPDATE", [$taskId]);
                $this->where('task_id', $taskId);
            }
            $names = $this->where('project_id', $projectId)->findColumn('stored_name') ?? [];

            // The foreign keys remove the corresponding document rows.
            return $delete() ? $names : false;
        }, $this->db);

        foreach ($names as $name) {
            SupportingDocuments::remove($name);
        }
    }
}
