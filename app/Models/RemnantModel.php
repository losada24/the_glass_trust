<?php

namespace App\Models;

use CodeIgniter\Model;

class RemnantModel extends Model
{
    public const SHAPES  = ['rect' => 'Rectangle', 'L' => 'L shape'];
    public const CORNERS = ['tr' => 'Top right', 'tl' => 'Top left', 'br' => 'Bottom right', 'bl' => 'Bottom left'];

    protected $table         = 'remnants';
    protected $primaryKey    = 'id';
    protected $useTimestamps = true;
    protected $allowedFields = ['code', 'glass_id', 'shape', 'width', 'height', 'notch_width', 'notch_height', 'notch_corner', 'quantity', 'location', 'source', 'notes', 'status', 'created_by', 'box_id', 'plan_no', 'recut_box_id', 'recut_plan_no', 'recut_from'];

    /** Remnants joined with their glass specs, available first, newest first. */
    public function withGlass(): array
    {
        return $this->select('remnants.*, glass.thickness, glass.glass_type, glass.category, glass.laminate, glass.interior_glass, glass.exterior_tint, glass.description')
            ->join('glass', 'glass.id = remnants.glass_id')
            ->orderBy("remnants.status <> 'available'", '', false)->orderBy('remnants.id', 'DESC')
            ->findAll();
    }

    /**
     * Remnants that cannot be used yet: they come from a sheet of a box in production (or a remnant was cut there and
     * this is what is left of it) and that sheet still has glass to cut, so the leftover does not exist yet.
     * They can be edited, deleted or marked broken, but the optimizer does not offer them until every piece of that
     * sheet is cut (box_sheets.cut_at, set by Factory Point). Returns [remnant id => ['box' => BOX-0001, 'sheet' => n]].
     */
    public function lockedIds(?array $ids = null): array
    {
        // Sheets cut out of plan order are checked again first, so their remnants unlock as soon as the sheet is cut.
        try {
            (new BoxSheetModel())->syncOpen();
        } catch (\Throwable $e) {
            log_message('error', 'Remnant lock sync: ' . $e->getMessage());
        }
        $q = $this->db->table('remnants r')->select('r.id, b.box_number, s.plan_no')
            ->join('production_boxes b', 'b.id = COALESCE(r.recut_box_id, r.box_id)', 'inner', false)
            ->join('box_sheets s', 's.box_id = b.id AND s.plan_no = COALESCE(r.recut_plan_no, r.plan_no)', 'inner', false)
            ->where('b.status', 'production')->where('s.cut_at', null)->where('r.status', 'available');
        if ($ids !== null) {
            if (! $ids) {
                return [];
            }
            $q->whereIn('r.id', $ids);
        }
        $out = [];
        foreach ($q->get()->getResultArray() as $row) {
            $out[(int) $row['id']] = ['box' => (string) $row['box_number'], 'sheet' => (int) $row['plan_no']];
        }

        return $out;
    }

    /** Next free code: REM-0001, REM-0002… */
    public function nextCode(): string
    {
        $last = $this->select('code')->like('code', 'REM-', 'after')->orderBy('id', 'DESC')->first();
        $n    = $last && preg_match('/^REM-(\d+)$/', $last['code'], $m) ? (int) $m[1] + 1 : 1;
        while ($this->where('code', sprintf('REM-%04d', $n))->countAllResults() > 0) {
            $n++;
        }

        return sprintf('REM-%04d', $n);
    }

    /**
     * Remnants of a box's cutting plan, created when its file is downloaded: every leftover of each sheet
     * (plans = [{rems: [{w, h}]}] in tenths of a mm) big enough to make a piece (the minimum size in
     * Settings, or 6" × 6"). A new download replaces the remnants the last one made that are still available.
     */
    public function fromPlans(array $box, array $plans, ?int $onlyFirst = null, array $skip = []): int
    {
        if ($onlyFirst !== null) {
            $plans = array_slice($plans, 0, $onlyFirst); // plans past the remnants picked are not real sheets
        }
        // (a remnant of it that was cut since in another box is real glass with its new size: it stays)
        // Their codes are kept for the same leftover (same sheet and size), so labels and QR codes already printed still scan.
        $oldCodes = $this->where('box_id', $box['id'])->where('status', 'available')->where('recut_box_id', null)->findAll();
        $this->where('box_id', $box['id'])->where('status', 'available')->where('recut_box_id', null)->delete();
        [$minW, $minH] = \App\Libraries\OptimizerSettings::remnantMin();   // Settings → Optimizer → Remnants
        $fits = static fn ($w, $h) => ($w >= $minW && $h >= $minH) || ($h >= $minW && $w >= $minH);
        $n    = 0;
        foreach ($plans as $i => $plan) {
            foreach ((array) ($plan['rems'] ?? []) as $j => $r) {
                if (isset($skip[$i]) && $skip[$i] === $j) {
                    continue; // this leftover is the remnant that was cut, with its new size
                }
                $w = round((float) ($r['w'] ?? 0) / 254, 3); // tenths of a mm -> inches
                $h = round((float) ($r['h'] ?? 0) / 254, 3);
                if (! $fits($w, $h)) {
                    continue;
                }
                $code = null;
                foreach ($oldCodes as $k => $o) {
                    $same = (abs($o['width'] - $w) < .01 && abs($o['height'] - $h) < .01) || (abs($o['width'] - $h) < .01 && abs($o['height'] - $w) < .01);
                    if ((int) $o['plan_no'] === $i + 1 && $same) {
                        $code = $o['code'];
                        unset($oldCodes[$k]);
                        break;
                    }
                }
                $this->insert([
                    'code' => $code ?? $this->nextCode(), 'glass_id' => (int) $box['glass_id'], 'shape' => 'rect', 'width' => $w, 'height' => $h,
                    'quantity' => 1, 'source' => $box['box_number'] . ' · sheet ' . ($i + 1), 'notes' => 'Saved from the optimization',
                    'status' => 'available', 'created_by' => session('user_id'), 'box_id' => (int) $box['id'], 'plan_no' => $i + 1,
                ]);
                $n++;
            }
        }

        return $n;
    }

    /**
     * A remnant used as the sheet of plan $planIdx keeps its code: it takes the size of the biggest usable leftover
     * of that plan, or becomes "used" when nothing usable is left. What it was before is saved so the box can be
     * taken back from production. Returns the index of the leftover it took (to skip it in fromPlans), or null.
     */
    public function recut(array $rem, array $box, array $plan, int $planIdx = 0): ?int
    {
        [$minW, $minH] = \App\Libraries\OptimizerSettings::remnantMin();   // Settings → Optimizer → Remnants
        $best = null;
        foreach ((array) ($plan['rems'] ?? []) as $j => $r) {
            $w = round((float) ($r['w'] ?? 0) / 254, 3); // tenths of a mm -> inches
            $h = round((float) ($r['h'] ?? 0) / 254, 3);
            if ((($w >= $minW && $h >= $minH) || ($h >= $minW && $w >= $minH)) && (! $best || $w * $h > $best[1] * $best[2])) {
                $best = [$j, $w, $h];
            }
        }
        $was  = array_intersect_key($rem, array_flip(['shape', 'width', 'height', 'notch_width', 'notch_height', 'notch_corner', 'source', 'notes', 'status']));
        $trim = static fn ($n) => rtrim(rtrim(number_format((float) $n, 3, '.', ''), '0'), '.');
        $data = ['recut_box_id' => (int) $box['id'], 'recut_plan_no' => $planIdx + 1, 'recut_from' => json_encode($was)];
        if ($best) {
            [$j, $w, $h] = $best;
            $this->update($rem['id'], $data + [
                'shape' => 'rect', 'width' => $w, 'height' => $h, 'notch_width' => 0, 'notch_height' => 0, 'status' => 'available',
                'source' => $box['box_number'] . ' · sheet ' . ($planIdx + 1),
                'notes'  => trim('Cut in ' . $box['box_number'] . ': was ' . $trim($rem['width']) . '" × ' . $trim($rem['height']) . '". ' . (string) $rem['notes']),
            ]);

            return $j;
        }
        $this->update($rem['id'], $data + ['status' => 'used']);

        return null;
    }

    /** "Back from production" of a box: the remnants it cut get back the size and status they had. */
    public function undoRecut(int $boxId): void
    {
        foreach ($this->where('recut_box_id', $boxId)->findAll() as $r) {
            $was = json_decode((string) $r['recut_from'], true) ?: [];
            $this->update($r['id'], $was + ['status' => 'available', 'recut_box_id' => null, 'recut_plan_no' => null, 'recut_from' => null]);
        }
    }

    /** The biggest rectangle that can be cut from a remnant [w, h] (an L shape gives up its cut-out corner). */
    public static function usable(array $r): array
    {
        $w = (float) $r['width'];
        $h = (float) $r['height'];
        if (($r['shape'] ?? 'rect') !== 'L') {
            return [$w, $h];
        }
        $a = [$w - (float) $r['notch_width'], $h];
        $b = [$w, $h - (float) $r['notch_height']];

        return $a[0] * $a[1] >= $b[0] * $b[1] ? $a : $b;
    }

    /**
     * How many of these pieces ([[w, h], ...], one per unit) fit together on a W × H piece of glass and the
     * area they take [count, sq in], laid out in rows (a simple estimate of what the optimizer can place).
     */
    public static function packCount(float $W, float $H, array $units): array
    {
        $best = [0, 0.0];
        foreach ([[$W, $H], [$H, $W]] as [$sw, $sh]) {
            // Biggest pieces first; each row is as tall as its first piece.
            usort($units, static fn ($a, $b) => max($b) <=> max($a));
            $rows = [];          // [height, used width]
            $usedH = 0.0;
            $n = 0;
            $area = 0.0;
            foreach ($units as [$pw, $ph]) {
                $placed = false;
                foreach ($rows as &$row) {
                    foreach ([[$pw, $ph], [$ph, $pw]] as [$a, $b]) {
                        if ($b <= $row[0] && $row[1] + $a <= $sw) {
                            $row[1] += $a;
                            $placed = true;
                            break 2;
                        }
                    }
                }
                unset($row);
                if (! $placed) {
                    // A new row: lay the piece with its short side up when it fits that way.
                    foreach ([[max($pw, $ph), min($pw, $ph)], [min($pw, $ph), max($pw, $ph)]] as [$a, $b]) {
                        if ($a <= $sw && $usedH + $b <= $sh) {
                            $rows[] = [$b, $a];
                            $usedH += $b;
                            $placed = true;
                            break;
                        }
                    }
                }
                if ($placed) {
                    $n++;
                    $area += $pw * $ph;
                }
            }
            $best = max($best, [$n, $area]);
        }

        return $best;
    }

    /**
     * Available remnants of a glass that can take every one of these pieces ([[w, h, qty], ...]), the one that
     * leaves the least waste first. A remnant only gets used when the whole job fits in it (in its copies, when
     * there are several of the same size); otherwise the job goes on Glass Sheets.
     * fits = pieces it takes (= total), total = all pieces, waste = sq in left over after cutting them.
     */
    /** Piece margin of the optimizer (V40 "Piece margin") in inches: 0 by default. */
    private const OPT_MARGIN = 0.0;

    public function suggestFor(int $glassId, array $pieces): array
    {
        $units = [];
        foreach ($pieces as [$pw, $ph, $qty]) {
            for ($i = 0; $i < max(1, (int) $qty); $i++) {
                $units[] = [(float) $pw, (float) $ph];
            }
        }
        $out    = [];
        $locked = $this->lockedIds();   // leftovers of sheets still being cut in a box in production
        foreach ($this->where(['glass_id' => $glassId, 'status' => 'available'])->findAll() as $r) {
            if (isset($locked[(int) $r['id']])) {
                continue;
            }
            [$w, $h] = self::usable($r);
            // The optimizer trims its piece margin (1 cm) off each edge first.
            $cw = $w - 2 * self::OPT_MARGIN;
            $ch = $h - 2 * self::OPT_MARGIN;
            [$fits, $used] = $units && $cw > 0 && $ch > 0 ? self::packCount($cw, $ch, $units) : [0, 0.0];
            if ($units && $cw > 0 && $ch > 0 && $fits < count($units)) {
                // The row estimate is rough: ask the sheet planner too (all pieces on as many copies as there are).
                $plan = \App\Libraries\SheetPlanner::plan(array_map(static fn ($u) => ['w' => $u[0], 'h' => $u[1]], $units),
                    [['width' => $cw, 'height' => $ch]], (float) gt_setting('optimizer_min_strip', '0'));
                if (! $plan['misfit'] && count($plan['plans']) <= max(1, (int) $r['quantity'])) {
                    [$fits, $used] = [count($units), $plan['area']];
                }
            }
            if ($units && $fits >= count($units)) {
                $out[] = $r + ['use_w' => $w, 'use_h' => $h, 'fits' => $fits, 'total' => count($units), 'waste' => $w * $h - $used];
            }
        }
        usort($out, static fn ($a, $b) => [$b['fits'] >= $b['total'], $a['waste']] <=> [$a['fits'] >= $a['total'], $b['waste']]);

        return $out;
    }

    /** Usable area in sq ft (an L shape is the rectangle minus its cut-out corner). */
    public static function area(array $r): float
    {
        $a = (float) $r['width'] * (float) $r['height'];
        if (($r['shape'] ?? 'rect') === 'L') {
            $a -= (float) $r['notch_width'] * (float) $r['notch_height'];
        }

        return $a / 144;
    }
}
