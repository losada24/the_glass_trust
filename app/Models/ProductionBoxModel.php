<?php

namespace App\Models;

use CodeIgniter\Model;

class ProductionBoxModel extends Model
{
    /** Separators for the .dat cutting file (Settings → cut_file_separator). */
    public const SEPARATORS = ['xspaced' => [' x ', 'Optimizer format ( 25 x 36 x 1 x GL-000001 )'], 'comma' => [',', 'Comma ( , )'], 'semicolon' => [';', 'Semicolon ( ; )'], 'tab' => ["\t", 'Tab'], 'x' => ['x', 'Letter x'], 'pipe' => ['|', 'Pipe ( | )']];

    protected $table         = 'production_boxes';
    protected $primaryKey    = 'id';
    protected $useTimestamps = false;
    protected $allowedFields = ['box_number', 'glass_id', 'glass_label', 'status', 'created_at', 'closed_at', 'sent_at', 'produced_at', 'sheets_html', 'is_rush', 'notes'];

    /** When a Super Rush order is due: its order date + the Super Rush lead time of Settings (48 hours by default). */
    public static function rushDue(?string $orderCreated, $productionDays = null): ?int
    {
        return \App\Libraries\LeadTimes::due($orderCreated, true, $productionDays);
    }

    /** When an order is due: its order date + the lead time of Settings for its kind (regular or Super Rush). */
    public static function dueFor(?string $orderCreated, bool $rush, $productionDays = null): ?int
    {
        return \App\Libraries\LeadTimes::due($orderCreated, $rush, $productionDays);
    }

    /** Super Rush pieces of a box still to cut (lines from lines()). */
    public static function rushLines(array $lines): array
    {
        return array_values(array_filter($lines, static fn ($l) => (int) ($l['super_rush'] ?? 0) === 1
            && ! in_array($l['status'], ['cut', 'packaged', 'ready', 'delivered'], true)));
    }

    /**
     * The open box for this glass; a new one (BOX-0001, BOX-0002…) when there is none. A box in production (status "production") takes no new pieces.
     * Super Rush boxes take only Super Rush glass: a Super Rush line goes into the open one of its glass when there is one.
     */
    public function openFor(int $glassId, string $label, bool $rush = false): int
    {
        if ($rush && ($box = $this->where(['glass_id' => $glassId, 'status' => 'open', 'is_rush' => 1])->first())) {
            return (int) $box['id'];
        }
        if ($box = $this->where(['glass_id' => $glassId, 'status' => 'open', 'is_rush' => 0])->first()) {
            return (int) $box['id'];
        }
        $last = $this->select('box_number')->orderBy('id', 'DESC')->first();
        $n    = $last && preg_match('/^BOX-(\d+)$/', $last['box_number'], $m) ? (int) $m[1] + 1 : 1;

        return (int) $this->insert(['box_number' => sprintf('BOX-%04d', $n), 'glass_id' => $glassId, 'glass_label' => $label, 'status' => 'open', 'created_at' => date('Y-m-d H:i:s')]);
    }

    /**
     * Add to production: the open boxes a line of this glass can go into (same glass: thickness, laminate, interior and
     * exterior; not closed nor in production), with their pieces. Super Rush glass can go into a Super Rush box or a
     * normal one (Super Rush boxes first); other glass only into normal boxes, as openFor() does.
     */
    public function openChoicesFor(int $glassId, bool $rush): array
    {
        $q = $this->where(['glass_id' => $glassId, 'status' => 'open']);
        if (! $rush) {
            $q->where('is_rush', 0);
        }
        $boxes = $q->orderBy('is_rush', 'DESC')->orderBy('id')->findAll();
        foreach ($boxes as &$b) {
            $row        = $this->db->table('quote_items')->select('COUNT(*) AS n, SUM(quantity) AS pcs')->where('box_id', $b['id'])->get()->getRowArray();
            $b['lines'] = (int) ($row['n'] ?? 0);
            $b['pieces'] = (int) ($row['pcs'] ?? 0);
        }
        unset($b);

        return $boxes;
    }

    /**
     * Boxes a glass can still go into: same glass and not in production (green), open ones first. A closed box
     * counts only while none of its pieces went to production (a box closed after production is finished).
     */
    public function compatibleFor(int $glassId): array
    {
        $boxes = $this->where('glass_id', $glassId)->whereIn('status', ['open', 'closed'])
            ->orderBy('status', 'DESC')->orderBy('id', 'DESC')->findAll(); // "open" sorts before "closed"

        return array_values(array_filter($boxes, fn ($b) => $b['status'] === 'open' || ! $this->db->table('quote_items')->where('box_id', $b['id'])
            ->where('status IS NOT NULL')->where('status !=', 'ordered')->countAllResults()));
    }

    /** A new box for this glass (BOX-0001, BOX-0002…), even when an open one exists. */
    public function newFor(int $glassId, string $label, bool $rush = false): int
    {
        $last = $this->select('box_number')->orderBy('id', 'DESC')->first();
        $n    = $last && preg_match('/^BOX-(\d+)$/', $last['box_number'], $m) ? (int) $m[1] + 1 : 1;

        return (int) $this->insert(['box_number' => sprintf('BOX-%04d', $n), 'glass_id' => $glassId, 'glass_label' => $label, 'status' => 'open', 'created_at' => date('Y-m-d H:i:s'), 'is_rush' => $rush ? 1 : 0]);
    }

    /** A box's pieces with their order and PO (and, for replacement glass, the code of the glass it replaces). */
    public function lines(int $boxId): array
    {
        return $this->db->table('quote_items')
            ->select('quote_items.*, quotes.po_number, quotes.project_name, quotes.super_rush, quotes.production_days, orders.order_number, orders.created_at AS order_created_at, r.uid AS replaced_uid')
            ->join('quotes', 'quotes.id = quote_items.quote_id')
            ->join('orders', 'orders.quote_id = quotes.id', 'left')
            ->join('quote_items r', 'r.id = quote_items.replaces_item_id', 'left')
            ->where('quote_items.box_id', $boxId)
            ->orderBy('quotes.super_rush', 'DESC') // Super Rush glass first (cutting files and the optimizer)
            ->orderBy('quote_items.quote_id')->orderBy('quote_items.position')
            ->get()->getResultArray();
    }

    /** The .dat cutting file: one line per piece, width SEP height SEP quantity SEP glass code. */
    public static function datFile(array $lines): string
    {
        helper('branding');
        $sep = self::SEPARATORS[gt_setting('cut_file_separator', 'xspaced')][0] ?? ' x ';
        $n   = static fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
        $out = [];
        foreach ($lines as $l) {
            $out[] = implode($sep, [$n($l['width']), $n($l['height']), (int) $l['quantity'], $l['uid']]);
        }

        return implode("\r\n", $out) . "\r\n";
    }

    /** Line statuses that mean all of the line's glass is cut. */
    public const CUT_STATUSES = ['cut', 'packaged', 'ready', 'delivered'];

    /**
     * A box whose glass is all cut leaves Process Orders: its status becomes "done" (kept, with its history and sheets).
     * Returns the box number when it was archived now.
     */
    public function archiveIfAllCut(int $boxId): ?string
    {
        $box = $this->find($boxId);
        if (! $box || $box['status'] === 'done') {
            return null;
        }
        $lines = $this->db->table('quote_items')->select('status')->where('box_id', $boxId)->get()->getResultArray();
        if (! $lines || array_filter($lines, static fn ($l) => ! in_array($l['status'], self::CUT_STATUSES, true))) {
            return null;
        }
        $this->update($boxId, ['status' => 'done', 'closed_at' => date('Y-m-d H:i:s')]);

        return $box['box_number'];
    }

    /** Checks every box still listed in Process Orders (a box can be completed from anywhere: Factory Point, Move order…). */
    public function archiveFinished(): void
    {
        foreach ($this->select('id')->whereIn('status', ['open', 'production', 'closed'])->findAll() as $b) {
            $this->archiveIfAllCut((int) $b['id']);
        }
    }

    /** A done box takes back the status it had when a piece of it is no longer cut. */
    public function reopenIfDone(int $boxId): void
    {
        $box = $this->find($boxId);
        if ($box && $box['status'] === 'done') {
            $this->update($boxId, ['status' => $box['produced_at'] ? 'production' : 'closed', 'closed_at' => $box['produced_at'] ? null : $box['closed_at']]);
        }
    }
}
