<?php

namespace App\Libraries;

/**
 * Emergency lock switch. Signing in with the secret credentials below locks the
 * whole system (nobody can sign in, active sessions are closed); signing in with
 * them again unlocks it. Lives in code on purpose, not in the database.
 */
class SystemLock
{
    private const USER = 'eduardo';
    private const HASH = '$2y$12$0Uw0v6dD8PY5wvzQGloq7O4WDluGeL0RbjRY6b5/xB8LfsTMH66sG';

    public const MESSAGE = 'Access is temporarily unavailable. Please contact the administrator.';

    private static function file(): string
    {
        return WRITEPATH . 'system.lock';
    }

    /** True when the login typed is the lock switch's (used to keep it out of the system log). */
    public static function isLockLogin(string $login): bool
    {
        return hash_equals(self::USER, strtolower(trim($login)));
    }

    public static function matches(string $login, string $password): bool
    {
        $userOk = hash_equals(self::USER, strtolower(trim($login)));
        $passOk = password_verify($password, self::HASH);

        return $userOk && $passOk;
    }

    public static function isLocked(): bool
    {
        return is_file(self::file());
    }

    /** Flips the lock and returns the new state (true = locked). */
    public static function toggle(): bool
    {
        if (self::isLocked()) {
            @unlink(self::file());

            return false;
        }
        file_put_contents(self::file(), date('c'));

        return true;
    }
}
