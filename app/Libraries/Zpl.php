<?php

namespace App\Libraries;

/** Builds one ZPL II label (Zebra printers). Positions and sizes are in inches, converted to printer dots. */
class Zpl
{
    /** Average character width of font 0 for its height (used to fit and wrap text). */
    private const CHAR_W = .55;

    private array $out = [];

    public function __construct(private int $dpi, private float $width, private float $height)
    {
    }

    private function dots(float $in): int
    {
        return (int) round($in * $this->dpi);
    }

    /** Text for ^FD: printer commands escaped as hex (^FH), letters as UTF-8 (^CI28). */
    private static function fd(string $text): string
    {
        $text = preg_replace('/\s+/u', ' ', trim($text));

        return strtr($text, ['_' => '_5F', '^' => '_5E', '~' => '_7E', '×' => 'x', '″' => '"', '—' => '-']);
    }

    private static function cut(string $text, int $chars): string
    {
        return mb_strlen($text) <= $chars ? $text : rtrim(mb_substr($text, 0, max(1, $chars - 3))) . '...';
    }

    /**
     * Text at ($x, $y) inside $w inches, $h inches tall, at most $lines lines (wrapped by words, the rest cut).
     * $fit shrinks a single line that does not fit (down to 35 %) before cutting it. Returns the height used.
     */
    public function text(float $x, float $y, float $w, float $h, string $text, int $lines = 1, string $align = 'L', bool $fit = false): float
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text));
        if ($text === '') {
            return 0;
        }
        if ($lines === 1 && $fit) {
            $need = mb_strlen($text) * self::CHAR_W * $h;
            if ($need > $w) {
                $h = max($h * .35, $w / (mb_strlen($text) * self::CHAR_W) * .98);   // a hair under, so rounding does not cut the last letter
            }
        }
        $per = max(1, (int) floor($w / ($h * self::CHAR_W)));
        $out = [];
        foreach (explode(' ', $text) as $word) {
            $last = count($out) - 1;
            if ($last >= 0 && mb_strlen($out[$last] . ' ' . $word) <= $per) {
                $out[$last] .= ' ' . $word;
            } else {
                $out[] = $word;
            }
        }
        if (count($out) > $lines) {
            $out = array_slice($out, 0, $lines);
            $out[$lines - 1] = mb_strlen($out[$lines - 1]) + 3 <= $per ? $out[$lines - 1] . '...' : self::cut($out[$lines - 1] . '...', $per);
        }
        $hd = $this->dots($h);
        foreach ($out as $i => $line) {
            $line = self::cut($line, $per);
            $this->out[] = sprintf('^FO%d,%d^A0N,%d,%d^FB%d,1,0,%s,0^FH^FD%s^FS',
                $this->dots($x), $this->dots($y + $i * $h * 1.12), $hd, $hd, $this->dots($w), $align, self::fd($line));
        }

        return count($out) * $h * 1.12 - $h * .12;
    }

    /** Horizontal line, $thick dots. */
    public function rule(float $x, float $y, float $w, int $thick = 2): void
    {
        $this->out[] = sprintf('^FO%d,%d^GB%d,%d,%d^FS', $this->dots($x), $this->dots($y), $this->dots($w), $thick, $thick);
    }

    /** Code 128 barcode centred in $w inches, $h inches tall (no text under it). */
    public function barcode(float $x, float $y, float $w, float $h, string $data): void
    {
        $data    = preg_replace('/[^\x20-\x7E]/', '', $data);
        $modules = 11 * (strlen($data) + 3) + 2;                 // subset B, the widest case
        $module  = max(1, min((int) floor($this->dots($w) / ($modules + 20)), (int) round($this->dpi / 50)));
        $left    = $this->dots($x) + (int) max(0, ($this->dots($w) - $modules * $module) / 2);
        $this->out[] = sprintf('^BY%d,3,%d^FO%d,%d^BCN,%d,N,N,N,A^FH^FD%s^FS', $module, $this->dots($h), $left, $this->dots($y), $this->dots($h), self::fd($data));
    }

    /** QR code about $side inches square. */
    public function qr(float $x, float $y, float $side, string $data): void
    {
        $len     = strlen($data);
        $modules = $len <= 16 ? 21 : ($len <= 29 ? 25 : 33);
        $mag     = max(1, min(10, (int) floor($this->dots($side) / $modules)));
        $this->out[] = sprintf('^FO%d,%d^BQN,2,%d^FH^FDQA,%s^FS', $this->dots($x), $this->dots($y), $mag, self::fd($data));
    }

    public function build(int $copies = 1): string
    {
        return "^XA\n^CI28\n^PW" . $this->dots($this->width) . "\n^LL" . $this->dots($this->height) . "\n^LH0,0\n"
            . implode("\n", $this->out) . "\n^PQ" . max(1, $copies) . "\n^XZ\n";
    }
}
