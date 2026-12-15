<?php

namespace App\Models;

use CodeIgniter\Model;

/** Purchase orders sent to suppliers (SPO-0001…), with their lines and attached files. */
class SupplierOrderModel extends Model
{
    public const PREFIX = 'SPO-';

    /** An order is Open until its goods are received. */
    public const STATUSES = ['open' => 'Open', 'received' => 'Received'];

    /** Attachments: allowed extensions and the limits per file / per order. */
    public const FILE_TYPES = ['pdf', 'png', 'jpg', 'jpeg', 'webp', 'gif', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt', 'dxf', 'dwg', 'zip'];
    public const FILE_MAX_MB = 10;
    public const FILES_MAX   = 10;

    protected $table         = 'supplier_orders';
    protected $primaryKey    = 'id';
    protected $useTimestamps = true;
    protected $allowedFields = ['po_number', 'supplier_id', 'status', 'notes', 'total', 'sent_to', 'sent_at', 'received_at', 'received_by', 'created_by'];

    /** Folder with the attached files (outside public/, they are downloaded through the controller). */
    public static function fileDir(): string
    {
        return WRITEPATH . 'uploads/supplier-orders/';
    }

    /** Next purchase order number (its own counter, so it never collides with the quotes' PO numbers). */
    public function nextNumber(): string
    {
        $db = $this->db;
        $db->query("UPDATE counters SET value = value + 1 WHERE name = 'supplier_order'");
        $n = (int) ($db->query("SELECT value FROM counters WHERE name = 'supplier_order'")->getRowArray()['value'] ?? 0);

        return self::PREFIX . str_pad((string) $n, 4, '0', STR_PAD_LEFT);
    }

    /**
     * The code a line adds stock by: our code (copied on the line, or else the one its supplier product has now),
     * falling back to the supplier's code (SKU).
     */
    public static function matchCode(array $i): string
    {
        foreach (['our_code', 'product_our_code', 'sku'] as $k) {
            $c = trim((string) ($i[$k] ?? ''));
            if ($c !== '') {
                return $c;
            }
        }

        return '';
    }

    /** Lines with the current "our code" of their supplier product (product_our_code), for matching. */
    public function matchItems(int $orderId): array
    {
        return $this->db->table('supplier_order_items i')
            ->select('i.*, sp.our_code AS product_our_code, sp.price AS product_price')
            ->join('supplier_products sp', 'sp.id = i.product_id', 'left')
            ->where('i.order_id', $orderId)->orderBy('i.id')->get()->getResultArray();
    }

    /**
     * Glass Sheets whose Code matches a line's code (see matchCode()), keyed by line id. Matching ignores case and spaces at the ends.
     *
     * @return array<int, list<array>>
     */
    public function sheetMatches(int $orderId): array
    {
        $out = [];
        foreach ($this->matchItems($orderId) as $i) {
            $sku = strtolower(self::matchCode($i));
            if ($sku === '') {
                continue;
            }
            $rows = $this->db->table('glass_sheets s')
                ->select('s.id, s.code, s.width, s.height, s.quantity, s.price, s.supplier, s.is_active, g.thickness, g.laminate, g.interior_glass, g.exterior_tint, g.category, g.glass_type')
                ->join('glass g', 'g.id = s.glass_id')
                ->where('LOWER(TRIM(s.code))', $sku)
                ->get()->getResultArray();
            if ($rows) {
                $out[(int) $i['id']] = $rows;
            }
        }

        return $out;
    }

    /**
     * Products whose Code matches a line's code (see matchCode()), keyed by line id. Same matching as sheetMatches().
     *
     * @return array<int, list<array>>
     */
    public function productMatches(int $orderId): array
    {
        $out = [];
        foreach ($this->matchItems($orderId) as $i) {
            $sku = strtolower(self::matchCode($i));
            if ($sku === '') {
                continue;
            }
            $rows = $this->db->table('products')
                ->select('id, code, name, unit, quantity, is_active')
                ->where('LOWER(TRIM(code))', $sku)
                ->get()->getResultArray();
            if ($rows) {
                $out[(int) $i['id']] = $rows;
            }
        }

        return $out;
    }

    public function items(int $orderId): array
    {
        return $this->db->table('supplier_order_items')->where('order_id', $orderId)->orderBy('id')->get()->getResultArray();
    }

    public function files(int $orderId): array
    {
        return $this->db->table('supplier_order_files')->where('order_id', $orderId)->orderBy('id')->get()->getResultArray();
    }

    /** Orders with supplier name, line count and file count, newest first. */
    public function listAll(): array
    {
        return $this->db->query(
            'SELECT o.*, s.name AS supplier_name, s.email AS supplier_email, s.cc_email AS supplier_cc,
                    (SELECT COUNT(*) FROM supplier_order_items i WHERE i.order_id = o.id) AS `lines`,
                    (SELECT COUNT(*) FROM supplier_order_files f WHERE f.order_id = o.id) AS files
               FROM supplier_orders o JOIN suppliers s ON s.id = o.supplier_id
              ORDER BY o.id DESC'
        )->getResultArray();
    }
}
