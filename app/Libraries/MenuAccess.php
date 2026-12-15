<?php

namespace App\Libraries;

use App\Controllers\Dashboard;
use App\Models\UserModel;

/**
 * Per-user access to the sidebar sections. Admins see everything; every other user sees Home plus the
 * sections ticked in Users → Menu access (a user saved before this existed, with nothing stored, sees all).
 * The same list hides the links and blocks the pages (see AuthFilter).
 */
class MenuAccess
{
    /** Always available to every signed-in user. */
    public const ALWAYS = ['home'];

    /** Only admins, whatever their menu access says. */
    public const ADMIN_ONLY = ['logs'];

    private static ?array $cache = null;

    /** Sections that can be switched on or off per user (everything except Home). */
    public static function options(): array
    {
        return array_diff_key(Dashboard::MENU, array_flip(array_merge(self::ALWAYS, self::ADMIN_ONLY)));
    }

    /** Slugs stored for a user row (null = all). */
    public static function decode(?string $json): ?array
    {
        if ($json === null || $json === '') {
            return null;
        }
        $list = json_decode($json, true);

        return is_array($list) ? array_values(array_intersect($list, array_keys(self::options()))) : null;
    }

    public static function encode(array $slugs): string
    {
        return json_encode(array_values(array_intersect(array_keys(self::options()), $slugs)));
    }

    /** Slugs the signed-in user may open. */
    public static function allowed(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        $all = array_keys(Dashboard::MENU);
        if (session('user_role') === 'admin') {
            return self::$cache = $all;
        }
        $all = array_values(array_diff($all, self::ADMIN_ONLY));
        $row  = (new UserModel())->select('menu_access')->find((int) session('user_id'));
        $list = self::decode($row['menu_access'] ?? null);

        return self::$cache = $list === null ? $all : array_merge(self::ALWAYS, $list);
    }

    public static function can(string ...$slugs): bool
    {
        return array_intersect($slugs, self::allowed()) !== [];
    }

    /**
     * Sections a URL belongs to (any one of them grants access), or [] when it is not a menu page
     * (search, notifications, account…).
     */
    public static function sectionsFor(string $path): array
    {
        $path = trim($path, '/');
        if ($path === 'quotes/new') {
            return ['new-quote'];
        }
        if (preg_match('#^clients/\d+/prices$#', $path)) {
            return ['clients', 'quotes', 'new-quote'];   // the quote form loads the client's prices
        }
        // Printouts that Process Orders opens too.
        if (preg_match('#^quotes/\d+/cutlist$#', $path)) {
            return ['quotes', 'new-quote', 'orders', 'process'];
        }
        if (preg_match('#^orders/\d+/delivery$#', $path)) {
            return ['orders', 'process'];
        }
        $first = explode('/', $path)[0];
        if ($first === 'quotes') {
            return ['quotes', 'new-quote'];   // saving a new quote posts to /quotes
        }
        foreach (Dashboard::MENU as $slug => [, , $menuPath]) {
            if ($slug !== 'home' && $first === explode('/', $menuPath)[0]) {
                return [$slug];
            }
        }

        return [];
    }
}
