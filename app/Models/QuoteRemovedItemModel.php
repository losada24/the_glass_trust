<?php

namespace App\Models;

use CodeIgniter\Model;

/** Lines removed from a quote because no Glass Sheet of their glass is big enough to cut them. */
class QuoteRemovedItemModel extends Model
{
    protected $table         = 'quote_removed_items';
    protected $primaryKey    = 'id';
    protected $useTimestamps = false;
    protected $allowedFields = ['quote_id', 'uid', 'position', 'mark', 'reference', 'glass_id', 'glass_label', 'description', 'width', 'height', 'quantity', 'reason', 'removed_by', 'removed_at'];

    /**
     * Records the lines that were on the quote ($before, full quote_items rows) and are no longer in $keptUids,
     * when they could not be cut from any active sheet of their glass. A line recorded once is not recorded again.
     */
    public function recordRemoved(int $quoteId, array $before, array $keptUids): void
    {
        $gone = array_filter($before, static fn ($r) => ! in_array($r['uid'], $keptUids, true));
        if (! $gone) {
            return;
        }
        $sheets = QuoteItemModel::sheetSizes(array_column($gone, 'glass_id'));
        $known  = array_column($this->select('uid')->where('quote_id', $quoteId)->findAll(), 'uid');
        foreach ($gone as $r) {
            $sizes = $sheets[(int) $r['glass_id']] ?? [];
            if (in_array($r['uid'], $known, true) || QuoteItemModel::fitsASheet((float) $r['width'], (float) $r['height'], $sizes)) {
                continue;
            }
            $this->insert([
                'quote_id' => $quoteId, 'uid' => $r['uid'], 'position' => (int) $r['position'], 'mark' => $r['mark'], 'reference' => $r['reference'] ?? null,
                'glass_id' => (int) $r['glass_id'], 'glass_label' => $r['glass_label'], 'description' => $r['description'],
                'width' => $r['width'], 'height' => $r['height'], 'quantity' => (int) $r['quantity'],
                'reason' => $sizes ? 'No glass sheet is large enough to cut it' : 'This glass has no sheets to cut it from',
                'removed_by' => session('user_id') ?: null, 'removed_at' => date('Y-m-d H:i:s'),
            ]);
        }
    }

    /** A quote's removed lines, in the order they had on the quote. */
    public function forQuote(int $quoteId): array
    {
        return $this->where('quote_id', $quoteId)->orderBy('position')->orderBy('id')->findAll();
    }
}
