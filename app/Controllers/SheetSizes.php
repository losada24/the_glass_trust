<?php

namespace App\Controllers;

use App\Libraries\SheetPlanner;
use App\Models\OrderModel;
use App\Models\QuoteModel;
use App\Models\SheetModel;
use CodeIgniter\Exceptions\PageNotFoundException;

/**
 * Reports → Best sheet size: takes the glass already sent to cut (box by box, as it was really cut),
 * lays it out again on several sheet sizes with the optimizer's cuts and says which size wastes the least.
 */
class SheetSizes extends BaseController
{
    /** Period presets: key => [label, days back or null for all]. */
    public const RANGES = ['all' => ['All history', null], '365' => ['Last 12 months', 365], '180' => ['Last 6 months', 180], '90' => ['Last 90 days', 90]];

    /** Common sheet sizes on the market (inches), tried besides the sizes in Glass Sheets. */
    public const STANDARD = [[72, 84], [72, 96], [84, 120], [84, 130], [96, 120], [96, 130], [96, 144], [100, 144], [120, 144], [130, 204]];

    /** Below this many pieces the answer can still change a lot. */
    public const FEW = 300;

    public function index()
    {
        $range  = (string) $this->request->getGet('range');
        $range  = isset(self::RANGES[$range]) ? $range : 'all';
        $days   = self::RANGES[$range][1];
        $since  = $days ? date('Y-m-d', strtotime("-{$days} days")) : null;
        $custom = self::parseSizes((string) $this->request->getGet('sizes'));
        $strip  = (float) gt_setting('optimizer_min_strip', '0');

        // Every line of glass that went to the optimizer (box sent or produced) or was cut.
        $db  = \Config\Database::connect();
        $sql = 'SELECT i.glass_id, i.glass_label, i.width, i.height, i.quantity, i.box_id, COALESCE(b.sent_at, b.produced_at, b.created_at) at
                FROM quote_items i JOIN production_boxes b ON b.id = i.box_id
                WHERE (b.sent_at IS NOT NULL OR b.produced_at IS NOT NULL OR i.cut_qty > 0) AND i.width > 0 AND i.height > 0';
        $rows = $db->query($sql . ($since ? ' AND COALESCE(b.sent_at, b.produced_at, b.created_at) >= ?' : ''), $since ? [$since] : [])->getResultArray();

        $stock = [];
        foreach ((new SheetModel())->where('is_active', 1)->findAll() as $s) {
            $stock[(int) $s['glass_id']][] = $s;
        }

        // Same data, same sizes, same settings: the result from the last time is still right.
        $key = 'sheet_sizes_' . md5(json_encode([$rows, $stock, $custom, $strip]));
        $r   = cache($key);
        if (! is_array($r)) {
            $r = self::build($rows, $stock, $custom, $strip);
            cache()->save($key, $r, 12 * 3600);
        }

        return view('reports/sheet_sizes', [
            'active' => 'reports', 'title' => 'Best sheet size', 'range' => $range, 'sizesText' => (string) $this->request->getGet('sizes'),
            'custom' => $custom, 'strip' => $strip, 'r' => $r,
        ]);
    }

    /** Best sheet size for one quote: only its lines (Quotes → list or quote screen). */
    public function quote(int $id)
    {
        $quote = (new QuoteModel())->find($id) ?? throw PageNotFoundException::forPageNotFound();

        return $this->forDocument($quote, (new OrderModel())->where('quote_id', $id)->first(), false);
    }

    /** Best sheet size for one order: only its lines (Orders → list or order screen). */
    public function order(int $id)
    {
        $order = (new OrderModel())->find($id) ?? throw PageNotFoundException::forPageNotFound();
        $quote = (new QuoteModel())->find((int) $order['quote_id']) ?? throw PageNotFoundException::forPageNotFound();

        return $this->forDocument($quote, $order, true);
    }

    /**
     * Same simulation as the report, with the lines of one quote / order. All the pieces of each glass go
     * together, as one optimizer run (the way the order would be cut if it went alone).
     */
    private function forDocument(array $quote, ?array $order, bool $fromOrder)
    {
        if (session('user_role') === 'dealer') {
            return redirect()->to('/dashboard')->with('errors', ["You don't have access to Best sheet size."]);
        }
        $custom = self::parseSizes((string) $this->request->getGet('sizes'));
        $strip  = (float) gt_setting('optimizer_min_strip', '0');

        // Replacement glass made in the shop is not part of what the customer bought.
        $rows = \Config\Database::connect()->query(
            'SELECT glass_id, glass_label, width, height, quantity, 0 box_id, ? at FROM quote_items
             WHERE quote_id = ? AND replaces_item_id IS NULL AND width > 0 AND height > 0 ORDER BY position',
            [(string) ($quote['created_at'] ?? date('Y-m-d H:i:s')), (int) $quote['id']]
        )->getResultArray();

        $stock = [];
        foreach ((new SheetModel())->where('is_active', 1)->findAll() as $s) {
            $stock[(int) $s['glass_id']][] = $s;
        }

        $key = 'sheet_sizes_' . md5(json_encode([$rows, $stock, $custom, $strip]));
        $r   = cache($key);
        if (! is_array($r)) {
            $r = self::build($rows, $stock, $custom, $strip);
            cache()->save($key, $r, 12 * 3600);
        }

        $name = $order ? 'Order ' . $order['order_number'] . ' · PO ' . $quote['po_number'] : 'Quote ' . $quote['po_number'];

        return view('reports/sheet_sizes', [
            'active' => $fromOrder ? 'orders' : 'quotes', 'title' => 'Best sheet size · ' . $name, 'range' => 'all', 'sizesText' => (string) $this->request->getGet('sizes'),
            'custom' => $custom, 'strip' => $strip, 'r' => $r,
            'doc' => [
                'name'    => $name,
                'project' => (string) ($quote['project_name'] ?? ''),
                'back'    => $fromOrder ? site_url('orders/' . $order['id']) : site_url("quotes/{$quote['id']}/edit"),
                'backTxt' => $fromOrder ? 'Order' : 'Quote',
                'list'    => site_url($fromOrder ? 'orders' : 'quotes'),
                'listTxt' => $fromOrder ? 'Orders' : 'Quotes',
            ],
        ]);
    }

    /** "96x130, 100 x 144" => [[96, 130], [100, 144]] (at most 8). */
    private static function parseSizes(string $text): array
    {
        preg_match_all('/(\d+(?:\.\d+)?)\s*[x×*]\s*(\d+(?:\.\d+)?)/iu', $text, $m, PREG_SET_ORDER);
        $out = [];
        foreach (array_slice($m, 0, 8) as $s) {
            if ((float) $s[1] >= 12 && (float) $s[2] >= 12 && (float) $s[1] <= 400 && (float) $s[2] <= 400) {
                $out[] = [(float) $s[1], (float) $s[2]];
            }
        }

        return $out;
    }

    private static function sizeKey(float $w, float $h): string
    {
        return min($w, $h) . 'x' . max($w, $h);
    }

    /** The whole report, ready for the view. */
    private static function build(array $rows, array $stock, array $custom, float $strip): array
    {
        @set_time_limit(300);

        // Candidate sizes: market sizes, every size in Glass Sheets and the ones typed in.
        $cands = [];
        $add   = static function (float $w, float $h, string $from) use (&$cands) {
            $k = self::sizeKey($w, $h);
            $cands[$k] ??= ['w' => $w, 'h' => $h, 'from' => $from];
            if ($cands[$k]['from'] === 'standard') {
                $cands[$k]['from'] = $from;   // a size in Glass Sheets or typed in shows as such
            }
        };
        foreach (self::STANDARD as [$w, $h]) {
            $add($w, $h, 'standard');
        }
        foreach ($stock as $list) {
            foreach ($list as $s) {
                $add((float) $s['width'], (float) $s['height'], 'stock');
            }
        }
        foreach ($custom as [$w, $h]) {
            $add($w, $h, 'custom');
        }

        // Pieces by glass and by box (each box was one optimizer run).
        $glass = [];
        $sizes = [];
        $first = null;
        $last  = null;
        foreach ($rows as $l) {
            $gid = (int) $l['glass_id'];
            $glass[$gid] ??= ['id' => $gid, 'label' => (string) $l['glass_label'], 'boxes' => [], 'pieces' => 0, 'area' => 0.0, 'maxW' => 0.0, 'maxH' => 0.0];
            $g   = &$glass[$gid];
            $w   = (float) $l['width'];
            $h   = (float) $l['height'];
            $qty = max(1, (int) $l['quantity']);
            for ($u = 0; $u < $qty; $u++) {
                $g['boxes'][(int) $l['box_id']][] = ['w' => $w, 'h' => $h];
            }
            $g['pieces'] += $qty;
            $g['area']   += $w * $h * $qty;
            $g['maxW']    = max($g['maxW'], min($w, $h));
            $g['maxH']    = max($g['maxH'], max($w, $h));
            unset($g);

            // Most common sizes, to the 1/8".
            $a  = round(min($w, $h) * 8) / 8;
            $b  = round(max($w, $h) * 8) / 8;
            $sk = $a . 'x' . $b;
            $sizes[$sk] ??= ['w' => $a, 'h' => $b, 'pcs' => 0];
            $sizes[$sk]['pcs'] += $qty;
            $first = $first === null || $l['at'] < $first ? $l['at'] : $first;
            $last  = $last === null || $l['at'] > $last ? $l['at'] : $last;
        }

        // Each glass on each size.
        foreach ($glass as &$g) {
            $own = [];
            foreach ($stock[$g['id']] ?? [] as $s) {
                $own[self::sizeKey((float) $s['width'], (float) $s['height'])] = $s;
            }
            $g['sizes'] = [];
            foreach ($cands as $k => $c) {
                $sheets = 0;
                $misfit = 0;
                $rem    = 0.0;
                foreach ($g['boxes'] as $pieces) {
                    $res     = SheetPlanner::simulate($pieces, $c['w'], $c['h'], $strip);
                    $sheets += $res['sheets'];
                    $misfit += $res['misfit'];
                    $rem    += $res['sheets'] ? (1 - $res['lastUsed']) * $c['w'] * $c['h'] : 0;
                }
                $sheetArea = $sheets * $c['w'] * $c['h'];
                $s         = $own[$k] ?? null;
                $perSqft   = $s && (float) $s['price'] > 0 ? (float) $s['price'] / ($c['w'] * $c['h'] / 144) : null;
                $g['sizes'][$k] = [
                    'w' => $c['w'], 'h' => $c['h'], 'from' => $s ? 'stock' : ($c['from'] === 'custom' ? 'custom' : 'standard'), 'sheets' => $sheets, 'misfit' => $misfit,
                    'sheetSqft' => $sheetArea / 144, 'yield' => $sheetArea > 0 ? self::placedArea($g, $c) / $sheetArea : 0,
                    'remSqft' => $rem / 144, 'perSqft' => $perSqft, 'cost' => $perSqft !== null ? $perSqft * $sheetArea / 144 : null,
                ];
            }
            // Best first: every piece fits, then most glass used, then fewer sheets.
            uasort($g['sizes'], static fn ($a, $b) => [$a['misfit'] > 0, -$a['yield'], $a['sheets']] <=> [$b['misfit'] > 0, -$b['yield'], $b['sheets']]);
            $g['best']    = array_key_first($g['sizes']);
            $inStock      = array_filter($g['sizes'], static fn ($s) => $s['from'] === 'stock' && ! $s['misfit']);
            $g['current'] = $inStock ? array_key_first($inStock) : null;
            $g['boxCount'] = count($g['boxes']);
            unset($g['boxes']);
        }
        unset($g);
        uasort($glass, static fn ($a, $b) => $b['area'] <=> $a['area']);

        // All glass together: the size that would serve the whole shop best.
        $all = [];
        foreach ($cands as $k => $c) {
            $all[$k] = ['w' => $c['w'], 'h' => $c['h'], 'from' => $c['from'], 'sheets' => 0, 'misfit' => 0, 'sheetSqft' => 0.0, 'pieceSqft' => 0.0, 'remSqft' => 0.0];
            foreach ($glass as $g) {
                $s = $g['sizes'][$k];
                $all[$k]['sheets']    += $s['sheets'];
                $all[$k]['misfit']    += $s['misfit'];
                $all[$k]['sheetSqft'] += $s['sheetSqft'];
                $all[$k]['pieceSqft'] += $s['yield'] * $s['sheetSqft'];
                $all[$k]['remSqft']   += $s['remSqft'];
            }
            $all[$k]['yield'] = $all[$k]['sheetSqft'] > 0 ? $all[$k]['pieceSqft'] / $all[$k]['sheetSqft'] : 0;
        }
        uasort($all, static fn ($a, $b) => [$a['misfit'] > 0, -$a['yield'], $a['sheets']] <=> [$b['misfit'] > 0, -$b['yield'], $b['sheets']]);

        // Sizes of the pieces: the most common ones, and how they spread by longest side.
        uasort($sizes, static fn ($a, $b) => $b['pcs'] <=> $a['pcs']);
        $bands = ['Up to 24"' => 24, '24" – 36"' => 36, '36" – 48"' => 48, '48" – 60"' => 60, '60" – 72"' => 72, '72" – 84"' => 84, '84" – 96"' => 96, 'Over 96"' => INF];
        $spread = array_fill_keys(array_keys($bands), 0);
        foreach ($sizes as $s) {
            foreach ($bands as $label => $max) {
                if ($s['h'] <= $max) {
                    $spread[$label] += $s['pcs'];
                    break;
                }
            }
        }
        $pieces = array_sum(array_column($glass, 'pieces'));

        return [
            'glass' => $glass, 'all' => $all, 'common' => array_slice($sizes, 0, 15, true), 'distinct' => count($sizes), 'spread' => $spread,
            'pieces' => $pieces, 'area' => array_sum(array_column($glass, 'area')) / 144, 'boxes' => array_sum(array_column($glass, 'boxCount')),
            'first' => $first, 'last' => $last, 'built' => date('Y-m-d H:i'),
        ];
    }

    /** Area of the glass's pieces that fit on the size (the ones that don't are left out of the yield). */
    private static function placedArea(array $g, array $c): float
    {
        $area = 0.0;
        foreach ($g['boxes'] as $pieces) {
            foreach ($pieces as $p) {
                if (($p['w'] <= $c['w'] && $p['h'] <= $c['h']) || ($p['h'] <= $c['w'] && $p['w'] <= $c['h'])) {
                    $area += $p['w'] * $p['h'];
                }
            }
        }

        return $area;
    }
}
