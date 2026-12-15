<?php

namespace App\Models;

use CodeIgniter\Model;

class OrderModel extends Model
{
    public const STATUSES = ['new' => 'New', 'in_production' => 'In production', 'ready' => 'Ready', 'delivered' => 'Delivered', 'cancelled' => 'Cancelled'];

    /** Icon and color of each status badge. */
    public const BADGES = [
        'new'           => ['bi-stars', 'gt-st-sent'],
        'in_production' => ['bi-gear-wide-connected', 'gt-st-requested'],
        'ready'         => ['bi-box-seam', 'gt-st-approved'],
        'delivered'     => ['bi-truck', 'gt-st-delivered'],
        'cancelled'     => ['bi-x-circle', 'gt-st-rejected'],
    ];

    /** The status badge of an order: icon + name. */
    public static function badge(string $status, string $extra = ''): string
    {
        [$icon, $class] = self::BADGES[$status] ?? ['bi-circle', 'gt-st-draft'];

        return '<span class="badge gt-st ' . $class . ($extra !== '' ? ' ' . $extra : '') . '"><i class="bi ' . $icon . ' me-1"></i>' . esc(self::STATUSES[$status] ?? $status) . '</span>';
    }

    protected $table         = 'orders';
    protected $primaryKey    = 'id';
    protected $useTimestamps = true;
    protected $allowedFields = ['order_number', 'quote_id', 'signed', 'unsigned_by', 'status', 'created_by', 'racks_printed_at', 'racks_printed_by'];

    /** Next free order number: ORD-0001, ORD-0002… (never reused). */
    public function nextNumber(): string
    {
        $last = $this->select('order_number')->orderBy('id', 'DESC')->first();
        $n    = $last && preg_match('/^ORD-(\d+)$/', $last['order_number'], $m) ? (int) $m[1] + 1 : $this->countAllResults() + 1;

        do {
            $number = sprintf('ORD-%04d', $n++);
            $taken  = $this->where('order_number', $number)->countAllResults() > 0;
        } while ($taken);

        return $number;
    }

    /** Orders with their quote and customer, newest first. */
    public function listing(?int $clientId = null): array
    {
        return $this->select("orders.*, quotes.po_number, quotes.quote_date, quotes.total, quotes.total_weight, quotes.signed_at, quotes.signer_name, quotes.signed_via, quotes.project_name,
                COALESCE(clients.name, quotes.walkin_name) AS client_name, COALESCE(clients.company, quotes.walkin_company, '') AS client_company, (quotes.client_id IS NULL) AS is_walkin,
                users.name AS passed_by, (SELECT COUNT(*) FROM quote_items qi WHERE qi.quote_id = quotes.id) AS item_count")
            ->join('quotes', 'quotes.id = orders.quote_id')
            ->join('clients', 'clients.id = quotes.client_id', 'left')
            ->join('users', 'users.id = orders.created_by', 'left')
            ->where($clientId !== null ? ['quotes.client_id' => $clientId] : [])
            ->orderBy('orders.id', 'DESC')
            ->findAll();
    }

    /**
     * Racks holding glass of these quotes: [quote_id => [rack code => ['code', 'name', 'pieces', 'uids' => [uid => n]]]].
     *
     * @param list<int> $quoteIds
     */
    public static function racksFor(array $quoteIds): array
    {
        if (! $quoteIds) {
            return [];
        }
        $rows = \Config\Database::connect()->table('rack_pieces p')
            ->select('i.quote_id, i.uid, r.code, r.name')
            ->join('quote_items i', 'i.id = p.item_id')
            ->join('racks r', 'r.id = p.rack_id')
            ->whereIn('i.quote_id', array_map('intval', $quoteIds))
            ->orderBy('r.code')->orderBy('i.position')
            ->get()->getResultArray();
        $out = [];
        foreach ($rows as $r) {
            $rack = &$out[(int) $r['quote_id']][$r['code']];
            $rack ??= ['code' => $r['code'], 'name' => (string) $r['name'], 'pieces' => 0, 'uids' => []];
            $rack['pieces']++;
            $rack['uids'][$r['uid']] = ($rack['uids'][$r['uid']] ?? 0) + 1;
            unset($rack);
        }

        return $out;
    }

    /**
     * Ready for delivery, automatically: when every piece of the order is cut, its lines and the order become
     * "Ready" and the staff get a notification; when a piece is uncut again, both go back. Returns a message or null.
     */
    public function syncReady(int $quoteId): ?string
    {
        $order = $this->where('quote_id', $quoteId)->first();
        if (! $order || in_array($order['status'], ['delivered', 'cancelled'], true)) {
            return null;
        }
        $items  = new QuoteItemModel();
        $lines  = $items->where('quote_id', $quoteId)->findAll();
        $done   = ['cut', 'packaged', 'ready', 'delivered'];
        $allCut = $lines && ! array_filter($lines, static fn ($l) => ! in_array((string) $l['status'], $done, true));
        $notes  = new NotificationModel();
        $po     = (string) ((new QuoteModel())->find($quoteId)['po_number'] ?? '');

        if ($allCut && $order['status'] !== 'ready') {
            $items->where('quote_id', $quoteId)->where('status', 'cut')->set('status', 'ready')->update();
            $this->update($order['id'], ['status' => 'ready']);
            $pcs = array_sum(array_map(static fn ($l) => max(1, (int) $l['quantity']), $lines));
            $notes->toStaff(['type' => 'order_ready', 'title' => "{$order['order_number']} is ready for delivery",
                'body' => "PO {$po}: all {$pcs} piece" . ($pcs === 1 ? ' is' : 's are') . ' cut.', 'url' => "orders/{$order['id']}", 'quote_id' => $quoteId]);

            return "Order {$order['order_number']} is complete and ready for delivery.";
        }
        if (! $allCut && $order['status'] === 'ready') {
            $items->where('quote_id', $quoteId)->where('status', 'ready')->set('status', 'cut')->update();
            $this->update($order['id'], ['status' => 'in_production']);
            $notes->closeForQuote($quoteId, 'order_ready');

            return "Order {$order['order_number']} is no longer ready for delivery.";
        }

        return null;
    }
}
