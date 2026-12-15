<?php

namespace App\Libraries;

use App\Models\OrderModel;
use App\Models\QuoteItemModel;
use App\Models\QuoteModel;

/**
 * PO tracking for the System Log. After every action (any request that is not a GET) the state of each open PO
 * is built again (quote, signature, order, every glass: status, box, cut pieces, racks, delivery) and compared
 * with the last one saved in po_states. Each difference becomes a po_events row with who, when, the value
 * before and after and the action that made it. Nothing has to be added in the controllers: whatever code
 * changes a PO, the change is found on the next comparison.
 *
 * A PO is compared while it is open (a quote touched in the last QUOTE_DAYS days, or an order not delivered /
 * cancelled, or changed in the last ORDER_DAYS days). Older ones keep their last state and are compared again
 * as soon as they change.
 */
class PoTracker
{
    private const QUOTE_DAYS = 180;
    private const ORDER_DAYS = 60;

    /** Kind of change => [label, icon, badge class] */
    public const KINDS = [
        'tracking'  => ['Tracking started', 'bi-flag', 'text-bg-light border'],
        'created'   => ['Created', 'bi-plus-circle', 'text-bg-primary'],
        'quote'     => ['Quote', 'bi-file-earmark-text', 'text-bg-secondary'],
        'signature' => ['Signature', 'bi-pen', 'text-bg-info'],
        'order'     => ['Order', 'bi-box-seam', 'text-bg-primary'],
        'status'    => ['Status', 'bi-arrow-repeat', 'text-bg-warning'],
        'process'   => ['Process', 'bi-gear-wide-connected', 'text-bg-dark'],
        'cut'       => ['Cut', 'bi-scissors', 'text-bg-success'],
        'rack'      => ['Rack', 'bi-bookshelf', 'text-bg-info'],
        'delivery'  => ['Delivery', 'bi-truck', 'text-bg-success'],
        'line'      => ['Line', 'bi-list-ul', 'text-bg-secondary'],
        'deleted'   => ['Deleted', 'bi-trash', 'text-bg-danger'],
    ];

    /** PO fields: key => [label, kind] */
    private const FIELDS = [
        'quote_status'  => ['Quote status', 'quote'],
        'client'        => ['Customer', 'quote'],
        'project'       => ['Project', 'quote'],
        'job_address'   => ['Job address', 'quote'],
        'lines'         => ['Lines', 'quote'],
        'total'         => ['Total', 'quote'],
        'rush'          => ['Super Rush', 'quote'],
        'days'          => ['Production days', 'quote'],
        'notes'         => ['Notes', 'quote'],
        'reference'     => ['Customer reference', 'signature'],
        'sign'          => ['Signature', 'signature'],
        'ack'           => ['Acknowledgement', 'signature'],
        'prod_request'  => ['Production request', 'process'],
        'order'         => ['Order', 'order'],
        'order_status'  => ['Order status', 'status'],
        'racks_printed' => ['Rack sheet printed', 'delivery'],
    ];

    /** Glass (line) fields: key => [label, kind] */
    private const ITEM_FIELDS = [
        'line'      => ['Line', 'line'],
        'replaces'  => ['Replacement', 'line'],
        'status'    => ['Status', 'status'],
        'box'       => ['Box', 'process'],
        'cut'       => ['Cut', 'cut'],
        'rack'      => ['Rack', 'rack'],
        'delivered' => ['Delivered', 'delivery'],
    ];

    private const BOX_STATUS = ['open' => 'Open', 'closed' => 'Closed', 'production' => 'In production', 'done' => 'Done'];

    private $db;

    /** Name of a field of a PO or of a glass, for the timeline. */
    public static function fieldLabel(?string $field): string
    {
        return self::FIELDS[$field][0] ?? self::ITEM_FIELDS[$field][0] ?? ucfirst(str_replace('_', ' ', (string) $field));
    }

    /**
     * Compares every open PO and records what changed. $who: ['id', 'name', 'role'] of the user that made the action
     * (null = not known), $action: "POST /path", $logId: the system_logs row of the action.
     * Never throws: tracking must not break the app.
     */
    public static function run(?array $who, string $action, ?int $logId = null): void
    {
        try {
            (new self())->sync($who, $action, $logId);
        } catch (\Throwable $e) {
            log_message('error', 'PO tracking: ' . $e->getMessage());
        }
    }

    public function __construct()
    {
        $this->db = \Config\Database::connect();
    }

    private function sync(?array $who, string $action, ?int $logId): void
    {
        if (! $this->db->tableExists('po_states') || ! $this->db->tableExists('po_events')) {
            return; // migration not run yet
        }
        $now = date('Y-m-d H:i:s');

        $known = [];
        foreach ($this->db->table('po_states')->select('quote_id, hash, active')->get()->getResultArray() as $r) {
            $known[(int) $r['quote_id']] = $r;
        }
        $activeIds = array_keys(array_filter($known, static fn ($r) => (int) $r['active'] === 1 && $r['hash'] !== 'deleted'));

        [$states, $window, $meta] = $this->current($activeIds);

        $firstRun = $known === [];
        $events   = [];
        $base     = [
            'created_at' => $now, 'user_id' => $who['id'] ?? null, 'user_name' => $who['name'] ?? null, 'user_role' => $who['role'] ?? null,
            'log_id' => $logId, 'action' => mb_substr($action, 0, 255),
        ];

        foreach ($states as $id => $state) {
            $json   = json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $hash   = md5($json);
            $active = $window[$id] ? 1 : 0;
            $old    = $known[$id] ?? null;
            $head   = ['quote_id' => $id, 'po_number' => $state['po'], 'order_number' => $state['f']['order'] !== '' ? $state['f']['order'] : null] + $base;

            if ($old === null) {
                try {
                    $this->db->table('po_states')->insert(['quote_id' => $id, 'po_number' => $state['po'], 'hash' => $hash, 'state' => $json, 'active' => $active, 'updated_at' => $now]);
                } catch (\Throwable $e) {
                    continue; // another request saved it first
                }
                if ($this->db->affectedRows() < 1) {
                    continue;
                }
                $isNew    = ! $firstRun && strtotime((string) $meta[$id]['created_at']) >= time() - 900;
                $events[] = $head + ['kind' => $isNew ? 'created' : 'tracking', 'message' => ($isNew ? 'Quote ' . $state['po'] . ' created' : 'Tracking started') . ' · ' . $this->summary($state)];
                continue;
            }

            if ($old['hash'] === $hash) {
                if ((int) $old['active'] !== $active) {
                    $this->db->table('po_states')->where('quote_id', $id)->update(['active' => $active]);
                }
                continue;
            }

            $prevRow = $this->db->table('po_states')->select('state')->where('quote_id', $id)->get()->getRowArray();
            $prev    = json_decode((string) ($prevRow['state'] ?? ''), true);
            // Only the request that moves the saved state forward records the change (two requests at once never log it twice).
            $this->db->table('po_states')->where('quote_id', $id)->where('hash', $old['hash'])
                ->update(['po_number' => $state['po'], 'hash' => $hash, 'state' => $json, 'active' => $active, 'updated_at' => $now]);
            if ($this->db->affectedRows() < 1) {
                continue;
            }
            if ($old['hash'] === 'deleted' || ! is_array($prev)) {
                $events[] = $head + ['kind' => 'tracking', 'message' => 'Tracking started · ' . $this->summary($state)];
                continue;
            }
            foreach ($this->diff($prev, $state) as $e) {
                $events[] = $head + $e;
            }
        }

        // Tracked POs that are gone: the quote was deleted.
        foreach (array_diff($activeIds, array_keys($states)) as $id) {
            $row  = $this->db->table('po_states')->select('state')->where('quote_id', $id)->get()->getRowArray();
            $prev = json_decode((string) ($row['state'] ?? ''), true) ?: [];
            $this->db->table('po_states')->where('quote_id', $id)->where('hash', $known[$id]['hash'])->update(['hash' => 'deleted', 'active' => 0, 'updated_at' => $now]);
            if ($this->db->affectedRows() < 1) {
                continue;
            }
            $events[] = ['quote_id' => $id, 'po_number' => $prev['po'] ?? null, 'order_number' => ($prev['f']['order'] ?? '') ?: null, 'kind' => 'deleted',
                'message' => ($prev['f']['order'] ?? '') !== '' ? 'Order and quote deleted' : 'Quote deleted'] + $base;
        }

        $cols = ['created_at', 'quote_id', 'po_number', 'order_number', 'kind', 'uid', 'field', 'old_value', 'new_value', 'message', 'user_id', 'user_name', 'user_role', 'log_id', 'action'];
        foreach (array_chunk($events, 200) as $chunk) {
            $rows = array_map(static fn ($e) => array_map(static fn ($c) => $e[$c] ?? null, array_combine($cols, $cols)), $chunk);
            $this->db->table('po_events')->insertBatch($rows);
        }
    }

    /**
     * State of every PO to compare: the open ones plus $alsoIds (tracked as open last time).
     *
     * @return array{0: array<int, array>, 1: array<int, bool>, 2: array<int, array>} states, open or not, quote rows
     */
    private function current(array $alsoIds): array
    {
        $orderSince = date('Y-m-d H:i:s', strtotime('-' . self::ORDER_DAYS . ' days'));
        $quoteSince = date('Y-m-d H:i:s', strtotime('-' . self::QUOTE_DAYS . ' days'));
        $also       = $alsoIds ? ' OR q.id IN (' . implode(',', array_map('intval', $alsoIds)) . ')' : '';

        $quotes = $this->db->query("SELECT q.*, c.name AS client_name, c.company AS client_company,
                o.id AS order_id, o.order_number, o.status AS order_status, o.signed AS order_signed, o.racks_printed_at, o.updated_at AS order_updated_at
            FROM quotes q
            LEFT JOIN clients c ON c.id = q.client_id
            LEFT JOIN orders o ON o.quote_id = q.id
            WHERE (o.id IS NOT NULL AND (o.status NOT IN ('delivered', 'cancelled') OR o.updated_at >= ?))
               OR (o.id IS NULL AND (q.updated_at >= ? OR q.created_at >= ?)){$also}", [$orderSince, $quoteSince, $quoteSince])->getResultArray();
        if (! $quotes) {
            return [[], [], []];
        }
        $ids = array_map(static fn ($q) => (int) $q['id'], $quotes);

        $items = $racks = $delivered = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $in = implode(',', $chunk);
            foreach ($this->db->query("SELECT i.id, i.quote_id, i.uid, i.position, i.mark, i.reference, i.glass_label, i.width, i.height, i.quantity, i.status, i.cut_units, i.box_id,
                        i.replaces_item_id, i.replace_reason, r.uid AS replaced_uid, b.box_number, b.status AS box_status, b.sent_at AS box_sent_at, b.is_rush AS box_rush
                    FROM quote_items i
                    LEFT JOIN production_boxes b ON b.id = i.box_id
                    LEFT JOIN quote_items r ON r.id = i.replaces_item_id
                    WHERE i.quote_id IN ({$in}) ORDER BY i.quote_id, i.position, i.id")->getResultArray() as $i) {
                $items[(int) $i['quote_id']][] = $i;
            }
            foreach ($this->db->query("SELECT p.item_id, r.code, COUNT(*) AS n FROM rack_pieces p JOIN racks r ON r.id = p.rack_id JOIN quote_items i ON i.id = p.item_id
                    WHERE i.quote_id IN ({$in}) GROUP BY p.item_id, r.code ORDER BY r.code")->getResultArray() as $r) {
                $racks[(int) $r['item_id']][] = $r['code'] . ((int) $r['n'] > 1 ? ' ×' . (int) $r['n'] : '');
            }
            foreach ($this->db->query("SELECT d.item_id, COUNT(*) AS n FROM delivered_pieces d JOIN quote_items i ON i.id = d.item_id
                    WHERE i.quote_id IN ({$in}) AND d.delivered_at IS NOT NULL GROUP BY d.item_id")->getResultArray() as $d) {
                $delivered[(int) $d['item_id']] = (int) $d['n'];
            }
        }

        $states = $window = $meta = [];
        foreach ($quotes as $q) {
            $id          = (int) $q['id'];
            $states[$id] = $this->state($q, $items[$id] ?? [], $racks, $delivered);
            $window[$id] = $q['order_id'] !== null
                ? (! in_array($q['order_status'], ['delivered', 'cancelled'], true) || (string) $q['order_updated_at'] >= $orderSince)
                : ((string) $q['updated_at'] >= $quoteSince || (string) $q['created_at'] >= $quoteSince);
            $meta[$id] = ['created_at' => $q['created_at']];
        }

        return [$states, $window, $meta];
    }

    /** The state of one PO, as text to show: ['po', 'f' => [field => value], 'i' => [uid => [field => value]]]. */
    private function state(array $q, array $lines, array $racks, array $delivered): array
    {
        $customer = $q['client_id'] ? trim((string) $q['client_name']) . (($q['client_company'] ?? '') !== '' ? ' (' . $q['client_company'] . ')' : '')
            : trim((string) $q['walkin_name']) . (($q['walkin_company'] ?? '') !== '' ? ' (' . $q['walkin_company'] . ')' : '') . ' · walk-in';

        $sign = match ((string) ($q['sign_status'] ?? 'none')) {
            'pending' => 'Link sent' . ($q['sign_sent_to'] ? ' to ' . $q['sign_sent_to'] : ''),
            'signed'  => 'Signed' . ($q['signer_name'] ? ' by ' . $q['signer_name'] : '') . ($q['signed_via'] ? ' (' . $q['signed_via'] . ')' : ''),
            default   => '',
        };

        $f = [
            'quote_status'  => QuoteModel::STATUSES[$q['status']] ?? (string) $q['status'],
            'client'        => $customer,
            'project'       => trim((string) ($q['project_name'] ?? '')),
            'job_address'   => trim((string) ($q['job_address'] ?? '')),
            'lines'         => (string) count($lines),
            'total'         => '$' . number_format((float) $q['total'], 2),
            'rush'          => (int) ($q['super_rush'] ?? 0) === 1 ? 'Yes' : 'No',
            'days'          => isset($q['production_days']) && $q['production_days'] !== null && $q['production_days'] !== '' ? (string) (int) $q['production_days'] : '',
            'notes'         => mb_substr(trim((string) ($q['notes'] ?? '')), 0, 300),
            'reference'     => trim((string) ($q['accept_reference'] ?? '')),
            'sign'          => $sign,
            'ack'           => $q['ack_sent_at'] ? 'Sent' . ($q['ack_sent_to'] ? ' to ' . $q['ack_sent_to'] : '') . ' · ' . self::when($q['ack_sent_at']) : '',
            'prod_request'  => $q['prod_requested_at'] ? 'Requested · ' . self::when($q['prod_requested_at']) : '',
            'order'         => (string) ($q['order_number'] ?? ''),
            'order_status'  => $q['order_id'] !== null ? (OrderModel::STATUSES[$q['order_status']] ?? (string) $q['order_status']) . ((int) $q['order_signed'] === 1 ? '' : ($q['order_status'] === 'new' ? ' (no signature)' : '')) : '',
            'racks_printed' => $q['racks_printed_at'] ? self::when($q['racks_printed_at']) : '',
        ];

        $i = [];
        foreach ($lines as $l) {
            $qty  = max(1, (int) $l['quantity']);
            $uid  = (string) ($l['uid'] ?: 'line-' . $l['id']);
            $cut  = count(QuoteItemModel::cutUnits($l));
            $box  = '';
            if ($l['box_id']) {
                $bs  = (string) $l['box_status'];
                $box = ($l['box_number'] ?: '#' . $l['box_id']) . ' · ' . ($bs === 'closed' && $l['box_sent_at'] ? 'Sent to optimizer' : (self::BOX_STATUS[$bs] ?? $bs)) . ((int) ($l['box_rush'] ?? 0) === 1 ? ' · Super Rush' : '');
            }
            $i[$uid] = [
                'line'      => trim(implode(' · ', array_filter([
                    (string) $l['glass_label'], self::num($l['width']) . '" × ' . self::num($l['height']) . '"', 'qty ' . $qty,
                    $l['mark'] ? 'mark ' . $l['mark'] : '', ($l['reference'] ?? '') !== '' ? 'ref ' . $l['reference'] : '',
                ]))),
                'replaces'  => $l['replaces_item_id'] ? 'Replaces ' . ($l['replaced_uid'] ?: '#' . $l['replaces_item_id']) . ($l['replace_reason'] ? ' · ' . $l['replace_reason'] : '') : '',
                'status'    => $l['status'] !== null && $l['status'] !== '' ? (QuoteItemModel::STATUSES[$l['status']] ?? (string) $l['status']) : '',
                'box'       => $box,
                'cut'       => $cut > 0 ? $cut . '/' . $qty : '',
                'rack'      => implode(', ', $racks[(int) $l['id']] ?? []),
                'delivered' => ! empty($delivered[(int) $l['id']]) ? $delivered[(int) $l['id']] . '/' . $qty : '',
            ];
        }

        return ['po' => (string) $q['po_number'], 'f' => $f, 'i' => $i];
    }

    /** What changed between two states, as po_events rows (kind, uid, field, old_value, new_value, message). */
    private function diff(array $old, array $new): array
    {
        $out = [];
        if (($old['po'] ?? '') !== $new['po']) {
            $out[] = ['kind' => 'quote', 'field' => 'po', 'old_value' => $old['po'] ?? '', 'new_value' => $new['po'], 'message' => 'PO number: ' . ($old['po'] ?? '—') . ' → ' . $new['po']];
        }
        foreach (self::FIELDS as $key => [$label, $kind]) {
            $a = (string) ($old['f'][$key] ?? '');
            $b = (string) ($new['f'][$key] ?? '');
            if ($a === $b) {
                continue;
            }
            if ($key === 'order' && $a === '') {
                $msg = 'Passed to order ' . $b;
            } elseif ($key === 'order' && $b === '') {
                $msg = 'Order ' . $a . ' removed (back to quote)';
            } else {
                $msg = $label . ': ' . ($a === '' ? '—' : $a) . ' → ' . ($b === '' ? '—' : $b);
            }
            $out[] = ['kind' => $key === 'order_status' && $b === 'Delivered' ? 'delivery' : $kind, 'field' => $key, 'old_value' => $a, 'new_value' => $b, 'message' => $msg];
        }

        $oldItems = $old['i'] ?? [];
        foreach ($new['i'] as $uid => $line) {
            $was = $oldItems[$uid] ?? null;
            if ($was === null) {
                $out[] = ['kind' => 'line', 'uid' => $uid, 'field' => 'added', 'old_value' => '', 'new_value' => $line['line'], 'message' => $uid . ' added: ' . $line['line'] . ($line['replaces'] !== '' ? ' (' . $line['replaces'] . ')' : '')];
                continue;
            }
            foreach (self::ITEM_FIELDS as $key => [$label, $kind]) {
                $a = (string) ($was[$key] ?? '');
                $b = (string) ($line[$key] ?? '');
                if ($a === $b) {
                    continue;
                }
                $out[] = ['kind' => $key === 'status' && $b === 'Delivered' ? 'delivery' : ($key === 'status' && $b === 'Cut' ? 'cut' : $kind), 'uid' => $uid, 'field' => $key,
                    'old_value' => $a, 'new_value' => $b, 'message' => $uid . ' ' . strtolower($label) . ': ' . ($a === '' ? '—' : $a) . ' → ' . ($b === '' ? '—' : $b)];
            }
        }
        foreach ($oldItems as $uid => $line) {
            if (! isset($new['i'][$uid])) {
                $out[] = ['kind' => 'line', 'uid' => (string) $uid, 'field' => 'removed', 'old_value' => $line['line'] ?? '', 'new_value' => '', 'message' => $uid . ' removed: ' . ($line['line'] ?? '')];
            }
        }

        return $out;
    }

    /** One line about a PO: "ORD-0003 · In production · Acme · 5 lines · $1,200.00". */
    private function summary(array $s): string
    {
        $f = $s['f'];

        return implode(' · ', array_filter([
            $f['order'] !== '' ? $f['order'] . ' ' . $f['order_status'] : 'Quote ' . $f['quote_status'],
            $f['client'], $f['lines'] . ' line' . ($f['lines'] === '1' ? '' : 's'), $f['total'],
        ]));
    }

    private static function when($dt): string
    {
        return date('M j, Y g:i A', strtotime((string) $dt));
    }

    private static function num($n): string
    {
        $s = rtrim(rtrim(number_format((float) $n, 3, '.', ''), '0'), '.');

        return $s === '' ? '0' : $s;
    }

    /**
     * Milestones already in the records of a PO (dates saved on the quote, order, racks and deliveries), for the part
     * of its life before tracking started: [['at', 'kind', 'message', 'who']].
     */
    public static function milestones(int $quoteId): array
    {
        $db = \Config\Database::connect();
        $q  = $db->query('SELECT q.*, o.order_number, o.created_at AS order_created_at, o.signed AS order_signed, o.racks_printed_at,
                                 u1.name AS created_by_name, u2.name AS order_by_name, u3.name AS requested_by_name, u4.name AS racks_by_name
                          FROM quotes q LEFT JOIN orders o ON o.quote_id = q.id
                          LEFT JOIN users u1 ON u1.id = q.created_by LEFT JOIN users u2 ON u2.id = o.created_by
                          LEFT JOIN users u3 ON u3.id = q.prod_requested_by LEFT JOIN users u4 ON u4.id = o.racks_printed_by
                          WHERE q.id = ?', [$quoteId])->getRowArray();
        if (! $q) {
            return [];
        }
        $m   = [];
        $add = static function ($at, string $kind, string $message, $who = null) use (&$m) {
            if ($at) {
                $m[] = ['at' => (string) $at, 'kind' => $kind, 'message' => $message, 'who' => $who ? (string) $who : null];
            }
        };
        $add($q['created_at'], 'created', 'Quote ' . $q['po_number'] . ' created', $q['created_by_name']);
        $add($q['sign_sent_at'], 'signature', 'Signature link sent' . ($q['sign_sent_to'] ? ' to ' . $q['sign_sent_to'] : ''));
        $add($q['signed_at'], 'signature', 'Signed' . ($q['signer_name'] ? ' by ' . $q['signer_name'] : '') . ($q['signed_via'] ? ' (' . $q['signed_via'] . ')' : ''));
        $add($q['ack_sent_at'], 'signature', 'Acknowledgement sent' . ($q['ack_sent_to'] ? ' to ' . $q['ack_sent_to'] : ''));
        $add($q['prod_requested_at'], 'process', 'Production requested', $q['requested_by_name']);
        $add($q['order_created_at'], 'order', 'Passed to order ' . $q['order_number'] . ((int) $q['order_signed'] === 1 ? '' : ' (without signature)'), $q['order_by_name']);
        $add($q['racks_printed_at'], 'delivery', 'Rack sheet printed', $q['racks_by_name']);

        foreach ($db->query('SELECT b.box_number, MIN(b.sent_at) AS sent_at, MIN(b.produced_at) AS produced_at, COUNT(*) AS n FROM quote_items i JOIN production_boxes b ON b.id = i.box_id
                             WHERE i.quote_id = ? GROUP BY b.box_number', [$quoteId])->getResultArray() as $b) {
            $add($b['sent_at'], 'process', 'Box ' . $b['box_number'] . ' sent to the optimizer (' . $b['n'] . ' line' . ($b['n'] == 1 ? '' : 's') . ')');
            $add($b['produced_at'], 'process', 'Box ' . $b['box_number'] . ' exported to production');
        }
        foreach ($db->query('SELECT p.placed_at, r.code, i.uid, u.name FROM rack_pieces p JOIN racks r ON r.id = p.rack_id JOIN quote_items i ON i.id = p.item_id
                             LEFT JOIN users u ON u.id = p.placed_by WHERE i.quote_id = ? ORDER BY p.placed_at', [$quoteId])->getResultArray() as $p) {
            $add($p['placed_at'], 'rack', $p['uid'] . ' put in ' . $p['code'], $p['name']);
        }
        foreach ($db->query('SELECT d.delivered_at, d.rack_code, COUNT(*) AS n, MAX(u.name) AS name FROM delivered_pieces d JOIN quote_items i ON i.id = d.item_id
                             LEFT JOIN users u ON u.id = d.delivered_by WHERE i.quote_id = ? AND d.delivered_at IS NOT NULL
                             GROUP BY d.delivered_at, d.rack_code ORDER BY d.delivered_at', [$quoteId])->getResultArray() as $d) {
            $add($d['delivered_at'], 'delivery', $d['n'] . ' piece' . ($d['n'] == 1 ? '' : 's') . ' delivered' . ($d['rack_code'] ? ' from ' . $d['rack_code'] : ''), $d['name']);
        }
        usort($m, static fn ($a, $b) => strcmp($a['at'], $b['at']));

        return $m;
    }
}
