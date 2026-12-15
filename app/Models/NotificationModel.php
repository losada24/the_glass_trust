<?php

namespace App\Models;

use CodeIgniter\Model;

/** In-app notifications shown under the bell in the top bar (one row per recipient). */
class NotificationModel extends Model
{
    protected $table         = 'notifications';
    protected $primaryKey    = 'id';
    protected $useTimestamps = true;
    protected $allowedFields = ['user_id', 'type', 'title', 'body', 'url', 'quote_id', 'read_at', 'dismissed_at', 'due_at'];

    /** Types that stay under the bell until the quote is passed to order / the order is ready (opening or "Mark all as read" keeps them). */
    public const STICKY = ['production_request', 'rush_soon', 'rush_overdue', 'order_soon', 'order_overdue'];

    /** Super Rush notices: a new order, due soon, overdue. */
    public const RUSH_TYPES = ['rush_new', 'rush_soon', 'rush_overdue'];
    /** Regular order notices: due soon, overdue. */
    public const ORDER_TYPES = ['order_soon', 'order_overdue'];
    /** An overdue order is reminded again every this many hours until it is ready. */
    public const REMIND_HOURS = 24;

    /** True once the migration that adds dismissed_at / due_at ran (until then deleting works as "mark read"). */
    public function canDismiss(): bool
    {
        static $ok = null;

        return $ok ??= $this->db->fieldExists('dismissed_at', $this->table) && $this->db->fieldExists('due_at', $this->table);
    }

    /**
     * Removes notifications from a user's bell (the × of one row, or "Clear all" with no ids), sticky ones included.
     * A deleted deadline notice stays deleted: the deadline check does not send that user the same notice again
     * (nor the daily "Still overdue" reminder) for that order unless its stage or its due date changes.
     */
    public function dismiss(int $userId, ?array $ids = null): int
    {
        $q = $this->where('user_id', $userId)->where('read_at', null);
        if ($ids !== null) {
            if (! $ids) {
                return 0;
            }
            $q->whereIn('id', array_map('intval', $ids));
        }
        $now = date('Y-m-d H:i:s');
        $q->set('read_at', $now);
        if ($this->canDismiss()) {
            $q->set('dismissed_at', $now);
        }
        $q->update();

        return $this->db->affectedRows();
    }

    /** Users who deleted this deadline notice (same order, same stage, same due date): they are not sent it again. */
    private function dismissedBy(int $quoteId, string $stage, int $due): array
    {
        if (! $this->canDismiss()) {
            return [];
        }
        $rows = $this->db->table($this->table)->select('user_id')->distinct()
            ->where('quote_id', $quoteId)->where('type', $stage)->where('dismissed_at IS NOT NULL', null, false)
            ->groupStart()->where('due_at', date('Y-m-d H:i:s', $due))->orWhere('due_at', null)->groupEnd()
            ->get()->getResultArray();

        return array_map('intval', array_column($rows, 'user_id'));
    }

    /** Kept for older callers: the deadline check covers Super Rush and regular orders. */
    public function rushCheck(): void
    {
        $this->deadlineCheck();
    }

    /**
     * Lead times (Settings → Lead times): an order has to be ready within its lead time from the moment it becomes an order
     * (regular 3 weeks, Super Rush 48 hours by default). Checked when staff load a page or the bell refreshes (at most every
     * 2 minutes): staff hear when a Super Rush order comes in, when any order enters its warning window and when it is overdue,
     * and again every day while it stays overdue. New notices also go out by email when email alerts are on.
     * Once the order is ready, delivered or cancelled its notices are closed.
     */
    public function deadlineCheck(): void
    {
        $cache = \Config\Services::cache();
        if ($cache->get('gt_deadline_check')) {
            return;
        }
        $cache->save('gt_deadline_check', 1, 120);
        $now   = date('Y-m-d H:i:s');
        $types = array_merge(self::RUSH_TYPES, self::ORDER_TYPES);

        // Orders no longer pending: their deadline notices are closed.
        $doneQuotes = array_map('intval', array_column($this->db->table('notifications n')->select('n.quote_id')->distinct()
            ->join('orders o', 'o.quote_id = n.quote_id')
            ->whereIn('n.type', $types)->where('n.read_at', null)->whereNotIn('o.status', ['new', 'in_production'])
            ->get()->getResultArray(), 'quote_id'));
        if ($doneQuotes) {
            $this->whereIn('quote_id', $doneQuotes)->whereIn('type', $types)->where('read_at', null)->set('read_at', $now)->update();
        }

        $rows = $this->db->table('orders')
            ->select('orders.id, orders.order_number, orders.status, orders.created_at, quotes.id AS quote_id, quotes.po_number, quotes.project_name, quotes.super_rush, quotes.production_days')
            ->join('quotes', 'quotes.id = orders.quote_id')
            ->whereIn('orders.status', ['new', 'in_production'])
            ->get()->getResultArray();
        $mail = [];
        foreach ($rows as $o) {
            $rush = (int) ($o['super_rush'] ?? 0) === 1;
            $due  = \App\Libraries\LeadTimes::due($o['created_at'], $rush, $o['production_days'] ?? null);
            if (! $due) {
                continue;
            }
            $state  = \App\Libraries\LeadTimes::state($due, $rush);
            $family = $rush ? self::RUSH_TYPES : self::ORDER_TYPES;
            $stage  = match (true) {
                $state === 'late' => $rush ? 'rush_overdue' : 'order_overdue',
                $state === 'soon' => $rush ? 'rush_soon' : 'order_soon',
                $rush             => 'rush_new',
                default           => null, // a regular order inside its lead time needs no notice
            };
            if ($stage === null) {
                continue;
            }
            // Only the latest stage is sent, once (an order already late when this runs gets only the overdue notice);
            // an overdue order is reminded again every REMIND_HOURS.
            $later = array_slice($family, array_search($stage, $family, true));
            $last  = $this->where('quote_id', $o['quote_id'])->whereIn('type', $later)->orderBy('id', 'DESC')->first();
            $remind = $last && $state === 'late' && $last['type'] === $stage && strtotime((string) $last['created_at']) <= time() - self::REMIND_HOURS * 3600;
            if ($last && ! $remind) {
                continue;
            }
            $when  = date('M j, g:i A', $due);
            $lead  = \App\Libraries\LeadTimes::labelFor($rush, $o['production_days'] ?? null);
            $kind  = $rush ? 'Super Rush' : 'Order';
            $what  = $o['order_number'] . ' · PO ' . $o['po_number'] . ($o['project_name'] ? ' · ' . $o['project_name'] : '');
            [$title, $body] = match ($state) {
                'late'  => [($remind ? 'Still overdue: ' : "{$kind} overdue: ") . $o['order_number'], "{$what}. Was due {$when} ({$lead}), " . \App\Libraries\LeadTimes::left($due) . ' ago, and is not ready yet.'],
                'soon'  => ["{$kind} due in " . \App\Libraries\LeadTimes::left($due) . ": {$o['order_number']}", "{$what}. Must be ready by {$when}."],
                default => ["Super Rush order {$o['order_number']}", "{$what}. Must be ready by {$when} ({$lead})."],
            };
            // The earlier notices are replaced by the new one.
            $this->where('quote_id', $o['quote_id'])->whereIn('type', $family)->where('read_at', null)->set('read_at', $now)->update();
            $url = 'process-orders?po=' . rawurlencode((string) $o['po_number']);
            $note = ['type' => $stage, 'title' => $title, 'body' => $body, 'url' => $url, 'quote_id' => $o['quote_id']];
            if ($this->canDismiss()) {
                $note['due_at'] = date('Y-m-d H:i:s', $due);
            }
            // Staff who deleted this notice do not get it again; if all of them did, nothing is sent (no email either).
            if (! $this->toStaff($note, $this->dismissedBy((int) $o['quote_id'], $stage, $due))) {
                continue;
            }
            $mail[] = ['state' => $state === 'ok' ? 'new' : $state, 'tag' => $state === 'late' ? 'OVERDUE' : ($state === 'soon' ? 'DUE SOON' : 'SUPER RUSH'), 'title' => $title, 'body' => $body, 'url' => $url];
        }
        if ($mail) {
            usort($mail, static fn ($a, $b) => array_search($a['state'], ['late', 'soon', 'new'], true) <=> array_search($b['state'], ['late', 'soon', 'new'], true));
            $late = count(array_filter($mail, static fn ($m) => $m['state'] === 'late'));
            self::mailAlerts(
                ($late ? "{$late} overdue order" . ($late === 1 ? '' : 's') . ' · ' : '') . 'Order deadlines',
                'Order deadlines',
                'These orders need attention. Open one to see it in Process Orders.',
                $mail
            );
        }
    }

    /**
     * Emails the alerts to the address of Settings → Lead times (else the company email), when email is configured and
     * the alerts are on. Never fails the page: a mail error is only logged.
     *
     * @param list<array{state:string,tag:string,title:string,body:string,url:string}> $rows
     */
    public static function mailAlerts(string $subject, string $heading, string $intro, array $rows): void
    {
        try {
            $to = \App\Libraries\LeadTimes::emailTo();
            if ($to === '' || ! \App\Libraries\Mailer::configured()) {
                return;
            }
            $rows = array_map(static fn ($r) => $r + ['link' => site_url($r['url'])], $rows);
            $res  = (new \App\Libraries\Mailer())->send([
                'to' => $to, 'subject' => $subject . ' · ' . gt_setting('app_name', 'Glass Trust'),
                'view' => 'emails/order_alerts', 'data' => ['heading' => $heading, 'intro' => $intro, 'rows' => $rows],
            ]);
            if (! $res['ok']) {
                log_message('error', 'Order alert email failed: ' . $res['error']);
            }
        } catch (\Throwable $e) {
            log_message('error', 'Order alert email failed: ' . $e->getMessage());
        }
    }

    /** Bell icon of each level: [inline style of the icon circle, Bootstrap icon]. */
    public const LEVEL_ICONS = [
        'rush' => ['background:#fde4e1;color:#c0392b', 'bi-lightning-charge-fill'],
        'late' => ['background:#fde4e1;color:#c0392b', 'bi-alarm-fill'],
        'soon' => ['background:#fef3c7;color:#b45309', 'bi-alarm'],
        'api'  => ['background:#e3f2f8;color:#1a8bb0', 'bi-cloud-arrow-down-fill'],
        'info' => ['', 'bi-send-check-fill'],
    ];

    /** How the bell shows a notification type: "rush" (red lightning), "late" (red alarm), "soon" (amber alarm), "api" (new API order) or "info". */
    public static function level(string $type, string $body = ''): string
    {
        return match (true) {
            in_array($type, self::RUSH_TYPES, true) => 'rush',
            $type === 'order_overdue'                => 'late',
            $type === 'order_soon'                   => 'soon',
            $type === 'api_order', $type === 'production_request' && str_contains($body, 'API') => 'api',
            default                                  => 'info',
        };
    }

    /** Sends the same notification to every active admin and user (dealers never get them), except $skip. Returns how many got it. */
    public function toStaff(array $n, array $skip = []): int
    {
        $staff = (new UserModel())->select('id')->whereIn('role', ['admin', 'user'])->where('is_active', 1)->findAll();
        $sent  = 0;
        foreach ($staff as $u) {
            if (in_array((int) $u['id'], $skip, true)) {
                continue;
            }
            $this->insert($n + ['user_id' => $u['id']]);
            $sent++;
        }

        return $sent;
    }

    /** Sends the same notification to every active dealer of a client (the dealers who work for that customer). */
    public function toDealers(int $clientId, array $n): int
    {
        $dealers = (new UserModel())->select('id')->where(['role' => 'dealer', 'client_id' => $clientId, 'is_active' => 1])->findAll();
        foreach ($dealers as $u) {
            $this->insert($n + ['user_id' => $u['id']]);
        }

        return count($dealers);
    }

    /** Unread notifications for a user, newest first. */
    public function unreadFor(int $userId, int $limit = 20): array
    {
        return $this->where('user_id', $userId)->where('read_at', null)->orderBy('id', 'DESC')->findAll($limit);
    }

    /** Marks read every unread notification about a quote (once someone acted on it). */
    public function closeForQuote(int $quoteId, string $type): void
    {
        $this->where('quote_id', $quoteId)->where('type', $type)->where('read_at', null)->set('read_at', date('Y-m-d H:i:s'))->update();
    }
}
