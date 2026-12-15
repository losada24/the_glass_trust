<?php

namespace App\Filters;

use App\Controllers\Dashboard;
use App\Libraries\MenuAccess;
use App\Libraries\SystemLock;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class AuthFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if (SystemLock::isLocked() && session()->get('user_id')) {
            session()->remove(['user_id', 'user_name', 'user_role']);

            return redirect()->to('/login');
        }

        if (! session()->get('user_id')) {
            return redirect()->to('/login');
        }

        // Sections switched off for this user (Users → Menu access).
        $sections = MenuAccess::sectionsFor($request->getUri()->getRoutePath());
        if ($sections && ! MenuAccess::can(...$sections)) {
            $name = Dashboard::MENU[$sections[0]][0];
            if ($request->isAJAX() || str_contains($request->getHeaderLine('Accept'), 'application/json')) {
                return service('response')->setStatusCode(403)->setJSON(['ok' => false, 'error' => "You don't have access to {$name}."]);
            }

            return redirect()->to('/dashboard')->with('errors', ["You don't have access to {$name}. Ask an admin to enable it for you."]);
        }
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}
