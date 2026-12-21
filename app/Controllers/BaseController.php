<?php

namespace App\Controllers;

use App\Libraries\AccountSession;
use CodeIgniter\Controller;
use CodeIgniter\HTTP\ResponseInterface;

abstract class BaseController extends Controller
{
    protected $helpers = ['form', 'url'];

    protected function account(): array
    {
        return AccountSession::current() ?? throw new \LogicException('This route requires an account.');
    }

    protected function page(string $view, array $data = [], int $status = 200): ResponseInterface
    {
        $data += ['account' => AccountSession::current()];

        return $this->response->noCache()->setStatusCode($status)
            ->setBody(view('layout', $data + ['content' => view($view, $data)]));
    }

    protected function input(string $field, bool $trim = true): string
    {
        $value = $this->request->getPost($field);

        return is_string($value) ? ($trim ? trim($value) : $value) : '';
    }

    protected function query(string $field, int $limit = 100): string
    {
        $value = $this->request->getGet($field);

        return is_string($value) ? mb_substr(trim($value), 0, $limit) : '';
    }

    protected function validationErrors(array $data, array $rules): array
    {
        $validation = service('validation', null, false);
        $validation->setRules($rules);

        return $validation->run($data) ? [] : $validation->getErrors();
    }

    protected function nextPage(string $path, string $message): ResponseInterface
    {
        return redirect()->to(site_url($path), 303)->with('success', $message);
    }

    protected function completedProject(int $id): ResponseInterface
    {
        return redirect()->to(site_url('projects/' . $id), 303)
            ->with('error', 'Editing and adding tasks are locked for this completed project.');
    }

    protected function overdueProject(int $id): ResponseInterface
    {
        return redirect()->to(site_url('projects/' . $id), 303)
            ->with('error', 'This project is overdue. Ask an administrator to extend its due date.');
    }
}
