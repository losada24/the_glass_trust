<?php

namespace App\Libraries;

/**
 * Suggests how to cut pieces from Glass Sheets: MaxRects (best short side fit) with 90° rotation and
 * a small gap between pieces. It tries every sheet size of the glass and keeps the one that wastes
 * the least glass. Measures in inches. With a minimum strip (Settings → Cutting file), a piece is not
 * placed where it would leave a strip of glass narrower than that beside it, unless the sheet forces it or
 * keeping it would take one more sheet.
 */
class SheetPlanner
{
    public const GAP = 0.125;

    /**
     * pieces = [{uid, unit, w, h, ...}], sizes = [{id, width, height, quantity, supplier}].
     * Returns [sheet => size used or null, plans => [[w, h, placed => [{piece, x, y, w, h, rot}], used]],
     *          misfit => pieces bigger than every sheet, yield => 0..1, area => piece area].
     */
    public static function plan(array $pieces, array $sizes, float $minStrip = 0): array
    {
        $best = null;
        foreach ($sizes as $s) {
            $W = (float) $s['width'];
            $H = (float) $s['height'];
            if ($W <= 0 || $H <= 0) {
                continue;
            }
            [$plans, $misfit] = self::bestPack($pieces, $W, $H, $minStrip);
            if ($minStrip > 0) {
                // The minimum strip never costs a sheet.
                $loose = self::bestPack($pieces, $W, $H, 0);
                if ([count($loose[1]), count($loose[0])] < [count($misfit), count($plans)]) {
                    [$plans, $misfit] = $loose;
                }
            }
            $area  = array_sum(array_map(static fn ($p) => $p['w'] * $p['h'], array_filter($pieces, static fn ($p) => ! in_array($p, $misfit, true))));
            $sheet = count($plans) * $W * $H;
            $cand  = ['sheet' => $s, 'plans' => $plans, 'misfit' => $misfit, 'area' => $area, 'yield' => $sheet > 0 ? $area / $sheet : 0];
            // Fewer pieces left out first, then less glass used, then fewer sheets.
            if ($best === null || [count($misfit), $sheet, count($plans)] < [count($best['misfit']), count($best['plans']) * (float) $best['sheet']['width'] * (float) $best['sheet']['height'], count($best['plans'])]) {
                $best = $cand;
            }
        }

        return $best ?? ['sheet' => null, 'plans' => [], 'misfit' => $pieces, 'area' => 0, 'yield' => 0];
    }

    /**
     * How many W x H sheets the pieces take with the optimizer's guillotine cuts (rows first or columns
     * first, longest side or area first), for the sheet size report. Lighter than plan(): no date order
     * and no MaxRects. Returns [sheets, misfit => pieces bigger than the sheet, lastUsed => 0..1 of the last sheet].
     */
    public static function simulate(array $pieces, float $W, float $H, float $minStrip = 0): array
    {
        $keys = [
            static fn ($p) => [max($p['w'], $p['h']), $p['w'] * $p['h']],
            static fn ($p) => [$p['w'] * $p['h'], max($p['w'], $p['h'])],
        ];
        $best = null;
        foreach ($keys as $key) {
            $sorted = $pieces;
            usort($sorted, static fn ($a, $b) => $key($b) <=> $key($a));
            // The minimum strip never costs a sheet (as in plan()).
            foreach (array_unique([$minStrip, 0.0]) as $strip) {
                foreach ([false, true] as $vertical) {
                    [$plans, $misfit] = self::guillotine($sorted, $W, $H, (float) $strip, $vertical);
                    $score = [count($misfit), count($plans), $plans ? end($plans)['used'] : 0];
                    if ($best === null || $score < $best) {
                        $best = $score;
                    }
                }
            }
        }

        return ['sheets' => $best[1], 'misfit' => $best[0], 'lastUsed' => $best[2]];
    }

    /**
     * Tries a few orders (longest side, area, width, height, perimeter) and keeps the one with fewer
     * sheets, then the one that keeps the oldest orders first, then the fullest sheets.
     */
    private static function bestPack(array $pieces, float $W, float $H, float $minStrip): array
    {
        $keys = [
            static fn ($p) => [max($p['w'], $p['h']), $p['w'] * $p['h']],
            static fn ($p) => [$p['w'] * $p['h'], max($p['w'], $p['h'])],
            static fn ($p) => [$p['w'], $p['h']],
            static fn ($p) => [$p['h'], $p['w']],
            static fn ($p) => [$p['w'] + $p['h'], $p['w'] * $p['h']],
        ];
        // Oldest orders first: their pieces fill the first sheets, so they are cut first. Ordering by
        // size alone is only used when it saves a sheet.
        $best = null;
        foreach ([true, false] as $byDate) {
            foreach ($keys as $key) {
                $sorted = $pieces;
                usort($sorted, static fn ($a, $b) => ($byDate ? [$a['date'] ?? '', $key($b)] : [$key($b)]) <=> ($byDate ? [$b['date'] ?? '', $key($a)] : [$key($a)]));
                // MaxRects, and guillotine cuts like the machine's optimizer (rows first or columns first).
                foreach ([null, false, true] as $vertical) {
                    $res   = $vertical === null ? self::pack($sorted, $W, $H, $minStrip) : self::guillotine($sorted, $W, $H, $minStrip, $vertical);
                    $score = [count($res[1]), count($res[0]), $byDate ? 0 : 1, $res[0] ? -max(array_column($res[0], 'used')) : 0, $res[0] ? end($res[0])['used'] : 0];
                    if ($best === null || $score < $best[0]) {
                        $best = [$score, $res];
                    }
                }
            }
        }

        return $best[1];
    }

    /** Packs the pieces, in the order given, into as many W x H sheets as needed. */
    private static function pack(array $pieces, float $W, float $H, float $minStrip = 0): array
    {
        $g      = self::GAP;
        // Leftover beside the piece (the gap already counted) that is glass but narrower than the minimum.
        $sliver = static function (float $left) use ($minStrip, $g): bool {
            $left -= $g;

            return $minStrip > 0 && $left > 1e-9 && $left < $minStrip - 1e-9;
        };
        $misfit = [];
        $todo   = [];
        foreach ($pieces as $p) {
            $fits = ($p['w'] <= $W && $p['h'] <= $H) || ($p['h'] <= $W && $p['w'] <= $H);
            $fits ? $todo[] = $p : $misfit[] = $p;
        }
        $plans = [];
        while ($todo) {
            // Free rectangles grow by the gap so pieces touching the sheet edge need no gap there.
            $free   = [[0, 0, $W + $g, $H + $g]];
            $placed = [];
            $left   = [];
            foreach ($todo as $p) {
                $pick = null;
                // The sheet itself leaves a narrow strip with this piece whichever way it goes: allow it.
                $forced = true;
                foreach ([[$p['w'], $p['h']], [$p['h'], $p['w']]] as [$w, $h]) {
                    if ($w <= $W && $h <= $H && ! $sliver($W - $w + $g) && ! $sliver($H - $h + $g)) {
                        $forced = false;
                    }
                }
                foreach ([[$p['w'], $p['h'], 0], [$p['h'], $p['w'], 90]] as [$w, $h, $rot]) {
                    $w += $g;
                    $h += $g;
                    foreach ($free as $f) {
                        if ($w <= $f[2] + 1e-9 && $h <= $f[3] + 1e-9 && ($forced || (! $sliver($f[2] - $w + $g) && ! $sliver($f[3] - $h + $g)))) {
                            $score = [min($f[2] - $w, $f[3] - $h), max($f[2] - $w, $f[3] - $h)];
                            if ($pick === null || $score < $pick[0]) {
                                $pick = [$score, $f[0], $f[1], $w, $h, $rot];
                            }
                        }
                    }
                }
                if ($pick === null) {
                    $left[] = $p;
                    continue;
                }
                [, $x, $y, $w, $h, $rot] = $pick;
                $placed[] = ['piece' => $p, 'x' => $x, 'y' => $y, 'w' => $w - $g, 'h' => $h - $g, 'rot' => $rot];
                $free     = self::split($free, [$x, $y, $w, $h]);
            }
            if (! $placed) {
                $misfit = array_merge($misfit, $left);
                break;
            }
            $used    = array_sum(array_map(static fn ($r) => $r['w'] * $r['h'], $placed));
            $plans[] = ['w' => $W, 'h' => $H, 'placed' => $placed, 'used' => $used / ($W * $H)];
            $todo    = $left;
        }

        return [$plans, $misfit];
    }

    /**
     * Guillotine packing as the V40 optimizer does it: each piece goes in the free rectangle that fits it most
     * tightly, and that rectangle is split at the piece's edges into the strip beside it and the strip above it.
     */
    private static function guillotine(array $pieces, float $W, float $H, float $minStrip, bool $vertical): array
    {
        $g      = self::GAP;
        $sliver = static fn (float $left) => $minStrip > 0 && $left > 1e-9 && $left < $minStrip - 1e-9;
        $misfit = [];
        $todo   = [];
        foreach ($pieces as $p) {
            $fits = ($p['w'] <= $W && $p['h'] <= $H) || ($p['h'] <= $W && $p['w'] <= $H);
            $fits ? $todo[] = $p : $misfit[] = $p;
        }
        $plans = [];
        while ($todo) {
            $free   = [[0, 0, $W + $g, $H + $g]];   // grown by the gap: no gap needed at the sheet edge
            $placed = [];
            $left   = [];
            foreach ($todo as $p) {
                $forced = true;
                foreach ([[$p['w'], $p['h']], [$p['h'], $p['w']]] as [$w, $h]) {
                    if ($w <= $W && $h <= $H && ! $sliver($W - $w) && ! $sliver($H - $h)) {
                        $forced = false;
                    }
                }
                $pick = null;
                foreach ($free as $i => $f) {
                    foreach ([[$p['w'], $p['h'], 0], [$p['h'], $p['w'], 90]] as [$w, $h, $rot]) {
                        $w += $g;
                        $h += $g;
                        if ($w > $f[2] + 1e-9 || $h > $f[3] + 1e-9 || (! $forced && ($sliver($f[2] - $w) || $sliver($f[3] - $h)))) {
                            continue;
                        }
                        $score = [min($f[2] - $w, $f[3] - $h), $f[2] * $f[3] - $w * $h, $f[1], $f[0]];
                        if ($pick === null || $score < $pick[0]) {
                            $pick = [$score, $i, $w, $h, $rot];
                        }
                    }
                }
                if ($pick === null) {
                    $left[] = $p;
                    continue;
                }
                [, $i, $w, $h, $rot] = $pick;
                $f = $free[$i];
                unset($free[$i]);
                $placed[] = ['piece' => $p, 'x' => $f[0], 'y' => $f[1], 'w' => $w - $g, 'h' => $h - $g, 'rot' => $rot];
                if ($f[2] - $w > 1e-9) {
                    $free[] = [$f[0] + $w, $f[1], $f[2] - $w, $vertical ? $f[3] : $h];
                }
                if ($f[3] - $h > 1e-9) {
                    $free[] = [$f[0], $f[1] + $h, $vertical ? $w : $f[2], $f[3] - $h];
                }
            }
            if (! $placed) {
                $misfit = array_merge($misfit, $left);
                break;
            }
            $used    = array_sum(array_map(static fn ($r) => $r['w'] * $r['h'], $placed));
            $plans[] = ['w' => $W, 'h' => $H, 'placed' => $placed, 'used' => $used / ($W * $H)];
            $todo    = $left;
        }

        return [$plans, $misfit];
    }

    /** MaxRects: cut the used rectangle out of every free one, then drop free rectangles inside others. */
    private static function split(array $free, array $u): array
    {
        $out = [];
        foreach ($free as $f) {
            if ($u[0] >= $f[0] + $f[2] || $u[0] + $u[2] <= $f[0] || $u[1] >= $f[1] + $f[3] || $u[1] + $u[3] <= $f[1]) {
                $out[] = $f;
                continue;
            }
            if ($u[0] > $f[0]) {
                $out[] = [$f[0], $f[1], $u[0] - $f[0], $f[3]];
            }
            if ($u[0] + $u[2] < $f[0] + $f[2]) {
                $out[] = [$u[0] + $u[2], $f[1], $f[0] + $f[2] - $u[0] - $u[2], $f[3]];
            }
            if ($u[1] > $f[1]) {
                $out[] = [$f[0], $f[1], $f[2], $u[1] - $f[1]];
            }
            if ($u[1] + $u[3] < $f[1] + $f[3]) {
                $out[] = [$f[0], $u[1] + $u[3], $f[2], $f[1] + $f[3] - $u[1] - $u[3]];
            }
        }
        $keep = [];
        foreach ($out as $i => $a) {
            foreach ($out as $j => $b) {
                if ($i !== $j && $a[0] >= $b[0] && $a[1] >= $b[1] && $a[0] + $a[2] <= $b[0] + $b[2] && $a[1] + $a[3] <= $b[1] + $b[3] && ($a !== $b || $i > $j)) {
                    continue 2;
                }
            }
            $keep[] = $a;
        }

        return $keep;
    }
}
