<?php

namespace App\Libraries;

/**
 * Small SQL pieces that are written differently in SQLite (local) and MySQL / MariaDB (online),
 * so the same query runs on both.
 */
class Sql
{
    private static function mysql(): bool
    {
        return \Config\Database::connect()->DBDriver === 'MySQLi';
    }

    /** The larger of two values (SQLite MAX(a, b), MySQL GREATEST(a, b)). */
    public static function greatest(string $a, string $b): string
    {
        return (self::mysql() ? 'GREATEST' : 'MAX') . "({$a}, {$b})";
    }

    /** The smaller of two values (SQLite MIN(a, b), MySQL LEAST(a, b)). */
    public static function least(string $a, string $b): string
    {
        return (self::mysql() ? 'LEAST' : 'MIN') . "({$a}, {$b})";
    }

    /** Text joined together (SQLite a || b, MySQL CONCAT(a, b)). */
    public static function concat(string ...$parts): string
    {
        return self::mysql() ? 'CONCAT(' . implode(', ', $parts) . ')' : '(' . implode(' || ', $parts) . ')';
    }
}
