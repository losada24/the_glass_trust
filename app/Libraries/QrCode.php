<?php

namespace App\Libraries;

/**
 * QR codes (byte mode, error correction M, versions 1–10: up to 213 characters) drawn as inline SVG.
 * Used instead of Code 128 when Settings → Printed codes is set to "QR code".
 */
class QrCode
{
    /** Per version: [EC codewords per block, [[blocks, data codewords per block], …]] at level M. */
    private const BLOCKS = [
        1 => [10, [[1, 16]]], 2 => [16, [[1, 28]]], 3 => [26, [[1, 44]]], 4 => [18, [[2, 32]]], 5 => [24, [[2, 43]]],
        6 => [16, [[4, 27]]], 7 => [18, [[4, 31]]], 8 => [22, [[2, 38], [2, 39]]], 9 => [22, [[3, 36], [2, 37]]], 10 => [26, [[4, 43], [1, 44]]],
    ];
    private const ALIGN = [1 => [], 2 => [6, 18], 3 => [6, 22], 4 => [6, 26], 5 => [6, 30], 6 => [6, 34], 7 => [6, 22, 38], 8 => [6, 24, 42], 9 => [6, 26, 46], 10 => [6, 28, 50]];

    private int $size;
    private array $mod = [];
    private array $fn  = [];

    /** SVG of $text as a QR code, $px wide and tall (4-module quiet zone included). */
    public static function svg(string $text, int $px = 80): string
    {
        $m    = (new self())->matrix($text);
        $n    = count($m);
        $path = '';
        foreach ($m as $y => $row) {
            foreach ($row as $x => $dark) {
                if ($dark) {
                    $path .= 'M' . ($x + 4) . ' ' . ($y + 4) . 'h1v1h-1z';
                }
            }
        }
        $v = $n + 8;

        return '<svg class="gt-qr" xmlns="http://www.w3.org/2000/svg" width="' . $px . '" height="' . $px . '" style="width:' . $px . 'px;height:' . $px . 'px;max-width:100%;display:block;margin:0 auto" viewBox="0 0 ' . $v . ' ' . $v . '" shape-rendering="crispEdges" role="img" aria-label="' . esc($text, 'attr') . '">'
            . '<rect width="' . $v . '" height="' . $v . '" fill="#fff"/><path d="' . $path . '" fill="#000"/></svg>';
    }

    /** Module matrix [row][col] of booleans (true = dark). */
    public function matrix(string $text): array
    {
        $bytes = array_values(unpack('C*', $text) ?: []);
        $ver   = 0;
        foreach (self::BLOCKS as $v => [, $groups]) {
            $cap = array_sum(array_map(static fn ($g) => $g[0] * $g[1], $groups));
            if (4 + ($v < 10 ? 8 : 16) + 8 * count($bytes) <= $cap * 8) {
                $ver = $v;
                break;
            }
        }
        if (! $ver) {
            $bytes = array_slice($bytes, 0, 213);   // longest text a version 10 code holds
            $ver   = 10;
        }
        [$ecLen, $groups] = self::BLOCKS[$ver];
        $cap = array_sum(array_map(static fn ($g) => $g[0] * $g[1], $groups));

        // Data bits: mode, length, bytes, terminator, padding.
        $bits = '0100' . str_pad(decbin(count($bytes)), $ver < 10 ? 8 : 16, '0', STR_PAD_LEFT);
        foreach ($bytes as $b) {
            $bits .= str_pad(decbin($b), 8, '0', STR_PAD_LEFT);
        }
        $bits .= str_repeat('0', min(4, $cap * 8 - strlen($bits)));
        $bits .= str_repeat('0', (8 - strlen($bits) % 8) % 8);
        $data = array_map('bindec', str_split($bits, 8));
        for ($pad = 0xEC; count($data) < $cap; $pad ^= 0xEC ^ 0x11) {
            $data[] = $pad;
        }

        // Blocks with their error correction, interleaved.
        $div    = self::divisor($ecLen);
        $blocks = [];
        $k      = 0;
        foreach ($groups as [$count, $len]) {
            for ($i = 0; $i < $count; $i++) {
                $d        = array_slice($data, $k, $len);
                $k       += $len;
                $blocks[] = [$d, self::remainder($d, $div)];
            }
        }
        $words = [];
        $max   = max(array_map(static fn ($b) => count($b[0]), $blocks));
        for ($i = 0; $i < $max; $i++) {
            foreach ($blocks as $b) {
                if ($i < count($b[0])) {
                    $words[] = $b[0][$i];
                }
            }
        }
        for ($i = 0; $i < $ecLen; $i++) {
            foreach ($blocks as $b) {
                $words[] = $b[1][$i];
            }
        }

        $this->size = $ver * 4 + 17;
        $this->mod  = array_fill(0, $this->size, array_fill(0, $this->size, false));
        $this->fn   = $this->mod;
        $this->functionPatterns($ver);
        $this->codewords($words);

        // Best of the 8 masks (lowest penalty).
        $best = null;
        foreach (range(0, 7) as $mask) {
            $this->applyMask($mask);
            $this->format($mask);
            $score = $this->penalty();
            if ($best === null || $score < $best[0]) {
                $best = [$score, $mask];
            }
            $this->applyMask($mask);   // XOR again undoes it
        }
        $this->applyMask($best[1]);
        $this->format($best[1]);

        return $this->mod;
    }

    private function set(int $x, int $y, bool $dark): void
    {
        $this->mod[$y][$x] = $dark;
        $this->fn[$y][$x]  = true;
    }

    private function functionPatterns(int $ver): void
    {
        $s = $this->size;
        for ($i = 0; $i < $s; $i++) {
            $this->set(6, $i, $i % 2 === 0);
            $this->set($i, 6, $i % 2 === 0);
        }
        foreach ([[3, 3], [$s - 4, 3], [3, $s - 4]] as [$cx, $cy]) {
            for ($dy = -4; $dy <= 4; $dy++) {
                for ($dx = -4; $dx <= 4; $dx++) {
                    $x = $cx + $dx;
                    $y = $cy + $dy;
                    if ($x >= 0 && $x < $s && $y >= 0 && $y < $s) {
                        $d = max(abs($dx), abs($dy));
                        $this->set($x, $y, $d !== 2 && $d !== 4);
                    }
                }
            }
        }
        $pos = self::ALIGN[$ver];
        $n   = count($pos);
        foreach ($pos as $i => $px) {
            foreach ($pos as $j => $py) {
                if (($i === 0 && $j === 0) || ($i === 0 && $j === $n - 1) || ($i === $n - 1 && $j === 0)) {
                    continue;
                }
                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $this->set($px + $dx, $py + $dy, max(abs($dx), abs($dy)) !== 1);
                    }
                }
            }
        }
        $this->format(0);   // reserves the format areas
        if ($ver >= 7) {
            $rem = $ver;
            for ($i = 0; $i < 12; $i++) {
                $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
            }
            $bits = $ver << 12 | $rem;
            for ($i = 0; $i < 18; $i++) {
                $bit = (($bits >> $i) & 1) === 1;
                $a   = $s - 11 + $i % 3;
                $b   = intdiv($i, 3);
                $this->set($a, $b, $bit);
                $this->set($b, $a, $bit);
            }
        }
    }

    /** Format bits for level M and $mask, both copies, plus the dark module. */
    private function format(int $mask): void
    {
        $data = $mask;   // level M = 00
        $rem  = $data;
        for ($i = 0; $i < 10; $i++) {
            $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
        }
        $bits = ($data << 10 | $rem) ^ 0x5412;
        $bit  = static fn ($i) => (($bits >> $i) & 1) === 1;
        $s    = $this->size;
        for ($i = 0; $i <= 5; $i++) {
            $this->set(8, $i, $bit($i));
        }
        $this->set(8, 7, $bit(6));
        $this->set(8, 8, $bit(7));
        $this->set(7, 8, $bit(8));
        for ($i = 9; $i < 15; $i++) {
            $this->set(14 - $i, 8, $bit($i));
        }
        for ($i = 0; $i < 8; $i++) {
            $this->set($s - 1 - $i, 8, $bit($i));
        }
        for ($i = 8; $i < 15; $i++) {
            $this->set(8, $s - 15 + $i, $bit($i));
        }
        $this->set(8, $s - 8, true);
    }

    private function codewords(array $words): void
    {
        $s = $this->size;
        $i = 0;
        $n = count($words) * 8;
        for ($right = $s - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            for ($vert = 0; $vert < $s; $vert++) {
                for ($j = 0; $j < 2; $j++) {
                    $x  = $right - $j;
                    $up = (($right + 1) & 2) === 0;
                    $y  = $up ? $s - 1 - $vert : $vert;
                    if (! $this->fn[$y][$x] && $i < $n) {
                        $this->mod[$y][$x] = (($words[$i >> 3] >> (7 - ($i & 7))) & 1) === 1;
                        $i++;
                    }
                }
            }
        }
    }

    private function applyMask(int $mask): void
    {
        for ($y = 0; $y < $this->size; $y++) {
            for ($x = 0; $x < $this->size; $x++) {
                if ($this->fn[$y][$x]) {
                    continue;
                }
                $flip = match ($mask) {
                    0 => ($x + $y) % 2 === 0,
                    1 => $y % 2 === 0,
                    2 => $x % 3 === 0,
                    3 => ($x + $y) % 3 === 0,
                    4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
                    5 => $x * $y % 2 + $x * $y % 3 === 0,
                    6 => ($x * $y % 2 + $x * $y % 3) % 2 === 0,
                    default => (($x + $y) % 2 + $x * $y % 3) % 2 === 0,
                };
                if ($flip) {
                    $this->mod[$y][$x] = ! $this->mod[$y][$x];
                }
            }
        }
    }

    /** Standard mask penalty: runs, 2 x 2 blocks, finder-like patterns and dark balance. */
    private function penalty(): int
    {
        $s     = $this->size;
        $score = 0;
        $lines = [];
        for ($i = 0; $i < $s; $i++) {
            $row = $col = '';
            for ($j = 0; $j < $s; $j++) {
                $row .= $this->mod[$i][$j] ? '1' : '0';
                $col .= $this->mod[$j][$i] ? '1' : '0';
            }
            $lines[] = $row;
            $lines[] = $col;
        }
        foreach ($lines as $l) {
            preg_match_all('/0{5,}|1{5,}/', $l, $m);
            foreach ($m[0] as $run) {
                $score += strlen($run) - 2;
            }
            $score += 40 * (substr_count($l, '10111010000') + substr_count($l, '00001011101'));
        }
        $dark = 0;
        for ($y = 0; $y < $s; $y++) {
            for ($x = 0; $x < $s; $x++) {
                $dark += $this->mod[$y][$x] ? 1 : 0;
                if ($x < $s - 1 && $y < $s - 1) {
                    $c = $this->mod[$y][$x];
                    if ($c === $this->mod[$y][$x + 1] && $c === $this->mod[$y + 1][$x] && $c === $this->mod[$y + 1][$x + 1]) {
                        $score += 3;
                    }
                }
            }
        }
        $total = $s * $s;

        return $score + 10 * intdiv(abs($dark * 20 - $total * 10), $total);
    }

    private static function mul(int $x, int $y): int
    {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = (($z << 1) ^ (($z >> 7) * 0x11D)) & 0xFF;
            $z ^= (($y >> $i) & 1) * $x;
        }

        return $z;
    }

    private static function divisor(int $degree): array
    {
        $r    = array_fill(0, $degree, 0);
        $r[$degree - 1] = 1;
        $root = 1;
        for ($i = 0; $i < $degree; $i++) {
            for ($j = 0; $j < $degree; $j++) {
                $r[$j] = self::mul($r[$j], $root);
                if ($j + 1 < $degree) {
                    $r[$j] ^= $r[$j + 1];
                }
            }
            $root = self::mul($root, 0x02);
        }

        return $r;
    }

    private static function remainder(array $data, array $div): array
    {
        $r = array_fill(0, count($div), 0);
        foreach ($data as $b) {
            $f = $b ^ array_shift($r);
            $r[] = 0;
            foreach ($div as $i => $c) {
                $r[$i] ^= self::mul($c, $f);
            }
        }

        return $r;
    }
}
