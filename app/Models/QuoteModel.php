<?php

namespace App\Models;

use CodeIgniter\Model;

class QuoteModel extends Model
{
    public const STATUSES = ['draft' => 'Draft', 'sent' => 'Sent', 'approved' => 'Approved', 'rejected' => 'Rejected'];

    public const DEFAULT_TERMS = 'Prices are valid until the date shown. A deposit may be required to start production.';

    protected $table         = 'quotes';
    protected $primaryKey    = 'id';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'po_number', 'client_id', 'walkin_name', 'walkin_company', 'walkin_phone', 'walkin_email', 'walkin_address', 'walkin_tax_exempt', 'walkin_tax_id', 'status', 'quote_date', 'valid_until', 'project_name', 'job_address', 'terms', 'notes',
        'subtotal', 'discount_percent', 'discount_amount', 'tax_percent', 'tax_amount', 'delivery_price', 'extra_label', 'extra_amount', 'super_rush', 'production_days', 'total', 'total_weight', 'created_by',
        'sign_status', 'sign_token_hash', 'sign_sent_to', 'sign_sent_at', 'sign_expires_at', 'signed_at', 'signer_name', 'signed_via', 'signature_file', 'signer_ip',
        'ack_sent_at', 'ack_sent_to', 'prod_requested_at', 'prod_requested_by', 'accept_name', 'accept_reference', 'accept_date',
        'via_api',
    ];

    /** The quote's customer: the saved client, or the walk-in typed on the quote. */
    public static function customer(array $quote, ?array $client): array
    {
        if ($client) {
            return [
                'name' => (string) ($client['name'] ?? ''), 'company' => (string) ($client['company'] ?? ''), 'phone' => ($client['phone'] ?? null) ?: ($client['mobile'] ?? null), 'email' => $client['email'] ?? null,
                'lines' => array_values(array_filter([$client['address'] ?? null, trim(implode(', ', array_filter([$client['city'] ?? null, trim(($client['state'] ?? '') . ' ' . ($client['zip'] ?? ''))])))])),
                'exempt' => (int) ($client['tax_exempt'] ?? 0) === 1, 'taxId' => $client['tax_id'] ?? null,
            ];
        }

        return [
            'name' => (string) ($quote['walkin_name'] ?? ''), 'company' => (string) ($quote['walkin_company'] ?? ''), 'phone' => $quote['walkin_phone'] ?? null, 'email' => $quote['walkin_email'] ?? null,
            'lines' => array_values(array_filter([$quote['walkin_address'] ?? null])),
            'exempt' => (int) ($quote['walkin_tax_exempt'] ?? 0) === 1, 'taxId' => $quote['walkin_tax_id'] ?? null,
        ];
    }

    public static function normalizePo(string $po): string
    {
        return strtoupper(trim($po));
    }

    public function poExists(string $po, ?int $ignoreId = null): ?array
    {
        $q = $this->where('po_number', self::normalizePo($po));
        if ($ignoreId !== null) {
            $q->where('id !=', $ignoreId);
        }

        return $q->first();
    }

    /** Next free PO in the form PO-0001, PO-0002… */
    public function nextPo(): string
    {
        $last = $this->select('po_number')->like('po_number', 'PO-', 'after')->orderBy('id', 'DESC')->first();
        $n    = $last && preg_match('/^PO-(\d+)$/', $last['po_number'], $m) ? (int) $m[1] + 1 : $this->countAllResults() + 1;

        do {
            $po = sprintf('PO-%04d', $n++);
        } while ($this->poExists($po));

        return $po;
    }

    /** Quotes with client name and item count for the list. */
    public function listing(?int $clientId = null): array
    {
        return $this->select("quotes.*, COALESCE(clients.name, quotes.walkin_name) AS client_name, COALESCE(clients.email, quotes.walkin_email) AS client_email, COALESCE(clients.company, quotes.walkin_company, '') AS client_company, (quotes.client_id IS NULL) AS is_walkin, orders.id AS order_id, orders.order_number AS order_number, (SELECT COUNT(*) FROM quote_items qi WHERE qi.quote_id = quotes.id) AS item_count")
            ->join('clients', 'clients.id = quotes.client_id', 'left')
            ->join('orders', 'orders.quote_id = quotes.id', 'left')
            ->where('orders.id', null) // once a quote becomes an order it is listed in Orders only
            ->where($clientId !== null ? ['quotes.client_id' => $clientId] : [])
            ->orderBy('quotes.quote_date', 'DESC')->orderBy('quotes.id', 'DESC')
            ->findAll();
    }
}
