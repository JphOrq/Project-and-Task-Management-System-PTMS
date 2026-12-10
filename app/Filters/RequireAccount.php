<?php

namespace App\Filters;

use App\Libraries\AccountSession;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class RequireAccount implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $account = AccountSession::current();
        if ($account === null) {
            return redirect()->to(site_url('login'))->with('error', 'Sign in to continue.');
        }
        if ($arguments !== null && !in_array($account['role'], $arguments, true)) {
            return service('response')->setStatusCode(403)->setBody('You do not have permission to access this page.');
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return $response->noCache();
    }
}
