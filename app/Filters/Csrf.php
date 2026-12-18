<?php

namespace App\Filters;

use CodeIgniter\Filters\CSRF as BaseCsrf;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\Security\Exceptions\SecurityException;

class Csrf extends BaseCsrf
{
    public function before(RequestInterface $request, $arguments = null)
    {
        try {
            return parent::before($request, $arguments);
        } catch (SecurityException $exception) {
            if (
                $exception->getCode() !== 403
                || !$request instanceof IncomingRequest
                || !$request->is('post')
                || $request->isAJAX()
            ) {
                throw $exception;
            }

            $form = trim($request->getPath(), '/');
            if (!in_array($form, ['login', 'register', 'forgot-password'], true)) {
                throw $exception;
            }

            // Flash only the form name, never the rejected credentials.
            return redirect()->to(site_url($form), 303)->noCache()->with('rejectedAuthForm', $form);
        }
    }
}
