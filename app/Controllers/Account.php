<?php

namespace App\Controllers;

use App\Models\UserModel;

/** Self-service actions for the signed-in user. */
class Account extends BaseController
{
    public function password()
    {
        $rules = [
            'current_password' => 'required',
            'new_password'     => 'required|min_length[6]|max_length[72]',
            'confirm_password' => 'required|matches[new_password]',
        ];
        if (! $this->validate($rules)) {
            return redirect()->back()->with('pw_errors', $this->validator->getErrors());
        }

        $users = new UserModel();
        $user  = $users->find(session('user_id'));

        if (! $user || ! password_verify($this->request->getPost('current_password'), $user['password'])) {
            return redirect()->back()->with('pw_errors', ['current_password' => 'Your current password is incorrect.']);
        }

        $users->update($user['id'], ['password' => password_hash($this->request->getPost('new_password'), PASSWORD_DEFAULT)]);

        return redirect()->back()->with('success', 'Your password has been changed.');
    }
}
