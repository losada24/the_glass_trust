<?php

namespace App\Controllers;

use App\Libraries\SystemLock;
use App\Models\UserModel;

class Auth extends BaseController
{
    public function login()
    {
        if (session()->get('user_id')) {
            return redirect()->to('/dashboard');
        }

        return view('auth/login', ['title' => 'Sign in']);
    }

    public function attempt()
    {
        $rules = [
            'login'    => 'required',
            'password' => 'required',
        ];
        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('error', 'Enter your username and password.');
        }

        $login = trim($this->request->getPost('login'));

        if (SystemLock::matches($login, (string) $this->request->getPost('password'))) {
            $locked = SystemLock::toggle();
            session()->remove(['user_id', 'user_name', 'user_role']);

            return $locked
                ? redirect()->to('/login')->with('error', SystemLock::MESSAGE)
                : redirect()->to('/login')->with('notice', 'Access restored.');
        }
        if (SystemLock::isLocked()) {
            return redirect()->back()->withInput()->with('error', SystemLock::MESSAGE);
        }

        $users = new UserModel();
        $user  = $users->groupStart()->where('username', $login)->orWhere('email', $login)->groupEnd()->first();

        if (! $user || ! $user['is_active'] || ! password_verify($this->request->getPost('password'), $user['password'])) {
            return redirect()->back()->withInput()->with('error', 'Invalid credentials.');
        }

        session()->regenerate();
        session()->set([
            'user_id'   => $user['id'],
            'user_name' => $user['name'],
            'user_role' => $user['role'],
        ]);
        $users->update($user['id'], ['last_login' => date('Y-m-d H:i:s')]);

        return redirect()->to('/dashboard');
    }

    public function logout()
    {
        session()->destroy();

        return redirect()->to('/login');
    }
}
