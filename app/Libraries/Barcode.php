<?php

namespace App\Libraries;

/** Code 128 (set B) barcodes drawn as inline SVG, for printing glass IDs such as GL-000123. */
class Barcode
{
    /** Bar/space widths of each Code 128 symbol (0–106; 106 is the stop pattern). */
    private const PATTERNS = [
        '212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312', '132212', '221213',
        '221312', '231212', '112232', '122132', '122231', '113222', '123122', '123221', '223211', '221132',
        '221231', '213212', '223112', '312131', '311222', '321122', '321221', '312212', '322112', '322211',
        '212123', '212321', '232121', '111323', '131123', '131321', '112313', '132113', '132311', '211313',
        '231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121', '313121', '211331',
        '231131', '213113', '213311', '213131', '311123', '311321', '331121', '312113', '312311', '332111',
        '314111', '221411', '431111', '111224', '111422', '121124', '121421', '141122', '141221', '112214',
        '112412', '122114', '122411', '142112', '142211', '241211', '221114', '413111', '241112', '134111',
        '111242', '121142', '121241', '114212', '124112', '124211', '411212', '421112', '421211', '212141',
        '214121', '412121', '111143', '111341', '131141', '114113', '114311', '411113', '411311', '113141',
        '114131', '311141', '411131', '211412', '211214', '211232', '2331112',
    ];

    /** Settings → Printed codes: "barcode" (default) or "qr". */
    public static function type(): string
    {
        return gt_setting('code_type', 'barcode') === 'qr' ? 'qr' : 'barcode';
    }

    /**
     * SVG of $text as a Code 128-B barcode ($module is the width of the thinnest bar in px), or as a QR code
     * when Settings asks for QR codes: then it is square and a bit taller than the barcode would be.
     */
    public static function svg(string $text, float $module = 1.4, int $height = 46): string
    {
        if (self::type() === 'qr') {
            return QrCode::svg($text, (int) round($height * 1.6));
        }
        $text  = preg_replace('/[^\x20-\x7E]/', '', $text);
        $codes = [104]; // start B
        foreach (str_split($text) as $ch) {
            $codes[] = ord($ch) - 32;
        }
        $sum = 104;
        foreach (array_slice($codes, 1) as $i => $c) {
            $sum += $c * ($i + 1);
        }
        $codes[] = $sum % 103; // checksum
        $codes[] = 106;        // stop

        $quiet = 10 * $module;
        $x     = $quiet;
        $bars  = '';
        foreach ($codes as $c) {
            foreach (str_split(self::PATTERNS[$c]) as $k => $w) {
                $w *= $module;
                if ($k % 2 === 0) {
                    $bars .= sprintf('<rect x="%.2f" y="0" width="%.2f" height="%d"/>', $x, $w, $height);
                }
                $x += $w;
            }
        }
        $width = $x + $quiet;

        return sprintf('<svg xmlns="http://www.w3.org/2000/svg" class="barcode" width="%.2f" height="%d" viewBox="0 0 %.2f %d" role="img" aria-label="%s">'
            . '<rect width="100%%" height="100%%" fill="#fff"/><g fill="#000">%s</g></svg>',
            $width, $height, $width, $height, esc($text, 'attr'), $bars);
    }
}
