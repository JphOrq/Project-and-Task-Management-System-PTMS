<?php

namespace App\Controllers;

use App\Libraries\AccountSession;
use App\Libraries\Deadline;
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
    private const CLOSE_ERROR = 'Only an administrator can close a task already marked Done.';

    private const RULES = [
        'title' => 'required|max_length[150]',
        'description' => 'permit_empty|max_length[4000]',
        'status' => 'required|in_list[todo,in_progress,done,closed]',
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
        $account = $this->account();

        return $this->page('tasks/show', compact('task', 'updateErrors', 'draft') + [
            'canEdit' => ProjectModel::canManage($task, $account),
            'canClose' => TaskModel::canClose($task, $account),
            'locked' => TaskModel::locked($task, $account),
            'title' => $task['title'],
            'section' => 'tasks',
            'documents' => (new DocumentModel())->forItem((int) $task['project_id'], $id),
            'viewerId' => (int) $account['id'],
        ] + (new TaskUpdateModel())->history($id), $code);
    }

    public function updates(int $id): ResponseInterface
    {
        $account = AccountSession::current(false) ?? throw PageNotFoundException::forPageNotFound();
        $task = $this->findTask($id, $account);

        return $this->feed($task, $account, max(0, (int) $this->query('after')), max(0, (int) $this->query('before')));
    }

    private function taskState(array $task, array $account): array
    {
        return [
            'status' => $task['status'],
            'label' => Deadline::label($task),
            'dueDate' => $task['due_date'],
            'overdue' => Deadline::isOverdue($task),
            'locked' => TaskModel::locked($task, $account),
            'canClose' => TaskModel::canClose($task, $account),
        ];
    }

    private function feed(array $task, array $account, int $after, int $before = 0): ResponseInterface
    {
        $page = (new TaskUpdateModel())->history((int) $task['id'], $after, $before);
        $html = $page['updates'] === [] ? '' : view('tasks/messages', [
            'updates' => $page['updates'],
            'viewerId' => (int) $account['id'],
        ], ['saveData' => false, 'debug' => false]);

        return $this->response->noCache()->setJSON([
            'html' => $html,
            'hasOlder' => $page['hasOlder'],
            'hasNewer' => $page['hasNewer'],
        ] + $this->taskState($task, $account));
    }

    private function lockedTask(array $task): ResponseInterface
    {
        $message = $task['status'] === TaskModel::CLOSED
            ? 'This task is closed and can no longer be changed.'
            : 'This task is overdue. Ask an administrator to extend its due date.';
        if ($this->request->isAJAX()) {
            return $this->response->noCache()->setStatusCode(403)->setHeader('X-CSRF-TOKEN', csrf_hash())
                ->setJSON(['error' => $message] + $this->taskState($task, $this->account()));
        }

        return redirect()->to(site_url('tasks/' . $task['id']), 303)->with('error', $message);
    }

    public function new(int $projectId): ResponseInterface
    {
        $project = $this->findProject($projectId);
        if (Deadline::locked($project, $this->account())) {
            return $this->overdueProject($projectId);
        }
        if ($project['status'] === ProjectModel::COMPLETED) {
            return $this->completedProject($projectId);
        }

        return $this->form($project, ['status' => 'todo', 'priority' => 'normal']);
    }

    public function create(int $projectId): ResponseInterface
    {
        $project = $this->findProject($projectId);
        if (Deadline::locked($project, $this->account())) {
            return $this->overdueProject($projectId);
        }

        return $project['status'] === ProjectModel::COMPLETED ? $this->completedProject($projectId) : $this->save($project);
    }

    public function edit(int $id): ResponseInterface
    {
        $task = $this->editableTask($id);
        if (TaskModel::locked($task, $this->account())) {
            return $this->lockedTask($task);
        }

        return $this->form($this->findProject((int) $task['project_id']), $task);
    }

    public function update(int $id): ResponseInterface
    {
        $task = $this->editableTask($id);
        if (TaskModel::locked($task, $this->account())) {
            return $this->lockedTask($task);
        }

        return $this->save($this->findProject((int) $task['project_id']), $task);
    }

    public function status(int $id): ResponseInterface
    {
        $task = $this->findTask($id);
        $account = $this->account();
        if (TaskModel::locked($task, $account)) {
            return $this->lockedTask($task);
        }
        $status = $this->input('status');
        if ($status === TaskModel::CLOSED && !TaskModel::canClose($task, $account)) {
            return $this->updateError($task, ['status' => self::CLOSE_ERROR], $account['role'] === 'admin' ? 422 : 403);
        }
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
        $actor = (int) $account['id'];
        $canEdit = ProjectModel::canManage($task, $account);
        $projectId = (int) $task['project_id'];
        $changed = false;
        $save = static function () use ($id, $projectId, $canEdit, $actor, $account, $status, $message, $files, &$changed): int|false|null {
            $model = new TaskModel();
            $current = $model->lockForUpdate($id);
            if ($current === null || (!$canEdit && (int) $current['assignee_id'] !== $actor)) {
                throw PageNotFoundException::forPageNotFound();
            }
            if (
                TaskModel::locked($current, $account)
                || ($status === TaskModel::CLOSED && !TaskModel::canClose($current, $account))
            ) {
                return null;
            }
            $changed = $status !== '' && $status !== $current['status'];
            if (!$changed && $message === '' && $files === []) {
                return null;
            }
            if ($changed && !$model->update($id, ['status' => $status])) {
                return false;
            }
            $description = match (true) {
                $status === TaskModel::CLOSED => 'Closed task ',
                $changed => 'Changed status for ',
                default => 'Posted an update on ',
            };
            (new ActivityModel())->record(
                $actor,
                $changed ? 'task_status' : 'task_update',
                'task',
                $id,
                $description . $current['title']
            );

            return (new TaskUpdateModel())->record($projectId, $id, $actor, $message, $changed ? $status : null);
        };
        $result = (new DocumentModel())->saveWithFiles($files, $save, $projectId, $id);
        if ($result === false) {
            return $this->updateError($task, ['documents' => 'Could not save your files. Please try again.'], 500);
        }
        if ($result === null) {
            $task = $this->findTask($id);
            if (TaskModel::locked($task, $account)) {
                return $this->lockedTask($task);
            }
            if ($status === TaskModel::CLOSED) {
                return $this->updateError($task, ['status' => 'This task changed. Review it again before closing.'], 409);
            }
            return $this->updateError($task, ['message' => 'Write a message, attach a file, or choose a different status.']);
        }
        if ($changed && $status === 'done') {
            $this->notifyCompletion($task, $account);
        }
        if ($this->request->isAJAX()) {
            return $this->feed($this->findTask($id), $account, max(0, (int) $this->input('after')))
                ->setHeader('X-CSRF-TOKEN', csrf_hash());
        }

        return $this->nextPage('tasks/' . $id . '#task-updates', $status === TaskModel::CLOSED ? 'Task closed.' : 'Update posted.');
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
        $account = $this->account();
        if (TaskModel::locked($task, $account)) {
            return $this->lockedTask($task);
        }
        $delete = static function (array $current) use ($id, $account): ?bool {
            if (TaskModel::locked($current, $account)) {
                return null;
            }
            if (!(new TaskModel())->delete($id)) {
                return false;
            }
            (new ActivityModel())->record((int) $account['id'], 'task_deleted', 'task', $id, 'Deleted task ' . $current['title']);

            return true;
        };
        if (!(new DocumentModel())->deleteWithFiles((int) $task['project_id'], $id, $delete)) {
            return $this->lockedTask($this->findTask($id));
        }

        return $this->nextPage('projects/' . $task['project_id'], 'Task deleted.');
    }

    private function save(array $project, ?array $existing = null): ResponseInterface
    {
        $values = [];
        foreach (array_keys(self::RULES) as $field) {
            $values[$field] = $this->input($field);
        }
        $errors = $this->validationErrors($values, self::RULES);
        $account = $this->account();
        $closing = $values['status'] === TaskModel::CLOSED;
        if ($closing && !TaskModel::canClose($existing, $account)) {
            $errors['status'] = self::CLOSE_ERROR;
        }
        $opening = $existing === null ? $this->input('opening_message') : '';
        $keepStatus = !$closing && $existing !== null && $values['status'] === $this->input('original_status');
        if (mb_strlen($opening) > 2000) {
            $errors['opening_message'] = 'Keep your opening message to 2,000 characters or fewer.';
        }
        if ($keepStatus) {
            $values['status'] = $existing['status'];
        }
        $files = SupportingDocuments::fromRequest($this->request);
        if (($error = SupportingDocuments::validate($files)) !== null) {
            $errors['documents'] = $error;
        }
        $assignee = null;
        if ($values['assignee_id'] !== '' && !isset($errors['assignee_id'])) {
            $assignee = (new UserModel())->managementRecord((int) $values['assignee_id']);
            if ($assignee === null) {
                $errors['assignee_id'] = 'Choose an existing assignee.';
            }
        }
        if ($errors !== []) {
            return $this->form($project, $values + ($existing ?? ['opening_message' => $opening]), $errors, 422, $existing);
        }

        $values['due_date'] = $values['due_date'] === '' ? null : $values['due_date'];
        $values['assignee_id'] = $assignee === null ? null : (int) $assignee['id'];
        $actor = (int) $account['id'];
        $completed = false;
        $save = static function () use ($project, $values, $existing, $account, $actor, $opening, $keepStatus, $closing, &$completed): int|false|null {
            $model = new TaskModel();
            $projectId = (int) $project['id'];
            $changed = false;
            if ($existing === null) {
                $parent = (new ProjectModel())->lockForUpdate($projectId) ?? throw PageNotFoundException::forPageNotFound();
                if ($parent['status'] === ProjectModel::COMPLETED || Deadline::locked($parent, $account)) {
                    return null;
                }
                $id = $model->insert($values + ['project_id' => $projectId]);
                $action = 'task_created';
                $description = 'Created task ';
            } else {
                $id = (int) $existing['id'];
                $current = $model->lockForUpdate($id) ?? throw PageNotFoundException::forPageNotFound();
                if (TaskModel::locked($current, $account) || ($closing && !TaskModel::canClose($current, $account))) {
                    return null;
                }
                // A metadata edit must not undo an update posted while the form was open.
                if ($keepStatus) {
                    $values['status'] = $current['status'];
                }
                $changed = $current['status'] !== $values['status'];
                if (!$model->update($id, $values)) {
                    return false;
                }
                $action = 'task_updated';
                $description = $closing ? 'Closed task ' : 'Updated task ';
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
            return $this->form($project, $values + ($existing ?? ['opening_message' => $opening]), ['documents' => 'Could not save the files. Please try again.'], 500, $existing);
        }
        if ($id === null) {
            if ($existing !== null) {
                $task = $this->findTask((int) $existing['id']);
                if (TaskModel::locked($task, $account)) {
                    return $this->lockedTask($task);
                }

                return redirect()->to(site_url('tasks/' . $task['id']), 303)
                    ->with('error', 'This task changed. Review it again before closing.');
            }
            $projectId = (int) $project['id'];

            return $this->findProject($projectId)['status'] === ProjectModel::COMPLETED
                ? $this->completedProject($projectId) : $this->overdueProject($projectId);
        }

        $notice = match (true) {
            $closing => 'Task closed.',
            $existing === null => 'Task created.',
            default => 'Task updated.',
        };
        if (
            $assignee !== null && $values['assignee_id'] !== $actor
            && $values['assignee_id'] !== (int) ($existing['assignee_id'] ?? 0)
        ) {
            $sent = (new Notifications())->sendTaskAssignment(
                $assignee,
                $account['name'],
                $project['title'],
                $values + ['id' => $id],
            );
            $notice .= $sent ? ' Assignment email sent.' : ' Assignment email could not be sent.';
        }
        if ($completed) {
            $this->notifyCompletion($values + [
                'id' => $id,
                'owner_id' => $project['owner_id'],
                'project_title' => $project['title'],
            ], $account);
        }

        return $this->nextPage('tasks/' . $id, $notice);
    }

    private function notifyCompletion(array $task, array $account): void
    {
        if ((int) $task['owner_id'] === (int) $account['id']) {
            return;
        }
        $owner = (new UserModel())->managementRecord((int) $task['owner_id']);
        if ($owner !== null) {
            (new Notifications())->sendTaskCompletion($owner, $task, $account['name']);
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
        if (!ProjectModel::canManage($task, $this->account())) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $task;
    }

    private function findProject(int $id): array
    {
        $project = (new ProjectModel())->find($id);
        if ($project === null || !ProjectModel::canManage($project, $this->account())) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $project;
    }

    private function form(array $project, array $task, array $errors = [], int $status = 200, ?array $currentItem = null): ResponseInterface
    {
        $currentItem ??= isset($task['id']) ? $task : null;
        $account = $this->account();
        $assignees = (new UserModel())->assigneeOptions();
        $conversation = isset($task['id']) ? (new TaskUpdateModel())->history((int) $task['id']) + [
            'viewerId' => (int) $account['id'],
            'updateErrors' => [],
            'draft' => [],
        ] : [];

        return $this->page('tasks/form', compact('project', 'task', 'errors', 'assignees') + [
            'currentItem' => $currentItem,
            'canClose' => TaskModel::canClose($currentItem, $account),
            'title' => isset($task['id']) ? 'Edit task' : 'New task',
            'documents' => isset($task['id']) ? (new DocumentModel())->forItem((int) $project['id'], (int) $task['id']) : [],
            'section' => 'tasks',
        ] + $conversation, $status);
    }
}
