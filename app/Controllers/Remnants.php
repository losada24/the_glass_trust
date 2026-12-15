<?php

namespace App\Controllers;

use App\Models\GlassModel;
use App\Models\RemnantModel;
use CodeIgniter\Exceptions\PageNotFoundException;

/** Remnants: leftover pieces of processed sheets, saved with their shape so they can be used later. */
class Remnants extends BaseController
{
    private RemnantModel $remnants;

    public function __construct()
    {
        $this->remnants = new RemnantModel();
    }

    public function index()
    {
        return view('remnants/index', [
            'active'    => 'remnants',
            'title'     => 'Remnants',
            'remnants'  => $this->remnants->withGlass(),
            'locked'    => $this->remnants->lockedIds(),   // leftovers of sheets still being cut in a box in production
            'glassList' => (new GlassModel())->where('is_active', 1)->orderBy('thickness')->orderBy('laminate')->orderBy('interior_glass')->orderBy('exterior_tint')->findAll(),
            'nextCode'  => $this->remnants->nextCode(),
        ]);
    }

    /** 4 x 2 in label with the remnant code as a barcode, to stick on the piece. */
    public function label(int $id)
    {
        $r = $this->remnants->select('remnants.*, glass.thickness, glass.glass_type, glass.laminate, glass.interior_glass, glass.exterior_tint, glass.description')
            ->join('glass', 'glass.id = remnants.glass_id')->find($id) ?? throw PageNotFoundException::forPageNotFound();

        return view('remnants/label', ['r' => $r]);
    }

    /**
     * Printable report of the broken glass between two dates: the replacement glass made for broken pieces
     * (Production → Replace glass, "GL-000137 · Replaces GL-000003") and the remnants broken in Factory Point.
     */
    public function brokenReport()
    {
        $day  = static fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) ? $v : null;
        $to   = $day($this->request->getGet('to')) ?? date('Y-m-d');
        $from = $day($this->request->getGet('from')) ?? date('Y-m-d', strtotime($to . ' -30 days'));
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        // Each part is read on its own: if one fails (a column the server database does not have yet),
        // the report still opens and says what failed instead of a blank error page.
        $db     = \Config\Database::connect();
        $errors = [];
        $glass  = [];
        try {
            $cols = [];
            foreach (['quote_items' => 'i', 'quotes' => 'q', 'orders' => 'o', 'clients' => 'c', 'production_boxes' => 'b'] as $table => $alias) {
                $cols[$alias] = $db->tableExists($table) ? $db->getFieldNames($table) : [];
            }
            foreach (['replaces_item_id', 'replaced_at'] as $need) {
                if (! in_array($need, $cols['i'], true)) {
                    throw new \RuntimeException("quote_items has no column {$need} (run the migrations: php spark migrate).");
                }
            }
            // Only join what the database has; a missing column comes back empty.
            $cols['r'] = $cols['i'];
            $quoteCols = $db->getFieldNames('quotes');
            $joins     = [['quote_items r', 'r.id = i.replaces_item_id'], ['quotes q', 'q.id = i.quote_id']];
            if ($cols['o'] && in_array('quote_id', $cols['o'], true)) {
                $joins[] = ['orders o', 'o.quote_id = q.id'];
            } else {
                $cols['o'] = [];
            }
            if ($cols['c'] && in_array('client_id', $quoteCols, true)) {
                $joins[] = ['clients c', 'c.id = q.client_id'];
            } else {
                $cols['c'] = [];
            }
            if ($cols['b'] && in_array('box_id', $cols['i'], true)) {
                $joins[] = ['production_boxes b', 'b.id = i.box_id'];
            } else {
                $cols['b'] = [];
            }
            $pick = static fn (string $alias, string $field, ?string $as = null) => in_array($field, $cols[$alias], true)
                ? "{$alias}.{$field}" . ($as ? " AS {$as}" : '') : 'NULL AS ' . ($as ?? $field);
            $q = $db->table('quote_items i')->select(implode(', ', [
                'i.id', $pick('i', 'uid'), $pick('i', 'mark'), $pick('i', 'reference'), $pick('i', 'glass_label'), $pick('i', 'width'), $pick('i', 'height'), $pick('i', 'quantity'),
                $pick('i', 'status'), $pick('i', 'replace_reason'), 'i.replaced_at', $pick('r', 'uid', 'replaced_uid'),
                $pick('o', 'order_number'), $pick('q', 'po_number'), $pick('q', 'project_name'), $pick('q', 'walkin_name'), $pick('q', 'walkin_company'),
                $pick('c', 'name', 'client_name'), $pick('c', 'company', 'client_company'), $pick('b', 'box_number'),
            ]), false);
            foreach ($joins as [$table, $on]) {
                $q->join($table, $on, 'left');
            }
            $glass = $q->where('i.replaces_item_id IS NOT NULL')
                ->where('i.replaced_at >=', $from . ' 00:00:00')->where('i.replaced_at <=', $to . ' 23:59:59')
                ->orderBy('i.replaced_at')->orderBy('i.id')
                ->get()->getResultArray();
        } catch (\Throwable $e) {
            log_message('error', 'Broken glass report (replacements): ' . $e->getMessage());
            $errors[] = 'Order glass could not be read: ' . $e->getMessage();
        }

        // Remnants: Factory Point writes "Broken Oct 25, 2026" (or "1 piece broken …", "Piece of REM-0003 … broken …") in their notes.
        $rems = [];
        try {
            foreach ($this->withGlassFields()->like('remnants.notes', 'broken', 'both', null, true)->findAll() as $r) {
                foreach (explode(' · ', (string) $r['notes']) as $note) {
                    if (preg_match('/broken ([A-Z][a-z]{2} \d{1,2}, \d{4})/i', $note, $m) && ($t = strtotime($m[1]))) {
                        $d = date('Y-m-d', $t);
                        if ($d >= $from && $d <= $to) {
                            $rems[] = $r + ['broken_on' => $d, 'event' => $note];
                        }
                    }
                }
            }
            usort($rems, static fn ($a, $b) => [$a['broken_on'], $a['code']] <=> [$b['broken_on'], $b['code']]);
        } catch (\Throwable $e) {
            log_message('error', 'Broken glass report (remnants): ' . $e->getMessage());
            $errors[] = 'Remnants could not be read: ' . $e->getMessage();
        }

        return view('remnants/broken_report', ['from' => $from, 'to' => $to, 'glass' => $glass, 'rems' => $rems, 'errors' => $errors]);
    }

    /**
     * Report of the remnants that broke between two dates (Factory Point → Broken / Broken, smaller piece kept):
     * when, who did it (from the System Log), the size before and what was kept, and the square feet lost.
     * ?format=csv downloads it as a spreadsheet.
     */
    public function brokenRemnants()
    {
        $day  = static fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) ? $v : null;
        $to   = $day($this->request->getGet('to')) ?? date('Y-m-d');
        $from = $day($this->request->getGet('from')) ?? date('Y-m-d', strtotime($to . ' -30 days'));
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        $glassId = (int) $this->request->getGet('glass');

        $num  = static fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
        $area = static fn (float $w, float $h, float $nw = 0, float $nh = 0) => max(0, $w * $h - $nw * $nh) / 144;   // sq ft
        $all  = $this->withGlassFields()->findAll();
        $byCode = array_column($all, null, 'code');

        // Who and when, from the System Log: every Broken / Smaller piece done in Factory Point (ok = 1).
        $logs = [];
        $db   = \Config\Database::connect();
        try {
            $hasLog = $db->tableExists('system_logs');
        } catch (\Throwable $e) {
            $hasLog = false;
        }
        if ($hasLog) {
            foreach ($db->table('system_logs')->select('path, created_at, user_name')->where('ok', 1)->where('method', 'POST')
                ->like('path', 'factory-point/remnant/', 'after')->groupStart()->like('path', '/broke', 'before')->orLike('path', '/resize', 'before')->groupEnd()
                ->where('created_at >=', $from . ' 00:00:00')->where('created_at <=', $to . ' 23:59:59')->orderBy('created_at')->get()->getResultArray() as $l) {
                if (preg_match('#remnant/(\d+)/(broke|resize)$#', $l['path'], $m)) {
                    $logs[$m[1] . '|' . substr($l['created_at'], 0, 10)][] = $l;
                }
            }
        }
        $who = static function (int $id, string $date) use (&$logs): array {
            $k = $id . '|' . $date;
            $l = empty($logs[$k]) ? null : array_shift($logs[$k]);

            return $l ? [$l['created_at'], (string) $l['user_name']] : [$date, ''];
        };

        // The events, from the notes Factory Point writes on the remnant.
        $rows = [];
        foreach ($all as $r) {
            $w = (float) $r['width'];
            $h = (float) $r['height'];
            $found = false;
            foreach (explode(' · ', (string) $r['notes']) as $note) {
                if (! preg_match('/broken ([A-Z][a-z]{2} \d{1,2}, \d{4})/i', $note, $m) || ! ($t = strtotime($m[1]))) {
                    continue;
                }
                $found = true;
                $d = date('Y-m-d', $t);
                if ($d < $from || $d > $to) {
                    continue;
                }
                $row = ['r' => $r, 'date' => $d, 'note' => $note, 'remnant_id' => (int) $r['id']];
                if (preg_match('/^Piece of (\S+) \(([\d.]+)" × ([\d.]+)"\)/u', $note, $p)) {
                    // One piece of a remnant with several broke; its usable part got this new code.
                    $row += ['what' => 'Broke, smaller piece kept as ' . $r['code'], 'code' => $p[1], 'before' => [(float) $p[2], (float) $p[3]], 'kept' => [$w, $h],
                        'lost' => $area((float) $p[2], (float) $p[3]) - $area($w, $h)];
                    $row['remnant_id'] = (int) ($byCode[$p[1]]['id'] ?? 0);
                } elseif (preg_match('/, was ([\d.]+)" × ([\d.]+)"/u', $note, $p)) {
                    $row += ['what' => 'Broke, smaller piece kept', 'code' => $r['code'], 'before' => [(float) $p[1], (float) $p[2]], 'kept' => [$w, $h],
                        'lost' => $area((float) $p[1], (float) $p[2]) - $area($w, $h)];
                } else {
                    $one  = stripos($note, '1 piece') === 0;
                    $lost = $area($w, $h, (float) $r['notch_width'], (float) $r['notch_height']);
                    $row += ['what' => $one ? 'One piece broke (of several)' : 'Broke, all lost', 'code' => $r['code'], 'before' => [$w, $h], 'kept' => null, 'lost' => $lost];
                }
                $rows[] = $row;
            }
            // Marked broken but its note was cut off (notes hold 255 characters): the date it was last changed.
            if (! $found && $r['status'] === 'broken') {
                $d = substr((string) ($r['updated_at'] ?: $r['created_at']), 0, 10);
                if ($d >= $from && $d <= $to) {
                    $rows[] = ['r' => $r, 'date' => $d, 'note' => (string) $r['notes'], 'remnant_id' => (int) $r['id'], 'what' => 'Broke, all lost', 'code' => $r['code'],
                        'before' => [$w, $h], 'kept' => null, 'lost' => $area($w, $h, (float) $r['notch_width'], (float) $r['notch_height'])];
                }
            }
        }
        usort($rows, static fn ($a, $b) => [$a['date'], $a['code']] <=> [$b['date'], $b['code']]);
        foreach ($rows as &$row) {
            [$row['when'], $row['by']] = $who($row['remnant_id'], $row['date']);
            $row['glass'] = GlassModel::label($row['r']);
        }
        unset($row);

        $glassOptions = [];
        foreach ($rows as $row) {
            $glassOptions[(int) $row['r']['glass_id']] = $row['glass'];
        }
        asort($glassOptions);
        if ($glassId) {
            $rows = array_values(array_filter($rows, static fn ($row) => (int) $row['r']['glass_id'] === $glassId));
        }

        if ($this->request->getGet('format') === 'csv') {
            $out = fopen('php://temp', 'r+');
            fwrite($out, "\xEF\xBB\xBF");   // so Excel reads the × and accents
            fputcsv($out, ['Date', 'Time', 'Remnant', 'Kept as', 'Glass', 'What happened', 'Size before (in)', 'Size kept (in)', 'Sq ft lost', 'Status now', 'Location', 'From', 'By', 'Note']);
            foreach ($rows as $row) {
                $r = $row['r'];
                fputcsv($out, [$row['date'], strlen($row['when']) > 10 ? date('g:i a', strtotime($row['when'])) : '', $row['code'], $row['kept'] ? $r['code'] : '', $row['glass'], $row['what'],
                    $num($row['before'][0]) . ' x ' . $num($row['before'][1]), $row['kept'] ? $num($row['kept'][0]) . ' x ' . $num($row['kept'][1]) : '', round($row['lost'], 2),
                    ucfirst((string) $r['status']), (string) $r['location'], (string) $r['source'], $row['by'], $row['note']]);
            }
            rewind($out);
            $csv = stream_get_contents($out);
            fclose($out);

            return $this->response->setHeader('Content-Type', 'text/csv; charset=utf-8')
                ->setHeader('Content-Disposition', 'attachment; filename="broken-remnants-' . $from . '-to-' . $to . '.csv"')->setBody($csv);
        }

        return view('remnants/broken_remnants', ['from' => $from, 'to' => $to, 'rows' => $rows, 'glassId' => $glassId, 'glassOptions' => $glassOptions]);
    }

    public function create()
    {
        [$data, $errors] = $this->payload();
        if ($errors) {
            return redirect()->to('/remnants')->withInput()->with('errors', $errors);
        }
        $data['code']       = $this->remnants->nextCode();
        $data['created_by'] = session('user_id');
        $this->remnants->insert($data);

        return redirect()->to('/remnants')->with('success', "Remnant {$data['code']} saved.");
    }

    public function update(int $id)
    {
        $remnant = $this->remnants->find($id) ?? throw PageNotFoundException::forPageNotFound();
        [$data, $errors] = $this->payload();
        if ($errors) {
            return redirect()->to('/remnants')->withInput()->with('errors', $errors);
        }
        $this->remnants->update($id, $data);

        return redirect()->to('/remnants')->with('success', "Remnant {$remnant['code']} updated.");
    }

    /** Marks a remnant as used (it was cut into pieces), or back to available. */
    public function toggleUsed(int $id)
    {
        $remnant = $this->remnants->find($id) ?? throw PageNotFoundException::forPageNotFound();
        if ($lock = $this->remnants->lockedIds([$id])[$id] ?? null) {
            return redirect()->to('/remnants')->with('errors', ["{$remnant['code']} is locked until sheet {$lock['sheet']} of {$lock['box']} is all cut: it can be edited, deleted or marked broken, but not used."]);
        }
        $used    = $remnant['status'] === 'available';   // used or broken goes back to available
        $this->remnants->update($id, ['status' => $used ? 'used' : 'available']);

        return redirect()->to('/remnants')->with('success', "Remnant {$remnant['code']} " . ($used ? 'marked as used.' : 'is available again.'));
    }

    public function delete(int $id)
    {
        $remnant = $this->remnants->find($id) ?? throw PageNotFoundException::forPageNotFound();
        $this->remnants->delete($id);

        return redirect()->to('/remnants')->with('success', "Remnant {$remnant['code']} deleted.");
    }

    /** Remnants with the fields of their glass that this database has (the label of the glass is built from them). */
    private function withGlassFields(): RemnantModel
    {
        $have   = \Config\Database::connect()->getFieldNames('glass');
        $fields = array_map(static fn ($f) => 'glass.' . $f, array_intersect(['thickness', 'glass_type', 'category', 'laminate', 'interior_glass', 'exterior_tint', 'description'], $have));

        return $this->remnants->select(implode(', ', array_merge(['remnants.*'], $fields)))->join('glass', 'glass.id = remnants.glass_id', 'left');
    }

    /** @return array{0:array,1:string[]} */
    private function payload(): array
    {
        $p      = $this->request->getPost();
        $num    = static fn ($v) => is_numeric($v) ? round((float) $v, 3) : 0.0;
        $errors = [];

        $glassId = (int) ($p['glass_id'] ?? 0);
        if (! (new GlassModel())->find($glassId)) {
            $errors[] = 'Select a glass.';
        }
        $shape  = isset(RemnantModel::SHAPES[$p['shape'] ?? '']) ? $p['shape'] : 'rect';
        $w      = $num($p['width'] ?? 0);
        $h      = $num($p['height'] ?? 0);
        $nw     = $shape === 'L' ? $num($p['notch_width'] ?? 0) : 0.0;
        $nh     = $shape === 'L' ? $num($p['notch_height'] ?? 0) : 0.0;
        $corner = isset(RemnantModel::CORNERS[$p['notch_corner'] ?? '']) ? $p['notch_corner'] : 'tr';
        $qty    = ctype_digit((string) ($p['quantity'] ?? '')) ? (int) $p['quantity'] : 0;

        if ($w <= 0 || $h <= 0 || $w > 9999 || $h > 9999) {
            $errors[] = 'Enter a valid width and height.';
        }
        if ($shape === 'L' && ($nw <= 0 || $nh <= 0 || $nw >= $w || $nh >= $h)) {
            $errors[] = 'The cut-out corner must be bigger than 0 and smaller than the remnant (width and height).';
        }
        if ($qty < 1 || $qty > 9999) {
            $errors[] = 'Quantity must be 1 or more.';
        }
        foreach (['location' => 80, 'source' => 80, 'notes' => 255] as $f => $max) {
            if (mb_strlen(trim((string) ($p[$f] ?? ''))) > $max) {
                $errors[] = ucfirst($f) . " can have up to {$max} characters.";
            }
        }

        return [[
            'glass_id'     => $glassId,
            'shape'        => $shape,
            'width'        => $w,
            'height'       => $h,
            'notch_width'  => $nw,
            'notch_height' => $nh,
            'notch_corner' => $corner,
            'quantity'     => $qty,
            'location'     => trim((string) ($p['location'] ?? '')) ?: null,
            'source'       => trim((string) ($p['source'] ?? '')) ?: null,
            'notes'        => trim((string) ($p['notes'] ?? '')) ?: null,
        ], $errors];
    }
}
