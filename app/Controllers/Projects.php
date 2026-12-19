<?php

namespace App\Controllers;

use App\Libraries\SupportingDocuments;
use App\Models\ActivityModel;
use App\Models\DocumentModel;
use App\Models\ProjectModel;
use App\Models\TaskModel;
use App\Models\UserModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;

class Projects extends BaseController
{
    private const RULES = [
        'title' => 'required|max_length[150]',
        'description' => 'permit_empty|max_length[4000]',
        'status' => 'required|in_list[planned,active,completed,archived]',
        'due_date' => 'permit_empty|valid_date[Y-m-d]',
        'assignee_id' => 'permit_empty|is_natural_no_zero|max_length[10]',
    ];

    public function index(): ResponseInterface
    {
        $query = $this->query('q');
        $status = $this->query('status');
        $model = new ProjectModel();
        $projects = $model->withAssignee()->visibleTo($this->account())->filtered($query, $status)
            ->orderBy('ptms_projects.updated_at', 'DESC')->orderBy('ptms_projects.id', 'DESC')->paginate(12);

        return $this->page('projects/index', compact('projects', 'query', 'status') + [
            'title' => 'Projects',
            'section' => 'projects',
            'pager' => $model->pager->only(['q', 'status']),
        ]);
    }

    public function show(int $id): ResponseInterface
    {
        $project = $this->findProject($id);
        $account = $this->account();
        $canManage = ProjectModel::canManage($project, $account);
        $status = $this->query('status');
        $query = $this->query('q');
        $model = new TaskModel();
        $tasks = $model->withContext()->visibleTo($account)->where('ptms_tasks.project_id', $id)->filtered($query, $status, '')
            ->orderBy('ptms_tasks.id', 'DESC')->paginate(12);

        return $this->page('projects/show', compact('project', 'tasks', 'query', 'status', 'canManage') + [
            'title' => $project['title'],
            'documents' => (new DocumentModel())->forItem($id),
            'section' => 'projects',
            'pager' => $model->pager->only(['q', 'status']),
        ]);
    }

    public function new(): ResponseInterface
    {
        return $this->form(['status' => 'planned']);
    }

    public function edit(int $id): ResponseInterface
    {
        $project = $this->findManageableProject($id);

        return $project['status'] === ProjectModel::COMPLETED ? $this->completedProject($id) : $this->form($project);
    }

    public function create(): ResponseInterface
    {
        return $this->save();
    }

    public function update(int $id): ResponseInterface
    {
        $project = $this->findManageableProject($id);

        return $project['status'] === ProjectModel::COMPLETED ? $this->completedProject($id) : $this->save($project);
    }

    public function delete(int $id): ResponseInterface
    {
        $project = $this->findManageableProject($id);
        $actor = (int) $this->account()['id'];
        (new DocumentModel())->deleteWithFiles($id, null, static function () use ($id, $project, $actor): bool {
            if (!(new ProjectModel())->delete($id)) {
                return false;
            }
            (new ActivityModel())->record($actor, 'project_deleted', 'project', $id, 'Deleted project ' . $project['title']);

            return true;
        });

        return $this->nextPage('projects', 'Project and its tasks deleted.');
    }

    private function save(?array $existing = null): ResponseInterface
    {
        $account = $this->account();
        $rules = self::RULES;
        if ($account['role'] !== 'admin') {
            unset($rules['assignee_id']);
        }

        $values = [];
        foreach (array_keys($rules) as $field) {
            $values[$field] = $this->input($field);
        }
        $errors = $this->validationErrors($values, $rules);
        $files = SupportingDocuments::fromRequest($this->request);
        if (($error = SupportingDocuments::validate($files)) !== null) {
            $errors['documents'] = $error;
        }
        if (isset($values['assignee_id']) && $values['assignee_id'] !== '' && !isset($errors['assignee_id'])
            && (new UserModel())->find((int) $values['assignee_id']) === null) {
            $errors['assignee_id'] = 'Choose an existing assignee.';
        }
        if ($errors !== []) {
            return $this->form($values + ($existing ?? []), $errors, 422);
        }

        $values['due_date'] = $values['due_date'] === '' ? null : $values['due_date'];
        if (isset($values['assignee_id'])) {
            $values['assignee_id'] = $values['assignee_id'] === '' ? null : (int) $values['assignee_id'];
        }
        $actor = (int) $account['id'];
        $id = (new DocumentModel())->saveWithFiles($files, static function () use ($values, $existing, $actor): int|false|null {
            $model = new ProjectModel();
            if ($existing === null) {
                $id = $model->insert($values + ['owner_id' => $actor]);
                $action = 'project_created';
                $description = 'Created project ';
            } else {
                $id = (int) $existing['id'];
                $status = $model->statusForUpdate($id) ?? throw PageNotFoundException::forPageNotFound();
                if ($status === ProjectModel::COMPLETED) {
                    return null;
                }
                if (!$model->update($id, $values)) {
                    return false;
                }
                $action = 'project_updated';
                $description = 'Updated project ';
            }
            if ($id === false) {
                return false;
            }
            (new ActivityModel())->record($actor, $action, 'project', (int) $id, $description . $values['title']);

            return (int) $id;
        });

        if ($id === false) {
            return $this->form($values + ($existing ?? []), ['documents' => 'Could not save the files. Please try again.'], 500);
        }
        if ($id === null) {
            return $this->completedProject((int) $existing['id']);
        }

        return $this->nextPage('projects/' . $id, $existing === null ? 'Project created.' : 'Project updated.');
    }

    private function findProject(int $id): array
    {
        return (new ProjectModel())->withAssignee()->visibleTo($this->account())->where('ptms_projects.id', $id)->first()
            ?? throw PageNotFoundException::forPageNotFound();
    }

    private function findManageableProject(int $id): array
    {
        $project = $this->findProject($id);
        if (!ProjectModel::canManage($project, $this->account())) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $project;
    }

    private function form(array $project, array $errors = [], int $status = 200): ResponseInterface
    {
        $account = $this->account();
        $assignees = $account['role'] === 'admin' ? (new UserModel())->assigneeOptions() : [];

        return $this->page('projects/form', compact('project', 'errors', 'assignees', 'account') + [
            'title' => isset($project['id']) ? 'Edit project' : 'New project',
            'documents' => isset($project['id']) ? (new DocumentModel())->forItem((int) $project['id']) : [],
            'section' => 'projects',
        ], $status);
    }
}
