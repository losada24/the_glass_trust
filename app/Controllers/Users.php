<?php

namespace App\Controllers;

use App\Libraries\MenuAccess;
use App\Models\ClientModel;
use App\Models\UserModel;

class Users extends BaseController
{
    private UserModel $users;

    public function __construct()
    {
        $this->users = new UserModel();
    }

    public function index()
    {
        return view('users/index', [
            'active'  => 'users',
            'title'   => 'Users',
            'users'   => $this->users->listing(),
            'clients' => (new ClientModel())->select('id, name, company, is_active')->orderBy('name')->findAll(),
            'errorsInModal' => true,
        ]);
    }

    /** Printable ID badges (credit-card size): one user, or every active user. Passwords are never printed. */
    public function badge(?int $id = null)
    {
        $users = $this->users->listing();
        $users = array_values(array_filter($users, static fn ($u) => $id !== null ? (int) $u['id'] === $id : (int) $u['is_active'] === 1));
        if (! $users) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        return view('users/badge', ['users' => $users]);
    }

    /**
     * Printable account sheet to hand to the user: their data, how to sign in and the sections they can open.
     * Passwords are stored encrypted, so one is printed only right after it was set here (kept in the session
     * for 15 minutes and printed once).
     */
    public function info(int $id)
    {
        $user = array_values(array_filter($this->users->listing(), static fn ($u) => (int) $u['id'] === $id))[0]
            ?? throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        $pw = session('user_pw');
        $password = null;
        if (is_array($pw) && (int) $pw['id'] === $id && time() - (int) $pw['at'] < 900) {
            $password = (string) $pw['pw'];
            session()->remove('user_pw');
        }
        $menu    = MenuAccess::decode($user['menu_access']);
        $all     = \App\Controllers\Dashboard::MENU;
        $allowed = $user['role'] === 'admin' || $menu === null ? array_keys($all) : array_merge(MenuAccess::ALWAYS, $menu);

        return view('users/info', [
            'u'        => $user,
            'password' => $password,
            'sections' => array_map(static fn ($s) => $all[$s][0], array_values(array_intersect(array_keys($all), $allowed))),
        ]);
    }

    /** API access sheet of a client (dealer) user: how to sign in to the API and how to use it. */
    public function api(int $id)
    {
        $user = array_values(array_filter($this->users->listing(), static fn ($u) => (int) $u['id'] === $id))[0]
            ?? throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        if ($user['role'] !== 'dealer') {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }
        // A password just set can be shown here too (it is not used up, so the account sheet can still print it).
        $pw       = session('user_pw');
        $password = is_array($pw) && (int) $pw['id'] === $id && time() - (int) $pw['at'] < 900 ? (string) $pw['pw'] : null;

        return view('users/api', ['u' => $user, 'password' => $password]);
    }

    /** Remembers a password just set, so the account sheet can print it once. */
    private function rememberPassword(int $id, string $password): void
    {
        session()->set('user_pw', ['id' => $id, 'pw' => $password, 'at' => time()]);
        session()->setFlashdata('user_pw_ready', $id);
    }

    public function create()
    {
        $rules = $this->rules(null, 'required|min_length[6]', 'required');
        if (! $this->validate($rules)) {
            return redirect()->to('/users')->withInput()->with('errors', $this->validator->getErrors());
        }
        if ($taken = $this->usernameTaken(null)) {
            return redirect()->to('/users')->withInput()->with('errors', ['username' => $taken]);
        }

        $role = $this->request->getPost('role');
        $id   = $this->users->insert([
            'name'      => $this->request->getPost('name'),
            'username'  => $this->request->getPost('username'),
            'email'     => $this->request->getPost('email'),
            'phone'     => trim((string) $this->request->getPost('phone')) ?: null,
            'company'   => trim((string) $this->request->getPost('company')) ?: null,
            'address'   => trim((string) $this->request->getPost('address')) ?: null,
            'password'  => password_hash($this->request->getPost('password'), PASSWORD_DEFAULT),
            'role'      => $role,
            'is_active' => $this->request->getPost('is_active') ? 1 : 0,
            'client_id' => $role === 'dealer' ? (int) $this->request->getPost('client_id') : null,
            'menu_access' => $this->menuAccess($role),
        ]);
        if ($role === 'dealer') {
            $this->saveLogo((int) $id, null);
        }
        $this->rememberPassword((int) $id, (string) $this->request->getPost('password'));

        return redirect()->to('/users')->with('success', 'User created.');
    }

    public function update(int $id)
    {
        $user = $this->users->find($id) ?? throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();

        // Users cannot change their own role or deactivate themselves; the original admin always stays an active admin.
        $isSelf = (int) session('user_id') === $id || UserModel::isProtected($id);
        if (UserModel::isProtected($id)) {
            // The original admin's username never changes: a posted one is ignored.
            $this->request->setGlobal('post', array_merge($this->request->getPost(), ['username' => $user['username']]));
        }
        $role  = $isSelf ? $user['role'] : (string) $this->request->getPost('role');
        $rules = $this->rules($id, 'permit_empty|min_length[6]', 'permit_empty', $role);
        if (! $this->validate($rules)) {
            return redirect()->to('/users')->withInput()->with('errors', $this->validator->getErrors());
        }
        if ($taken = $this->usernameTaken($id)) {
            return redirect()->to('/users')->withInput()->with('errors', ['username' => $taken]);
        }
        // The original admin's password changes only with its current password.
        if (UserModel::isProtected($id) && $this->request->getPost('password')
            && ! password_verify((string) $this->request->getPost('current_password'), (string) $user['password'])) {
            return redirect()->to('/users')->withInput()->with('errors', ['current_password' => 'To change the original admin password, enter its current password correctly.']);
        }

        $data = [
            'name'      => $this->request->getPost('name'),
            'username'  => $this->request->getPost('username'),
            'email'     => $this->request->getPost('email'),
            'phone'     => trim((string) $this->request->getPost('phone')) ?: null,
            'company'   => trim((string) $this->request->getPost('company')) ?: null,
            'address'   => trim((string) $this->request->getPost('address')) ?: null,
            'role'      => $role,
            'is_active' => $isSelf ? 1 : ($this->request->getPost('is_active') ? 1 : 0),
            'client_id' => $role === 'dealer' ? (int) $this->request->getPost('client_id') : null,
            // Admins see everything; a user cannot change their own access.
            'menu_access' => $isSelf ? $user['menu_access'] : $this->menuAccess($role),
        ];
        if ($this->request->getPost('password')) {
            $data['password'] = password_hash($this->request->getPost('password'), PASSWORD_DEFAULT);
            $this->rememberPassword($id, (string) $this->request->getPost('password'));
        }
        $this->users->update($id, $data);

        if ($role === 'dealer') {
            $this->saveLogo($id, $user['logo'], (bool) $this->request->getPost('remove_logo'));
        } elseif ($user['logo']) {
            $this->saveLogo($id, $user['logo'], true);   // only dealers have a logo
        }

        if ((int) session('user_id') === $id) {
            session()->set('user_name', $data['name']);
        }

        return redirect()->to('/users')->with('success', 'User updated.');
    }

    public function delete(int $id)
    {
        if ((int) session('user_id') === $id) {
            return redirect()->to('/users')->with('errors', ['You cannot delete your own user.']);
        }
        if (UserModel::isProtected($id)) {
            return redirect()->to('/users')->with('errors', ['The original admin account cannot be deleted.']);
        }
        $user = $this->users->find($id);
        $this->users->delete($id);
        if ($user && $user['logo']) {
            $this->deleteLogoFile($user['logo']);
        }

        return redirect()->to('/users')->with('success', 'User deleted.');
    }

    // ------------------------------------------------------------------ helpers

    /** Ticked sidebar sections as stored JSON (null for admins: they see everything). */
    private function menuAccess(string $role): ?string
    {
        return $role === 'admin' ? null : MenuAccess::encode((array) $this->request->getPost('menu'));
    }

    /**
     * A username is never repeated: the same letters in capitals or small letters count as the same user
     * ("Toky" = "toky"). Returns the error to show, or null when it is free.
     */
    private function usernameTaken(?int $id): ?string
    {
        $name = (string) $this->request->getPost('username');
        if (preg_match('/\s/', $name)) {
            return 'The username cannot have spaces.';
        }
        $q    = $this->users->where('LOWER(username)', mb_strtolower($name));
        if ($id) {
            $q->where('id !=', $id);
        }
        $other = $q->first();

        return $other ? "The username \"{$name}\" is already used by {$other['name']}. Choose another username." : null;
    }

    private function rules(?int $id, string $password, string $roleRule, ?string $role = null): array
    {
        $role ??= (string) $this->request->getPost('role');
        // Spaces around the username are dropped; a username has no spaces inside.
        $_POST['username'] = trim((string) $this->request->getPost('username'));
        $this->request->setGlobal('post', array_merge($this->request->getPost(), ['username' => $_POST['username']]));
        $rules = [
            'name'     => 'required|max_length[120]',
            'username' => [
                'label'  => 'Username',
                'rules'  => 'required|alpha_numeric_punct|min_length[3]|max_length[60]|is_unique[users.username' . ($id ? ",id,{$id}" : '') . ']',
                'errors' => ['is_unique' => 'That username is already used by another user. Choose another username.'],
            ],
            'email'    => 'required|valid_email|max_length[190]|is_unique[users.email' . ($id ? ",id,{$id}" : '') . ']',
            'phone'    => 'permit_empty|max_length[40]',
            'company'  => 'permit_empty|max_length[120]',
            'address'  => 'permit_empty|max_length[255]',
            'password' => $password,
            'role'     => $roleRule . '|in_list[' . implode(',', array_keys(UserModel::ROLES)) . ']',
            'logo'     => 'uploaded[logo]|max_size[logo,2048]|is_image[logo]|mime_in[logo,image/png,image/jpeg,image/webp]',
        ];
        if (! $this->request->getFile('logo') || ! $this->request->getFile('logo')->isValid()) {
            unset($rules['logo']);   // no file chosen
        }
        if ($role === 'dealer') {
            $rules['client_id'] = [
                'label'  => 'Client',
                'rules'  => 'required|is_natural_no_zero|is_not_unique[clients.id]',
                'errors' => ['required' => 'Choose the client this dealer belongs to.', 'is_not_unique' => 'The selected client does not exist.'],
            ];
        }

        return $rules;
    }

    /** Stores a newly uploaded logo (replacing the old one) or removes the current one. */
    private function saveLogo(int $id, ?string $current, bool $remove = false): void
    {
        $file = $this->request->getFile('logo');
        if ($file && $file->isValid() && ! $file->hasMoved()) {
            $name = 'dealer-' . $id . '-' . time() . '.' . $file->guessExtension();
            $file->move(FCPATH . UserModel::LOGO_DIR, $name);
            $this->users->update($id, ['logo' => UserModel::LOGO_DIR . '/' . $name]);
            if ($current) {
                $this->deleteLogoFile($current);
            }

            return;
        }
        if ($remove && $current) {
            $this->users->update($id, ['logo' => null]);
            $this->deleteLogoFile($current);
        }
    }

    private function deleteLogoFile(string $path): void
    {
        $full = FCPATH . UserModel::LOGO_DIR . '/' . basename($path);
        if (is_file($full)) {
            @unlink($full);
        }
    }
}
