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
        // Background reads must not keep an unattended session signed in.
        $polling = $request->is('get') && $request->isAJAX();
        $account = AccountSession::current(!$polling) ?? AccountSession::pendingRenewal();
        if ($account === null) {
            if ($request->isAJAX()) {
                return service('response')->noCache()->setStatusCode(401)->setJSON(['error' => 'Sign in again to continue.']);
            }
            return redirect()->to(site_url('login'))->with('error', 'Sign in to continue.');
        }
        if ($arguments !== null && !in_array($account['role'], $arguments, true)) {
            return service('response')->setStatusCode(403)->setBody('You do not have permission to access this page.');
        }
        $path = trim($request->getPath(), '/');
        $allowed = ($path === 'profile/password' && ($request->is('get') || $request->is('post')))
            || ($path === 'logout' && $request->is('post'));
        if (!$allowed && AccountSession::passwordChangeRequired()) {
            $url = site_url('profile/password');
            if ($request->isAJAX()) {
                return service('response')->noCache()->setStatusCode(403)->setJSON([
                    'passwordChangeRequired' => true,
                    'url' => $url,
                    'error' => 'Change your password to continue using PTMS.',
                ]);
            }

            return redirect()->to($url, 303)->noCache();
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return $response->noCache();
    }
}
