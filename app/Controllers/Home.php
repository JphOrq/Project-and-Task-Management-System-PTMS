<?php

namespace App\Controllers;

use App\Libraries\AccountSession;
use App\Models\ActivityModel;
use App\Models\ProjectModel;
use App\Models\TaskModel;
use CodeIgniter\HTTP\ResponseInterface;

class Home extends BaseController
{
    public function index(): ResponseInterface
    {
        return AccountSession::current() === null
            ? $this->page('home', ['title' => 'Project and Task Management System'])
            : redirect()->to(site_url('dashboard'))->noCache();
    }

    public function dashboard(): ResponseInterface
    {
        $account = $this->account();
        $projects = new ProjectModel();
        $projectCount = $projects->visibleTo($account)->countAllResults();
        $recentProjects = $projects->visibleTo($account)->orderBy('updated_at', 'DESC')->orderBy('id', 'DESC')->findAll(5);

        $tasks = (new TaskModel())->withContext()->visibleTo($account)
            ->orderBy('ptms_tasks.updated_at', 'DESC')->orderBy('ptms_tasks.id', 'DESC')->findAll(6);
        $taskCounts = array_fill_keys(array_keys(TaskModel::STATUSES), 0);
        $summary = db_connect()->newQuery()->fromSubquery(
            (new TaskModel())->withContext()->visibleTo($account)->builder(),
            'visible_tasks',
        )->select('status, COUNT(*) AS task_count', false)->groupBy('status')->get()->getResultArray();
        foreach ($summary as $row) {
            if (isset($taskCounts[$row['status']])) {
                $taskCounts[$row['status']] = (int) $row['task_count'];
            }
        }
        $overdue = (new TaskModel())->withContext()->visibleTo($account)
            ->where('ptms_tasks.due_date <', date('Y-m-d'))->where('ptms_tasks.status !=', 'done')->countAllResults();
        $activity = (new ActivityModel())->where('actor_id', (int) $account['id'])->orderBy('id', 'DESC')->findAll(5);

        return $this->page('dashboard', compact('projectCount', 'recentProjects', 'tasks', 'taskCounts', 'overdue', 'activity')
            + ['title' => 'Dashboard', 'section' => 'dashboard']);
    }
}
