<?php

namespace App\Models;

use CodeIgniter\Model;

class UserModel extends Model
{
    public const ROLES = ['admin' => 'Admin', 'user' => 'User', 'factory' => 'Factory Point', 'dealer' => 'Dealer'];

    /** Dealer logos live here (public, so they can be shown on pages and documents). */
    public const LOGO_DIR = 'uploads/dealers';

    /**
     * The original "admin" account. It can never be deleted, deactivated or lose the admin role
     * (also enforced by database triggers, see migration ProtectOriginalAdmin). Its details and password can still change.
     */
    public const PROTECTED_ID = 1;

    public static function isProtected(int $id): bool
    {
        return $id === self::PROTECTED_ID;
    }

    protected $table         = 'users';
    protected $primaryKey    = 'id';
    protected $useTimestamps = true;
    protected $allowedFields = ['name', 'username', 'email', 'phone', 'company', 'address', 'password', 'role', 'is_active', 'last_login', 'client_id', 'logo', 'menu_access'];

    /** Users with the name and company of the client a dealer is linked to. */
    public function listing(): array
    {
        return $this->select('users.*, clients.name AS client_name, clients.company AS client_company')
            ->join('clients', 'clients.id = users.client_id', 'left')
            ->orderBy('users.name')
            ->findAll();
    }
}
