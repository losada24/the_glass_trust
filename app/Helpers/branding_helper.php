<?php

use App\Models\SettingModel;

if (! function_exists('gt_setting')) {
    /** Reads a value from app_settings (cached per request). */
    function gt_setting(string $key, ?string $default = null): ?string
    {
        static $all = null;
        if ($all === null) {
            try {
                $all = (new SettingModel())->allKeyed();
            } catch (\Throwable $e) {
                $all = [];
            }
        }

        return $all[$key] ?? $default;
    }
}

if (! function_exists('gt_low_stock')) {
    /** Sheets at or below their min-alert threshold (cached per request). */
    function gt_low_stock(): array
    {
        static $rows = null;
        if ($rows === null) {
            try {
                $rows = (new \App\Models\SheetModel())->lowStock();
            } catch (\Throwable $e) {
                $rows = [];
            }
        }

        return $rows;
    }
}

if (! function_exists('gt_notifications')) {
    /** Unread notifications of the signed-in user (dealers get the ones about their own orders). */
    function gt_notifications(): array
    {
        static $rows = null;
        if ($rows === null) {
            try {
                $notes = new \App\Models\NotificationModel();
                if (in_array(session('user_role'), ['admin', 'user'], true)) {
                    $notes->deadlineCheck(); // order deadlines (Settings → Lead times)
                }
                $rows = session('user_id') ? $notes->unreadFor((int) session('user_id')) : [];
            } catch (\Throwable $e) {
                $rows = [];
            }
        }

        return $rows;
    }
}

if (! function_exists('gt_mail_configured')) {
    /** True when Settings → Email has a server, port and sender (the "Send by email" buttons depend on it). */
    function gt_mail_configured(): bool
    {
        static $ok = null;
        if ($ok === null) {
            try {
                $ok = \App\Libraries\Mailer::configured();
            } catch (\Throwable $e) {
                $ok = false;
            }
        }

        return $ok;
    }
}

if (! function_exists('gt_mail_button')) {
    /**
     * "Send by email" button. Disabled (with a hint) until Settings → Email is configured.
     *
     * @param array{action:string,to?:string,cc?:string,subject?:string,message?:string,title?:string,id?:string} $d
     */
    function gt_mail_button(array $d, string $class = 'btn btn-sm btn-outline-secondary', string $label = ''): string
    {
        $icon = '<i class="bi bi-envelope' . ($label !== '' ? ' me-1' : '') . '"></i>' . esc($label);

        if (! gt_mail_configured()) {
            return '<span class="d-inline-block" title="Set up email in Settings → Email to enable this">'
                . '<button type="button" class="' . esc($class, 'attr') . ' gt-mail-btn is-off"' . (isset($d['id']) ? ' id="' . esc($d['id'], 'attr') . '"' : '') . ' disabled>' . $icon . '</button></span>';
        }

        $attrs = '';
        foreach (['action', 'to', 'cc', 'subject', 'message', 'title'] as $k) {
            $attrs .= ' data-' . $k . '="' . esc((string) ($d[$k] ?? ''), 'attr') . '"';
        }

        return '<button type="button" class="' . esc($class, 'attr') . ' gt-mail-btn" data-gt-mail' . $attrs
            . (isset($d['id']) ? ' id="' . esc($d['id'], 'attr') . '"' : '') . ' title="Send by email">' . $icon . '</button>';
    }
}

if (! function_exists('gt_asset')) {
    /** Public URL of a branding image, with ?v=mtime to bust the cache when it changes. */
    function gt_asset(string $key): string
    {
        $path = gt_setting($key, '');
        $full = FCPATH . $path;
        $v    = is_file($full) ? filemtime($full) : 0;

        return base_url($path) . '?v=' . $v;
    }
}

if (! function_exists('gt_favicon_tag')) {
    /** The <link rel="icon"> for pages that don't use the layout (print tabs, labels), so they keep the Glass Trust icon. */
    function gt_favicon_tag(): string
    {
        return '<link rel="icon" href="' . esc(gt_asset('favicon'), 'attr') . '">';
    }
}
