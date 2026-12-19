<?php

namespace App\Controllers;

use App\Libraries\SupportingDocuments;
use App\Models\DocumentModel;
use App\Models\ProjectModel;
use App\Models\TaskModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;

class Documents extends BaseController
{
    public function download(int $id): ResponseInterface
    {
        $document = (new DocumentModel())->find($id) ?? throw PageNotFoundException::forPageNotFound();
        $account = $this->account();
        $parent = $document['task_id'] === null
            ? (new ProjectModel())->visibleTo($account)->find($document['project_id'])
            : (new TaskModel())->withContext()->visibleTo($account)
                ->where('ptms_tasks.project_id', $document['project_id'])
                ->where('ptms_tasks.id', $document['task_id'])->first();

        if ($parent === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $path = SupportingDocuments::path($document['stored_name']);
        if (!is_file($path) || !is_readable($path)) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $this->response->download($path, null)
            ->setFileName($document['original_name'])->noCache();
    }
}
