<?php

namespace App\Controllers;

use App\Libraries\Transaction;
use App\Models\ActivityModel;
use App\Models\ProjectModel;
use App\Models\TaskModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;

class Projects extends BaseController
{
    private const RULES = [
        'title' => 'required|max_length[150]',
        'description' => 'permit_empty|max_length[4000]',
        'status' => 'required|in_list[planned,active,completed,archived]',
        'due_date' => 'permit_empty|valid_date[Y-m-d]',
    ];

    public function index(): ResponseInterface
    {
        $query = $this->query('q');
        $status = $this->query('status');
        $model = new ProjectModel();
        $projects = $model->visibleTo($this->account())->filtered($query, $status)
            ->orderBy('updated_at', 'DESC')->orderBy('id', 'DESC')->paginate(12);

        return $this->page('projects/index', compact('projects', 'query', 'status') + [
            'title' => 'Projects',
            'section' => 'projects',
            'pager' => $model->pager->only(['q', 'status']),
        ]);
    }

    public function show(int $id): ResponseInterface
    {
        $project = $this->findProject($id);
        $status = $this->query('status');
        $query = $this->query('q');
        $model = new TaskModel();
        $tasks = $model->withContext()->where('ptms_tasks.project_id', $id)->filtered($query, $status, '')
            ->orderBy('ptms_tasks.id', 'DESC')->paginate(12);

        return $this->page('projects/show', compact('project', 'tasks', 'query', 'status') + [
            'title' => $project['title'],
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
        return $this->form($this->findProject($id));
    }

    public function create(): ResponseInterface
    {
        return $this->save();
    }

    public function update(int $id): ResponseInterface
    {
        return $this->save($this->findProject($id));
    }

    public function delete(int $id): ResponseInterface
    {
        $project = $this->findProject($id);
        $actor = (int) $this->account()['id'];
        Transaction::run(static function () use ($id, $project, $actor): bool {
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
        $values = [];
        foreach (array_keys(self::RULES) as $field) {
            $values[$field] = $this->input($field);
        }
        $errors = $this->validationErrors($values, self::RULES);
        if ($errors !== []) {
            return $this->form($values + ($existing ?? []), $errors, 422);
        }

        $values['due_date'] = $values['due_date'] === '' ? null : $values['due_date'];
        $actor = (int) $this->account()['id'];
        $id = Transaction::run(static function () use ($values, $existing, $actor): int|false {
            $model = new ProjectModel();
            if ($existing === null) {
                $id = $model->insert($values + ['owner_id' => $actor]);
                $action = 'project_created';
                $description = 'Created project ';
            } else {
                $id = (int) $existing['id'];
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

        return $this->nextPage('projects/' . $id, $existing === null ? 'Project created.' : 'Project updated.');
    }

    private function findProject(int $id): array
    {
        return (new ProjectModel())->visibleTo($this->account())->find($id)
            ?? throw PageNotFoundException::forPageNotFound();
    }

    private function form(array $project, array $errors = [], int $status = 200): ResponseInterface
    {
        return $this->page('projects/form', compact('project', 'errors') + [
            'title' => isset($project['id']) ? 'Edit project' : 'New project',
            'section' => 'projects',
        ], $status);
    }
}
