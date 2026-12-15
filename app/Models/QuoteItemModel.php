<?php

namespace App\Models;

use CodeIgniter\Model;

class QuoteItemModel extends Model
{
    protected $table         = 'quote_items';
    protected $primaryKey    = 'id';
    protected $useTimestamps = false;
    /**
     * Status of each line once the quote is an order, in order. Every line starts as "ordered";
     * it is not changed by hand (the rules that move it forward come later).
     */
    public const STATUSES = ['ordered' => 'Ordered', 'in_production' => 'In production', 'cut' => 'Cut', 'packaged' => 'Packaged', 'ready' => 'Ready for delivery', 'delivered' => 'Delivered'];

    protected $allowedFields = ['quote_id', 'uid', 'position', 'mark', 'reference', 'glass_id', 'glass_label', 'description', 'width', 'height', 'quantity', 'price_sqft', 'area_sqft', 'line_total', 'weight_lb', 'status', 'box_id', 'cut_qty', 'cut_units', 'replaces_item_id', 'replace_reason', 'replaced_at', 'back_order'];

    /** A quote's lines with the glass specs needed to draw them (tints, laminate, thickness). */
    public function forQuote(int $quoteId): array
    {
        return $this->select('quote_items.*, glass.interior_glass, glass.exterior_tint, glass.laminate, glass.thickness')
            ->join('glass', 'glass.id = quote_items.glass_id')
            ->where('quote_items.quote_id', $quoteId)
            ->orderBy('quote_items.position')
            ->findAll();
    }

    /**
     * "Replaces GL-000021 · ORD-0003" for a replacement line, or '' for a normal one. $line needs replaces_item_id;
     * the original's uid and the order number are looked up when they are not on the row (replaced_uid, order_number).
     */
    public static function replacementNote(array $line): string
    {
        if (empty($line['replaces_item_id'])) {
            return '';
        }
        $uid   = $line['replaced_uid'] ?? null;
        $order = $line['order_number'] ?? null;
        if ($uid === null || $order === null) {
            $row   = \Config\Database::connect()->table('quote_items i')->select('i.uid, o.order_number')->join('orders o', 'o.quote_id = i.quote_id', 'left')
                ->where('i.id', (int) $line['replaces_item_id'])->get()->getRowArray();
            $uid   ??= $row['uid'] ?? '?';
            $order ??= $row['order_number'] ?? '';
        }

        return 'Replaces ' . $uid . ($order ? ' · ' . $order : '');
    }

    /**
     * Next unique glass ID (GL-000123). Call it inside the transaction that saves the quote:
     * the counter only increments, so a number is never handed out twice.
     */
    public function nextUid(): string
    {
        $db = $this->db;
        $db->query("UPDATE counters SET value = value + 1 WHERE name = 'quote_item'");
        $row = $db->query("SELECT value FROM counters WHERE name = 'quote_item'")->getRowArray();

        return sprintf('GL-%06d', (int) $row['value']);
    }

    /**
     * Active Glass Sheet sizes of each glass: glass_id => [[width, height], ...] in inches.
     * $glassIds limits it to those glass (all when null).
     */
    public static function sheetSizes(?array $glassIds = null): array
    {
        $q = \Config\Database::connect()->table('glass_sheets')->select('glass_id, width, height')->where('is_active', 1);
        if ($glassIds !== null) {
            if (! $glassIds) {
                return [];
            }
            $q->whereIn('glass_id', array_values(array_unique(array_map('intval', $glassIds))));
        }
        $sizes = [];
        foreach ($q->get()->getResultArray() as $s) {
            if ((float) $s['width'] > 0 && (float) $s['height'] > 0) {
                $sizes[(int) $s['glass_id']][] = [(float) $s['width'], (float) $s['height']];
            }
        }

        return $sizes;
    }

    /** A W x H piece can be cut from one of the sheets, turning it 90° if needed (as the optimizer does). */
    public static function fitsASheet(float $w, float $h, array $sheets): bool
    {
        foreach ($sheets as [$W, $H]) {
            if (($w <= $W + 1e-9 && $h <= $H + 1e-9) || ($h <= $W + 1e-9 && $w <= $H + 1e-9)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Lines of these quotes (replacement glass left out, as on the order) that cannot be made because no active sheet of their glass is big enough
     * (or the glass has no sheets at all): quote_id => [['n' => line number, 'uid', 'mark', 'width', 'height', 'no_sheets' => bool], ...].
     */
    public function withoutSheet(array $quoteIds): array
    {
        if (! $quoteIds) {
            return [];
        }
        $rows   = $this->select('id, quote_id, position, uid, mark, glass_id, width, height')
            ->whereIn('quote_id', array_map('intval', $quoteIds))->where('replaces_item_id', null)
            ->orderBy('quote_id')->orderBy('position')->findAll();
        $sheets = self::sheetSizes(array_column($rows, 'glass_id'));
        $out    = [];
        $n      = [];
        foreach ($rows as $r) {
            $qid     = (int) $r['quote_id'];
            $n[$qid] = ($n[$qid] ?? 0) + 1;
            $sizes   = $sheets[(int) $r['glass_id']] ?? [];
            if (! self::fitsASheet((float) $r['width'], (float) $r['height'], $sizes)) {
                $out[$qid][] = ['n' => $n[$qid], 'uid' => $r['uid'], 'mark' => $r['mark'], 'width' => (float) $r['width'], 'height' => (float) $r['height'], 'no_sheets' => ! $sizes];
            }
        }

        return $out;
    }

    /** Pieces of the line already cut (1-based), from cut_units; a whole line in "Cut" or later counts every piece. */
    public static function cutUnits(array $line): array
    {
        if (in_array($line['status'] ?? '', ['cut', 'packaged', 'ready', 'delivered'], true)) {
            return range(1, max(1, (int) $line['quantity']));
        }
        $units = json_decode((string) ($line['cut_units'] ?? ''), true);

        return is_array($units) ? array_values(array_map('intval', $units)) : [];
    }
}
