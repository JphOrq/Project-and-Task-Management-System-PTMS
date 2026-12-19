<?php

namespace App\Controllers;

use App\Libraries\Notifications;
use App\Libraries\SupportingDocuments;
use App\Libraries\Transaction;
use App\Models\ActivityModel;
use App\Models\DocumentModel;
use App\Models\ProjectModel;
use App\Models\TaskModel;
use App\Models\UserModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;

class Tasks extends BaseController
{
    private const RULES = [
        'title' => 'required|max_length[150]',
        'description' => 'permit_empty|max_length[4000]',
        'status' => 'required|in_list[todo,in_progress,done]',
        'priority' => 'required|in_list[low,normal,high]',
        'due_date' => 'permit_empty|valid_date[Y-m-d]',
        'assignee_id' => 'permit_empty|is_natural_no_zero|max_length[10]',
    ];

    public function index(): ResponseInterface
    {
        $query = $this->query('q');
        $status = $this->query('status');
        $priority = $this->query('priority');
        $model = new TaskModel();
        $tasks = $model->withContext()->visibleTo($this->account())->filtered($query, $status, $priority)
            ->orderBy('ptms_tasks.updated_at', 'DESC')->orderBy('ptms_tasks.id', 'DESC')->paginate(12);

        return $this->page('tasks/index', compact('tasks', 'query', 'status', 'priority') + [
            'title' => 'Tasks',
            'section' => 'tasks',
            'pager' => $model->pager->only(['q', 'status', 'priority']),
        ]);
    }

    public function show(int $id): ResponseInterface
    {
        $task = $this->findTask($id);
        $canEdit = $this->canEdit($task);

        return $this->page('tasks/show', compact('task', 'canEdit') + [
            'title' => $task['title'],
            'section' => 'tasks',
            'documents' => (new DocumentModel())->forItem((int) $task['project_id'], $id),
        ]);
    }

    public function new(int $projectId): ResponseInterface
    {
        $project = $this->findProject($projectId);
        if ($project['status'] === ProjectModel::COMPLETED) {
            return $this->completedProject($projectId);
        }

        return $this->form($project, ['status' => 'todo', 'priority' => 'normal']);
    }

    public function create(int $projectId): ResponseInterface
    {
        $project = $this->findProject($projectId);

        return $project['status'] === ProjectModel::COMPLETED ? $this->completedProject($projectId) : $this->save($project);
    }

    public function edit(int $id): ResponseInterface
    {
        $task = $this->editableTask($id);

        return $this->form($this->findProject((int) $task['project_id']), $task);
    }

    public function update(int $id): ResponseInterface
    {
        $task = $this->editableTask($id);

        return $this->save($this->findProject((int) $task['project_id']), $task);
    }

    public function status(int $id): ResponseInterface
    {
        $task = $this->findTask($id);
        $status = $this->input('status');
        if (!isset(TaskModel::STATUSES[$status])) {
            return redirect()->to(site_url('tasks/' . $id), 303)->with('error', 'Choose a valid task status.');
        }
        $actor = (int) $this->account()['id'];
        $canEdit = $this->canEdit($task);
        $result = Transaction::run(static function (BaseConnection $database) use ($id, $canEdit, $actor, $status, $task): ?bool {
            $model = new TaskModel();
            if (!$canEdit) {
                $model->where('assignee_id', $actor);
            }
            if (!$model->where('status !=', $status)->update($id, ['status' => $status])) {
                return false;
            }
            if ($database->affectedRows() === 0) {
                return null;
            }
            (new ActivityModel())->record($actor, 'task_status', 'task', $id, 'Changed status for ' . $task['title']);

            return true;
        });
        if ($result && $status === 'done') {
            $this->notifyCompletion($task, $actor);
        }
        $this->findTask($id);

        return $this->nextPage('tasks/' . $id, $result ? 'Task status updated.' : 'Task status is already set.');
    }

    public function delete(int $id): ResponseInterface
    {
        $task = $this->editableTask($id);
        $actor = (int) $this->account()['id'];
        (new DocumentModel())->deleteWithFiles((int) $task['project_id'], $id, static function () use ($id, $task, $actor): bool {
            if (!(new TaskModel())->delete($id)) {
                return false;
            }
            (new ActivityModel())->record($actor, 'task_deleted', 'task', $id, 'Deleted task ' . $task['title']);

            return true;
        });

        return $this->nextPage('projects/' . $task['project_id'], 'Task deleted.');
    }

    private function save(array $project, ?array $existing = null): ResponseInterface
    {
        $values = [];
        foreach (array_keys(self::RULES) as $field) {
            $values[$field] = $this->input($field);
        }
        $errors = $this->validationErrors($values, self::RULES);
        $files = SupportingDocuments::fromRequest($this->request);
        if (($error = SupportingDocuments::validate($files)) !== null) {
            $errors['documents'] = $error;
        }
        $assignee = null;
        if ($values['assignee_id'] !== '' && !isset($errors['assignee_id'])) {
            $assignee = (new UserModel())->find((int) $values['assignee_id']);
            if ($assignee === null) {
                $errors['assignee_id'] = 'Choose an existing assignee.';
            }
        }
        if ($errors !== []) {
            return $this->form($project, $values + ($existing ?? []), $errors, 422);
        }

        $values['due_date'] = $values['due_date'] === '' ? null : $values['due_date'];
        $values['assignee_id'] = $assignee === null ? null : (int) $assignee['id'];
        $account = $this->account();
        $actor = (int) $account['id'];
        $id = (new DocumentModel())->saveWithFiles($files, static function () use ($project, $values, $existing, $actor): int|false|null {
            $model = new TaskModel();
            if ($existing === null) {
                $projectId = (int) $project['id'];
                $status = (new ProjectModel())->statusForUpdate($projectId) ?? throw PageNotFoundException::forPageNotFound();
                if ($status === ProjectModel::COMPLETED) {
                    return null;
                }
                $id = $model->insert($values + ['project_id' => $projectId]);
                $action = 'task_created';
                $description = 'Created task ';
            } else {
                $id = (int) $existing['id'];
                if (!$model->update($id, $values)) {
                    return false;
                }
                $action = 'task_updated';
                $description = 'Updated task ';
            }
            if ($id === false) {
                return false;
            }
            (new ActivityModel())->record($actor, $action, 'task', (int) $id, $description . $values['title']);

            return (int) $id;
        }, (int) $project['id']);

        if ($id === false) {
            return $this->form($project, $values + ($existing ?? []), ['documents' => 'Could not save the files. Please try again.'], 500);
        }
        if ($id === null) {
            return $this->completedProject((int) $project['id']);
        }

        $notice = $existing === null ? 'Task created.' : 'Task updated.';
        if (
            $assignee !== null && $values['assignee_id'] !== $actor
            && $values['assignee_id'] !== (int) ($existing['assignee_id'] ?? 0)
        ) {
            $sent = (new Notifications())->sendTaskAssignment(
                $assignee['email'],
                $assignee['name'],
                $account['name'],
                $project['title'],
                $values + ['id' => $id],
            );
            $notice .= $sent ? ' Assignment email sent.' : ' Assignment email could not be sent.';
        }
        if ($values['status'] === 'done' && ($existing['status'] ?? '') !== 'done') {
            $this->notifyCompletion($values + ['id' => $id, 'owner_id' => $project['owner_id']], $actor);
        }

        return $this->nextPage('tasks/' . $id, $notice);
    }

    private function notifyCompletion(array $task, int $actor): void
    {
        if ((int) $task['owner_id'] === $actor) {
            return;
        }
        $owner = (new UserModel())->find((int) $task['owner_id']);
        if ($owner !== null) {
            $url = site_url('tasks/' . $task['id']);
            (new Notifications())->send($owner['email'], 'A PTMS task was completed', "{$task['title']}\n\n{$url}");
        }
    }

    private function findTask(int $id): array
    {
        return (new TaskModel())->withContext()->visibleTo($this->account())->where('ptms_tasks.id', $id)->first()
            ?? throw PageNotFoundException::forPageNotFound();
    }

    private function editableTask(int $id): array
    {
        $task = $this->findTask($id);
        if (!$this->canEdit($task)) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $task;
    }

    private function canEdit(array $task): bool
    {
        return ProjectModel::canManage($task, $this->account());
    }

    private function findProject(int $id): array
    {
        $project = (new ProjectModel())->find($id);
        if ($project === null || !ProjectModel::canManage($project, $this->account())) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $project;
    }

    private function form(array $project, array $task, array $errors = [], int $status = 200): ResponseInterface
    {
        $assignees = (new UserModel())->assigneeOptions();

        return $this->page('tasks/form', compact('project', 'task', 'errors', 'assignees') + [
            'title' => isset($task['id']) ? 'Edit task' : 'New task',
            'documents' => isset($task['id']) ? (new DocumentModel())->forItem((int) $project['id'], (int) $task['id']) : [],
            'section' => 'tasks',
        ], $status);
    }
}
