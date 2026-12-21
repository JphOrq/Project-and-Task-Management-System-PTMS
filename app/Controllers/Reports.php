<?php

namespace App\Controllers;

use App\Libraries\Deadline;
use App\Libraries\ReportExport;
use App\Models\TaskModel;
use CodeIgniter\HTTP\ResponseInterface;

class Reports extends BaseController
{
    private const MAX_ROWS = 5000;

    public function pdf(): ResponseInterface
    {
        return $this->download('pdf');
    }

    public function excel(): ResponseInterface
    {
        return $this->download('xlsx');
    }

    private function download(string $format): ResponseInterface
    {
        $tasks = (new TaskModel())->withContext()->visibleTo($this->account())
            ->filtered($this->query('q'), $this->query('status'), $this->query('priority'))
            ->orderBy('ptms_tasks.project_id')->orderBy('ptms_tasks.id')->findAll(self::MAX_ROWS + 1);
        if (count($tasks) > self::MAX_ROWS) {
            return redirect()->to(site_url('tasks'), 303)->with('error', 'Narrow your task filters before exporting more than 5,000 tasks.');
        }

        $rows = array_map(static fn(array $task): array => [
            $task['project_title'],
            $task['title'],
            $format === 'pdf' ? str_replace('→', '->', Deadline::label($task)) : Deadline::label($task),
            TaskModel::PRIORITIES[$task['priority']],
            $task['assignee_name'] ?? '',
            $task['due_date'] ?? '',
        ], $tasks);
        $export = new ReportExport();
        $file = $format === 'pdf' ? $export->pdf($rows) : $export->xlsx($rows);

        return $this->response->download('ptms-tasks-' . date('Y-m-d') . '.' . $format, $file, true)->noCache();
    }
}
