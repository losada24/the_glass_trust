<?php

namespace App\Libraries;

use RuntimeException;

/**
 * Reads and writes XOPT 7.0 INP-2 cutting-optimizer order files.
 *
 * Layout: 16 header lines (signature, glass on line 4, spec on line 5,
 * job name on line 6, description on line 9), then one 90-line block per
 * piece. In a block: [0] row id, [2]/[3]/[11] item number, [4] quantity,
 * [6] width and [7] height in millimetres. Files are Windows-1252 + CRLF.
 */
class Xopt
{
    public const SIGNATURE   = 'XOPT 7.0 INP-2';
    private const HEADER     = 16;
    private const BLOCK      = 90;

    /**
     * @return array{glass:string,spec:string,job:string,description:string,pieces:list<array{item:string,qty:int,width_mm:int,height_mm:int}>}
     */
    public static function parse(string $raw): array
    {
        $raw = str_replace(["\r\n", "\r"], "\n", $raw);
        if (! mb_check_encoding($raw, 'UTF-8')) {
            $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
        }
        $lines = explode("\n", $raw);
        if (! str_starts_with(ltrim($lines[0] ?? '', "\xEF\xBB\xBF"), self::SIGNATURE)) {
            throw new RuntimeException('This is not an XOPT 7.0 INP-2 file.');
        }

        $pieces = [];
        for ($i = self::HEADER; $i + 7 < count($lines); $i += self::BLOCK) {
            $width  = (int) trim($lines[$i + 6]);
            $height = (int) trim($lines[$i + 7]);
            $qty    = (int) trim($lines[$i + 4]);
            if (trim($lines[$i]) === '' || $width <= 0 || $height <= 0 || $qty <= 0) {
                continue;
            }
            $pieces[] = [
                'item'      => trim($lines[$i + 2]),
                'qty'       => $qty,
                'width_mm'  => $width,
                'height_mm' => $height,
            ];
        }
        if ($pieces === []) {
            throw new RuntimeException('The XOPT file has no pieces.');
        }

        return [
            'glass'       => trim($lines[3] ?? ''),
            'spec'        => trim($lines[4] ?? ''),
            'job'         => trim($lines[5] ?? ''),
            'description' => trim($lines[8] ?? ''),
            'pieces'      => $pieces,
        ];
    }

    /**
     * Millimetres of a measure saved in inches. Inches are kept with 2 decimals, so 15 11/16" is saved as 15.69:
     * it goes back to the sixteenth first, so it gives 398 mm like the machine and not 399.
     */
    public static function inchesToMm(float $in): float
    {
        $s = round($in * 16) / 16;

        return (abs($s - $in) <= 0.0051 ? $s : $in) * 25.4;
    }

    /**
     * @param list<array{qty:int,width_mm:int|float,height_mm:int|float}> $pieces
     *
     * @return string File contents in Windows-1252 with CRLF line endings.
     */
    public static function build(string $glass, string $spec, string $job, string $description, array $pieces): string
    {
        $header    = array_fill(0, self::HEADER, '');
        $header[0] = self::SIGNATURE . ' <Computer generated file, please do not edit.>';
        $header[3] = self::clean($glass);
        $header[4] = self::clean($spec);
        $header[5] = self::clean($job);
        $header[8] = self::description($description);

        $lines = $header;
        $n     = 0;
        foreach ($pieces as $p) {
            $n++;
            $block     = self::blockTemplate($n === 1);
            $block[0]  = (string) $n;
            $block[2]  = (string) $n;
            $block[3]  = (string) $n;
            $block[4]  = (string) max(1, (int) $p['qty']);
            $block[6]  = (string) (int) round((float) $p['width_mm']);
            $block[7]  = (string) (int) round((float) $p['height_mm']);
            $block[11] = (string) $n;
            array_push($lines, ...$block);
        }

        $text = implode("\r\n", $lines) . "\r\n";
        $out  = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $text);

        return $out === false ? mb_convert_encoding($text, 'Windows-1252', 'UTF-8') : $out;
    }

    /** Fraction of an inch => millimetres XOPT uses for each lite. */
    private const LITE_MM = ['1/8' => '3', '5/32' => '4', '3/16' => '5', '1/4' => '6', '5/16' => '8', '3/8' => '10', '7/16' => '11', '1/2' => '12', '9/16' => '14', '5/8' => '16', '3/4' => '19'];

    /** The lites of a glass description in millimetres: "1/8 Ann Clear + 0.090 Clear PVB + 1/8 Ann Clear" => "3+3". */
    public static function spec(string $description): string
    {
        $lites = [];
        foreach (explode('+', $description) as $part) {
            if (preg_match('#^\s*(\d+/\d+)#', $part, $m) && isset(self::LITE_MM[$m[1]])) {
                $lites[] = self::LITE_MM[$m[1]];
            }
        }

        return implode('+', $lites);
    }

    /**
     * The description line as the machine reads it: no commas and at most 30 characters. A longer PO list
     * ("PO-0012, PO-0005, ..." in BOX-0024) made the Turomas skip the file; it keeps whole POs and ends in "+N".
     */
    public const DESCRIPTION_MAX = 30;

    private static function description(string $value): string
    {
        $words = preg_split('/[\s,;]+/', self::clean($value), -1, PREG_SPLIT_NO_EMPTY);
        $out   = '';
        foreach ($words as $i => $w) {
            $rest = count($words) - $i - 1;
            $next = ltrim($out . ' ' . $w);
            if (mb_strlen($next . ($rest ? ' +' . $rest : '')) > self::DESCRIPTION_MAX) {
                return $out === '' ? mb_substr($w, 0, self::DESCRIPTION_MAX) : $out . ' +' . ($rest + 1);
            }
            $out = $next;
        }

        return $out;
    }

    /** Keeps header values on one line. */
    private static function clean(string $value): string
    {
        return trim(preg_replace('/[\r\n]+/', ' ', $value));
    }

    /** The fixed lines of a piece block, copied from files XOPT writes. */
    private static function blockTemplate(bool $first): array
    {
        $b = array_fill(0, self::BLOCK, '');
        foreach ([1, 8, 16, 18, 26, 27, 28, 29, 30, 31, 32, 33, 34, 35, 36, 37, 38, 39, 40, 41, 42, 44, 46, 48, 50, 52, 54, 56, 58, 60, 62, 63, 64, 65, 66, 67, 68, 69, 70, 71, 72, 73, 74, 75, 76, 77, 78, 79, 80, 81, 82, 88] as $i) {
            $b[$i] = '0';
        }
        foreach ([5, 14, 20, 22, 24] as $i) {
            $b[$i] = '1';
        }
        foreach ([43, 45, 47, 49] as $i) {
            $b[$i] = 'N';
        }
        $b[9]  = '0000';
        $b[83] = '00';
        $b[84] = '00';
        $b[87] = 'NNNN';
        $b[89] = '0000';
        $b[25] = $first ? '' : str_repeat(' ', 824);

        return $b;
    }
}
