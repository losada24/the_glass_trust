<?php

namespace App\Filters;

use CodeIgniter\Filters\CSRF;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\Security\Exceptions\SecurityException;

/**
 * CSRF check that never shows the framework error page: a form left open too
 * long (expired token) sends the user back with a friendly message and a fresh token.
 */
class CsrfFilter extends CSRF
{
    public function before(RequestInterface $request, $arguments = null)
    {
        try {
            return parent::before($request, $arguments);
        } catch (SecurityException $e) {
            $security = service('security');
            $security->generateHash();
            $message = 'Your session expired. Please try again.';

            if ($request instanceof IncomingRequest
                && ($request->isAJAX() || str_contains($request->getHeaderLine('Accept'), 'application/json'))) {
                return service('response')->setStatusCode(403)->setJSON([
                    'ok'    => false,
                    'error' => 'Your session expired. Reload the page and try again.',
                    'csrf'  => ['name' => $security->getTokenName(), 'hash' => $security->getHash()],
                ]);
            }

            $path = trim($request->getUri()->getRoutePath(), '/');
            if ($path === 'login') {
                return redirect()->to('/login')->withInput()->with('error', $message);
            }

            return redirect()->back()->withInput()->with('errors', [$message]);
        }
    }
}
