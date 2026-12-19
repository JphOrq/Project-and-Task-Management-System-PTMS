<?php

namespace App\Controllers;

use App\Libraries\AccountSession;
use App\Libraries\Notifications;
use App\Libraries\SupportingDocuments;
use App\Models\ActivityModel;
use App\Models\DocumentModel;
use App\Models\ProjectModel;
use App\Models\TaskModel;
use App\Models\TaskUpdateModel;
use App\Models\UserModel;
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
        return $this->taskPage($this->findTask($id));
    }

    private function taskPage(array $task, array $updateErrors = [], array $draft = [], int $code = 200): ResponseInterface
    {
        $id = (int) $task['id'];

        return $this->page('tasks/show', compact('task', 'updateErrors', 'draft') + [
            'canEdit' => $this->canEdit($task),
            'title' => $task['title'],
            'section' => 'tasks',
            'documents' => (new DocumentModel())->forItem((int) $task['project_id'], $id),
            'viewerId' => (int) $this->account()['id'],
        ] + (new TaskUpdateModel())->history($id), $code);
    }

    public function updates(int $id): ResponseInterface
    {
        $account = AccountSession::current(false) ?? throw PageNotFoundException::forPageNotFound();
        $task = $this->findTask($id, $account);

        return $this->feed($task, (int) $account['id'], max(0, (int) $this->query('after')), max(0, (int) $this->query('before')));
    }

    private function feed(array $task, int $viewerId, int $after, int $before = 0): ResponseInterface
    {
        $page = (new TaskUpdateModel())->history((int) $task['id'], $after, $before);
        $html = $page['updates'] === [] ? '' : view('tasks/messages', [
            'updates' => $page['updates'],
            'viewerId' => $viewerId,
        ], ['saveData' => false, 'debug' => false]);

        return $this->response->noCache()->setJSON([
            'html' => $html,
            'hasOlder' => $page['hasOlder'],
            'hasNewer' => $page['hasNewer'],
            'status' => $task['status'],
            'label' => TaskModel::STATUSES[$task['status']],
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
        $message = $this->input('message');
        $files = SupportingDocuments::fromRequest($this->request);
        $errors = [];
        if ($status !== '' && !isset(TaskModel::STATUSES[$status])) {
            $errors['status'] = 'Choose a valid task status.';
        }
        if (mb_strlen($message) > 2000) {
            $errors['message'] = 'Keep your message to 2,000 characters or fewer.';
        }
        if (($error = SupportingDocuments::validate($files)) !== null) {
            $errors['documents'] = $error;
        }
        if ($errors !== []) {
            return $this->updateError($task, $errors);
        }
        $files = array_filter($files, static fn($file) => $file->getError() !== UPLOAD_ERR_NO_FILE);
        $actor = (int) $this->account()['id'];
        $canEdit = $this->canEdit($task);
        $projectId = (int) $task['project_id'];
        $changed = false;
        $save = static function () use ($id, $projectId, $canEdit, $actor, $status, $message, $files, &$changed): int|false|null {
            $model = new TaskModel();
            $current = $model->lockForUpdate($id);
            if ($current === null || (!$canEdit && (int) $current['assignee_id'] !== $actor)) {
                throw PageNotFoundException::forPageNotFound();
            }
            $changed = $status !== '' && $status !== $current['status'];
            if (!$changed && $message === '' && $files === []) {
                return null;
            }
            if ($changed && !$model->update($id, ['status' => $status])) {
                return false;
            }
            (new ActivityModel())->record(
                $actor,
                $changed ? 'task_status' : 'task_update',
                'task',
                $id,
                ($changed ? 'Changed status for ' : 'Posted an update on ') . $current['title']
            );

            return (new TaskUpdateModel())->record($projectId, $id, $actor, $message, $changed ? $status : null);
        };
        $result = (new DocumentModel())->saveWithFiles($files, $save, $projectId, $id);
        if ($result === false) {
            return $this->updateError($task, ['documents' => 'Could not save your files. Please try again.'], 500);
        }
        if ($result === null) {
            return $this->updateError($task, ['message' => 'Write a message, attach a file, or choose a different status.']);
        }
        if ($changed && $status === 'done') {
            $this->notifyCompletion($task, $actor);
        }
        if ($this->request->isAJAX()) {
            return $this->feed($this->findTask($id), $actor, max(0, (int) $this->input('after')))
                ->setHeader('X-CSRF-TOKEN', csrf_hash());
        }

        return $this->nextPage('tasks/' . $id . '#task-updates', 'Update posted.');
    }

    private function updateError(array $task, array $errors, int $code = 422): ResponseInterface
    {
        if ($this->request->isAJAX()) {
            return $this->response->noCache()->setStatusCode($code)
                ->setHeader('X-CSRF-TOKEN', csrf_hash())->setJSON(['error' => implode(' ', $errors)]);
        }

        return $this->taskPage($task, $errors, ['message' => $this->input('message'), 'status' => $this->input('status')], $code);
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
        $opening = $existing === null ? $this->input('opening_message') : '';
        $keepStatus = $existing !== null && $values['status'] === $this->input('original_status');
        if (mb_strlen($opening) > 2000) {
            $errors['opening_message'] = 'Keep your opening message to 2,000 characters or fewer.';
        }
        if ($existing !== null) {
            $existing['current_status'] = $existing['status'];
            if ($keepStatus) {
                $values['status'] = $existing['status'];
            }
        }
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
            return $this->form($project, $values + ($existing ?? ['opening_message' => $opening]), $errors, 422);
        }

        $values['due_date'] = $values['due_date'] === '' ? null : $values['due_date'];
        $values['assignee_id'] = $assignee === null ? null : (int) $assignee['id'];
        $account = $this->account();
        $actor = (int) $account['id'];
        $completed = false;
        $save = static function () use ($project, $values, $existing, $actor, $opening, $keepStatus, &$completed): int|false|null {
            $model = new TaskModel();
            $projectId = (int) $project['id'];
            $changed = false;
            if ($existing === null) {
                $status = (new ProjectModel())->statusForUpdate($projectId) ?? throw PageNotFoundException::forPageNotFound();
                if ($status === ProjectModel::COMPLETED) {
                    return null;
                }
                $id = $model->insert($values + ['project_id' => $projectId]);
                $action = 'task_created';
                $description = 'Created task ';
            } else {
                $id = (int) $existing['id'];
                $current = $model->lockForUpdate($id) ?? throw PageNotFoundException::forPageNotFound();
                // A metadata edit must not undo an update posted while the form was open.
                if ($keepStatus) {
                    $values['status'] = $current['status'];
                }
                $changed = $current['status'] !== $values['status'];
                if (!$model->update($id, $values)) {
                    return false;
                }
                $action = 'task_updated';
                $description = 'Updated task ';
            }
            if ($id === false) {
                return false;
            }
            $completed = ($existing === null || $changed) && $values['status'] === 'done';
            if ($changed || $opening !== '') {
                $update = (new TaskUpdateModel())->record($projectId, (int) $id, $actor, $opening, $values['status']);
                if ($update === false) {
                    return false;
                }
            }
            (new ActivityModel())->record($actor, $action, 'task', (int) $id, $description . $values['title']);

            return (int) $id;
        };
        $id = (new DocumentModel())->saveWithFiles($files, $save, (int) $project['id']);

        if ($id === false) {
            return $this->form($project, $values + ($existing ?? ['opening_message' => $opening]), ['documents' => 'Could not save the files. Please try again.'], 500);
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
        if ($completed) {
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

    private function findTask(int $id, ?array $account = null): array
    {
        return (new TaskModel())->withContext()->visibleTo($account ?? $this->account())->where('ptms_tasks.id', $id)->first()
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
        $conversation = isset($task['id']) ? (new TaskUpdateModel())->history((int) $task['id']) + [
            'viewerId' => (int) $this->account()['id'],
            'updateErrors' => [],
            'draft' => [],
        ] : [];

        return $this->page('tasks/form', compact('project', 'task', 'errors', 'assignees') + [
            'title' => isset($task['id']) ? 'Edit task' : 'New task',
            'documents' => isset($task['id']) ? (new DocumentModel())->forItem((int) $project['id'], (int) $task['id']) : [],
            'section' => 'tasks',
        ] + $conversation, $status);
    }
}
