<?php

namespace App\Controllers;

use App\Models\ClientModel;
use App\Models\OrderModel;
use App\Models\QuoteItemModel;
use App\Models\QuoteModel;
use App\Models\RackModel;

/**
 * Factory Point, on the shop floor. Production: scan a glass code (GL-000123) to see everything about
 * that glass. Delivery: scan a rack to load all its glass, or a glass code to deliver only that glass.
 */
class FactoryPoint extends BaseController
{
    public function index()
    {
        $mode  = in_array($this->request->getGet('mode'), ['delivery', 'racks'], true) ? $this->request->getGet('mode') : 'production';
        $q     = strtoupper(trim((string) $this->request->getGet('q')));
        $order = null;
        $glass = null;
        $rack  = null;
        $dGlass = null;
        $remnant = null;
        $wrongBox = null;

        if ($q !== '' && $mode === 'production' && preg_match('/^REM-?(\d+)$/', $q, $rm)) {
            // Production also takes a remnant label (REM-0011): its data, label, broken, or a smaller piece kept.
            $remnant = $this->remnantInfo(sprintf('REM-%04d', (int) $rm[1]));
            if ($remnant) {
                // Leftover of a sheet still being cut in a box in production: it cannot be used for other cuts yet.
                $remnant['locked'] = (new \App\Models\RemnantModel())->lockedIds([(int) $remnant['id']])[(int) $remnant['id']] ?? null;
            }
        } elseif ($q !== '' && $mode === 'production' && preg_match('/^GT-?RACK-?(\d+)$/', $q, $rk)) {
            // Production also takes a rack label (GT-RACK-0000007): what it holds and its label to print.
            $rack = $this->rackInfo(RackModel::format((int) $rk[1]));
        } elseif ($q !== '' && $mode === 'production') {
            $glass = $this->glass($q);
            // Find by size → "Box you are working on": a scanned glass of another box does not open.
            $boxId = (int) $this->request->getGet('box');
            if ($glass && $boxId > 0 && (int) $glass['box_id'] !== $boxId) {
                $want     = (new \App\Models\ProductionBoxModel())->find($boxId);
                $wrongBox = ['uid' => $glass['uid'], 'box' => (string) ($glass['box_number'] ?? ''), 'want' => (string) ($want['box_number'] ?? '')];
                $glass    = null;
            }
        } elseif ($q !== '' && $mode === 'delivery' && self::isGlassCode($q)) {
            // Delivery: a glass code instead of a rack shows that glass, ready to deliver on its own.
            $dGlass = $this->deliveryGlass($q);
        } elseif ($q !== '') {
            // Racks and Delivery both scan a rack label.
            $rack = $this->rackInfo(RackModel::normalize($q));
        }

        return view('factory/index', [
            'active' => 'factory',
            'title'  => 'Factory Point',
            'mode'   => $mode,
            'q'      => $q,
            'order'  => $order,
            'glass'  => $glass,
            'rack'   => $rack,
            'dglass' => $dGlass,
            'remnant' => $remnant,
            'wrongBox' => $wrongBox,
            'nextRack' => $mode === 'production' ? RackModel::format((new RackModel())->nextNumber()) : null,
            'boxes'  => $mode === 'production' ? $this->productionBoxes() : [],
            'racks'  => $glass || $mode !== 'production' ? (new RackModel())->occupancy() : [],
            'load'   => $mode === 'delivery' ? $this->lastLoad() : null,
        ]);
    }

    /**
     * Production → New rack (JSON): the same as adding a rack in Racks: the next number (GT-RACK-0000008), an optional
     * name and an optional photo. The page adds it to its rack list without reloading.
     */
    public function newRack()
    {
        $racks = new RackModel();
        $name  = trim((string) $this->request->getPost('name'));
        $json  = fn (array $d) => $this->response->setJSON($d + ['csrf' => ['name' => csrf_token(), 'hash' => csrf_hash()]]);
        if (mb_strlen($name) > 120) {
            return $json(['ok' => false, 'error' => 'Name: up to 120 characters.']);
        }
        if ($name !== '' && $racks->where('LOWER(name)', mb_strtolower($name))->first()) {
            return $json(['ok' => false, 'error' => "A rack named “{$name}” already exists."]);
        }
        $file = $this->request->getFile('photo_file');
        if ($file && $file->getError() !== UPLOAD_ERR_NO_FILE
            && (! $file->isValid() || ! in_array($file->getMimeType(), ['image/jpeg', 'image/png', 'image/webp'], true) || $file->getSize() > 8 * 1024 * 1024)) {
            return $json(['ok' => false, 'error' => 'Photo: a JPG, PNG or WEBP image up to 8 MB.']);
        }
        $seq  = $racks->nextNumber();
        $code = RackModel::format($seq);
        $data = ['code' => $code, 'name' => $name !== '' ? $name : null, 'is_active' => 1, 'created_at' => date('Y-m-d H:i:s')];
        if ($file && $file->isValid() && ! $file->hasMoved()) {
            $new = 'rack-' . bin2hex(random_bytes(6)) . '.' . $file->guessExtension();
            $file->move(FCPATH . 'uploads/racks', $new);
            $data['photo'] = 'uploads/racks/' . $new;
        }
        $racks->insert($data);
        (new \App\Models\SettingModel())->put('rack_seq', (string) $seq);

        return $json(['ok' => true, 'code' => $code, 'name' => $name, 'next' => RackModel::format($racks->nextNumber()),
            'message' => "Rack {$code} added" . ($name !== '' ? " ({$name})" : '') . '.']);
    }

    /** A remnant by its code with its glass and the box it came from. */
    private function remnantInfo(string $code): ?array
    {
        return (new \App\Models\RemnantModel())->select('remnants.*, glass.thickness, glass.glass_type, glass.laminate, glass.interior_glass, glass.exterior_tint, glass.description, b.box_number')
            ->join('glass', 'glass.id = remnants.glass_id')->join('production_boxes b', 'b.id = remnants.box_id', 'left')
            ->where('remnants.code', $code)->first();
    }

    /** Remnant label (4 x 2 in) from Factory Point, same as in Remnants. */
    public function remnantLabel(int $id)
    {
        $r = (new \App\Models\RemnantModel())->find($id) ?? throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();

        return view('remnants/label', ['r' => $this->remnantInfo($r['code'])]);
    }

    /**
     * Broken remnant: it is no longer available. It is kept as "broken" (not deleted) so its history stays in Remnants;
     * with more than one piece of it, only one piece is taken out.
     */
    public function remnantBroke(int $id)
    {
        $model = new \App\Models\RemnantModel();
        $r     = $model->find($id) ?? throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        $back  = redirect()->to('/factory-point?q=' . rawurlencode($r['code']));
        if ($r['status'] !== 'available') {
            return $back->with('errors', ["{$r['code']} is not available (" . $r['status'] . ').']);
        }
        $note = 'Broken ' . date('M j, Y');
        if ((int) $r['quantity'] > 1) {
            $model->update($id, ['quantity' => (int) $r['quantity'] - 1, 'notes' => self::addNote($r['notes'], '1 piece broken ' . date('M j, Y'))]);

            return $back->with('success', "{$r['code']}: 1 piece marked as broken, " . ((int) $r['quantity'] - 1) . ' left.');
        }
        $model->update($id, ['status' => 'broken', 'notes' => self::addNote($r['notes'], $note)]);

        return $back->with('success', "{$r['code']} marked as broken: it is no longer available for the optimizer.");
    }

    /** Delete the remnant scanned (all its pieces), the same as Delete in Remnants; back to an empty scan. */
    public function remnantDelete(int $id)
    {
        $model = new \App\Models\RemnantModel();
        $r     = $model->find($id) ?? throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        $model->delete($id);

        return redirect()->to('/factory-point?mode=production')->with('success', "Remnant {$r['code']} deleted.");
    }

    /**
     * Broken, but a piece can be used (or its size is fixed, bigger or smaller): the remnant keeps its code with the new size (the label is printed again).
     * With more than one piece of it, the broken one gets a new code and the rest keep the old size.
     */
    public function remnantResize(int $id)
    {
        $model = new \App\Models\RemnantModel();
        $r     = $model->find($id) ?? throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        $back  = redirect()->to('/factory-point?q=' . rawurlencode($r['code']));
        // A remnant cut in an optimization that was left as "used" (nothing over the minimum) can get its real size too:
        // the piece that is really left goes back to Available.
        $wasUsed = $r['status'] === 'used';
        if ($r['status'] !== 'available' && ! $wasUsed) {
            return $back->with('errors', ["{$r['code']} is not available (" . $r['status'] . ').']);
        }
        $w  = round((float) $this->request->getPost('width'), 3);
        $h  = round((float) $this->request->getPost('height'), 3);
        $ow = (float) $r['width'];
        $oh = (float) $r['height'];
        if ($w <= 0 || $h <= 0) {
            return $back->with('errors', ['Enter the width and height of the piece that can be used.']);
        }
        // Any size is accepted, bigger or smaller than the remnant (to fix the size saved by the optimization).
        $num  = static fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
        $size = ['shape' => 'rect', 'width' => $w, 'height' => $h, 'notch_width' => 0, 'notch_height' => 0];
        if ($wasUsed) {
            $model->update($id, $size + ['status' => 'available', 'quantity' => 1, 'notes' => self::addNote($r['notes'], 'Piece left ' . date('M j, Y') . ': ' . $num($w) . '" × ' . $num($h) . '"')]);

            return redirect()->to('/factory-point?q=' . rawurlencode($r['code']) . '&print=' . $id)
                ->with('success', "{$r['code']} saved as " . $num($w) . '" × ' . $num($h) . '" and available again. Stick the new label on it.');
        }
        if ((int) $r['quantity'] > 1) {
            $code = $model->nextCode();
            $newId = (int) $model->insert($size + ['code' => $code, 'glass_id' => $r['glass_id'], 'notch_corner' => $r['notch_corner'], 'quantity' => 1, 'location' => $r['location'],
                'source' => $r['source'], 'notes' => 'Piece of ' . $r['code'] . ' (' . $num($ow) . '" × ' . $num($oh) . '") broken ' . date('M j, Y'), 'status' => 'available',
                'created_by' => session('user_id'), 'created_at' => date('Y-m-d H:i:s')]);
            $model->update($id, ['quantity' => (int) $r['quantity'] - 1]);

            return redirect()->to('/factory-point?q=' . rawurlencode($code) . '&print=' . $newId)
                ->with('success', "1 piece of {$r['code']} broke: the usable part is saved as {$code}, " . $num($w) . '" × ' . $num($h) . '". Stick the new label on it.');
        }
        $model->update($id, $size + ['notes' => self::addNote($r['notes'], 'Broken ' . date('M j, Y') . ', was ' . $num($ow) . '" × ' . $num($oh) . '"')]);

        return redirect()->to('/factory-point?q=' . rawurlencode($r['code']) . '&print=' . $id)
            ->with('success', "{$r['code']} saved as " . $num($w) . '" × ' . $num($h) . '". Stick the new label on it.');
    }

    private static function addNote(?string $notes, string $add): string
    {
        return mb_substr(trim(($notes ? $notes . ' · ' : '') . $add), 0, 255);
    }

    /** A rack by its code with the pieces in it (glass code, unit, size, PO). */
    private function rackInfo(string $code): ?array
    {
        $rack = (new RackModel())->where('code', $code)->first();
        if (! $rack) {
            return null;
        }
        $rack['pieces'] = \Config\Database::connect()->table('rack_pieces p')
            ->select('p.id, p.unit, p.client_name, p.placed_at, i.uid, i.quantity, i.width, i.height, i.mark, i.reference, i.glass_label, i.status, q.po_number, o.order_number, o.status AS order_status,
                      (SELECT MAX(d.delivered_at) FROM delivered_pieces d WHERE d.item_id = p.item_id AND d.unit = p.unit) AS delivered_at')
            ->join('quote_items i', 'i.id = p.item_id')
            ->join('quotes q', 'q.id = i.quote_id')
            ->join('orders o', 'o.quote_id = q.id', 'left')
            ->where('p.rack_id', $rack['id'])
            ->orderBy('q.po_number')->orderBy('i.position')->orderBy('p.unit')
            ->get()->getResultArray();

        return $rack;
    }

    /** The rack's label, printed from Factory Point (the same label as in Racks, for users without Racks). */
    public function rackLabel(int $id)
    {
        $rack = (new RackModel())->find($id) ?? throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();

        return view('racks/label', ['rack' => $rack]);
    }

    /** Production → Find by size: the boxes in production (green), to pick the one being cut. */
    private function productionBoxes(): array
    {
        return \Config\Database::connect()->table('production_boxes b')
            ->select('b.id, b.box_number, b.notes')
            ->where('b.status', 'production')
            ->orderBy('b.box_number')
            ->get()->getResultArray();
    }

    /**
     * Production → "Box you are working on" (JSON): the boxes in production right now. The page checks it every few
     * seconds, so a box taken back from production (or archived) leaves the list without reloading.
     */
    public function boxes()
    {
        return $this->response->setJSON(['ok' => true, 'boxes' => array_map(static fn ($b) => ['id' => (int) $b['id'], 'number' => (string) $b['box_number'], 'note' => trim((string) ($b['notes'] ?? ''))], $this->productionBoxes())]);
    }

    /**
     * Production → the box picked in Find by size (JSON): every glass line of the box, in the box's order (Super Rush first),
     * with how many of its pieces are cut and which ones (units). Factory Point keeps this list on screen while that box is picked.
     * Lines already delivered are left out.
     */
    public function boxGlass(int $boxId)
    {
        $boxes = new \App\Models\ProductionBoxModel();
        $box   = $boxes->find($boxId);
        if (! $box) {
            return $this->response->setJSON(['ok' => false, 'error' => 'That box does not exist.', 'items' => []]);
        }
        $items = [];
        // Glass already delivered leaves the box list (and its cut / pending count): nothing is deleted, its box, racks,
        // cuts and delivery stay in the database for the history, the XOPT and the remnants.
        $lines = array_values(array_filter($boxes->lines($boxId), static fn ($l) => ($l['status'] ?? '') !== 'delivered'));
        // Rack of each piece: [item_id][unit] => rack code (as in the PO list).
        $placed = [];
        if ($lines) {
            foreach (\Config\Database::connect()->table('rack_pieces p')->select('p.item_id, p.unit, r.code')->join('racks r', 'r.id = p.rack_id')
                ->whereIn('p.item_id', array_map('intval', array_column($lines, 'id')))->orderBy('p.id')->get()->getResultArray() as $rp) {
                $placed[$rp['item_id']][(int) $rp['unit']] = $rp['code'];
            }
        }
        foreach ($lines as $l) {
            $items[] = ['id' => (int) $l['id'], 'status' => (string) ($l['status'] ?: 'ordered'), 'units' => QuoteItemModel::cutUnits($l), 'racks' => (object) ($placed[$l['id']] ?? []),
                'description' => (string) ($l['description'] ?? ''), 'label' => (string) ($l['glass_label'] ?? ''), 'uid' => $l['uid'], 'width' => (float) $l['width'], 'height' => (float) $l['height'], 'qty' => max(1, (int) $l['quantity']),
                'cut' => count(QuoteItemModel::cutUnits($l)), 'po' => (string) $l['po_number'], 'mark' => (string) ($l['mark'] ?? ''),
                'reference' => (string) ($l['reference'] ?? ''), 'rush' => ! empty($l['super_rush']), 'bo' => ! empty($l['back_order'])];
        }

        return $this->response->setJSON(['ok' => true, 'box' => $box['box_number'], 'items' => $items]);
    }

    /**
     * Production → Find by size → Download XOPT: the box's XOPT for the Turomas optimizer, the same file as the XOPT button
     * of the box in Process Orders (same lines and order: glass already cut left out).
     * Downloaded again after part of the box is cut, it only carries the pieces still to cut: lines cut, packaged, ready for
     * delivery or delivered are left out, and a line with some pieces cut goes with only the pieces left (quantity - cut).
     */
    public function boxXopt(int $id)
    {
        $boxes = new \App\Models\ProductionBoxModel();
        $box   = $boxes->find($id) ?? throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        $lines = array_values(array_filter($boxes->lines($id), static fn ($l) => ! in_array($l['status'], ['cut', 'packaged', 'ready', 'delivered'], true)));
        foreach ($lines as $k => $l) {
            $left = max(1, (int) $l['quantity']) - count(QuoteItemModel::cutUnits($l));
            if ($left <= 0) {
                unset($lines[$k]);
            } else {
                $lines[$k]['quantity'] = $left;
            }
        }
        $lines = array_values($lines);
        usort($lines, [ProcessOrders::class, 'optOrder']);
        if (! $lines) {
            return redirect()->to('/factory-point?mode=production')->with('errors', ["{$box['box_number']} has no glass left to cut: there is no XOPT to download."]);
        }
        $glass = (new \App\Models\GlassModel())->find($box['glass_id']);
        $desc  = (string) ($glass['description'] ?? $lines[0]['description'] ?? $lines[0]['glass_label']);
        $pos   = implode(', ', array_unique(array_filter(array_column($lines, 'po_number'))));
        $body  = \App\Libraries\Xopt::build($desc, \App\Libraries\Xopt::spec($desc), $box['box_number'], $pos, array_map(static fn ($l) => [
            'qty'       => (int) $l['quantity'],
            'width_mm'  => \App\Libraries\Xopt::inchesToMm((float) $l['width']),
            'height_mm' => \App\Libraries\Xopt::inchesToMm((float) $l['height']),
        ], $lines));
        $name = preg_replace('/[^A-Za-z0-9._-]+/', '_', $box['box_number']);

        return $this->response->setHeader('Content-Type', 'application/octet-stream')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $name . '"')
            ->setBody($body);
    }

    /**
     * Production → Find by size (JSON): the glass of a box in production that matches the width and height typed
     * (either way round, within 1/16") and still has pieces not cut. Picking one opens it as if its code was scanned.
     */
    public function findBySize(int $boxId)
    {
        $box = (new \App\Models\ProductionBoxModel())->find($boxId);
        if (! $box || $box['status'] !== 'production') {
            return $this->response->setJSON(['ok' => false, 'error' => 'That box is not in production.', 'items' => []]);
        }
        $w = (float) $this->request->getGet('w');
        $h = (float) $this->request->getGet('h');
        if ($w <= 0 && $h <= 0) {
            return $this->response->setJSON(['ok' => true, 'items' => []]);
        }
        $tol  = 0.07;   // a little over 1/16"
        $near = static fn ($a, $b) => abs((float) $a - $b) <= $tol;
        $out  = [];
        $rows = \Config\Database::connect()->table('quote_items i')
            ->select('i.*, q.po_number, q.client_id, q.walkin_name, q.walkin_company, c.name AS client_name, c.company AS client_company')
            ->join('quotes q', 'q.id = i.quote_id')
            ->join('clients c', 'c.id = q.client_id', 'left')
            ->where('i.box_id', $boxId)->orderBy('q.po_number')->orderBy('i.position')
            ->get()->getResultArray();
        foreach ($rows as $l) {
            $iw = (float) $l['width'];
            $ih = (float) $l['height'];
            $ok = $w > 0 && $h > 0
                ? (($near($iw, $w) && $near($ih, $h)) || ($near($iw, $h) && $near($ih, $w)))
                : ($near($iw, $w > 0 ? $w : $h) || $near($ih, $w > 0 ? $w : $h));
            $qty  = max(1, (int) $l['quantity']);
            $left = $qty - count(QuoteItemModel::cutUnits($l));
            if (! $ok || $left <= 0) {
                continue;
            }
            $out[] = [
                'uid' => $l['uid'], 'width' => (float) $l['width'], 'height' => (float) $l['height'], 'qty' => $qty, 'left' => $left,
                'mark' => (string) $l['mark'], 'glass' => (string) $l['glass_label'], 'po' => (string) $l['po_number'],
                'customer' => trim((string) ($l['client_company'] ?: $l['client_name'] ?: $l['walkin_company'] ?: $l['walkin_name'])),
            ];
        }

        return $this->response->setJSON(['ok' => true, 'items' => $out]);
    }

    /** Racks mode: empty a rack so it can be filled with another order. */
    public function emptyRack(int $id)
    {
        $rack = (new RackModel())->find($id) ?? throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        $db   = \Config\Database::connect();
        $n    = $db->table('rack_pieces')->where('rack_id', $id)->countAllResults();
        $db->table('rack_pieces')->where('rack_id', $id)->delete();

        return redirect()->to('/factory-point?mode=racks&q=' . rawurlencode($rack['code']))
            ->with('success', "Rack {$rack['code']} is empty" . ($n ? ": {$n} piece" . ($n === 1 ? '' : 's') . ' taken out.' : '.') . ' It can take another order now.');
    }

    /**
     * Delivery: the rack scanned is being loaded on the truck. Its pieces are delivered (the rack keeps them until it is
     * emptied by hand in Racks); a line is "Delivered" when all its pieces are, and the order too when all its lines are.
     */
    public function deliverRack(int $id)
    {
        $rack   = (new RackModel())->find($id) ?? throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        $db     = \Config\Database::connect();
        $pieces = $db->table('rack_pieces p')->select('p.*')->where('p.rack_id', $id)
            ->where('NOT EXISTS (SELECT 1 FROM delivered_pieces d WHERE d.item_id = p.item_id AND d.unit = p.unit)')
            ->get()->getResultArray();
        $back   = redirect()->to('/factory-point?mode=delivery&q=' . rawurlencode($rack['code']));
        if (! $pieces) {
            $any = $db->table('rack_pieces')->where('rack_id', $id)->countAllResults();

            return $back->with('errors', [$any ? "{$rack['code']} was already loaded: all its pieces are delivered." : "{$rack['code']} is empty: nothing to load."]);
        }
        $load = bin2hex(random_bytes(8));
        $now  = date('Y-m-d H:i:s');
        $db->transStart();
        foreach ($pieces as $p) {
            $db->table('delivered_pieces')->insert(['load_id' => $load, 'item_id' => $p['item_id'], 'unit' => $p['unit'], 'rack_id' => $id, 'rack_code' => $rack['code'],
                'client_key' => $p['client_key'], 'client_name' => $p['client_name'], 'placed_at' => $p['placed_at'], 'placed_by' => $p['placed_by'],
                'delivered_at' => $now, 'delivered_by' => session('user_id')]);
        }
        $msgs = $this->syncDelivered(array_unique(array_map('intval', array_column($pieces, 'item_id'))));
        $db->transComplete();
        session()->set('last_load', $load);
        session()->remove('last_load_label');
        $n = count($pieces);

        return $back->with('success', implode(' ', array_merge(["{$rack['code']} loaded: {$n} piece" . ($n === 1 ? '' : 's') . ' delivered.'], $msgs)));
    }

    /** A glass code (GL-000123), as printed on the glass labels. */
    private static function isGlassCode(string $q): bool
    {
        return (bool) preg_match('/^GL-\d+$/', $q);
    }

    /** Delivery: a glass line by its code with how many of its pieces are delivered and which one goes next. */
    private function deliveryGlass(string $code): ?array
    {
        $db   = \Config\Database::connect();
        $line = $db->table('quote_items i')->select('i.*, q.po_number, q.project_name, o.order_number, o.status AS order_status')
            ->join('quotes q', 'q.id = i.quote_id')->join('orders o', 'o.quote_id = q.id', 'left')
            ->where('i.uid', $code)->get()->getRowArray();
        if (! $line) {
            return null;
        }
        $line['delivered'] = array_map('intval', array_column($db->table('delivered_pieces')->select('unit')->where('item_id', $line['id'])->get()->getResultArray(), 'unit'));
        $line['racks']     = $db->table('rack_pieces p')->select('p.*, r.code AS rack_code')->join('racks r', 'r.id = p.rack_id')->where('p.item_id', $line['id'])->orderBy('p.unit')->get()->getResultArray();
        $line['next']      = $this->nextToDeliver($line);

        return $line;
    }

    /**
     * The piece of a line that goes next: one in a rack not delivered yet, else one that was cut (not in a rack).
     * Null when every piece is delivered or none is cut yet.
     */
    private function nextToDeliver(array $line): ?array
    {
        foreach ($line['racks'] as $p) {
            if (! in_array((int) $p['unit'], $line['delivered'], true)) {
                return $p;
            }
        }
        $racked = array_map('intval', array_column($line['racks'], 'unit'));
        foreach (QuoteItemModel::cutUnits($line) as $u) {
            if (! in_array($u, $line['delivered'], true) && ! in_array($u, $racked, true)) {
                return ['unit' => $u, 'rack_id' => null, 'rack_code' => null, 'client_key' => null, 'client_name' => null, 'placed_at' => null, 'placed_by' => null];
            }
        }

        return null;
    }

    /**
     * Delivery by glass code: only that glass is delivered, one piece per scan (a line of 3 needs 3 scans).
     * Pieces in a rack go first; the rack keeps them until it is emptied in Racks, as when a whole rack is loaded.
     */
    public function deliverGlass()
    {
        $code = strtoupper(trim((string) $this->request->getPost('code')));
        $back = redirect()->to('/factory-point?mode=delivery&q=' . rawurlencode($code));
        $line = self::isGlassCode($code) ? $this->deliveryGlass($code) : null;
        if (! $line) {
            return redirect()->to('/factory-point?mode=delivery')->with('errors', ["No glass with code {$code}."]);
        }
        $qty = max(1, (int) $line['quantity']);
        $p   = $line['next'];
        if (! $p) {
            return $back->with('errors', [count($line['delivered']) >= $qty
                ? "{$code} was already delivered" . ($qty > 1 ? ": all {$qty} pieces." : '.')
                : "{$code} cannot be delivered: it was not cut yet."]);
        }
        $db   = \Config\Database::connect();
        $load = bin2hex(random_bytes(8));
        $db->transStart();
        $db->table('delivered_pieces')->insert(['load_id' => $load, 'item_id' => $line['id'], 'unit' => (int) $p['unit'], 'rack_id' => $p['rack_id'], 'rack_code' => $p['rack_code'],
            'client_key' => $p['client_key'], 'client_name' => $p['client_name'], 'placed_at' => $p['placed_at'], 'placed_by' => $p['placed_by'],
            'delivered_at' => date('Y-m-d H:i:s'), 'delivered_by' => session('user_id')]);
        $msgs = $this->syncDelivered([(int) $line['id']]);
        $db->transComplete();
        session()->set('last_load', $load);
        session()->set('last_load_label', $code);
        $done = count($line['delivered']) + 1;

        return $back->with('success', implode(' ', array_merge([$code . ($qty > 1 ? " (piece {$done} of {$qty})" : '') . ' delivered' . ($p['rack_code'] ? " from {$p['rack_code']}." : '.')
            . ($done < $qty ? ' Scan it again for the next piece.' : '')], $msgs)));
    }

    /** Undo the last rack loaded: its pieces are no longer delivered and the statuses go back. */
    public function undoLoad()
    {
        $load = (string) $this->request->getPost('load');
        $db   = \Config\Database::connect();
        $rows = $load !== '' ? $db->table('delivered_pieces')->where('load_id', $load)->get()->getResultArray() : [];
        $back = redirect()->to('/factory-point?mode=delivery');
        if (! $rows) {
            return $back->with('errors', ['Nothing to undo.']);
        }
        $orders = new OrderModel();
        $items  = new QuoteItemModel();
        $db->transStart();
        $db->table('delivered_pieces')->where('load_id', $load)->delete();
        $itemIds  = array_unique(array_map('intval', array_column($rows, 'item_id')));
        $quoteIds = array_unique(array_map('intval', array_column($items->select('quote_id')->whereIn('id', $itemIds)->findAll(), 'quote_id')));
        foreach ($quoteIds as $quoteId) {
            $order = $orders->where('quote_id', $quoteId)->first();
            if ($order && $order['status'] === 'delivered') {
                $orders->update($order['id'], ['status' => 'ready']);
                (new \App\Models\NotificationModel())->closeForQuote($quoteId, 'order_delivered');
            }
            $ready = $order && in_array($order['status'], ['ready', 'delivered'], true);
            $items->whereIn('id', $itemIds)->where('quote_id', $quoteId)->where('status', 'delivered')->set('status', $ready ? 'ready' : 'cut')->update();
        }
        $db->transComplete();
        $code = (string) (session('last_load_label') ?: $rows[0]['rack_code']);
        session()->remove('last_load');
        session()->remove('last_load_label');

        return redirect()->to('/factory-point?mode=delivery&q=' . rawurlencode((string) $code))->with('success', 'Load undone: ' . count($rows) . (count($rows) === 1 ? ' piece' : ' pieces') . " of {$code} " . (count($rows) === 1 ? 'is' : 'are') . ' no longer delivered.');
    }

    /** Lines whose pieces are all delivered become "Delivered"; an order with every line delivered too. */
    private function syncDelivered(array $itemIds): array
    {
        $db       = \Config\Database::connect();
        $items    = new QuoteItemModel();
        $orders   = new OrderModel();
        $msgs     = [];
        $quoteIds = [];
        foreach ($items->whereIn('id', $itemIds)->findAll() as $line) {
            $quoteIds[(int) $line['quote_id']] = true;
            $done = $db->table('delivered_pieces')->where('item_id', $line['id'])->countAllResults();
            if ($done >= max(1, (int) $line['quantity']) && $line['status'] !== 'delivered') {
                $items->update($line['id'], ['status' => 'delivered']);
            }
        }
        foreach (array_keys($quoteIds) as $quoteId) {
            $order = $orders->where('quote_id', $quoteId)->first();
            if (! $order || $order['status'] === 'delivered') {
                continue;
            }
            $left = $items->where('quote_id', $quoteId)->groupStart()->where('status !=', 'delivered')->orWhere('status', null)->groupEnd()->countAllResults();
            if ($left === 0) {
                $orders->update($order['id'], ['status' => 'delivered']);
                $notes = new \App\Models\NotificationModel();
                $notes->closeForQuote($quoteId, 'order_ready');
                $po = (string) ((new QuoteModel())->find($quoteId)['po_number'] ?? '');
                $notes->toStaff(['type' => 'order_delivered', 'title' => "{$order['order_number']} delivered", 'body' => "PO {$po}: every piece was loaded for delivery.", 'url' => "orders/{$order['id']}", 'quote_id' => $quoteId]);
                $msgs[] = "Order {$order['order_number']} is delivered.";
            }
        }

        return $msgs;
    }

    /** The last rack loaded in this session, for the Undo button. */
    private function lastLoad(): ?array
    {
        $load = (string) session('last_load');
        if ($load === '') {
            return null;
        }
        $row = \Config\Database::connect()->table('delivered_pieces')->select('load_id, MAX(rack_code) AS rack_code, MAX(delivered_at) AS at, COUNT(*) AS pieces')
            ->where('load_id', $load)->groupBy('load_id')->get()->getRowArray();
        if ($row && session('last_load_label')) {
            $row['rack_code'] = (string) session('last_load_label');   // a single glass delivered by its code
        }

        return $row ?: null;
    }

    /** A glass is ready for production once its box was sent to the machine (green box, or done once all of it is cut). */
    private function ready(array $line): bool
    {
        $box = $line['box_id'] ? (new \App\Models\ProductionBoxModel())->find($line['box_id']) : null;

        return $box && in_array($box['status'], ['production', 'done'], true);   // done: all its glass cut, can still be racked
    }

    /** A glass line by its code, with its quote, order, customer, box and glass type. */
    private function glass(string $code): ?array
    {
        $db  = \Config\Database::connect();
        $row = $db->table('quote_items i')
            ->select('i.*, q.po_number, q.project_name, q.job_address, q.client_id, q.walkin_name, q.walkin_company, q.walkin_phone, q.walkin_email, q.walkin_address, q.walkin_tax_exempt, q.walkin_tax_id,
                      o.id AS order_id, o.order_number, o.status AS order_status, o.created_at AS ordered_at,
                      b.box_number, b.status AS box_status, b.produced_at,
                      g.thickness, g.laminate, g.interior_glass, g.exterior_tint, g.glass_type')
            ->join('quotes q', 'q.id = i.quote_id')
            ->join('orders o', 'o.quote_id = q.id', 'left')
            ->join('production_boxes b', 'b.id = i.box_id', 'left')
            ->join('glass g', 'g.id = i.glass_id', 'left')
            ->where('i.uid', $code)
            ->get()->getRowArray();
        if (! $row) {
            return null;
        }
        $client      = $row['client_id'] ? (new ClientModel())->find($row['client_id']) : null;
        $row['cust'] = QuoteModel::customer($row, $client);
        // Its place in the order: line N of M.
        $row['line_no']    = 1 + $db->table('quote_items')->where('quote_id', $row['quote_id'])->where('position <', $row['position'])->countAllResults();
        $row['line_count'] = $db->table('quote_items')->where('quote_id', $row['quote_id'])->countAllResults();
        // Rack of each piece: [item_id][unit] => rack code.
        $placed = [];
        foreach ($db->table('rack_pieces p')->select('p.item_id, p.unit, r.code')->join('racks r', 'r.id = p.rack_id')
            ->join('quote_items i', 'i.id = p.item_id')->where('i.quote_id', $row['quote_id'])->orderBy('p.id')->get()->getResultArray() as $rp) {
            $placed[$rp['item_id']][(int) $rp['unit']] = $rp['code'];
        }
        $row['racked'] = array_values($placed[$row['id']] ?? []);
        // Every piece of the PO, one row per unit (a line of 10 gives 10 rows).
        $row['pieces'] = [];
        foreach ($db->table('quote_items')->where('quote_id', $row['quote_id'])->orderBy('position')->get()->getResultArray() as $n => $l) {
            $cut = QuoteItemModel::cutUnits($l);
            for ($u = 1; $u <= (int) $l['quantity']; $u++) {
                $row['pieces'][] = ['id' => (int) $l['id'], 'line' => $n + 1, 'unit' => $u, 'qty' => (int) $l['quantity'], 'uid' => $l['uid'], 'label' => $l['glass_label'], 'description' => $l['description'],
                    'width' => $l['width'], 'height' => $l['height'], 'mark' => $l['mark'], 'reference' => $l['reference'] ?? '', 'status' => $l['status'] ?: 'ordered',
                    'cut' => in_array($u, $cut, true), 'current' => $l['id'] === $row['id'], 'rack' => $placed[$l['id']][$u] ?? null];
            }
        }

        return $row;
    }

    /** Where to go back to: the glass on screen (the piece acted on can be another line of the same PO). */
    private function backTo(array $line)
    {
        $q = strtoupper((string) $this->request->getPost('back'));
        if (! preg_match('/^[A-Z0-9-]{1,40}$/', $q)) {
            $q = (string) $line['uid'];
        }

        return redirect()->to('/factory-point?mode=production&q=' . rawurlencode($q));
    }

    /** Mark as cut: the next piece of the line not cut yet; the line becomes "Cut" when all its pieces are. */
    public function cut(int $id)
    {
        $items = new QuoteItemModel();
        $line  = $items->find($id) ?? throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        $back  = $this->backTo($line);
        $qty   = (int) $line['quantity'];
        $cut   = QuoteItemModel::cutUnits($line);
        $free  = array_values(array_diff(range(1, max(1, $qty)), $cut));
        if (! $this->ready($line)) {
            return $back->with('errors', ["{$line['uid']} is not ready for production. Check with the manager."]);
        }
        if (! in_array($line['status'] ?: 'ordered', ['ordered', 'in_production'], true) || ! $free) {
            return $back->with('errors', ["All {$qty} piece" . ($qty === 1 ? '' : 's') . " of {$line['uid']} are already cut."]);
        }
        $cut[] = $free[0];
        sort($cut);
        $items->update($id, ['cut_units' => json_encode($cut), 'cut_qty' => count($cut)] + (count($cut) >= $qty ? ['status' => 'cut'] : []));
        $sheets = (new \App\Models\BoxSheetModel())->syncFor((string) $line['uid']);
        $ready  = (new \App\Models\OrderModel())->syncReady((int) $line['quote_id']);
        // The last glass of its box: the box leaves Process Orders.
        $done   = $line['box_id'] ? (new \App\Models\ProductionBoxModel())->archiveIfAllCut((int) $line['box_id']) : null;

        return $back->with('success', implode(' ', array_filter(array_merge(["{$line['uid']}: piece {$free[0]} of {$qty} marked as cut" . (count($cut) >= $qty ? ' · line complete.' : '.')], $sheets, [$ready, $done ? "All the glass of {$done} is cut: the box was archived." : null]))));
    }

    /** Unmark cut: one piece (unit) of the line, or the last one cut when no unit is given. */
    public function uncut(int $id)
    {
        $items = new QuoteItemModel();
        $line  = $items->find($id) ?? throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        $back  = $this->backTo($line);
        $cut   = QuoteItemModel::cutUnits($line);
        $unit  = (int) $this->request->getPost('unit') ?: (int) end($cut);
        if (! in_array($unit, $cut, true) || ! in_array($line['status'] ?: 'ordered', ['ordered', 'in_production', 'cut', 'ready'], true)) {
            return $back;
        }
        $cut  = array_values(array_diff($cut, [$unit]));
        $data = ['cut_units' => json_encode($cut), 'cut_qty' => count($cut)];
        if (in_array($line['status'], ['cut', 'ready'], true)) {
            // Back to the status it had before cutting: In production once its box was exported.
            $box            = $line['box_id'] ? (new \App\Models\ProductionBoxModel())->find($line['box_id']) : null;
            $data['status'] = $box && ($box['status'] === 'production' || ($box['status'] === 'done' && $box['produced_at'])) ? 'in_production' : 'ordered';
        }
        $items->update($id, $data);
        if ($line['box_id']) {
            (new \App\Models\ProductionBoxModel())->reopenIfDone((int) $line['box_id']);   // back in Process Orders
        }
        $sheets = (new \App\Models\BoxSheetModel())->syncFor((string) $line['uid']);
        $ready  = (new \App\Models\OrderModel())->syncReady((int) $line['quote_id']);

        return $back->with('success', implode(' ', array_filter(array_merge(["{$line['uid']}: piece {$unit} of {$line['quantity']} is no longer cut."], $sheets, [$ready]))));
    }

    /** A 4 x 2 in label for the glass: logo, glass code barcode, size, glass and order. */
    public function label(int $id)
    {
        $line = (new QuoteItemModel())->find($id) ?? throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();

        $g = $this->glass((string) $line['uid']);
        // Factory Point "Hide glass type on label" (this print only): no glass type in the glass or its description.
        $type = trim((string) ($g['glass_type'] ?? ''));
        if ($this->request->getGet('no_type') && $type !== '') {
            $g['glass_label'] = implode(' · ', array_filter(array_map('trim', explode('·', (string) $g['glass_label'])), static fn ($p) => $p !== '' && strcasecmp($p, $type) !== 0));
            $g['description'] = trim(preg_replace(['/(?<!\S)' . preg_quote($type, '/') . '(?!\S)/i', '/ {2,}/'], ['', ' '], (string) $g['description']));
        }

        return view('factory/label', ['g' => $g]);
    }

    /**
     * Put in rack: one more piece of the line goes into the rack scanned or picked. A rack only holds pieces
     * of one customer; a rack with another customer's glass is refused with an alert.
     */
    public function rack(int $id)
    {
        $line = (new QuoteItemModel())->find($id) ?? throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        $back = $this->backTo($line);
        if (! $this->ready($line)) {
            return $back->with('errors', ["{$line['uid']} is not ready for production. Check with the manager."]);
        }
        $code = RackModel::normalize((string) $this->request->getPost('rack'));
        $rack = $code !== '' ? (new RackModel())->where('code', $code)->where('is_active', 1)->first() : null;
        if (! $rack) {
            return $back->with('rack_alert', $code === '' ? 'Scan or pick a rack first.' : "Rack {$code} does not exist. Add it in Racks.");
        }
        $g      = $this->glass((string) $line['uid']);
        $qty    = (int) $line['quantity'];
        $inRack = array_map('intval', array_column(\Config\Database::connect()->table('rack_pieces')->select('unit')->where('item_id', $id)->get()->getResultArray(), 'unit'));
        $free   = array_values(array_diff(range(1, max(1, $qty)), $inRack));
        if (! $free) {
            return $back->with('rack_alert', "All {$qty} piece" . ($qty === 1 ? '' : 's') . " of {$line['uid']} are already in a rack.");
        }
        $key    = RackModel::clientKey($g);
        $name   = trim($g['cust']['company'] !== '' ? $g['cust']['company'] . ' (' . $g['cust']['name'] . ')' : $g['cust']['name']);
        $db     = \Config\Database::connect();
        $other  = $db->table('rack_pieces')->where('rack_id', $rack['id'])->where('client_key !=', $key)->get()->getRowArray();
        if ($other) {
            return $back->with('rack_alert', "{$rack['code']} has glass of {$other['client_name']}. A rack can only hold glass of one customer: pick an empty rack or one of {$name}.");
        }
        $n = $free[0];
        $db->table('rack_pieces')->insert(['rack_id' => $rack['id'], 'item_id' => $id, 'unit' => $n, 'client_key' => $key, 'client_name' => $name,
            'placed_at' => date('Y-m-d H:i:s'), 'placed_by' => session('user_id')]);

        return $back->with('success', "{$line['uid']}: piece {$n} of {$qty} put in {$rack['code']}.");
    }

    /** Remove from rack: one piece (unit) of the line, or the last one placed; the rack is free again when empty. */
    public function unrack(int $id)
    {
        $line = (new QuoteItemModel())->find($id) ?? throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        $db   = \Config\Database::connect();
        $unit = (int) $this->request->getPost('unit');
        $q    = $db->table('rack_pieces p')->select('p.id, p.unit, r.code')->join('racks r', 'r.id = p.rack_id')->where('p.item_id', $id);
        $row  = ($unit ? $q->where('p.unit', $unit) : $q->orderBy('p.id', 'DESC'))->get()->getRowArray();
        if ($row) {
            $db->table('rack_pieces')->where('id', $row['id'])->delete();
        }

        return $this->backTo($line)->with('success', $row ? "{$line['uid']}: piece {$row['unit']} taken out of {$row['code']}." : 'Nothing to take out.');
    }
}
