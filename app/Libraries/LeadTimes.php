<?php

namespace App\Libraries;

/**
 * Settings → Lead times: how long an order has to be ready from the moment it becomes an order
 * (regular orders and Super Rush), when the "due soon" alert goes out, and who gets the alerts by email.
 */
class LeadTimes
{
    public const UNITS = ['hours' => 'hours', 'days' => 'days', 'weeks' => 'weeks'];
    private const SECONDS = ['hours' => 3600, 'days' => 86400, 'weeks' => 604800];

    /** key => [label, default value, default unit]. */
    public const FIELDS = [
        'lead_regular'      => ['Regular orders', 3, 'weeks'],
        'lead_rush'         => ['Super Rush orders', 48, 'hours'],
        'lead_regular_warn' => ['Warn regular orders before the deadline', 3, 'days'],
        'lead_rush_warn'    => ['Warn Super Rush orders before the deadline', 12, 'hours'],
    ];

    /** Saved value and unit of a lead time field (the default when it was never saved). */
    public static function get(string $key): array
    {
        helper('branding');
        [, $defV, $defU] = self::FIELDS[$key];
        $v = (string) gt_setting($key . '_value', '');
        $u = (string) gt_setting($key . '_unit', '');

        return [is_numeric($v) && (float) $v > 0 ? (float) $v : (float) $defV, isset(self::UNITS[$u]) ? $u : $defU];
    }

    public static function seconds(string $key): int
    {
        [$v, $u] = self::get($key);

        return (int) round($v * self::SECONDS[$u]);
    }

    /** "3 weeks", "48 hours", "1 day". */
    public static function label(string $key): string
    {
        [$v, $u] = self::get($key);
        $n = rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');

        return $n . ' ' . ((float) $v === 1.0 ? rtrim($u, 's') : $u);
    }

    /** Short form for tags: "48 h", "3 wk", "5 d". */
    public static function short(string $key): string
    {
        [$v, $u] = self::get($key);

        return rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.') . ' ' . ['hours' => 'h', 'days' => 'd', 'weeks' => 'wk'][$u];
    }

    /**
     * When an order is due (timestamp): its order date + its own production time in days when the quote / order has one,
     * else the lead time of its kind.
     */
    public static function due(?string $orderCreated, bool $rush, $productionDays = null): ?int
    {
        $t = $orderCreated ? strtotime($orderCreated) : false;
        if (! $t) {
            return null;
        }
        $days = (int) $productionDays;

        return $t + ($days > 0 ? $days * 86400 : self::seconds($rush ? 'lead_rush' : 'lead_regular'));
    }

    /** The lead time used by an order: "10 days (custom)" or the default of its kind ("3 weeks"). */
    public static function labelFor(bool $rush, $productionDays = null): string
    {
        $days = (int) $productionDays;

        return $days > 0 ? $days . ' day' . ($days === 1 ? '' : 's') . ' (custom)' : self::label($rush ? 'lead_rush' : 'lead_regular');
    }

    /** Production days typed in a form: null when empty, false when not a whole number from 1 to 365. */
    public static function cleanDays($v)
    {
        $v = trim((string) $v);
        if ($v === '') {
            return null;
        }

        return ctype_digit($v) && (int) $v >= 1 && (int) $v <= 365 ? (int) $v : false;
    }

    /** "ok", "soon" (inside the warning window) or "late". */
    public static function state(?int $due, bool $rush): string
    {
        if (! $due) {
            return 'ok';
        }
        $left = $due - time();

        return $left <= 0 ? 'late' : ($left <= self::seconds($rush ? 'lead_rush_warn' : 'lead_regular_warn') ? 'soon' : 'ok');
    }

    /** Time left (or overdue) in words: "3 d 4 h", "20 h", "35 min". */
    public static function left(int $due): string
    {
        $s = abs($due - time());
        if ($s >= 172800) {
            $d = intdiv($s, 86400);
            $h = intdiv($s % 86400, 3600);

            return $d . ' d' . ($h ? ' ' . $h . ' h' : '');
        }
        if ($s >= 3600) {
            return intdiv($s, 3600) . ' h';
        }

        return max(1, intdiv($s, 60)) . ' min';
    }

    /** "due Oct 26, 3:00 pm · 20 h left" (or "· overdue 5 h"). */
    public static function when(?int $due): string
    {
        if (! $due) {
            return '';
        }

        return 'due ' . date('M j, g:i a', $due) . ' · ' . ($due > time() ? self::left($due) . ' left' : 'overdue ' . self::left($due));
    }

    /** Email alerts: on unless turned off; sent to the alert addresses, else the company email ("" = no email). */
    public static function emailTo(): string
    {
        helper('branding');
        if ((string) gt_setting('alert_email_on', '1') !== '1') {
            return '';
        }
        $to = trim((string) gt_setting('alert_email', ''));
        $to = $to !== '' ? $to : trim((string) gt_setting('company_email', ''));
        // One or more addresses, comma separated.
        $ok = array_filter(array_map('trim', explode(',', $to)), static fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL));

        return implode(', ', $ok);
    }
}
