<?php

namespace App\Libraries;

/**
 * Settings → Labels: the size of every printed label (glass, remnant, rack) and how it is printed,
 * from the browser print dialog ("normal") or as ZPL sent to a Zebra printer.
 */
class LabelPrint
{
    /** Key => [name, width in, height in, hint]. Labels are always 4 in wide; the height changes. */
    public const SIZES = [
        '2x4' => ['2 × 4 in', 4.0, 2.0, 'Default'],
        '1x4' => ['1 × 4 in', 4.0, 1.0, 'Narrow strip'],
        '4x4' => ['4 × 4 in', 4.0, 4.0, 'Square'],
        '4x6' => ['4 × 6 in', 4.0, 6.0, 'Shipping size'],
    ];

    public const FORMATS = [
        'normal' => ['Normal print', 'Browser print dialog, any printer'],
        'zpl'    => ['ZPL (Zebra)', 'Sent straight to a Zebra printer'],
    ];

    public const DPIS = ['203' => '203 dpi (8 dots/mm)', '300' => '300 dpi (12 dots/mm)', '600' => '600 dpi (24 dots/mm)'];

    public static function size(): string
    {
        $s = (string) gt_setting('label_size', '2x4');

        return isset(self::SIZES[$s]) ? $s : '2x4';
    }

    /** @return array{0: float, 1: float} width and height in inches */
    public static function dims(): array
    {
        return [self::SIZES[self::size()][1], self::SIZES[self::size()][2]];
    }

    public static function format(): string
    {
        return gt_setting('label_format', 'normal') === 'zpl' ? 'zpl' : 'normal';
    }

    public static function isZpl(): bool
    {
        return self::format() === 'zpl';
    }

    public static function dpi(): int
    {
        $d = (string) gt_setting('label_dpi', '203');

        return isset(self::DPIS[$d]) ? (int) $d : 203;
    }

    /** Class for <body>, e.g. "lbl-2x4": each label view styles the other sizes from it. */
    public static function bodyClass(): string
    {
        return 'lbl-' . self::size();
    }

    /** Page and label size for the chosen size (goes after the view's own styles). */
    public static function css(): string
    {
        [$w, $h] = self::dims();

        return "<style>@page { size: {$w}in {$h}in; margin: 0; } .label { width: {$w}in; height: {$h}in; }</style>";
    }

    /** The page that sends a ZPL label to the Zebra printer (or downloads it). */
    public static function zplPage(string $title, string $zpl): string
    {
        return view('labels/zpl', ['title' => $title, 'zpl' => $zpl, 'file' => preg_replace('/[^A-Za-z0-9_-]+/', '-', $title) . '.zpl'], ['saveData' => false]);
    }

    /**
     * ZPL for one label. $d: title (code, top right), sub (under the title), big (size or rack code),
     * lines (list of [text, max lines, optional size factor]), info (list of [name, value]), code (barcode / QR), center (rack style).
     */
    public static function zpl(array $d): string
    {
        [$W, $H] = self::dims();
        $z       = new Zpl(self::dpi(), $W, $H);
        $company = (string) gt_setting('app_name', 'Glass Trust');
        $qr      = Barcode::type() === 'qr';
        $size    = self::size();
        $center  = ! empty($d['center']);
        $lines   = array_values(array_filter($d['lines'] ?? [], static fn ($l) => trim((string) $l[0]) !== ''));
        $info    = $d['info'] ?? [];

        if ($size === '1x4') {
            // One strip: text on the left, the code on the right.
            $m  = .06;
            $tw = $qr ? $W - 2 * $m - ($H - 2 * $m) - .12 : 2.1;   // a QR is narrower than a barcode: the text takes the rest
            $y  = $m;
            if ($center) {
                $y += $z->text($m, $y, $tw, .3, $d['big'], 1, 'L', true) + .03;
            } else {
                $y += $z->text($m, $y, $tw, .2, $d['title'], 1, 'L', true) + .02;
                if (($d['sub'] ?? '') !== '') {
                    $y += $z->text($m, $y, $tw, .09, $d['sub']) + .03;
                }
                $y += $z->text($m, $y, $tw, .17, $d['big'], 1, 'L', true) + .02;
            }
            foreach ($lines as $l) {
                [$t, $n] = $l;
                $lh      = .09 * ($l[2] ?? 1);   // the reference a little bigger
                if ($y + $lh > $H - $m) {
                    break;
                }
                $n  = max(1, min((int) $n, (int) floor(($H - $m - $y) / ($lh * 1.15))));   // wraps while there is room (the reference)
                $y += $z->text($m, $y, $tw, $lh, $t, $n) + .02;
            }
            $cx = $m + $tw + .06;
            $cw = $W - $m - $cx;
            if ($qr) {
                $z->qr($cx + $cw - ($H - 2 * $m), $m, $H - 2 * $m, $d['code']);
            } else {
                $z->barcode($cx, $m + .02, $cw, $H - 2 * $m - .16, $d['code']);
                $z->text($cx, $H - $m - .1, $cw, .09, $d['code'], 1, 'C');
            }

            return $z->build();
        }

        // 2 x 4, 4 x 4 and 4 x 6: header, body, code at the bottom.
        $p = [
            '2x4' => ['m' => .08, 'title' => .26, 'sub' => .1, 'big' => .22, 'line' => .11, 'info' => .1, 'code' => .34, 'qr' => .52, 'hero' => .42],
            '4x4' => ['m' => .14, 'title' => .38, 'sub' => .15, 'big' => .36, 'line' => .17, 'info' => .15, 'code' => .8, 'qr' => 1.25, 'hero' => .7],
            '4x6' => ['m' => .18, 'title' => .48, 'sub' => .19, 'big' => .48, 'line' => .22, 'info' => .19, 'code' => 1.2, 'qr' => 1.8, 'hero' => .9],
        ][$size];
        $m  = $p['m'];
        $cw = $W - 2 * $m;
        $y  = $m;

        // Header: company name on the left, the code (or "RACK") on the right, then a line.
        $z->text($m, $y + ($p['title'] - $p['title'] * .6) / 2, $cw * .45, $p['title'] * .6, $company, 1, 'L', true);
        $th = $z->text($m + $cw * .4, $y, $cw * .6, $p['title'], $d['title'], 1, 'R', true);
        $y += $th + .02;
        if (($d['sub'] ?? '') !== '') {
            $y += $z->text($m + $cw * .3, $y, $cw * .7, $p['sub'], $d['sub'], 1, 'R') + .02;
        }
        $y += .02;
        $z->rule($m, $y, $cw, max(2, (int) round(self::dpi() / 100)));
        $y += .06;

        // Code at the bottom.
        $codeH = $qr ? $p['qr'] : $p['code'];
        $top   = $H - $m - $codeH;
        if ($qr && $center) {
            $z->qr($m + ($cw - $codeH) / 2, $top, $codeH, $d['code']);   // the rack code is already printed big
        } elseif ($qr) {
            $z->qr($m, $top, $codeH, $d['code']);
            $z->text($m + $codeH + .12, $top + $codeH / 2 - $p['big'] * .35, $cw - $codeH - .12, $p['big'] * .7, $d['code'], 1, 'L', true);
        } else {
            $z->barcode($m, $top, $cw, $codeH - $p['info'] - .03, $d['code']);
            $z->text($m, $H - $m - $p['info'], $cw, $p['info'], $d['code'], 1, 'C', true);
        }
        $bottom = $top - .04;

        // Body.
        if ($center) {
            $y += $z->text($m, $y + .02, $cw, $p['hero'], $d['big'], 1, 'C', true) + .06;
            foreach ($lines as [$t, $n]) {
                $y += $z->text($m, $y, $cw, $p['line'] * 1.1, $t, $n, 'C') + .03;
            }

            return $z->build();
        }
        $wide = $size === '2x4';            // info in a right column; on the big labels it goes under the text, two columns
        $lw   = $wide ? $cw * .56 : $cw;
        $y0   = $y;
        $y   += $z->text($m, $y, $lw, $p['big'], $d['big'], 1, 'L', true) + .03;
        foreach ($lines as $l) {
            [$t, $n] = $l;
            $lh      = $p['line'] * ($l[2] ?? 1);   // the reference bigger than the other lines
            $n       = max(1, min($n, (int) floor(($bottom - $y) / ($lh * 1.15))));
            if ($y + $lh > $bottom) {
                break;
            }
            $y += $z->text($m, $y, $lw, $lh, $t, $n) + .02;
        }
        if ($info) {
            $rowH = $p['info'] * 1.3;
            if ($wide) {
                $x = $m + $cw * .58;
                $iy = $y0;
                foreach ($info as [$k, $v]) {
                    if ($iy + $p['info'] > $bottom) {
                        break;
                    }
                    $z->text($x, $iy, $cw * .42, $p['info'], $k . ': ' . $v);
                    $iy += $rowH;
                }
            } else {
                $y   += .06;
                $half = (int) ceil(count($info) / 2);
                foreach ($info as $i => [$k, $v]) {
                    $iy = $y + ($i % $half) * $rowH;
                    if ($iy + $p['info'] > $bottom) {
                        continue;
                    }
                    $z->text($m + ($i < $half ? 0 : $cw / 2), $iy, $cw / 2 - .06, $p['info'], $k . ': ' . $v);
                }
            }
        }

        return $z->build();
    }

    /** Inches as on the glass label: 48 7/8, 23 1/4, 48 (whole inches plus the fraction to the nearest 1/16). */
    public static function inches(float $v): string
    {
        $whole = (int) floor($v);
        $n     = (int) round(($v - $whole) * 16);
        if ($n === 16) {
            return (string) ($whole + 1);
        }
        if ($n === 0) {
            return (string) $whole;
        }
        $d = 16;
        while ($n % 2 === 0) {
            $n /= 2;
            $d /= 2;
        }

        return ($whole ? $whole . ' ' : '') . $n . '/' . $d;
    }

    /** The size in whole millimetres: 1241 × 591 mm. */
    public static function mm(float $w, float $h, string $x = '×'): string
    {
        return (int) round($w * 25.4) . ' ' . $x . ' ' . (int) round($h * 25.4) . ' mm';
    }

    /** Glass label data (factory/label view). */
    public static function glassZpl(array $g): string
    {
        $num  = static fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
        $cust = trim(($g['cust']['company'] ?? '') !== '' ? $g['cust']['company'] : ($g['cust']['name'] ?? ''));
        $qty  = (int) $g['quantity'];

        return self::zpl([
            'title' => (string) $g['uid'],
            'sub'   => $g['po_number'] . ($g['order_number'] ? ' · ' . $g['order_number'] : ''),
            'big'   => self::inches((float) $g['width']) . '" x ' . self::inches((float) $g['height']) . '"  x ' . $qty,
            // The size in mm under it; the reference always whole (its own lines, not cut in the info column).
            'lines' => [[self::mm((float) $g['width'], (float) $g['height'], 'x'), 1], [(string) $g['glass_label'], self::size() === '1x4' ? 1 : 2],
                [($g['reference'] ?? '') !== '' && $g['reference'] !== null ? 'Ref: ' . $g['reference'] : '', 3, 1.3], [(string) ($g['description'] ?? ''), 1]],
            'info'  => [
                ['Mark', ($g['mark'] ?? '') !== '' && $g['mark'] !== null ? $g['mark'] : '-'],
                ['Weight', $num(round($qty > 0 ? (float) $g['weight_lb'] / $qty : (float) $g['weight_lb'], 1)) . ' lb' . ($qty > 1 ? ' each' : '')],
                ['Line', (int) $g['line_no'] . ' of ' . (int) $g['line_count']],
                ['Client', $cust ?: '-'],
                ['Project', ($g['project_name'] ?? '') ?: '-'],
            ],
            'code'  => (string) $g['uid'],
        ]);
    }

    /** Remnant label data (remnants/label view). */
    public static function remnantZpl(array $r): string
    {
        $num = static fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');

        return self::zpl([
            'title' => (string) $r['code'],
            'sub'   => 'REMNANT · ' . strtoupper(\App\Models\RemnantModel::SHAPES[$r['shape']] ?? ''),
            'big'   => $num($r['width']) . '" x ' . $num($r['height']) . '"' . ((int) $r['quantity'] > 1 ? '  x ' . (int) $r['quantity'] : ''),
            'lines' => [
                [self::mm((float) $r['width'], (float) $r['height'], 'x'), 1],   // the size in mm under it
                [$r['shape'] === 'L' ? 'Corner cut ' . $num($r['notch_width']) . '" x ' . $num($r['notch_height']) . '" · ' . strtolower(\App\Models\RemnantModel::CORNERS[$r['notch_corner']] ?? '') : '', 1],
                [\App\Models\GlassModel::label($r), 2],
                [implode(' · ', array_filter([$r['location'] ? 'Location ' . $r['location'] : '', $r['source'] ? 'From ' . $r['source'] : ''])), 1],
            ],
            'code'  => (string) $r['code'],
        ]);
    }

    /** Rack label data (racks/label view). */
    public static function rackZpl(array $rack): string
    {
        return self::zpl([
            'title'  => 'RACK',
            'big'    => (string) $rack['code'],
            'lines'  => [[(string) ($rack['name'] ?? ''), 1]],
            'code'   => (string) $rack['code'],
            'center' => true,
        ]);
    }
}
