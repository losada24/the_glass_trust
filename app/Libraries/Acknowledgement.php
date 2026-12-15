<?php

namespace App\Libraries;

use App\Models\ClientModel;
use App\Models\OrderModel;
use App\Models\QuoteItemModel;
use App\Models\QuoteModel;

require_once APPPATH . 'ThirdParty/fpdf/fpdf.php';

/**
 * Order acknowledgement: a PDF the shop emails to the customer before production, confirming
 * every piece (glass, size, quantity), the prices and the totals, plus the signature when there is one.
 */
class Acknowledgement
{
    private const TEAL  = [26, 139, 176];
    private const DARK  = [15, 110, 140];
    private const INK   = [14, 28, 41];
    private const MUTED = [100, 118, 138];
    private const LINE  = [223, 231, 238];
    private const SOFT  = [245, 249, 252];

    private \FPDF $pdf;

    public static function fileName(array $quote): string
    {
        return 'Acknowledgement-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', $quote['po_number']) . '.pdf';
    }

    /** @return string the PDF bytes */
    public function build(array $quote): string
    {
        helper('branding');
        $items  = (new QuoteItemModel())->where('quote_id', $quote['id'])->where('replaces_item_id', null)->orderBy('position')->findAll();
        $client = $quote['client_id'] ? (new ClientModel())->find($quote['client_id']) : null;
        $cust   = QuoteModel::customer($quote, $client);
        $order  = (new OrderModel())->where('quote_id', $quote['id'])->first();

        $company = (string) gt_setting('app_name', 'Glass Trust');
        $phone   = (string) gt_setting('company_phone');
        $email   = (string) gt_setting('company_email');

        $pdf = $this->pdf = new class ('P', 'mm', 'Letter') extends \FPDF {
            public string $footerText = '';

            public function Footer()
            {
                $this->SetY(-12);
                $this->SetFont('Helvetica', '', 7.5);
                $this->SetTextColor(100, 118, 138);
                $this->Cell(0, 4, $this->footerText, 0, 0, 'L');
                $this->Cell(0, 4, 'Page ' . $this->PageNo() . ' of {nb}', 0, 0, 'R');
            }
        };
        $pdf->footerText = $this->t($company . ($phone ? ' · ' . $phone : '') . ($email ? ' · ' . $email : ''));
        $pdf->AliasNbPages();
        $pdf->SetMargins(12, 12, 12);
        $pdf->SetAutoPageBreak(true, 18);
        $pdf->SetTitle($this->t('Order acknowledgement ' . $quote['po_number']));
        $pdf->SetAuthor($this->t($company));
        $pdf->AddPage();

        $this->header($company, $phone, $email);
        $this->heading($quote, $order);
        $this->parties($quote, $cust, $items);
        $this->table($items);
        $this->removed((new \App\Models\QuoteRemovedItemModel())->forQuote((int) $quote['id']));
        $this->bottom($quote, $cust);
        $this->signature($quote);

        return $pdf->Output('S');
    }

    // ------------------------------------------------------------------ sections

    private function header(string $company, string $phone, string $email): void
    {
        $pdf = $this->pdf;
        $top = $pdf->GetY();

        $logoH = 0;
        if ($logo = Mailer::logoPng()) {
            [$w, $h] = getimagesize($logo);
            $logoH = 18;
            $logoW = min(70, $w * $logoH / $h);
            $logoH = $logoW * $h / $w;
            $pdf->Image($logo, 12, $top, $logoW, $logoH, 'PNG');
        }

        $lines = array_filter([
            (string) gt_setting('company_address'),
            trim(implode(', ', array_filter([gt_setting('company_city'), trim((string) gt_setting('company_state') . ' ' . (string) gt_setting('company_zip'))]))),
            $phone ? 'Tel: ' . $phone : '',
            $email,
        ]);
        $pdf->SetXY(110, $top);
        $this->font('B', 11, self::INK);
        $pdf->Cell(94, 5, $this->t($company), 0, 2, 'R');
        $this->font('', 8.5, self::MUTED);
        foreach ($lines as $l) {
            $pdf->Cell(94, 4, $this->t($l), 0, 2, 'R');
        }

        $y = max($top + $logoH, $pdf->GetY()) + 4;
        $pdf->SetDrawColor(...self::TEAL);
        $pdf->SetLineWidth(0.9);
        $pdf->Line(12, $y, 204, $y);
        $pdf->SetLineWidth(0.2);
        $pdf->SetY($y + 6);
    }

    private function heading(array $quote, ?array $order): void
    {
        $pdf = $this->pdf;
        $y   = $pdf->GetY();

        $this->font('B', 20, self::INK);
        $pdf->Cell(110, 9, 'Order Acknowledgement', 0, 2);
        $this->font('', 10, self::MUTED);
        $pdf->Cell(10, 6, 'PO ', 0, 0);
        $this->font('B', 13, self::DARK);
        $pdf->Cell(60, 6, $this->t($quote['po_number']), 0, 1);

        $meta = [
            'Quote date'   => $quote['quote_date'] ? date('F j, Y', strtotime($quote['quote_date'])) : '—',
            'Acknowledged' => date('F j, Y'),
        ];
        if ($order) {
            $meta['Order'] = $order['order_number'];
        }
        $pdf->SetXY(130, $y + 1);
        foreach ($meta as $k => $v) {
            $pdf->SetX(130);
            $this->font('', 8.5, self::MUTED);
            $pdf->Cell(34, 5, $this->t($k), 0, 0, 'R');
            $this->font('B', 8.5, self::INK);
            $pdf->Cell(40, 5, $this->t($v), 0, 1, 'R');
        }
        $pdf->SetY(max($pdf->GetY(), $y + 16) + 4);
    }

    private function parties(array $quote, array $cust, array $items): void
    {
        $pdf    = $this->pdf;
        $pieces = array_sum(array_map(static fn ($i) => (int) $i['quantity'], $items));
        $sqft   = array_sum(array_map(static fn ($i) => (float) $i['area_sqft'] * (int) $i['quantity'], $items));

        $left = array_values(array_filter(array_merge(
            [$cust['company']],
            $cust['lines'],
            [$cust['phone'] ? 'Tel: ' . $cust['phone'] : '', (string) $cust['email'], $cust['exempt'] ? 'Tax exempt' . ($cust['taxId'] ? ' · ' . $cust['taxId'] : '') : ''],
        )));
        $right = array_values(array_filter([
            (string) $quote['job_address'],
            $pieces . ' piece' . ($pieces === 1 ? '' : 's') . ' · ' . number_format($sqft, 2) . ' sq ft'
                . ((float) $quote['total_weight'] > 0 ? ' · ' . number_format((float) $quote['total_weight'], 2) . ' lb' : ''),
        ]));

        $y = $pdf->GetY();
        $h = 15 + 4.2 * max(count($left), count($right));
        $this->box(12, $y, 94, $h, 'CUSTOMER', $cust['name'], $left);
        $this->box(110, $y, 94, $h, 'PROJECT', $quote['project_name'] ?: '—', $right);
        $pdf->SetY($y + $h + 6);
    }

    private function box(float $x, float $y, float $w, float $h, string $label, string $name, array $lines): void
    {
        $pdf = $this->pdf;
        $pdf->SetFillColor(...self::SOFT);
        $pdf->SetDrawColor(...self::LINE);
        $pdf->Rect($x, $y, $w, $h, 'DF');
        $pdf->SetXY($x + 4, $y + 3);
        $this->font('B', 7.5, self::DARK);
        $pdf->Cell($w - 8, 4, $label, 0, 2);
        $this->font('B', 11, self::INK);
        $pdf->Cell($w - 8, 5.5, $this->fit($name, $w - 8), 0, 2);
        $this->font('', 8.5, self::MUTED);
        foreach ($lines as $l) {
            $pdf->Cell($w - 8, 4.2, $this->fit($l, $w - 8), 0, 2);
        }
    }

    /** Column widths add up to the 192 mm between the margins. Glass gets the most room; Mark / ID and Reference wrap. */
    private const COLS = [
        ['#', 6, 'L'], ['Mark / ID', 23, 'L'], ['Reference', 20, 'L'], ['Glass', 52, 'L'], ['Size (in)', 28, 'R'],
        ['Qty', 9, 'R'], ['Sq ft', 15, 'R'], ['Price/sq ft', 19, 'R'], ['Amount', 20, 'R'],
    ];

    private function table(array $items): void
    {
        $this->tableHead();
        $pdf  = $this->pdf;
        $nums = static fn ($n) => rtrim(rtrim(number_format((float) $n, 3, '.', ''), '0'), '.');
        $wMark  = self::COLS[1][1];
        $wRef   = self::COLS[2][1];
        $wGlass = self::COLS[3][1];

        foreach ($items as $n => $i) {
            // Mark, reference and glass wrap; every other column is one line (the ID goes under the mark).
            $this->font('B', 8.5, self::INK);
            $glass = $this->wrap((string) $i['glass_label'], $wGlass - 2);
            $this->font('', 7.5, self::MUTED);
            $desc  = $i['description'] ? $this->wrap((string) $i['description'], $wGlass - 2) : [];
            $this->font('', 8, self::INK);
            $ref   = $this->wrap((string) (($i['reference'] ?? '') ?: '—'), $wRef - 2);
            $this->font('B', 8.5, self::DARK);
            $mark  = $this->wrap((string) ($i['mark'] ?: '—'), $wMark - 1);
            $h     = max(10, 3 + 4 * count($glass) + 3.6 * count($desc) + 2, 3 + 4 * count($ref) + 2, 3 + 4 * count($mark) + 3.5 + 2);

            if ($pdf->GetY() + $h > $pdf->GetPageHeight() - 18) {
                $pdf->AddPage();
                $this->tableHead();
            }
            $y = $pdf->GetY();
            if ($n % 2 === 1) {
                $pdf->SetFillColor(250, 252, 254);
                $pdf->Rect(12, $y, 192, $h, 'F');
            }

            $x = 12;
            $cell = function (int $col, string $text, string $style = '', float $size = 8.5, array $color = self::INK, float $dy = 2) use (&$x, $y) {
                [, $w, $align] = self::COLS[$col];
                $this->pdf->SetXY($x, $y + $dy);
                $this->font($style, $size, $color);
                $this->pdf->Cell($w, 4.5, $this->t($text), 0, 0, $align);
            };
            $cell(0, (string) ($n + 1));
            $x += self::COLS[0][1];

            $pdf->SetXY($x, $y + 2);
            $this->font('B', 8.5, self::DARK);
            foreach ($mark as $l) {
                $pdf->Cell($wMark, 4, $l, 0, 2);
            }
            $pdf->SetXY($x, $y + 2.2 + 4 * count($mark));
            $this->font('', 7, self::MUTED);
            $pdf->Cell($wMark, 3.5, $this->t((string) $i['uid']));
            $x += $wMark;

            $pdf->SetXY($x, $y + 2);
            $this->font('', 8, self::INK);
            foreach ($ref as $l) {
                $pdf->Cell($wRef, 4, $l, 0, 2);
            }
            $x += $wRef;

            $pdf->SetXY($x + 1, $y + 2);
            $this->font('B', 8.5, self::INK);
            foreach ($glass as $l) {
                $pdf->Cell($wGlass - 2, 4, $l, 0, 2);
            }
            $this->font('', 7.5, self::MUTED);
            foreach ($desc as $l) {
                $pdf->Cell($wGlass - 2, 3.6, $l, 0, 2);
            }
            $x += $wGlass;

            $cell(4, $nums($i['width']) . '" × ' . $nums($i['height']) . '"');
            $x += self::COLS[4][1];
            $cell(5, (string) (int) $i['quantity']);
            $x += self::COLS[5][1];
            $cell(6, number_format((float) $i['area_sqft'] * (int) $i['quantity'], 2));
            $x += self::COLS[6][1];
            $cell(7, $this->money($i['price_sqft']));
            $x += self::COLS[7][1];
            $cell(8, $this->money($i['line_total']), 'B');

            $pdf->SetDrawColor(...self::LINE);
            $pdf->Line(12, $y + $h, 204, $y + $h);
            $pdf->SetY($y + $h);
        }
        $pdf->Ln(6);
    }

    private const REMOVED_COLS = [
        ['#', 6, 'L'], ['Mark / ID', 23, 'L'], ['Reference', 26, 'L'], ['Glass', 62, 'L'], ['Size (in)', 28, 'R'], ['Qty', 9, 'R'], ['Reason', 38, 'L'],
    ];

    /** Pieces taken off the quote because no Glass Sheet is big enough: listed apart, not charged. */
    private function removed(array $rows): void
    {
        if (! $rows) {
            return;
        }
        $pdf  = $this->pdf;
        $nums = static fn ($n) => rtrim(rtrim(number_format((float) $n, 3, '.', ''), '0'), '.');
        $w    = array_column(self::REMOVED_COLS, 1);
        $head = function () use ($pdf) {
            $pdf->SetFillColor(232, 89, 12);
            $pdf->SetTextColor(255, 255, 255);
            $pdf->SetFont('Helvetica', 'B', 7.5);
            $pdf->SetX(12);
            foreach (self::REMOVED_COLS as [$label, $cw, $align]) {
                $pdf->Cell($cw, 7, strtoupper($label), 0, 0, $align, true);
            }
            $pdf->Ln();
        };

        if ($pdf->GetY() + 30 > $pdf->GetPageHeight() - 18) {
            $pdf->AddPage();
        }
        $pdf->SetX(12);
        $this->font('B', 10, [176, 60, 0]);
        $pdf->Cell(192, 6, $this->t('Not included: pieces that cannot be made'), 0, 1);
        $pdf->SetX(12);
        $this->font('', 8, self::MUTED);
        $pdf->MultiCell(192, 4, $this->t('These pieces were removed from this order because they are larger than every glass sheet available for that glass. They are not part of the order and are not charged.'));
        $pdf->Ln(1.5);
        $head();

        foreach ($rows as $n => $r) {
            $this->font('B', 8.5, self::INK);
            $glass = $this->wrap((string) $r['glass_label'], $w[3] - 2);
            $this->font('', 8, self::INK);
            $ref    = $this->wrap((string) (($r['reference'] ?? '') ?: '—'), $w[2] - 2);
            $reason = $this->wrap((string) ($r['reason'] ?: 'No glass sheet is large enough'), $w[6] - 2);
            $this->font('B', 8.5, self::DARK);
            $mark  = $this->wrap((string) ($r['mark'] ?: '—'), $w[1] - 1);
            $h     = max(10, 3 + 4 * max(count($glass), count($ref), count($reason)) + 2, 3 + 4 * count($mark) + 3.5 + 2);

            if ($pdf->GetY() + $h > $pdf->GetPageHeight() - 18) {
                $pdf->AddPage();
                $head();
            }
            $y = $pdf->GetY();
            $pdf->SetFillColor(255, 244, 229);
            $pdf->Rect(12, $y, 192, $h, 'F');

            $x     = 12;
            $lines = function (int $col, array $ls, string $style, float $size, array $color, float $lh = 4) use (&$x, $y, $w) {
                $this->pdf->SetXY($x + ($col === 3 || $col === 6 ? 1 : 0), $y + 2);
                $this->font($style, $size, $color);
                foreach ($ls as $l) {
                    $this->pdf->Cell($w[$col] - 1, $lh, $l, 0, 2, self::REMOVED_COLS[$col][2]);
                }
                $x += $w[$col];
            };
            $lines(0, [$this->t((string) ($n + 1))], '', 8.5, self::INK);
            $markX = $x;
            $lines(1, $mark, 'B', 8.5, self::DARK);
            $pdf->SetXY($markX, $y + 2.2 + 4 * count($mark));
            $this->font('', 7, self::MUTED);
            $pdf->Cell($w[1], 3.5, $this->t((string) $r['uid']));
            $lines(2, $ref, '', 8, self::INK);
            $lines(3, $glass, 'B', 8.5, self::INK);
            $lines(4, [$this->t($nums($r['width']) . '" × ' . $nums($r['height']) . '"')], '', 8.5, self::INK);
            $lines(5, [(string) (int) $r['quantity']], '', 8.5, self::INK);
            $lines(6, $reason, '', 7.5, [176, 60, 0]);

            $pdf->SetDrawColor(245, 178, 92);
            $pdf->Line(12, $y + $h, 204, $y + $h);
            $pdf->SetY($y + $h);
        }
        $pdf->Ln(6);
    }

    private function tableHead(): void
    {
        $pdf = $this->pdf;
        $pdf->SetFillColor(...self::TEAL);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('Helvetica', 'B', 7.5);
        $pdf->SetX(12);
        foreach (self::COLS as [$label, $w, $align]) {
            $pdf->Cell($w, 7.5, strtoupper($label), 0, 0, $align, true);
        }
        $pdf->Ln();
    }

    private function bottom(array $quote, array $cust): void
    {
        $pdf = $this->pdf;
        $num = static fn ($n) => rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.');

        $rows = [['Subtotal', $this->money($quote['subtotal'])]];
        if ((float) $quote['discount_amount'] > 0) {
            $rows[] = ['Discount (' . $num($quote['discount_percent']) . '%)', '-' . $this->money($quote['discount_amount'])];
        }
        $rows[] = [$cust['exempt'] ? 'Sales tax (exempt)' : 'Sales tax (' . $num($quote['tax_percent']) . '%)', $this->money($quote['tax_amount'])];
        if ((float) $quote['delivery_price'] > 0) {
            $rows[] = ['Delivery', $this->money($quote['delivery_price'])];
        }
        if ((float) $quote['extra_amount'] > 0) {
            $rows[] = [$quote['extra_label'] ?: 'Extra charge', $this->money($quote['extra_amount'])];
        }

        $boxH = 8 + 5 * count($rows) + 11;
        if ($pdf->GetY() + $boxH > $pdf->GetPageHeight() - 18) {
            $pdf->AddPage();
        }
        $y = $pdf->GetY();

        // Totals (right)
        $pdf->SetFillColor(...self::SOFT);
        $pdf->SetDrawColor(...self::LINE);
        $pdf->Rect(130, $y, 74, $boxH, 'DF');
        $pdf->SetXY(134, $y + 4);
        foreach ($rows as [$k, $v]) {
            $pdf->SetX(134);
            $this->font('', 8.5, self::MUTED);
            $pdf->Cell(36, 5, $this->t($k));
            $this->font('', 8.5, self::INK);
            $pdf->Cell(30, 5, $this->t($v), 0, 1, 'R');
        }
        $ly = $pdf->GetY() + 2;
        $pdf->SetDrawColor(...self::TEAL);
        $pdf->SetLineWidth(0.6);
        $pdf->Line(134, $ly, 200, $ly);
        $pdf->SetLineWidth(0.2);
        $pdf->SetXY(134, $ly + 2);
        $this->font('B', 8.5, self::MUTED);
        $pdf->Cell(26, 7, 'TOTAL');
        $this->font('B', 14, self::INK);
        $pdf->Cell(40, 7, $this->money($quote['total']), 0, 1, 'R');

        // Notes (left)
        $pdf->SetXY(12, $y);
        $this->font('B', 7.5, self::DARK);
        $pdf->Cell(110, 4, 'PLEASE REVIEW', 0, 2);
        $this->font('', 8.5, self::INK);
        $pdf->MultiCell(110, 4.2, $this->t('This acknowledges your order. Please check every glass type, size and quantity. If anything is wrong, contact us before production starts: once the glass is cut, changes may not be possible.'));
        if (trim((string) $quote['terms']) !== '') {
            $pdf->Ln(2);
            $pdf->SetX(12);
            $this->font('B', 7.5, self::DARK);
            $pdf->Cell(110, 4, 'TERMS', 0, 2);
            $this->font('', 8, self::MUTED);
            $pdf->MultiCell(110, 3.8, $this->t((string) $quote['terms']));
        }
        $this->font('', 7.5, self::MUTED);
        $pdf->SetX(12);
        $pdf->MultiCell(110, 3.8, 'Square feet are billed with each dimension rounded up to the next whole inch.');

        $pdf->SetY(max($pdf->GetY(), $y + $boxH) + 8);
    }

    /** The customer's signature, when the quote is signed (nothing otherwise). */
    private function signature(array $quote): void
    {
        if ($quote['sign_status'] !== 'signed') {
            return;
        }
        $pdf = $this->pdf;
        if ($pdf->GetY() + 30 > $pdf->GetPageHeight() - 18) {
            $pdf->AddPage();
        }
        $y = $pdf->GetY();

        $file = Signatures::path($quote['signature_file']);
        if ($file) {
            $pdf->Image($file, 12, $y, 0, 16, 'PNG');
        }
        $line = $y + 18;
        $pdf->SetDrawColor(...self::INK);
        $pdf->Line(12, $line, 100, $line);
        $pdf->SetXY(12, $line + 1);
        $this->font('', 8, self::MUTED);
        $name = $quote['accept_name'] ?: $quote['signer_name'];
        $when = date('F j, Y', strtotime((string) ($quote['accept_date'] ?: $quote['signed_at'])));
        $ref  = $quote['accept_reference'] ?: $quote['po_number'];
        $pdf->Cell(192, 4, $this->t('Accepted by ' . $name . ' · ' . $when . ' · PO / reference ' . $ref));
    }

    // ------------------------------------------------------------------- helpers

    private function font(string $style, float $size, array $rgb): void
    {
        $this->pdf->SetFont('Helvetica', $style, $size);
        $this->pdf->SetTextColor(...$rgb);
    }

    /** FPDF's core fonts are Windows-1252, not UTF-8. */
    private function t(string $s): string
    {
        $out = @iconv('UTF-8', 'windows-1252//TRANSLIT//IGNORE', $s);

        return $out === false ? preg_replace('/[^\x20-\x7E]/', '?', $s) : $out;
    }

    private function money($n): string
    {
        return '$' . number_format((float) $n, 2);
    }

    /** One line, cut with "..." if it does not fit. */
    private function fit(string $s, float $w): string
    {
        $s = $this->t($s);
        if ($this->pdf->GetStringWidth($s) <= $w) {
            return $s;
        }
        while ($s !== '' && $this->pdf->GetStringWidth($s . '...') > $w) {
            $s = substr($s, 0, -1);
        }

        return rtrim($s) . '...';
    }

    /** Splits on spaces; a word wider than $w mm is cut after its commas, then wherever it has to be. */
    private function words(string $s, float $w): array
    {
        $out = [];
        foreach (preg_split('/\s+/', $s) as $word) {
            if ($this->pdf->GetStringWidth($word) <= $w) {
                $out[] = $word;
                continue;
            }
            $piece = '';
            foreach (preg_split('/(?<=,)/', $word, -1, PREG_SPLIT_NO_EMPTY) as $part) {
                if ($piece !== '' && $this->pdf->GetStringWidth($piece . $part) > $w) {
                    $out[] = $piece;
                    $piece = '';
                }
                while ($this->pdf->GetStringWidth($part) > $w && strlen($part) > 1) {
                    $cut = strlen($part) - 1;
                    while ($cut > 1 && $this->pdf->GetStringWidth(substr($part, 0, $cut)) > $w) {
                        $cut--;
                    }
                    $out[] = substr($part, 0, $cut);
                    $part  = substr($part, $cut);
                }
                $piece .= $part;
            }
            if ($piece !== '') {
                $out[] = $piece;
            }
        }

        return $out;
    }

    /** @return string[] lines (already Windows-1252) that fit in $w mm with the current font */
    private function wrap(string $s, float $w): array
    {
        $lines = [];
        foreach (preg_split('/\R/', $this->t($s)) as $para) {
            $line = '';
            foreach ($this->words(trim($para), $w) as $word) {
                $try = $line === '' ? $word : $line . ' ' . $word;
                if ($line !== '' && $this->pdf->GetStringWidth($try) > $w) {
                    $lines[] = $line;
                    $line    = $word;
                } else {
                    $line = $try;
                }
            }
            $lines[] = $line;
        }

        return array_slice($lines, 0, 8);
    }
}
