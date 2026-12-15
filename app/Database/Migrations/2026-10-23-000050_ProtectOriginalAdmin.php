<?php

namespace App\Database\Migrations;

use App\Models\UserModel;
use CodeIgniter\Database\Migration;

/**
 * Database-level guard for the original admin account (users.id = UserModel::PROTECTED_ID):
 * it cannot be deleted, deactivated, lose the admin role or change id, whatever runs the query.
 * Name, email, password and the other details can still be updated.
 */
class ProtectOriginalAdmin extends Migration
{
    public function up()
    {
        $id  = UserModel::PROTECTED_ID;
        $msg = "'The original admin account is protected'";

        if ($this->db->DBDriver === 'MySQLi') {
            // MySQL / MariaDB syntax. Some shared hostings do not allow triggers; the app keeps protecting the account anyway (UserModel).
            try {
                $this->db->query('DROP TRIGGER IF EXISTS users_protect_admin_delete');
                $this->db->query('DROP TRIGGER IF EXISTS users_protect_admin_update');
                $this->db->query("CREATE TRIGGER users_protect_admin_delete BEFORE DELETE ON users FOR EACH ROW
                    BEGIN IF OLD.id = {$id} THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = {$msg}; END IF; END");
                $this->db->query("CREATE TRIGGER users_protect_admin_update BEFORE UPDATE ON users FOR EACH ROW
                    BEGIN IF OLD.id = {$id} AND (NOT (NEW.id <=> {$id}) OR NOT (NEW.role <=> 'admin') OR NOT (NEW.is_active <=> 1)) THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = {$msg}; END IF; END");
            } catch (\Throwable $e) {
                log_message('warning', 'Admin protection triggers not created: ' . $e->getMessage());
            }

            return;
        }

        $this->db->query("CREATE TRIGGER IF NOT EXISTS users_protect_admin_delete
            BEFORE DELETE ON users FOR EACH ROW WHEN OLD.id = {$id}
            BEGIN SELECT RAISE(ABORT, {$msg}); END");

        $this->db->query("CREATE TRIGGER IF NOT EXISTS users_protect_admin_update
            BEFORE UPDATE ON users FOR EACH ROW
            WHEN OLD.id = {$id} AND (NEW.id IS NOT {$id} OR NEW.role IS NOT 'admin' OR NEW.is_active IS NOT 1)
            BEGIN SELECT RAISE(ABORT, {$msg}); END");
    }

    public function down()
    {
        $this->db->query('DROP TRIGGER IF EXISTS users_protect_admin_delete');
        $this->db->query('DROP TRIGGER IF EXISTS users_protect_admin_update');
    }
}
