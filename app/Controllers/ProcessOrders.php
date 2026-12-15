<?php

namespace App\Controllers;

use App\Libraries\Xopt;
use App\Models\ClientModel;
use App\Models\GlassModel;
use App\Models\OrderModel;
use App\Models\ProductionBoxModel;
use App\Models\QuoteItemModel;
use App\Models\QuoteModel;

/** Process Orders: find an order by its PO (typed or scanned from the cut list barcode). */
class ProcessOrders extends BaseController
{
    /** Remnants found on the sheets while printing them (withRemnants), listed again at the end of the print. */
    private array $printedRemnants = [];

    public function index()
    {
        $q      = QuoteModel::normalizePo((string) $this->request->getGet('po'));
        $orders = new OrderModel();
        $base   = static fn () => $orders->select("orders.*, quotes.po_number, quotes.project_name, quotes.job_address, quotes.client_id, quotes.walkin_name, quotes.walkin_company, quotes.walkin_phone, quotes.walkin_email, quotes.walkin_address, quotes.walkin_tax_exempt, quotes.walkin_tax_id, quotes.super_rush, quotes.production_days")
            ->join('quotes', 'quotes.id = orders.quote_id')
            ->orderBy('orders.id', 'DESC');

        $results = [];
        $exact   = false;
        if ($q !== '') {
            // A scanned barcode is the exact PO; typing part of it lists every order that contains it.
            $results = $base()->where('quotes.po_number', $q)->findAll();
            $exact   = (bool) $results;
            if (! $results) {
                $results = $base()->like('quotes.po_number', $q)->findAll(50);
            }
        }

        $itemModel = new QuoteItemModel();
        $clients   = new ClientModel();
        foreach ($results as &$o) {
            $client      = $o['client_id'] ? $clients->find($o['client_id']) : null;
            $o['cust']   = QuoteModel::customer($o, $client);
            $o['items']  = $itemModel->where('quote_id', $o['quote_id'])->orderBy('position')->findAll();
        }
        unset($o);

        // The order found by its PO: for each glass waiting to go to production, the open boxes it can go into.
        $boxChoices = [];
        if ($exact) {
            $hit  = $results[0];
            $rush = (int) ($hit['super_rush'] ?? 0) === 1;
            foreach ($hit['items'] as $i) {
                if (($i['status'] ?: 'ordered') !== 'ordered' || ! empty($i['box_id'])) {
                    continue;
                }
                $gid = (int) $i['glass_id'];
                $boxChoices[$gid] ??= ['label' => (string) $i['glass_label'], 'lines' => 0, 'pieces' => 0, 'boxes' => (new ProductionBoxModel())->openChoicesFor($gid, $rush)];
                $boxChoices[$gid]['lines']++;
                $boxChoices[$gid]['pieces'] += max(1, (int) $i['quantity']);
            }
            $boxChoices = array_filter($boxChoices, static fn ($c) => $c['boxes']);
        }

        return view('process/index', [
            'boxChoices' => $boxChoices,
            'active'  => 'process',
            'title'   => 'Process Orders',
            'q'       => $q,
            'exact'   => $exact,
            'results' => $results,
            'boxes'   => $this->openBoxes(),
            'deadlines' => $this->deadlines(),
        ]);
    }

    /**
     * Pending orders (New or In production) with their deadline (Settings → Lead times), the closest first:
     * overdue, then due soon, then the rest. Super Rush first when two are due at the same time.
     */
    private function deadlines(): array
    {
        $rows = (new OrderModel())->select('orders.id, orders.quote_id, orders.order_number, orders.status, orders.created_at, quotes.po_number, quotes.project_name, quotes.client_id, quotes.walkin_name, quotes.walkin_company, quotes.super_rush, quotes.production_days')
            ->join('quotes', 'quotes.id = orders.quote_id')
            ->whereIn('orders.status', ['new', 'in_production'])
            ->findAll();
        // Orders with every line already in a box (nothing left to add to production): "In box" in the list.
        $lines = [];
        if ($rows) {
            foreach (\Config\Database::connect()->table('quote_items')
                ->select("quote_id, COUNT(*) AS n, SUM(CASE WHEN (status = 'ordered' OR status IS NULL OR status = '') AND box_id IS NULL THEN 1 ELSE 0 END) AS pending", false)
                ->whereIn('quote_id', array_column($rows, 'quote_id'))->groupBy('quote_id')->get()->getResultArray() as $r) {
                $lines[(int) $r['quote_id']] = $r;
            }
        }
        // The boxes holding each order's glass (with the box status and its pieces of this PO), and its line references for the search.
        $boxesOf = $refs = [];
        if ($rows) {
            foreach (\Config\Database::connect()->table('quote_items i')
                ->select('i.quote_id, i.uid, i.reference, i.quantity, i.status AS line_status, b.id AS box_id, b.box_number, b.status AS box_status')
                ->join('production_boxes b', 'b.id = i.box_id', 'left')
                ->whereIn('i.quote_id', array_column($rows, 'quote_id'))->orderBy('b.box_number')->get()->getResultArray() as $r) {
                $qid = (int) $r['quote_id'];
                if (trim((string) $r['reference']) !== '') {
                    $refs[$qid][] = trim((string) $r['reference']);
                }
                if (! $r['box_id']) {
                    continue;
                }
                $bx = &$boxesOf[$qid][(int) $r['box_id']];
                $bx ??= ['id' => (int) $r['box_id'], 'number' => (string) $r['box_number'], 'status' => (string) $r['box_status'], 'pcs' => 0, 'cut' => 0, 'uids' => []];
                $bx['pcs'] += max(1, (int) $r['quantity']);
                if (in_array($r['line_status'], ['cut', 'packaged', 'ready', 'delivered'], true)) {
                    $bx['cut'] += max(1, (int) $r['quantity']);
                }
                $bx['uids'][] = (string) $r['uid'];
                unset($bx);
            }
        }
        $clients = [];
        foreach ($rows as &$o) {
            $l          = $lines[(int) $o['quote_id']] ?? null;
            $o['boxes'] = array_values($boxesOf[(int) $o['quote_id']] ?? []);
            $o['refs']  = array_values(array_unique($refs[(int) $o['quote_id']] ?? []));
            $o['in_box'] = $l && (int) $l['n'] > 0 && (int) $l['pending'] === 0;
            $o['rush']  = (int) ($o['super_rush'] ?? 0) === 1;
            $o['due']   = \App\Libraries\LeadTimes::due($o['created_at'], $o['rush'], $o['production_days'] ?? null);
            $o['state'] = \App\Libraries\LeadTimes::state($o['due'], $o['rush']);
            $cid        = (int) ($o['client_id'] ?? 0);
            $client     = $cid ? ($clients[$cid] ??= (new ClientModel())->find($cid)) : null;
            $c          = QuoteModel::customer($o, $client);
            $o['cust']  = $c['company'] !== '' ? $c['company'] : $c['name'];
            $o['cust_name'] = $c['name'];
        }
        unset($o);
        usort($rows, static fn ($a, $b) => [$a['due'] ?? PHP_INT_MAX, $a['rush'] ? 0 : 1] <=> [$b['due'] ?? PHP_INT_MAX, $b['rush'] ? 0 : 1]);

        return $rows;
    }

    /** Open and in-production boxes, plus closed ones still holding pieces not sent to production, newest first (fully delivered boxes are left out). */
    private function openBoxes(): array
    {
        $model   = new ProductionBoxModel();
        $model->archiveFinished();   // boxes whose glass is all cut leave the list (status "done")
        $waiting = array_column(\Config\Database::connect()->table('quote_items')->select('box_id')->distinct()
            ->where('box_id IS NOT NULL')->groupStart()->where('status', 'ordered')->orWhere('status', null)->groupEnd()
            ->get()->getResultArray(), 'box_id');
        $boxes = $model->groupStart()->whereIn('status', ['open', 'production']);
        if ($waiting) {
            $boxes->orGroupStart()->where('status', 'closed')->whereIn('id', $waiting)->groupEnd();
        }
        $boxes = $boxes->groupEnd()->orderBy('id', 'DESC')->findAll();
        $glass  = new \App\Models\GlassModel();
        $sheets = new \App\Models\SheetModel();
        foreach ($boxes as &$b) {
            // Glass cut and put in a rack leaves the box here (Factory Point still lists it, with Uncut / Unrack).
            $all            = $model->lines((int) $b['id']);
            $b['lines']     = self::withoutRacked($all);
            // A Super Rush box whose Super Rush glass all left the box (cut and in rack, or delivered) is a regular box again.
            if ((int) ($b['is_rush'] ?? 0) === 1 && ! array_filter($b['lines'], static fn ($l) => (int) ($l['super_rush'] ?? 0) === 1)) {
                $model->update($b['id'], ['is_rush' => 0]);
                $b['is_rush'] = 0;
            }
            $b['out_pcs']   = array_sum(array_map(static fn ($l) => max(1, (int) $l['quantity']), $all)) - array_sum(array_map(static fn ($l) => max(1, (int) $l['quantity']), $b['lines']));
            $b['age_weeks'] = self::avgWeeks($b['lines']);
            $g              = $glass->find($b['glass_id']) ?? [];
            $b['thickness'] = (string) ($g['thickness'] ?? '');
            $b['glass_desc'] = (string) ($g['description'] ?? '');
            // Remnants already saved from this box's plan: the optimizer's export shows their code and QR.
            $b['saved_rems'] = (new \App\Models\RemnantModel())->select('code, width, height, plan_no')->where(['box_id' => $b['id'], 'status' => 'available', 'recut_box_id' => null])->findAll();
            // Back from production: blocked with glass already cut; lists the remnants it deletes.
            if ($b['status'] === 'production') {
                $b['cut_pieces'] = self::cutPieces((int) $b['id']);
                $b['back_rems']  = self::boxRemnants((int) $b['id']);
                $b['loose_pieces'] = $b['cut_pieces'] ? self::cutNotRacked((int) $b['id']) : [];
            }
            // Glass Sheets of this same glass (same thickness, laminate, interior and exterior).
            $b['sheets'] = $sheets->where(['glass_id' => $b['glass_id'], 'is_active' => 1])->orderBy('width')->orderBy('height')->findAll();
            // Remnants of the same glass that can take pieces still to cut: recommended in the optimizer.
            $todo = array_filter($b['lines'], static fn ($l) => ! in_array($l['status'], ['cut', 'packaged', 'ready', 'delivered'], true));
            $b['remnants'] = (new \App\Models\RemnantModel())->suggestFor((int) $b['glass_id'], array_map(static fn ($l) => [(float) $l['width'], (float) $l['height'], (int) $l['quantity']], $todo));
        }
        unset($b);

        // Super Rush: pieces still to cut and the earliest deadline (order date + the Super Rush lead time of Settings).
        // Regular glass: the earliest deadline of its orders still to cut (order date + the regular lead time).
        foreach ($boxes as &$b) {
            $rush         = ProductionBoxModel::rushLines($b['lines']);
            $b['rush']    = $rush;
            $dues         = array_filter(array_map(static fn ($l) => ProductionBoxModel::rushDue($l['order_created_at'] ?? null, $l['production_days'] ?? null), $rush));
            $b['rush_due'] = $dues ? min($dues) : null;
            $regular      = array_filter($b['lines'], static fn ($l) => (int) ($l['super_rush'] ?? 0) !== 1
                && ! in_array($l['status'], ['cut', 'packaged', 'ready', 'delivered'], true));
            $next = null;
            foreach ($regular as $l) {
                $d = ProductionBoxModel::dueFor($l['order_created_at'] ?? null, false, $l['production_days'] ?? null);
                if ($d && (! $next || $d < $next['due'])) {
                    $next = ['due' => $d, 'po' => (string) $l['po_number']];
                }
            }
            $b['next_due'] = $next;
        }
        unset($b);
        // Boxes with Super Rush glass go first, the closest deadline first; the rest by their closest deadline
        // (boxes without one keep their order, newest first).
        $pos = array_flip(array_column($boxes, 'id'));
        $key = static fn ($b) => [$b['rush'] ? 0 : 1, $b['rush'] ? $b['rush_due'] ?? 0 : ($b['next_due']['due'] ?? PHP_INT_MAX), $pos[$b['id']]];
        usort($boxes, static fn ($x, $y) => $key($x) <=> $key($y));

        // A box drops off the list once every glass in it was delivered.
        return array_values(array_filter($boxes, static fn ($b) => array_filter($b['lines'], static fn ($l) => $l['status'] !== 'delivered')));
    }

    /**
     * Average time, in weeks, since the box's pieces were created: each line counts as many times as its pieces,
     * from the day its order was created (a replacement glass from the day it was asked for). Null when unknown.
     */
    private static function avgWeeks(array $lines): ?float
    {
        $sum = 0.0;
        $pcs = 0;
        foreach ($lines as $l) {
            $from = strtotime((string) ($l['replaced_at'] ?: ($l['order_created_at'] ?? '')));
            $n    = max(1, (int) $l['quantity']);
            if ($from) {
                $sum += $n * max(0, time() - $from) / 604800;
                $pcs += $n;
            }
        }

        return $pcs ? $sum / $pcs : null;
    }

    /**
     * Add to production: every line still "Ordered" and not boxed goes into the open box for its glass.
     * Lines (and the order) stay "Ordered" until the box is exported for the machine.
     */
    public function production(int $id)
    {
        $orders = new OrderModel();
        $order  = $orders->find($id) ?? throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        $quote  = (new QuoteModel())->find($order['quote_id']);
        $back   = redirect()->to('/process-orders?po=' . rawurlencode((string) ($quote['po_number'] ?? '')));

        $items = new QuoteItemModel();
        $count = $items->where('quote_id', $order['quote_id'])->groupStart()->where('status', 'ordered')->orWhere('status', null)->groupEnd()->where('box_id', null)->countAllResults();
        if (! $count) {
            return $back->with('errors', ["Order {$order['order_number']} has no lines waiting to go to production."]);
        }
        // Each line goes into the open box for its glass, so the same glass from every order is cut together.
        $toMove = (new QuoteItemModel())->where('quote_id', $order['quote_id'])->groupStart()->where('status', 'ordered')->orWhere('status', null)->groupEnd()->where('box_id', null)->findAll();
        $boxes  = new ProductionBoxModel();
        $used   = [];
        $rush   = (int) ($quote['super_rush'] ?? 0) === 1;
        $db     = \Config\Database::connect();
        $db->transStart();
        // The box picked for each glass in the dialog: an open box of that glass, or "new" for a new box.
        $picked = (array) ($this->request->getPost('box') ?? []);
        $made   = [];
        foreach ($toMove as $line) {
            $gid  = (int) $line['glass_id'];
            $pick = (string) ($picked[$gid] ?? '');
            if ($pick === 'new') {
                // One new box per glass, shared by every line of that glass in this order.
                $boxId = $made[$gid] ??= $boxes->newFor($gid, (string) $line['glass_label'], $rush);
            } elseif (ctype_digit($pick) && in_array((int) $pick, array_map('intval', array_column($boxes->openChoicesFor($gid, $rush), 'id')), true)) {
                $boxId = (int) $pick;
            } else {
                // Super Rush glass goes into the open Super Rush box of its glass when there is one.
                $boxId = $boxes->openFor($gid, (string) $line['glass_label'], $rush);
            }
            $used[$boxId] = true;
            (new QuoteItemModel())->update($line['id'], ['box_id' => $boxId]);
        }
        $db->transComplete();
        $names = array_column($boxes->whereIn('id', array_keys($used))->findAll(), 'box_number');

        return $back->with('success', "Order {$order['order_number']}: {$count} line" . ($count === 1 ? '' : 's') . ' added to production in ' . implode(', ', $names) . '.');
    }

    /**
     * Replacement glass, step 1 (JSON): the order with this PO, its glass lines and, for each glass, the boxes a
     * replacement can go into (same glass, not in production).
     */
    public function replaceFind()
    {
        $po    = QuoteModel::normalizePo((string) $this->request->getGet('po'));
        $order = $po === '' ? null : (new OrderModel())->select('orders.*, quotes.po_number, quotes.project_name, quotes.client_id, quotes.walkin_name, quotes.walkin_company')
            ->join('quotes', 'quotes.id = orders.quote_id')->groupStart()->where('quotes.po_number', $po)->orWhere('orders.order_number', $po)->groupEnd()->first();
        if (! $order) {
            return $this->response->setJSON(['ok' => false, 'error' => "No order found with PO {$po}."]);
        }
        if ($order['status'] === 'cancelled') {
            return $this->response->setJSON(['ok' => false, 'error' => "Order {$order['order_number']} is cancelled."]);
        }
        $client = $order['client_id'] ? (new ClientModel())->find($order['client_id']) : null;
        $lines  = (new QuoteItemModel())->where('quote_id', $order['quote_id'])->orderBy('position')->findAll();
        $uids   = array_column($lines, 'uid', 'id');
        $boxes  = new ProductionBoxModel();
        $byGlass = [];
        foreach (array_unique(array_column($lines, 'glass_id')) as $gid) {
            $byGlass[$gid] = array_map(static fn ($b) => [
                'id' => (int) $b['id'], 'number' => $b['box_number'], 'status' => $b['status'],
                'pcs' => (int) \Config\Database::connect()->table('quote_items')->selectSum('quantity', 'n')->where('box_id', $b['id'])->get()->getRow()->n,
            ], $boxes->compatibleFor((int) $gid));
        }

        return $this->response->setJSON([
            'ok'    => true,
            'order' => ['id' => (int) $order['id'], 'number' => $order['order_number'], 'po' => $order['po_number'], 'status' => OrderModel::STATUSES[$order['status']] ?? $order['status'],
                        'customer' => QuoteModel::customer($order, $client)['name'], 'project' => (string) $order['project_name']],
            'lines' => array_map(static fn ($l) => [
                'id' => (int) $l['id'], 'uid' => $l['uid'], 'mark' => (string) $l['mark'], 'reference' => (string) ($l['reference'] ?? ''), 'glass' => $l['glass_label'], 'glass_id' => (int) $l['glass_id'],
                'w' => (float) $l['width'], 'h' => (float) $l['height'], 'qty' => max(1, (int) $l['quantity']),
                'status' => QuoteItemModel::STATUSES[$l['status'] ?: 'ordered'] ?? $l['status'],
                'note' => $l['replaces_item_id'] ? 'Replaces ' . ($uids[$l['replaces_item_id']] ?? '?') : '',
            ], $lines),
            'boxes' => $byGlass,
        ]);
    }

    /**
     * Replacement glass, step 2: a new line of the same order with the same glass and size (no charge), for the
     * pieces to make again. It goes into the box chosen (same glass, not in production) or a new box, and is marked
     * as the replacement of the original glass on the box, the optimizer and the print sheets.
     */
    public function replace()
    {
        $items = new QuoteItemModel();
        $orig  = $items->find((int) $this->request->getPost('item_id'));
        $order = $orig ? (new OrderModel())->where('quote_id', $orig['quote_id'])->first() : null;
        if (! $orig || ! $order) {
            return redirect()->to('/process-orders')->with('errors', ['Pick the glass to replace.']);
        }
        $quote = (new QuoteModel())->find($orig['quote_id']);
        $back  = redirect()->to('/process-orders?po=' . rawurlencode((string) $quote['po_number']));
        if ($order['status'] === 'cancelled') {
            return $back->with('errors', ["Order {$order['order_number']} is cancelled."]);
        }
        $max = max(1, (int) $orig['quantity']);
        $qty = (int) $this->request->getPost('qty');
        if ($qty < 1 || $qty > $max) {
            return $back->with('errors', ["Pieces to repeat must be between 1 and {$max}."]);
        }
        $reason = mb_substr(trim((string) $this->request->getPost('reason')), 0, 255);

        $boxes  = new ProductionBoxModel();
        $choice = (string) $this->request->getPost('box');
        $fits   = array_column($boxes->compatibleFor((int) $orig['glass_id']), null, 'id');
        if ($choice !== 'new' && ! isset($fits[(int) $choice])) {
            if ($choice !== '') {
                return $back->with('errors', ['That box cannot take this glass any more (it is in production or holds another glass). Pick another one.']);
            }
            $choice = $fits ? (string) array_key_first($fits) : 'new';
        }

        $db = \Config\Database::connect();
        $db->transStart();
        $boxId = $choice === 'new' ? $boxes->newFor((int) $orig['glass_id'], (string) $orig['glass_label']) : (int) $choice;
        $box   = $boxes->find($boxId);
        if ($box['sent_at'] || $box['sheets_html']) {
            // The box changed: its cutting plan has to be made again.
            (new \App\Models\BoxSheetModel())->where('box_id', $boxId)->where('cut_at', null)->delete();
            $boxes->update($boxId, ['sent_at' => null, 'sheets_html' => null]);
        }
        $pos = (int) $db->table('quote_items')->selectMax('position', 'p')->where('quote_id', $orig['quote_id'])->get()->getRow()->p;
        $uid = $items->nextUid();
        $items->insert([
            'quote_id' => $orig['quote_id'], 'uid' => $uid, 'position' => $pos + 1, 'mark' => $orig['mark'], 'reference' => $orig['reference'] ?? null,
            'glass_id' => $orig['glass_id'], 'glass_label' => $orig['glass_label'], 'description' => $orig['description'],
            'width' => $orig['width'], 'height' => $orig['height'], 'quantity' => $qty,
            'price_sqft' => 0, 'area_sqft' => $orig['area_sqft'], 'line_total' => 0,
            'weight_lb' => round((float) $orig['weight_lb'] / $max * $qty, 2),
            'status' => 'ordered', 'box_id' => $boxId, 'cut_qty' => 0,
            'replaces_item_id' => $orig['id'], 'replace_reason' => $reason !== '' ? $reason : null, 'replaced_at' => date('Y-m-d H:i:s'),
        ]);
        // A finished order has glass to make again.
        if (in_array($order['status'], ['ready', 'delivered'], true)) {
            (new OrderModel())->update($order['id'], ['status' => 'in_production']);
        }
        $db->transComplete();
        if (! $db->transStatus()) {
            return $back->with('errors', ['The replacement could not be saved. Please try again.']);
        }

        return $back->with('success', "{$uid} added to {$box['box_number']}: {$qty} piece" . ($qty === 1 ? '' : 's') . " replacing {$orig['uid']} of {$order['order_number']}."
            . ($choice === 'new' ? ' A new box was created for it.' : ($box['sent_at'] ? ' Send the box to the optimizer again.' : '')));
    }

    /** Downloads a box as the .dat cutting file. */
    public function boxDat(int $id)
    {
        $boxes = new ProductionBoxModel();
        $box   = $boxes->find($id) ?? throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();

        return $this->response->setHeader('Content-Type', 'text/plain; charset=utf-8')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $box['box_number'] . '.dat"')
            ->setBody(ProductionBoxModel::datFile($boxes->lines($id)));
    }

    /** Downloads a box as an XOPT 7.0 INP-2 file: job name = box code, description = the box's POs, sizes in millimetres. */
    public function boxXopt(int $id)
    {
        $boxes = new ProductionBoxModel();
        $box   = $boxes->find($id) ?? throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        // Same lines and order as the optimizer gets them (Super Rush, then priority glass first, glass already cut left out), so the
        // XOPT line numbers match the Turomas tags drawn by the optimizer ("2+", "18-").
        $lines = array_values(array_filter($boxes->lines($id), static fn ($l) => ! in_array($l['status'], ['cut', 'packaged', 'ready', 'delivered'], true)));
        usort($lines, [self::class, 'optOrder']);
        if (! $lines) {
            return redirect()->to('/process-orders')->with('errors', ["{$box['box_number']} has no glass to export."]);
        }
        $glass = (new GlassModel())->find($box['glass_id']);
        $desc  = (string) ($glass['description'] ?? $lines[0]['description'] ?? $lines[0]['glass_label']);
        $pos   = implode(', ', array_unique(array_filter(array_column($lines, 'po_number'))));

        $body = Xopt::build($desc, Xopt::spec($desc), $box['box_number'], $pos, array_map(static fn ($l) => [
            'qty'       => (int) $l['quantity'],
            'width_mm'  => \App\Libraries\Xopt::inchesToMm((float) $l['width']),
            'height_mm' => \App\Libraries\Xopt::inchesToMm((float) $l['height']),
        ], $lines));
        // Named like the files XOPT writes (no extension), same as the order export.
        $name = preg_replace('/[^A-Za-z0-9._-]+/', '_', $box['box_number']);

        return $this->response->setHeader('Content-Type', 'application/octet-stream')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $name . '"')
            ->setBody($body);
    }

    /**
     * Merges a box into another one of the same glass (neither in production): its glasses move to the
     * other box and it is removed. The merged box has to be sent to the optimizer again.
     */
    public function mergeBox(int $id)
    {
        $boxes  = new ProductionBoxModel();
        $box    = $boxes->find($id) ?? throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        $target = $boxes->find((int) $this->request->getPost('into'));
        $busy   = static fn (int $boxId) => (new QuoteItemModel())->where('box_id', $boxId)->where('status', 'in_production')->countAllResults() > 0;
        if (! $target || (int) $target['id'] === $id || (int) $target['glass_id'] !== (int) $box['glass_id']) {
            return redirect()->to('/process-orders')->with('errors', ['Only boxes of the same glass can be merged.']);
        }
        if ($box['status'] === 'production' || $target['status'] === 'production' || $busy($id) || $busy((int) $target['id'])) {
            return redirect()->to('/process-orders')->with('errors', ['A box in production cannot be merged. Take it back from production first.']);
        }
        // A Super Rush box takes only Super Rush glass: a box with regular glass still to cut cannot go into it.
        if ((int) ($target['is_rush'] ?? 0) === 1 && array_filter($boxes->lines($id), static fn ($l) => (int) ($l['super_rush'] ?? 0) !== 1
            && ! in_array($l['status'], ProductionBoxModel::CUT_STATUSES, true))) {
            return redirect()->to('/process-orders')->with('errors', ["{$target['box_number']} is a Super Rush box: only Super Rush glass goes into it. {$box['box_number']} has regular glass."]);
        }
        $db = \Config\Database::connect();
        $db->transStart();
        $n = $db->table('quote_items')->where('box_id', $id)->countAllResults();
        $db->table('quote_items')->where('box_id', $id)->set('box_id', (int) $target['id'])->update();
        // The old cutting plans no longer match the pieces.
        (new \App\Models\BoxSheetModel())->whereIn('box_id', [$id, (int) $target['id']])->where('cut_at', null)->delete();
        (new \App\Models\BoxSheetModel())->where('box_id', $id)->delete();
        $boxes->update($target['id'], ['status' => ($box['status'] === 'open' || $target['status'] === 'open') ? 'open' : 'closed', 'sent_at' => null, 'sheets_html' => null]);
        $boxes->delete($id);
        $db->transComplete();

        return redirect()->to('/process-orders')->with('success', "{$box['box_number']} was merged into {$target['box_number']}: {$n} line" . ($n === 1 ? '' : 's') . ' moved. Send it to the optimizer again.');
    }

    /**
     * Yield filter in the optimizer: the pieces on the sheets below the chosen % (codes[GL-…] = pieces)
     * move into a new box of the same glass, to optimize later. A line with only some of its pieces moved is
     * split: the moved pieces become a new line of the same order (new glass code), price and weight shared out.
     * The box keeps the rest and has to be optimized again.
     */
    public function splitBox(int $id)
    {
        $boxes = new ProductionBoxModel();
        $box   = $boxes->find($id) ?? throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        $fail  = fn (string $m) => $this->response->setJSON(['ok' => false, 'error' => $m, 'csrf' => ['name' => csrf_token(), 'hash' => csrf_hash()]]);
        if ($box['status'] === 'production') {
            return $fail("{$box['box_number']} is in production. Take it back from production first.");
        }
        $want = [];
        foreach ((array) $this->request->getPost('codes') as $code => $n) {
            if (is_string($code) && $code !== '' && (int) $n > 0) {
                $want[$code] = (int) $n;
            }
        }
        if (! $want) {
            return $fail('No pieces to move.');
        }
        $todo  = (new QuoteItemModel())->where('box_id', $id)->groupStart()->where('status', 'ordered')->orWhere('status', null)->groupEnd()->findAll();
        $lines = array_column($todo, null, 'uid');
        // Super Rush glass always stays in the optimizer: it is never moved out by the yield filter.
        $rushQuotes = $todo ? array_map('intval', array_column((new QuoteModel())->select('id')->whereIn('id', array_unique(array_column($todo, 'quote_id')))->where('super_rush', 1)->findAll(), 'id')) : [];
        foreach (array_keys($want) as $code) {
            if (isset($lines[$code]) && in_array((int) $lines[$code]['quote_id'], $rushQuotes, true)) {
                unset($want[$code]);
            }
        }
        // Priority glass (picked in the box's "Priority glass" window) always stays too.
        foreach (array_keys($want) as $code) {
            if (isset($lines[$code]) && (int) ($lines[$code]['opt_priority'] ?? 0) === 1) {
                unset($want[$code]);
            }
        }
        if (! $want) {
            return $fail('Every piece on those sheets is Super Rush or priority glass: it stays in ' . $box['box_number'] . '.');
        }
        foreach ($want as $code => $n) {
            if (! isset($lines[$code]) || $n > (int) $lines[$code]['quantity']) {
                return $fail("{$box['box_number']} changed since it was optimized ({$code}). Send it to the optimizer again.");
            }
        }
        $moved = array_sum($want);
        if ($moved >= array_sum(array_map(static fn ($l) => (int) $l['quantity'], $todo))) {
            return $fail('Every piece would move: nothing would stay in ' . $box['box_number'] . '.');
        }

        $items = new QuoteItemModel();
        $db    = \Config\Database::connect();
        $db->transStart();
        $newId = $boxes->newFor((int) $box['glass_id'], (string) $box['glass_label']);
        foreach ($want as $code => $n) {
            $line = $lines[$code];
            $qty  = (int) $line['quantity'];
            if ($n === $qty) {
                $items->update($line['id'], ['box_id' => $newId]);
                continue;
            }
            // Part of the line moves: it is split in two, totals shared out so they still add up.
            $total  = round((float) $line['line_total'] * $n / $qty, 2);
            $weight = round((float) $line['weight_lb'] * $n / $qty, 2);
            $items->update($line['id'], ['quantity' => $qty - $n, 'line_total' => round((float) $line['line_total'] - $total, 2), 'weight_lb' => round((float) $line['weight_lb'] - $weight, 2)]);
            $items->insert([
                'quote_id' => $line['quote_id'], 'uid' => $items->nextUid(), 'position' => $line['position'], 'mark' => $line['mark'], 'reference' => $line['reference'] ?? null,
                'glass_id' => $line['glass_id'], 'glass_label' => $line['glass_label'], 'description' => $line['description'],
                'width' => $line['width'], 'height' => $line['height'], 'quantity' => $n,
                'price_sqft' => $line['price_sqft'], 'area_sqft' => $line['area_sqft'], 'line_total' => $total, 'weight_lb' => $weight,
                'status' => $line['status'] ?? 'ordered', 'box_id' => $newId, 'cut_qty' => 0,
                'replaces_item_id' => $line['replaces_item_id'], 'replace_reason' => $line['replace_reason'], 'replaced_at' => $line['replaced_at'],
            ]);
        }
        // The box changed: its cutting plan has to be made again.
        (new \App\Models\BoxSheetModel())->where('box_id', $id)->where('cut_at', null)->delete();
        $boxes->update($id, ['sent_at' => null, 'sheets_html' => null]);
        $db->transComplete();
        if (! $db->transStatus()) {
            return $fail('The pieces could not be moved. Please try again.');
        }
        $new = $boxes->find($newId);
        session()->setFlashdata('success', "{$moved} piece" . ($moved === 1 ? '' : 's') . " of {$box['box_number']} moved to {$new['box_number']} (sheets below " . (int) $this->request->getPost('min') . '% yield). '
            . "{$box['box_number']} was sent to the optimizer again; optimize {$new['box_number']} later.");

        return $this->response->setJSON(['ok' => true, 'box' => $new['box_number'], 'csrf' => ['name' => csrf_token(), 'hash' => csrf_hash()]]);
    }

    /**
     * Order of a box's glass in the optimizer and the XOPT: Super Rush first, then priority glass, then the rest
     * (each group keeps the box's order).
     */
    public static function optOrder(array $x, array $y): int
    {
        return [(int) ($y['super_rush'] ?? 0), (int) ($y['opt_priority'] ?? 0)] <=> [(int) ($x['super_rush'] ?? 0), (int) ($x['opt_priority'] ?? 0)];
    }

    /**
     * "Priority glass" window of a box not in production: the glass picked there (codes[] = glass codes) always goes
     * into the optimization. It is listed first, the optimizer puts it on the first sheets, and the yield filter
     * never moves it to another box. Glass of the box not in codes[] loses the mark.
     */
    /** Saves the box's note (empty = no note), shown with an info icon on the box. Any box, even in production. */
    public function boxNote(int $id)
    {
        $boxes = new ProductionBoxModel();
        $box   = $boxes->find($id) ?? throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        $json  = fn (array $d) => $this->response->setJSON($d + ['csrf' => ['name' => csrf_token(), 'hash' => csrf_hash()]]);
        if (! \Config\Database::connect()->fieldExists('notes', 'production_boxes')) {
            return $json(['ok' => false, 'error' => 'Box notes are not set up on this server yet: run the migration or cambios.sql of this update.']);
        }
        $note = trim(str_replace("\r\n", "\n", (string) $this->request->getPost('notes')));
        if (mb_strlen($note) > 2000) {
            return $json(['ok' => false, 'error' => 'The note is too long (2000 characters max).']);
        }
        if (! $boxes->update($id, ['notes' => $note !== '' ? $note : null])) {
            return $json(['ok' => false, 'error' => 'The note could not be saved. Please try again.']);
        }

        return $json(['ok' => true, 'notes' => $note, 'message' => $note !== '' ? "Note of {$box['box_number']} saved." : "Note of {$box['box_number']} removed."]);
    }

    public function priority(int $id)
    {
        $boxes = new ProductionBoxModel();
        $box   = $boxes->find($id) ?? throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        $json  = fn (array $d) => $this->response->setJSON($d + ['csrf' => ['name' => csrf_token(), 'hash' => csrf_hash()]]);
        if ($box['status'] === 'production') {
            return $json(['ok' => false, 'error' => "{$box['box_number']} is in production. Take it back from production first."]);
        }
        $codes = array_values(array_filter(array_map('strval', (array) $this->request->getPost('codes')), static fn ($c) => $c !== ''));
        $db    = \Config\Database::connect();
        $todo  = $db->table('quote_items')->select('id, uid')->where('box_id', $id)
            ->groupStart()->where('status', 'ordered')->orWhere('status', null)->groupEnd()->get()->getResultArray();
        $on    = array_values(array_intersect(array_column($todo, 'uid'), $codes));
        $db->transStart();
        if ($todo) {
            $db->table('quote_items')->whereIn('id', array_column($todo, 'id'))->set('opt_priority', 0)->update();
        }
        if ($on) {
            $db->table('quote_items')->where('box_id', $id)->whereIn('uid', $on)->set('opt_priority', 1)->update();
        }
        $db->transComplete();
        if (! $db->transStatus()) {
            return $json(['ok' => false, 'error' => 'The priority glass could not be saved. Please try again.']);
        }
        $n = count($on);

        return $json(['ok' => true, 'codes' => $on, 'message' => $n
            ? "{$n} glass" . ($n === 1 ? '' : 'es') . " of {$box['box_number']} marked as priority: always kept in the optimizer."
            : "{$box['box_number']} has no priority glass now."]);
    }

    /**
     * "Priority glass" window → "Move to a new box": the glass lines picked (codes[] = glass codes, still Ordered) move
     * whole into a new box of the same glass. Super Rush glass moves too when it is picked (each line on its own, even
     * from the same PO) and keeps its Super Rush mark in the other box.
     * With into = id of another box, they go into that existing box instead: same glass, not in production (no piece
     * past Ordered); a Super Rush box takes only Super Rush glass. Both boxes have to be sent to the optimizer again.
     */
    public function linesToNewBox(int $id)
    {
        $boxes = new ProductionBoxModel();
        $box   = $boxes->find($id) ?? throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        $json  = fn (array $d) => $this->response->setJSON($d + ['csrf' => ['name' => csrf_token(), 'hash' => csrf_hash()]]);
        if ($box['status'] === 'production') {
            return $json(['ok' => false, 'error' => "{$box['box_number']} is in production. Take it back from production first."]);
        }
        $codes   = array_values(array_filter(array_map('strval', (array) $this->request->getPost('codes')), static fn ($c) => $c !== ''));
        $waiting = array_values(array_filter($boxes->lines($id), static fn ($l) => ($l['status'] ?: 'ordered') === 'ordered'));
        $picked  = array_values(array_filter($waiting, static fn ($l) => in_array((string) $l['uid'], $codes, true)));
        $move    = $picked;
        $regular = array_filter($move, static fn ($l) => (int) ($l['super_rush'] ?? 0) !== 1);
        if (! $move) {
            return $json(['ok' => false, 'error' => 'Pick the glass lines to move.']);
        }
        if (count($move) === count($boxes->lines($id))) {
            return $json(['ok' => false, 'error' => 'Every line would move: nothing would stay in ' . $box['box_number'] . '.']);
        }
        // An existing box picked as the destination: it must still take this glass.
        $into   = (int) $this->request->getPost('into');
        $target = null;
        if ($into > 0) {
            $target = $boxes->find($into);
            $fits   = array_column($boxes->compatibleFor((int) $box['glass_id']), null, 'id');
            if (! $target || $into === $id) {
                return $json(['ok' => false, 'error' => 'Pick the box the lines go into.']);
            }
            if ((int) $target['glass_id'] !== (int) $box['glass_id']) {
                return $json(['ok' => false, 'error' => "{$target['box_number']} holds another glass: only boxes of {$box['glass_label']} can take these lines."]);
            }
            $busy = (new QuoteItemModel())->where('box_id', $into)->where('status', 'in_production')->countAllResults() > 0;
            if ($target['status'] === 'production' || ! isset($fits[$into]) || $busy) {
                return $json(['ok' => false, 'error' => "{$target['box_number']} is in production: it cannot take more glass. Pick another box or a new one."]);
            }
            if ((int) ($target['is_rush'] ?? 0) === 1 && $regular) {
                return $json(['ok' => false, 'error' => "{$target['box_number']} is a Super Rush box: only Super Rush glass goes into it. Uncheck the regular glass, or pick another box or a new one."]);
            }
        }

        $db = \Config\Database::connect();
        // The marks need the columns of cambios.sql (opt_priority, split_from, split_reason): without them the lines
        // still move, the box just is not marked.
        $marked = $db->fieldExists('split_from', 'production_boxes') && $db->fieldExists('split_reason', 'production_boxes');
        $set    = ['box_id' => null];
        if ($db->fieldExists('opt_priority', 'quote_items')) {
            $set['opt_priority'] = 0;   // they leave as plain glass: the priority mark belonged to this box's optimization
        }
        try {
            $db->transStart();
            $newId = $target ? (int) $target['id'] : $boxes->newFor((int) $box['glass_id'], (string) $box['glass_label']);
            if (! $newId) {
                throw new \RuntimeException('the new box could not be created');
            }
            // The new box is marked: which box its glass came out of, and why (optional note). An existing box keeps its marks.
            if ($marked && ! $target) {
                $reason = mb_substr(trim((string) $this->request->getPost('reason')), 0, 255);
                $db->table('production_boxes')->where('id', $newId)->update(['split_from' => $box['box_number'], 'split_reason' => $reason !== '' ? $reason : null]);
            }
            $set['box_id'] = $newId;
            $db->table('quote_items')->whereIn('id', array_column($move, 'id'))->update($set);
            // This box changed (and the existing box that took the lines): their cutting plans have to be made again.
            (new \App\Models\BoxSheetModel())->whereIn('box_id', $target ? [$id, $newId] : [$id])->where('cut_at', null)->delete();
            $boxes->update($id, ['sent_at' => null, 'sheets_html' => null]);
            if ($target) {
                $boxes->update($newId, ['sent_at' => null, 'sheets_html' => null]);
            }
            $db->transComplete();
            if (! $db->transStatus()) {
                throw new \RuntimeException('the database refused the change');
            }
        } catch (\Throwable $e) {
            $db->transRollback();   // nothing half done: no empty new box, no line moved
            log_message('error', 'Move to ' . ($target ? $target['box_number'] : 'a new box') . ' (' . $box['box_number'] . '): ' . $e->getMessage());

            return $json(['ok' => false, 'error' => 'The lines could not be moved: ' . $e->getMessage()]);
        }
        $new = $boxes->find($newId);
        $n   = count($move);
        $pcs = array_sum(array_map(static fn ($l) => (int) $l['quantity'], $move));
        $msg = "{$n} line" . ($n === 1 ? '' : 's') . " ({$pcs} pc" . ($pcs === 1 ? '' : 's') . ") of {$box['box_number']} moved to " . ($target ? 'the existing box' : 'the new box') . " {$new['box_number']}.";
        $rs  = count($move) - count($regular);
        if ($rs) {
            $msg .= " {$rs} of them " . ($rs === 1 ? 'is' : 'are') . ' Super Rush and ' . ($rs === 1 ? 'keeps its' : 'keep their') . ' Super Rush mark.';
        }
        if (! $marked && ! $target) {
            $msg .= ' (Run cambios.sql of the package caja-nueva-marcada to mark the new box with where its glass came from.)';
        }
        session()->setFlashdata('success', $msg . ' Send both boxes to the optimizer again.');

        return $json(['ok' => true, 'box' => $new['box_number'], 'message' => $msg]);
    }

    /**
     * Super Rush glass of a box (still Ordered) moves into a new Super Rush box of the same glass, to process it on its
     * own. Normal pieces never go into that box. Both boxes have to be sent to the optimizer again.
     */
    public function rushBox(int $id)
    {
        $boxes = new ProductionBoxModel();
        $box   = $boxes->find($id) ?? throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        if ($box['status'] === 'production') {
            return redirect()->to('/process-orders')->with('errors', ["{$box['box_number']} is in production. Take it back from production first."]);
        }
        $waiting = array_filter($boxes->lines($id), static fn ($l) => ($l['status'] ?: 'ordered') === 'ordered');
        $rush    = array_filter($waiting, static fn ($l) => (int) ($l['super_rush'] ?? 0) === 1);
        if (! $rush) {
            return redirect()->to('/process-orders')->with('errors', ["{$box['box_number']} has no Super Rush glass waiting."]);
        }
        if (count($rush) === count($boxes->lines($id))) {
            return redirect()->to('/process-orders')->with('errors', ["{$box['box_number']} has only Super Rush glass already."]);
        }
        $db = \Config\Database::connect();
        $db->transStart();
        $newId = $boxes->newFor((int) $box['glass_id'], (string) $box['glass_label'], true);
        $db->table('quote_items')->whereIn('id', array_column($rush, 'id'))->set('box_id', $newId)->update();
        // The box changed: its cutting plan has to be made again.
        (new \App\Models\BoxSheetModel())->where('box_id', $id)->where('cut_at', null)->delete();
        $boxes->update($id, ['sent_at' => null, 'sheets_html' => null]);
        $db->transComplete();
        if (! $db->transStatus()) {
            return redirect()->to('/process-orders')->with('errors', ['The Super Rush glass could not be moved. Please try again.']);
        }
        $new = $boxes->find($newId);
        $pcs = array_sum(array_map(static fn ($l) => (int) $l['quantity'], $rush));

        return redirect()->to('/process-orders')->with('success', "{$pcs} Super Rush piece" . ($pcs === 1 ? '' : 's') . " of {$box['box_number']} moved to {$new['box_number']}, a Super Rush box to process on its own. Send both boxes to the optimizer again.");
    }

    /**
     * A Super Rush box that also has regular glass (from a merge or back from production): its regular glass still
     * Ordered moves into a new normal box of the same glass, so the Super Rush box keeps only Super Rush glass.
     * Both boxes have to be sent to the optimizer again.
     */
    public function regularBox(int $id)
    {
        $boxes = new ProductionBoxModel();
        $box   = $boxes->find($id) ?? throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        if ($box['status'] === 'production') {
            return redirect()->to('/process-orders')->with('errors', ["{$box['box_number']} is in production. Take it back from production first."]);
        }
        if ((int) ($box['is_rush'] ?? 0) !== 1) {
            return redirect()->to('/process-orders')->with('errors', ["{$box['box_number']} is not a Super Rush box."]);
        }
        $regular = array_filter($boxes->lines($id), static fn ($l) => ($l['status'] ?: 'ordered') === 'ordered' && (int) ($l['super_rush'] ?? 0) !== 1);
        if (! $regular) {
            return redirect()->to('/process-orders')->with('errors', ["{$box['box_number']} has no regular glass waiting."]);
        }
        $db = \Config\Database::connect();
        $db->transStart();
        $newId = $boxes->newFor((int) $box['glass_id'], (string) $box['glass_label'], false);
        $db->table('quote_items')->whereIn('id', array_column($regular, 'id'))->set('box_id', $newId)->update();
        // The box changed: its cutting plan has to be made again.
        (new \App\Models\BoxSheetModel())->where('box_id', $id)->where('cut_at', null)->delete();
        $boxes->update($id, ['sent_at' => null, 'sheets_html' => null]);
        $db->transComplete();
        if (! $db->transStatus()) {
            return redirect()->to('/process-orders')->with('errors', ['The regular glass could not be moved. Please try again.']);
        }
        $new = $boxes->find($newId);
        $pcs = array_sum(array_map(static fn ($l) => (int) $l['quantity'], $regular));

        return redirect()->to('/process-orders')->with('success', "{$pcs} regular piece" . ($pcs === 1 ? '' : 's') . " of {$box['box_number']} moved to {$new['box_number']}, a normal box. {$box['box_number']} keeps only its Super Rush glass. Send both boxes to the optimizer again.");
    }

    /** Deletes a box not in production: its glasses stay Ordered and free to go into a box again. */
    public function deleteBox(int $id)
    {
        $boxes = new ProductionBoxModel();
        $box   = $boxes->find($id) ?? throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        $busy  = (new QuoteItemModel())->where('box_id', $id)->where('status IS NOT NULL')->where('status !=', 'ordered')->countAllResults();
        if ($box['status'] === 'production' || $busy) {
            return redirect()->to('/process-orders')->with('errors', ["{$box['box_number']} is in production and cannot be deleted. Take it back from production first."]);
        }
        $db = \Config\Database::connect();
        $db->transStart();
        $n = $db->table('quote_items')->where('box_id', $id)->countAllResults();
        $db->table('quote_items')->where('box_id', $id)->set('box_id', null)->update();
        (new \App\Models\BoxSheetModel())->where('box_id', $id)->delete();
        $boxes->delete($id);
        $db->transComplete();

        return redirect()->to('/process-orders')->with('success', "{$box['box_number']} deleted: {$n} line" . ($n === 1 ? '' : 's') . ' are free to go into a box again.');
    }

    /** A box in production (green) needs the admin code from Settings to close it or take it back. */
    private function boxCodeError(array $box, string $action): ?\CodeIgniter\HTTP\RedirectResponse
    {
        if ($box['status'] !== 'production' || ! ($error = $this->adminCodeError())) {
            return null;
        }

        return redirect()->to('/process-orders')->with('box_code_error', $error)->with('box_code_action', site_url("process-orders/boxes/{$box['id']}/{$action}"));
    }

    /** Closes a box: the next lines of that glass start a new box. */
    public function closeBox(int $id)
    {
        $boxes = new ProductionBoxModel();
        $box   = $boxes->find($id) ?? throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        if ($denied = $this->boxCodeError($box, 'close')) {
            return $denied;
        }
        $boxes->update($id, ['status' => 'closed', 'closed_at' => date('Y-m-d H:i:s')]);

        return redirect()->back()->with('success', "{$box['box_number']} closed. New lines of this glass will go into a new box.");
    }

    /** Printable sheet of a box: every piece with its PO and glass code. */
    public function boxPrint(int $id)
    {
        $boxes = new ProductionBoxModel();
        $box   = $boxes->find($id) ?? throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        $lines = $boxes->lines($id);
        usort($lines, static fn ($a, $b) => [-(int) $a['super_rush'], $a['po_number'], $a['position']] <=> [-(int) $b['super_rush'], $b['po_number'], $b['position']]);

        return view('process/box_print', ['box' => $box, 'lines' => $lines]);
    }

    /**
     * Use remnants (Process Orders): every piece still to cut in the box, one by one (a line of 3 is 3 pieces), with
     * an available remnant of the same glass where it fits. Each remnant (each copy of it) goes to one piece only;
     * locked remnants (their sheet is still being cut in a box in production) are left out. Print only: nothing changes.
     */
    public function useRemnants(int $id)
    {
        $boxes = new ProductionBoxModel();
        $box   = $boxes->find($id) ?? throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        $lines = self::withoutRacked($boxes->lines($id));
        usort($lines, static fn ($a, $b) => [-(int) $a['super_rush'], $a['po_number'], $a['position']] <=> [-(int) $b['super_rush'], $b['po_number'], $b['position']]);

        // One row per piece still to cut (pieces already cut are left out).
        $pieces = [];
        foreach ($lines as $l) {
            if (in_array($l['status'], ['cut', 'packaged', 'ready', 'delivered'], true)) {
                continue;
            }
            $qty  = max(1, (int) $l['quantity']) + (int) ($l['out_of_box'] ?? 0);
            $cut  = array_flip(QuoteItemModel::cutUnits($l));
            for ($u = 1; $u <= $qty; $u++) {
                if (! isset($cut[$u])) {
                    $pieces[] = ['line' => $l, 'unit' => $u, 'of' => $qty, 'w' => (float) $l['width'], 'h' => (float) $l['height'], 'rem' => null];
                }
            }
        }

        // Available remnants of the same glass (same glass or same glass description), not locked; one entry per copy.
        $remModel = new \App\Models\RemnantModel();
        $glass    = (new GlassModel())->find($box['glass_id']) ?? [];
        $label    = $glass ? GlassModel::label($glass) : (string) $box['glass_label'];
        $all      = array_values(array_filter($remModel->withGlass(), static fn ($r) => $r['status'] === 'available'
            && ((int) $r['glass_id'] === (int) $box['glass_id'] || GlassModel::label($r) === $label)));
        $locked = $remModel->lockedIds(array_map('intval', array_column($all, 'id')));
        $stock  = [];
        foreach ($all as $r) {
            if (isset($locked[(int) $r['id']])) {
                continue;
            }
            [$w, $h] = \App\Models\RemnantModel::usable($r);
            for ($c = 1; $c <= max(1, (int) $r['quantity']); $c++) {
                $stock[] = $r + ['use_w' => $w, 'use_h' => $h, 'copy' => $c, 'copies' => max(1, (int) $r['quantity'])];
            }
        }

        // Biggest pieces first; each one takes the smallest remnant it fits in (turned if needed), so big remnants stay for big pieces.
        $order = array_keys($pieces);
        usort($order, static fn ($a, $b) => $pieces[$b]['w'] * $pieces[$b]['h'] <=> $pieces[$a]['w'] * $pieces[$a]['h']);
        foreach ($order as $k) {
            $p    = $pieces[$k];
            $best = null;
            foreach ($stock as $s => $r) {
                $fits = ($p['w'] <= $r['use_w'] && $p['h'] <= $r['use_h']) || ($p['h'] <= $r['use_w'] && $p['w'] <= $r['use_h']);
                if ($fits && ($best === null || $r['use_w'] * $r['use_h'] < $stock[$best]['use_w'] * $stock[$best]['use_h'])) {
                    $best = $s;
                }
            }
            if ($best !== null) {
                $pieces[$k]['rem'] = $stock[$best];
                unset($stock[$best]);
            }
        }

        return view('process/remnants_print', ['box' => $box, 'pieces' => $pieces, 'label' => $label, 'free' => count($stock), 'locked' => count($locked)]);
    }

    /**
     * Send to optimizer. The page loads the box into the optimizer next to the boxes (AJAX call);
     * the .dat is also written to the optimizer folder when one is set in Settings.
     */
    public function sendOptimizer(int $id)
    {
        $boxes = new ProductionBoxModel();
        $box   = $boxes->find($id) ?? throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        $ajax  = $this->request->isAJAX();
        $fail  = fn (string $m) => $ajax
            ? $this->response->setStatusCode(422)->setJSON(['ok' => false, 'error' => $m, 'csrf' => ['name' => csrf_token(), 'hash' => csrf_hash()]])
            : redirect()->back()->with('errors', [$m]);

        if ($box['status'] === 'production') {
            return $fail("{$box['box_number']} is in production. Take it back from production to optimize it again.");
        }
        $lines = $boxes->lines($id);
        if (! $lines) {
            return $fail("{$box['box_number']} has no pieces.");
        }
        $dir  = rtrim(trim((string) gt_setting('optimizer_folder')), '\\/');
        $file = null;
        if ($dir === '' && ! $ajax) {
            return $fail('Set the optimizer folder in Settings → Cutting file first.');
        }
        if ($dir !== '') {
            if (! is_dir($dir) || ! is_writable($dir)) {
                return $fail("The optimizer folder “{$dir}” does not exist or cannot be written. Check it in Settings.");
            }
            $file = $dir . DIRECTORY_SEPARATOR . $box['box_number'] . '.dat';
            if (@file_put_contents($file, ProductionBoxModel::datFile($lines)) === false) {
                return $fail("{$box['box_number']} could not be written to {$dir}.");
            }
        }
        $now = date('Y-m-d H:i:s');
        $boxes->update($id, ['sent_at' => $now]);
        $msg = "{$box['box_number']} sent to the optimizer" . ($file ? " and saved as {$file}." : '.');

        return $ajax
            ? $this->response->setJSON(['ok' => true, 'message' => $msg, 'sent' => date('M j, g:i a', strtotime($now)), 'csrf' => ['name' => csrf_token(), 'hash' => csrf_hash()]])
            : redirect()->back()->with('success', $msg);
    }

    /**
     * Download file in the optimizer's export preview: the exported glasses of the box move to
     * "In production", and so do their orders. The box turns green (status "production"), keeps the
     * printed sheets for a reprint and takes no new pieces. Body: codes[] = glass codes, sheets = print HTML.
     */
    public function exported(int $id)
    {
        $boxes = new ProductionBoxModel();
        $box   = $boxes->find($id) ?? throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        $codes = array_values(array_filter(array_map('strval', (array) $this->request->getPost('codes'))));
        // A remnant whose sheet is still being cut in a box in production cannot be the sheet of this box.
        if (preg_match('/^r(\d+)$/', (string) $this->request->getPost('sheet_id'), $lm)
            && ($lock = (new \App\Models\RemnantModel())->lockedIds([(int) $lm[1]])[(int) $lm[1]] ?? null)) {
            $lr = (new \App\Models\RemnantModel())->find((int) $lm[1]);

            return $this->response->setJSON(['ok' => false, 'error' => 'Remnant ' . ($lr['code'] ?? '') . " is locked: sheet {$lock['sheet']} of {$lock['box']} is still being cut. Pick another sheet and download the file again.", 'csrf' => ['name' => csrf_token(), 'hash' => csrf_hash()]]);
        }
        $items = $codes ? (new QuoteItemModel())->where('box_id', $id)->whereIn('uid', $codes)
            ->groupStart()->where('status', 'ordered')->orWhere('status', null)->groupEnd()->findAll() : [];
        $db = \Config\Database::connect();
        $db->transStart();
        foreach ($items as $line) {
            (new QuoteItemModel())->update($line['id'], ['status' => 'in_production']);
        }
        $quoteIds = array_values(array_unique(array_column($items, 'quote_id')));
        if ($quoteIds) {
            (new OrderModel())->whereIn('quote_id', $quoteIds)->where('status', 'new')->set('status', 'in_production')->update();
        }
        $sheets = (string) $this->request->getPost('sheets');
        // Barcodes / QR codes are drawn again when the sheets are printed: they are not stored (they made the page too big).
        $sheets = preg_replace(['#(<span class="xp-code">)<svg\b.*?</svg>#is', '#<span class="xp-rem-code">(.*?</span>)<svg\b.*?</svg></span>#is'], ['$1<svg></svg>', '$1'], $sheets);
        // The sheets of the plan and the Glass Sheet picked (only one of this box's glass counts).
        $pick    = (string) $this->request->getPost('sheet_id');
        $sheetId = ctype_digit($pick) ? (int) $pick : 0;
        // A remnant picked as the sheet ("r12") is used up: one piece less, or marked as used.
        $usedRem = null;
        $plans   = json_decode((string) $this->request->getPost('plans'), true);
        $recut   = null;   // the remnant cut keeps its code with the size of its leftover
        if (preg_match('/^r(\d+)$/', $pick, $m)) {
            $remModel = new \App\Models\RemnantModel();
            $usedRem  = $remModel->where(['id' => (int) $m[1], 'glass_id' => $box['glass_id'], 'status' => 'available'])->first();
            if ($usedRem && (int) $usedRem['quantity'] > 1) {
                $remModel->update($usedRem['id'], ['quantity' => (int) $usedRem['quantity'] - 1]);
            } elseif ($usedRem) {
                $skip  = $remModel->recut($usedRem, $box, is_array($plans) ? (array) ($plans[0] ?? []) : []);
                $recut = $remModel->find($usedRem['id']);
                $recut['skip'] = $skip;
            }
        }
        $sheet   = $sheetId ? (new \App\Models\SheetModel())->where(['id' => $sheetId, 'glass_id' => $box['glass_id']])->first() : null;
        $remnants = 0;
        if (is_array($plans)) {
            (new \App\Models\BoxSheetModel())->savePlan($id, $sheet ? (int) $sheet['id'] : null, $plans);
            // What is left of each sheet goes to Remnants.
            $remnants = (new \App\Models\RemnantModel())->fromPlans($box, $plans, $usedRem ? (int) $usedRem['quantity'] : null, $recut && $recut['skip'] !== null ? [0 => $recut['skip']] : []);
        }
        $boxes->update($id, ['status' => 'production', 'produced_at' => date('Y-m-d H:i:s'), 'sheets_html' => $sheets !== '' ? $sheets : $box['sheets_html']]);
        $db->transComplete();
        $n = count($items);
        session()->setFlashdata('success', "{$box['box_number']} is in production" . ($n ? ": {$n} line" . ($n === 1 ? '' : 's') . ' moved to In production.' : '.')
            . ($usedRem ? ($recut && $recut['status'] === 'available' ? " Remnant {$usedRem['code']} was cut: it stays in Remnants as " . rtrim(rtrim(number_format((float) $recut['width'], 3, '.', ''), '0'), '.') . '" × ' . rtrim(rtrim(number_format((float) $recut['height'], 3, '.', ''), '0'), '.') . '".' : " Remnant {$usedRem['code']} was used.") . (is_array($plans) && count($plans) > (int) $usedRem['quantity'] ? ' The plan has ' . count($plans) . " sheets but there is only {$usedRem['quantity']} of this remnant: cut the rest of the pieces from a Glass Sheet." : '') : '')
            . ($remnants ? " {$remnants} remnant" . ($remnants === 1 ? '' : 's') . ' saved in Remnants.' : ''));

        return $this->response->setJSON(['ok' => true, 'moved' => $n, 'csrf' => ['name' => csrf_token(), 'hash' => csrf_hash()]]);
    }

    /**
     * Organize production: the glass of orders waiting to go to production (in no box yet), grouped
     * by glass and laid out on the Glass Sheet size that wastes the least, to print and plan the cut.
     */
    public function organize()
    {
        $db    = \Config\Database::connect();
        $lines = $db->table('quote_items i')
            ->select('i.*, q.po_number, q.project_name, o.order_number, o.created_at AS ordered_at, g.thickness, g.laminate, g.interior_glass, g.exterior_tint, g.description AS glass_desc')
            ->join('quotes q', 'q.id = i.quote_id')
            ->join('orders o', 'o.quote_id = q.id')
            ->join('glass g', 'g.id = i.glass_id', 'left')
            ->where('i.box_id', null)
            ->groupStart()->where('i.status', 'ordered')->orWhere('i.status', null)->groupEnd()
            ->orderBy('o.id')->orderBy('i.position')
            ->get()->getResultArray();

        $sheets = new \App\Models\SheetModel();
        $groups = [];
        foreach ($lines as $l) {
            $gid = (int) $l['glass_id'];
            $groups[$gid] ??= ['glass_id' => $gid, 'label' => (string) $l['glass_label'], 'desc' => (string) ($l['glass_desc'] ?? ''), 'lines' => [], 'pieces' => []];
            $groups[$gid]['lines'][] = $l;
            for ($u = 1; $u <= max(1, (int) $l['quantity']); $u++) {
                $groups[$gid]['pieces'][] = ['uid' => (string) $l['uid'], 'unit' => $u, 'qty' => (int) $l['quantity'], 'w' => (float) $l['width'], 'h' => (float) $l['height'], 'po' => (string) $l['po_number'], 'mark' => (string) ($l['mark'] ?? ''), 'reference' => (string) ($l['reference'] ?? ''), 'date' => (string) $l['ordered_at'], 'order' => (string) $l['order_number']];
            }
        }
        foreach ($groups as &$g) {
            $g['sizes'] = $sheets->where(['glass_id' => $g['glass_id'], 'is_active' => 1])->orderBy('width')->orderBy('height')->findAll();
            $g['plan']  = \App\Libraries\SheetPlanner::plan($g['pieces'], $g['sizes'], (float) gt_setting('optimizer_min_strip', '0'));
            $g['pos']   = array_values(array_unique(array_column($g['lines'], 'po_number')));
            $g['oldest'] = min(array_column($g['lines'], 'ordered_at'));
            // Orders of this glass, oldest first, with their date.
            $g['orders'] = [];
            foreach ($g['lines'] as $l) {
                $g['orders'][$l['po_number']] ??= ['po' => $l['po_number'], 'order' => $l['order_number'], 'date' => $l['ordered_at'], 'pieces' => 0];
                $g['orders'][$l['po_number']]['pieces'] += max(1, (int) $l['quantity']);
            }
            uasort($g['orders'], static fn ($a, $b) => $a['date'] <=> $b['date']);
        }
        unset($g);
        // The glass with the oldest order waiting goes first.
        usort($groups, static fn ($a, $b) => [$a['oldest'], -count($a['pieces'])] <=> [$b['oldest'], -count($b['pieces'])]);

        return view('process/organize', ['groups' => $groups]);
    }

    /** Prints again the sheets saved when the box's file was downloaded. */
    public function boxSheets(int $id)
    {
        $box  = (new ProductionBoxModel())->find($id) ?? throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        $html = (string) ($box['sheets_html'] ?? '');
        if ($html === '') {
            return redirect()->to('/process-orders')->with('errors', ["{$box['box_number']} has no saved sheets. Export it from the optimizer first."]);
        }
        // Sheets saved before the column could hold them all were cut off: keep the complete sheets and say how to fix it.
        $cutOff = '';
        if (stripos($html, '</body>') === false && ($end = strrpos($html, '</section>')) !== false) {
            $html   = substr($html, 0, $end + 10) . '</body></html>';
            $cutOff = '<div class="gt-cut-off">Some sheets of ' . esc($box['box_number']) . ' were not saved complete. Open it in the optimizer and press Mark in production again to save all of them.</div>';
        }
        // Only markup and styles from the optimizer are kept; the print call is ours.
        $html = $this->withMillimetres($html);
        $html = $this->withRemnants($html, $id);
        $html = $this->withReplacements($html, $id);
        $html = $this->withSuperRush($html, $id);
        // Codes are drawn again as Settings → Printed codes says now (barcode or QR), whatever was saved.
        // Print opt (?opt=1): four sheets per page, with smaller codes beside the Glass ID.
        $opt  = $this->request->getGet('opt') === '1';
        $html = preg_replace_callback('#<span class="xp-code"><svg\b.*?</svg><small>(.*?)</small>#is',
            static fn ($m) => '<span class="xp-code">' . \App\Libraries\Barcode::svg(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5), $opt ? 1 : 1.3, $opt ? 36 : 40) . '<small>' . $m[1] . '</small>', $html);
        if ($opt) {
            // Scrap leftovers of a sheet go in one line, so the remnants that are kept (with their QR) always have room.
            $html = preg_replace_callback('#<table class="xp-table xp-rems">.*?</table>#s', static function ($t) {
                $scrap = [];
                $note  = '';
                $table = preg_replace_callback('#<tr><td><b>(R\d+)</b></td><td>([^<]*)<small class="xp-mm">[^<]*</small></td><td><span class="subtle">Scrap · under ([^<]*)</span></td></tr>#', static function ($r) use (&$scrap, &$note) {
                    $scrap[] = '<b>' . $r[1] . '</b> ' . trim($r[2]);
                    $note    = $r[3];

                    return '';
                }, $t[0]);
                if (! $scrap) {
                    return $t[0];
                }

                return str_replace('</tbody>', '<tr class="po-scrap"><td colspan="3"><span class="subtle">Scrap (under ' . $note . '): ' . implode(' · ', $scrap) . '</span></td></tr></tbody>', $table);
            }, $html);
        }
        if ($opt && preg_match_all('#<section class="xp-sheet">.*?</section>#s', $html, $secs) && $secs[0]) {
            $pages = '';
            foreach (array_chunk($secs[0], 4) as $four) {
                $pages .= '<div class="po-page">' . implode('', $four) . '</div>';
            }
            $first = strpos($html, $secs[0][0]);
            $html  = str_replace($secs[0], '', $html);
            $html  = substr($html, 0, $first) . $pages . substr($html, $first);
        }
        // First page: every PO of the box with its references (from the database, also for sheets saved before).
        $html = $this->withOrdersCover($html, $id, $opt);
        // Last page: every remnant that comes out of this box (they stay on their sheets too).
        $html = $this->withRemnantsList($html, $box);
        $html = preg_replace(['#<script\b.*?</script>#is', '#\son\w+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '#javascript:#i'], '', $html);
        // On screen the page looks like the printed sheet (landscape paper, one sheet per page) with a Print button;
        // the print dialog opens by itself as soon as the page is ready, whatever the box's status.
        $page = '<style>@media screen{html{background:#dfe4e8}body{width:263mm;margin:0 auto!important;padding:64px 0 24px}'
            . '.xp-sheet,body>h1{background:#fff}.xp-sheet{box-sizing:border-box;min-height:200mm;padding:8mm!important;margin:0 -8mm 18px;box-shadow:0 2px 12px rgba(0,0,0,.18);border-radius:0}'
            . 'body>h1,body>.subtle{padding:0 8mm;margin-left:-8mm;margin-right:-8mm;background:none}'
            . '.gt-print-bar{position:fixed;top:0;left:0;right:0;z-index:9;display:flex;justify-content:center;gap:10px;align-items:center;padding:10px;background:#0e1c29;color:#fff;font:14px system-ui,sans-serif}'
            . '.gt-print-bar button{font:600 14px system-ui,sans-serif;padding:7px 18px;border:0;border-radius:8px;background:#2f9e5b;color:#fff;cursor:pointer}}'
            . '.gt-cut-off{margin:0 0 14px;padding:10px 14px;border-radius:8px;background:#fdecee;color:#8a1c26;font:600 14px system-ui,sans-serif}'
            . '@media print{.gt-print-bar,.gt-cut-off{display:none!important}}</style>';
        // The tab keeps the Glass Trust icon instead of the server's default favicon.ico.
        $html = preg_replace('#<link\b[^>]*\brel=["\']?(shortcut )?icon\b[^>]*>#i', '', $html);
        if ($opt) {
            // Each sheet is drawn at half size in a quarter of a letter page (landscape).
            $page = '<style>@page{size:letter landscape;margin:7mm}body{margin:0!important;font-size:13px}body>h1{font-size:16px;margin:0 0 1mm}body>.subtle{margin-bottom:2mm!important}'
                . '.po-page{display:grid;grid-template-columns:1fr 1fr;grid-template-rows:88mm 88mm;gap:3mm;width:265mm}.po-page+.po-page{break-before:page;page-break-before:always}'
                . '.po-page .xp-sheet{zoom:.5;height:176mm;overflow:hidden;margin:0!important;padding:5mm!important;border:1px solid #cfd8de!important;border-radius:3mm!important;break-before:auto!important;page-break-before:auto!important;box-sizing:border-box}'
                . '.po-page .xp-code{display:inline-flex!important;flex-direction:row!important;align-items:center;gap:8px}.po-page .xp-code svg{flex:none}.po-page .xp-table td{padding-top:3px!important;padding-bottom:3px!important}.po-page .xp-code small{font-size:15px}.po-page .po-scrap td{font-size:12px;line-height:1.35;white-space:normal}'
                // 7 or more pieces: the list goes in 3 columns, each piece a small card (QR and Glass ID, then size and PO)
                . '.po-page .xp-grid:has(.xp-table tbody tr:nth-child(7)){grid-template-columns:minmax(0,.62fr) minmax(0,1.38fr)!important}.po-page .xp-table:has(tbody tr:nth-child(7)) thead{display:none}.po-page .xp-table:has(tbody tr:nth-child(7)) tbody{display:grid;grid-template-columns:1fr 1fr 1fr;column-gap:10px}.po-page .xp-table:has(tbody tr:nth-child(7)) tr{display:grid;grid-template-columns:auto 1fr auto;grid-template-areas:"c c c" "n s p";align-items:center;border-bottom:1px solid #e3e8eb;padding:2px 0}.po-page .xp-table:has(tbody tr:nth-child(7)) td{border:0!important;padding:0 3px!important;font-size:11px}.po-page .xp-table:has(tbody tr:nth-child(7)) td:nth-child(2){white-space:nowrap}.po-page .xp-table:has(tbody tr:nth-child(7)) td:nth-child(1){grid-area:n}.po-page .xp-table:has(tbody tr:nth-child(7)) td:nth-child(2){grid-area:s}.po-page .xp-table:has(tbody tr:nth-child(7)) td:nth-child(3){grid-area:p;color:#55636e}.po-page .xp-table:has(tbody tr:nth-child(7)) td:nth-child(4){grid-area:c;text-align:left!important}.po-page .xp-table:has(tbody tr:nth-child(7)) .xp-code svg{max-height:46px;width:auto}.po-page .xp-rem-code svg{max-height:70px}'
                . '@media screen{html{background:#dfe4e8}body{width:279mm;margin:0 auto!important;padding:64px 0 24px}.po-page{background:#fff;padding:7mm;margin:0 0 18px;box-shadow:0 2px 12px rgba(0,0,0,.18)}'
                . '.gt-print-bar{position:fixed;top:0;left:0;right:0;z-index:9;display:flex;justify-content:center;gap:10px;align-items:center;padding:10px;background:#0e1c29;color:#fff;font:14px system-ui,sans-serif}'
                . '.gt-print-bar button{font:600 14px system-ui,sans-serif;padding:7px 18px;border:0;border-radius:8px;background:#2f9e5b;color:#fff;cursor:pointer}}'
                . '.gt-cut-off{margin:0 0 14px;padding:10px 14px;border-radius:8px;background:#fdecee;color:#8a1c26;font:600 14px system-ui,sans-serif}'
                . '@media print{.gt-print-bar,.gt-cut-off{display:none!important}}</style>';
        }
        $html = str_ireplace('</head>', gt_favicon_tag() . $page . '</head>', $html);
        $bar  = '<div class="gt-print-bar">' . esc($box['box_number']) . ' · Sheets' . ($opt ? ' · 4 per page' : '') . ' <button type="button" id="gtPrint">&#128424; Print</button></div>' . $cutOff;
        $out  = preg_replace('#(<body\b[^>]*>)#i', '$1' . $bar, $html, 1, $n);
        $html = $n ? $out : $bar . $html;
        // Print opt: a sheet that still does not fit its quarter of the page is drawn smaller until it does.
        $fit  = $opt ? 'document.querySelectorAll(".po-page .xp-sheet").forEach(function(s){for(var i=0;i<8&&s.scrollHeight>s.clientHeight+1;i++){var f=s.clientHeight/s.scrollHeight;[].forEach.call(s.children,function(c){c.style.zoom=(parseFloat(c.style.zoom)||1)*Math.max(.6,f);});}});' : '';
        $js   = '<script>(function(){var done=false;function go(){if(done)return;done=true;' . $fit . 'setTimeout(function(){window.focus();window.print();},300);}'
            . 'document.getElementById("gtPrint").addEventListener("click",function(){window.print();});'
            . 'if(document.readyState==="complete"||document.readyState==="interactive")go();else{document.addEventListener("DOMContentLoaded",go);window.addEventListener("load",go);}})();</script>';
        $out  = str_ireplace('</body>', $js . '</body>', $html, $n);
        $html = $n ? $out : $html . $js;

        return $this->response->setHeader('Content-Type', 'text/html; charset=utf-8')->setBody($html);
    }

    /**
     * Super Rush glass of the box: a red note at the top naming it, and on each sheet its rows marked
     * "SUPER RUSH" and its pieces drawn in red. Glass is matched by its Glass ID (also GL-000113-2 for GL-000113).
     */
    private function withSuperRush(string $html, int $boxId): string
    {
        $rush = array_values(array_filter((new ProductionBoxModel())->lines($boxId), static fn ($l) => (int) ($l['super_rush'] ?? 0) === 1));
        if (! $rush) {
            return $html;
        }
        $codes  = array_map(static fn ($l) => (string) $l['uid'], $rush);
        $isRush = static function (string $code) use ($codes): bool {
            foreach ($codes as $c) {
                if ($c !== '' && ($code === $c || str_starts_with($code, $c . '-'))) {
                    return true;
                }
            }

            return false;
        };
        $html = preg_replace_callback('#<section class="xp-sheet">.*?</section>#s', static function ($sec) use ($isRush) {
            $s = $sec[0];
            if (! preg_match('#<table class="xp-table">.*?</table>#s', $s, $t)) {
                return $s;
            }
            // Rows of the pieces table, in the same order as the pieces on the drawing.
            $n     = 0;
            $hits  = [];
            $table = preg_replace_callback('#<tr>(<td><b>\d+</b>.*?)</tr>#s', static function ($r) use ($isRush, &$n, &$hits) {
                $n++;
                if (! preg_match('#<small>([^<]*)</small></span>#', $r[1], $c) || ! $isRush(trim(html_entity_decode($c[1], ENT_QUOTES | ENT_HTML5)))) {
                    return $r[0];
                }
                $hits[$n] = true;

                return '<tr class="xp-rush">' . preg_replace('#^(<td><b>\d+</b>)#', '$1<span class="xp-rush-tag">&#9889; SUPER RUSH</span>', $r[1], 1) . '</tr>';
            }, $t[0]);
            if (! $hits) {
                return $s;
            }
            $s = str_replace($t[0], $table, $s);
            // The same pieces on the drawing: red instead of blue.
            $k = 0;
            $s = preg_replace_callback('#fill="\#c9dee9" stroke="\#3f6a84" stroke-width="([\d.]+)"#', static function ($m) use (&$k, $hits) {
                $k++;

                return isset($hits[$k]) ? 'fill="#ffd2d2" stroke="#e5484d" stroke-width="' . ((float) $m[1] * 2.5) . '"' : $m[0];
            }, $s);

            return preg_replace('#(<div class="xp-meta">[^<]*)#', '$1 · <b class="xp-rush-count">&#9889; ' . count($hits) . ' Super Rush</b>', $s, 1);
        }, $html);
        $rows = implode('', array_map(static fn ($l) => '<li><b>' . esc($l['uid']) . '</b> · ' . esc($l['po_number']) . ' · ' . (int) $l['quantity'] . ' pc' . ((int) $l['quantity'] === 1 ? '' : 's') . '</li>', $rush));
        $note = '<style>.gt-rush-note{margin:0 0 12px;padding:10px 14px;border:2px solid #e5484d;border-radius:10px;background:#fff5f5;color:#7a1414;font:13px/1.45 system-ui,sans-serif;break-inside:avoid}'
            . '.gt-rush-note h3{margin:0 0 4px;font-size:12px;letter-spacing:.08em;text-transform:uppercase}.gt-rush-note ul{margin:0;padding-left:18px;columns:3}'
            . '.xp-table tr.xp-rush td{background:#fff0f0}.xp-table tr.xp-rush td:first-child{box-shadow:inset 4px 0 0 #e5484d}'
            . '.xp-rush-tag{display:block;margin-top:2px;padding:1px 5px;border-radius:4px;background:#e5484d;color:#fff;font-size:9px;font-weight:800;letter-spacing:.04em;white-space:nowrap;width:max-content}'
            . '.xp-rush-count{color:#c62828}'
            . '@media print{.gt-rush-note,.xp-table tr.xp-rush td,.xp-rush-tag{-webkit-print-color-adjust:exact;print-color-adjust:exact}}</style>'
            . '<div class="gt-rush-note"><h3>&#9889; Super Rush glass in this box</h3><ul>' . $rows . '</ul></div>';
        $out = preg_replace('#(<body\b[^>]*>)#i', '$1' . str_replace(['\\', '$'], ['\\\\', '\\$'], $note), $html, 1, $n);

        return $n ? $out : $note . $html;
    }

    /**
     * First page of the print sheets: every PO of the box with the references of its glass and the pieces on the sheets.
     * The cover the optimizer saved with the sheets is replaced by one made from the database (same for old sheets).
     */
    private function withOrdersCover(string $html, int $boxId, bool $opt = false): string
    {
        $html = preg_replace('#<div class="gt-po-cover">.*?<!--/gt-po-cover-->#s', '', $html);
        $lines = (new ProductionBoxModel())->lines($boxId);
        // Pieces on the sheets, by Glass ID (GL-000113-2 counts for GL-000113).
        preg_match_all('#<span class="xp-code">.*?<small>([^<]*)</small>#s', $html, $m);
        $onSheets = array_map(static fn ($c) => trim(html_entity_decode($c, ENT_QUOTES | ENT_HTML5)), $m[1]);
        $count    = static function (string $uid) use ($onSheets): int {
            $n = 0;
            foreach ($onSheets as $c) {
                if ($uid !== '' && ($c === $uid || str_starts_with($c, $uid . '-'))) {
                    $n++;
                }
            }

            return $n;
        };
        $pos = [];
        foreach ($lines as $l) {
            $pcs = $count((string) $l['uid']);
            if ($onSheets && ! $pcs) {
                continue; // not on these sheets (cut later, moved, or added after the export)
            }
            $po = (string) ($l['po_number'] ?? '');
            $pos[$po] ??= ['project' => (string) ($l['project_name'] ?? ''), 'refs' => [], 'pcs' => 0, 'rush' => false];
            $pos[$po]['pcs'] += $onSheets ? $pcs : max(1, (int) $l['quantity']);
            $pos[$po]['rush'] = $pos[$po]['rush'] || (int) ($l['super_rush'] ?? 0) === 1;
            $ref = trim((string) ($l['reference'] ?? ''));
            if ($ref !== '') {
                $pos[$po]['refs'][$ref] = ($pos[$po]['refs'][$ref] ?? 0) + ($onSheets ? $pcs : max(1, (int) $l['quantity']));
            }
        }
        if (! $pos) {
            return $html;
        }
        uksort($pos, static fn ($a, $b) => [(int) ! $pos[$a]['rush'], $a] <=> [(int) ! $pos[$b]['rush'], $b]);
        $rows = '';
        foreach ($pos as $po => $o) {
            $refs = [];
            foreach ($o['refs'] as $r => $n) {
                $refs[] = esc($r) . ($n > 1 ? ' <small>&times;' . $n . '</small>' : '');
            }
            $rows .= '<tr' . ($o['rush'] ? ' class="r"' : '') . '><td><b>' . esc($po) . '</b>' . ($o['rush'] ? ' <span class="t">&#9889; SUPER RUSH</span>' : '')
                . ($o['project'] !== '' ? '<br><small>' . esc($o['project']) . '</small>' : '') . '</td><td>' . ($refs ? implode(', ', $refs) : '<span class="m">&mdash;</span>')
                . '</td><td class="n">' . $o['pcs'] . '</td></tr>';
        }
        $cover = '<div class="gt-po-cover"><style>.gt-po-cover{font:13px/1.4 system-ui,-apple-system,Segoe UI,sans-serif;color:#0e1c29;margin:6px 0 0;break-after:page;page-break-after:always;-webkit-print-color-adjust:exact;print-color-adjust:exact}'
            . '.gt-po-cover h2{font-size:15px;margin:0 0 6px}.gt-po-cover table{border-collapse:collapse;width:100%}.gt-po-cover th{text-align:left;font-size:11px;color:#55636e;border-bottom:2px solid #cfd8de;padding:4px 8px}'
            . '.gt-po-cover td{border-bottom:1px solid #e3e8eb;padding:5px 8px;vertical-align:top}.gt-po-cover td.n,.gt-po-cover th.n{text-align:right;white-space:nowrap}.gt-po-cover small,.gt-po-cover .m{color:#55636e}'
            . '.gt-po-cover tr.r td{background:#fff0f0}.gt-po-cover .t{display:inline-block;margin-left:6px;padding:1px 5px;border-radius:4px;background:#e5484d;color:#fff;font-size:9px;font-weight:800}'
            . '@media screen{.gt-po-cover{box-sizing:border-box;background:#fff;padding:8mm;margin:0 ' . ($opt ? '0' : '-8mm') . ' 18px;box-shadow:0 2px 12px rgba(0,0,0,.18)}}</style>'
            . '<h2>Orders in this box &middot; ' . count($pos) . ' PO' . (count($pos) === 1 ? '' : 's') . '</h2><table><thead><tr><th>PO</th><th>References</th><th class="n">Pieces</th></tr></thead><tbody>' . $rows . '</tbody></table></div><!--/gt-po-cover-->';
        // Before the first sheet (or the first page of four sheets), after the box title.
        $at = [];
        foreach (['<div class="po-page">', '<section class="xp-sheet">'] as $tag) {
            if (($p = strpos($html, $tag)) !== false) {
                $at[] = $p;
            }
        }
        if (! $at) {
            return $html;
        }
        $first = min($at);

        return substr($html, 0, $first) . $cover . substr($html, $first);
    }

    /** A note at the top of the print sheets naming each replacement glass of the box and the glass and order it replaces. */
    private function withReplacements(string $html, int $boxId): string
    {
        $repl = array_filter((new ProductionBoxModel())->lines($boxId), static fn ($l) => $l['replaces_item_id']);
        if (! $repl) {
            return $html;
        }
        $rows = implode('', array_map(static fn ($l) => '<li><b>' . esc($l['uid']) . '</b> · ' . esc($l['po_number']) . ' · ' . esc(QuoteItemModel::replacementNote($l))
            . ' · ' . (int) $l['quantity'] . ' pc' . ((int) $l['quantity'] === 1 ? '' : 's') . ($l['replace_reason'] ? ' · ' . esc($l['replace_reason']) : '') . '</li>', $repl));
        $note = '<style>.gt-repl-note{margin:0 0 12px;padding:10px 14px;border:2px solid #e5484d;border-radius:10px;background:#fff5f5;color:#7a1414;font:13px/1.45 system-ui,sans-serif;break-inside:avoid}'
            . '.gt-repl-note h3{margin:0 0 4px;font-size:12px;letter-spacing:.08em;text-transform:uppercase}.gt-repl-note ul{margin:0;padding-left:18px}</style>'
            . '<div class="gt-repl-note"><h3>&#8635; Replacement glass in this box</h3><ul>' . $rows . '</ul></div>';
        $out = preg_replace('#(<body\b[^>]*>)#i', '$1' . str_replace(['\\', '$'], ['\\\\', '\\$'], $note), $html, 1, $n);

        return $n ? $out : $note . $html;
    }

    /**
     * Sheets saved before the optimizer printed millimetres: adds the size in mm under each inch size
     * (sheet title, Glass Sheet and pieces). Sheets that already have them are left as they are.
     */
    private function withMillimetres(string $html): string
    {
        $css = '<style>.xp-mm{display:block;color:#55636e;font-size:11px;font-weight:500}</style>';
        // The sheet in whole mm cut down, like the machine (72 in = 1828.8 mm -> 1828).
        $sheetMm = static fn ($in) => (string) (int) floor((float) $in * 25.4 + 1e-6);
        if (str_contains($html, 'class="xp-mm"')) {
            // Sheets saved with decimals in mm: whole mm, rounded like the machine (936.75 -> 937).
            $html = preg_replace_callback('#(<small class="xp-mm">)([\d.]+) × ([\d.]+) mm#u', static fn ($m) => $m[1] . (int) round((float) $m[2]) . ' × ' . (int) round((float) $m[3]) . ' mm', $html);
            // The Glass Sheet box shows the sheet like the title: cut down (2184 × 1828 mm, not 1829).
            $html = preg_replace_callback('#(<span>Glass Sheet</span><b>([\d.]+) × ([\d.]+) in</b><small class="xp-mm">)\d+ × \d+ mm#u', static fn ($m) => $m[1] . $sheetMm($m[2]) . ' × ' . $sheetMm($m[3]) . ' mm', $html);

            return str_ireplace('</head>', $css . '</head>', $html);
        }
        $mm   = static fn ($in) => (string) (int) round(\App\Libraries\Xopt::inchesToMm((float) $in));   // whole mm, rounded like the machine
        $line = static fn ($w, $h) => '<small class="xp-mm">' . $mm($w) . ' × ' . $mm($h) . ' mm</small>';
        // Sheet title: "Sheet 1 of 2 · 86 in × 72 in · 90.7% used"
        $html = preg_replace_callback('#(<h3>Sheet [^<]*?· ([\d.]+) in × ([\d.]+) in · [\d.]+% used)(</h3>)#u', static fn ($m) => $m[1] . '<small class="xp-mm">' . $sheetMm($m[2]) . ' × ' . $sheetMm($m[3]) . ' mm</small>' . $m[4], $html);
        // Glass Sheet box: "86 × 72 in"
        $html = preg_replace_callback('#(<span>Glass Sheet</span><b>([\d.]+) × ([\d.]+) in</b>)#u', static fn ($m) => $m[1] . '<small class="xp-mm">' . $sheetMm($m[2]) . ' × ' . $sheetMm($m[3]) . ' mm</small>', $html);
        // Pieces: "36 in × 56 in" (and the rotation mark)
        $html = preg_replace_callback('#(<td>([\d.]+) in × ([\d.]+) in(?: <span class="subtle">[^<]*</span>)?)(</td>)#u', static fn ($m) => $m[1] . $line($m[2], $m[3]) . $m[4], $html);

        return str_ireplace('</head>', $css . '</head>', $html);
    }

    /**
     * Leftovers of each printed sheet (the grey areas of its drawing): R1, R2… on the drawing and a table with
     * the size and what became of each one: the remnant saved for it (available, or used and no longer available),
     * big enough to keep, or scrap under the Settings minimum. Sheets saved before this listed nothing.
     */
    private function withRemnants(string $html, int $boxId): string
    {
        [$minW, $minH] = \App\Libraries\OptimizerSettings::remnantMin();   // Settings → Optimizer → Remnants
        $num   = static fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
        $mm    = static fn ($v) => (string) (int) round((float) $v);   // whole mm, rounded like the machine
        $saved = (new \App\Models\RemnantModel())->where('box_id', $boxId)->orderBy('id')->findAll();
        // A remnant cut in this box shows on its sheet with the size of what was left of it.
        foreach ((new \App\Models\RemnantModel())->where('recut_box_id', $boxId)->where('status', 'available')->findAll() as $r) {
            $saved[] = ['plan_no' => $r['recut_plan_no']] + $r;
        }
        $plan  = 0;
        $list  = [];
        $html  = preg_replace_callback('#<section class="xp-sheet">.*?</section>#s', static function ($sec) use ($minW, $minH, $num, $mm, &$saved, &$plan, &$list) {
            $s = $sec[0];
            $plan++;
            if (! preg_match('#(<div class="xp-plan"><svg\b[^>]*viewBox="0 0 ([\d.]+) ([\d.]+)"[^>]*>)(.*?)</svg>#s', $s, $svg)) {
                return $s;
            }
            preg_match_all('#<rect x="([\d.]+)" y="([\d.]+)" width="([\d.]+)" height="([\d.]+)" fill="\#(?:e0e3dd|d2e6d2)"#', $svg[4], $rects, PREG_SET_ORDER);
            if (! $rects) {
                return $s;
            }
            $hasTable = str_contains($s, 'xp-rems');   // printed after leftovers were listed: drawing already labeled
            $fs       = min((float) $svg[2], (float) $svg[3]) * .045 * .8;
            $labels   = $rows = '';
            foreach ($rects as $i => [, $x, $y, $w, $h]) {
                $n  = 'R' . ($i + 1);
                $f  = min($fs, $w * .3, $h * .45);
                $labels .= '<text x="' . ($x + $w / 2) . '" y="' . ($y + $h / 2) . '" font-size="' . $f . '" font-family="system-ui,sans-serif" font-weight="700" fill="#2f6b3a" text-anchor="middle" dominant-baseline="central">' . $n . '</text>';
                $wi   = round($w / 254, 3);   // tenths of a mm -> inches
                $hi   = round($h / 254, 3);
                $keep = ($wi >= $minW && $hi >= $minH) || ($hi >= $minW && $wi >= $minH);
                // The remnant saved from this leftover (same sheet, same size).
                $rem = null;
                foreach ($saved as $k => $r) {
                    $same = (abs($r['width'] - $wi) < .01 && abs($r['height'] - $hi) < .01) || (abs($r['width'] - $hi) < .01 && abs($r['height'] - $wi) < .01);
                    if ((int) $r['plan_no'] === $plan && $same) {
                        $rem = $r;
                        unset($saved[$k]);
                        break;
                    }
                }
                $what = match (true) {
                    $rem && $rem['status'] === 'used' => '<span class="xp-used">' . esc($rem['code']) . ' · Used, not available</span>',
                    // Its QR / barcode (Settings → Printed codes) scans in Factory Point → Production.
                    $rem !== null                     => '<span class="xp-rem-code"><span class="xp-keep">' . esc($rem['code']) . ' · Available in Remnants</span>' . \App\Libraries\Barcode::svg($rem['code'], 1, 30) . '</span>',
                    $keep                             => '<span class="xp-keep">Usable remnant</span>',
                    default                           => '<span class="subtle">Scrap · under ' . $num($minW) . '" × ' . $num($minH) . '"</span>',
                };
                $rows .= '<tr><td><b>' . $n . '</b></td><td>' . $num($wi) . '" × ' . $num($hi) . '"<small class="xp-mm">' . $mm($w / 10) . ' × ' . $mm($h / 10) . ' mm</small></td><td>' . $what . '</td></tr>';
                // Kept for the list at the end of the print (scrap is left out there).
                if ($rem !== null || $keep) {
                    $list[] = ['sheet' => $plan, 'n' => $n, 'w' => $wi, 'h' => $hi, 'wmm' => $mm($w / 10), 'hmm' => $mm($h / 10), 'rem' => $rem];
                }
            }
            $table = '<table class="xp-table xp-rems"><thead><tr><th>Remnant</th><th>Size</th><th></th></tr></thead><tbody>' . $rows . '</tbody></table>';
            if ($hasTable) {
                return preg_replace('#<table class="xp-table xp-rems">.*?</table>#s', $table, $s, 1);
            }
            $s = str_replace($svg[0], $svg[1] . $svg[4] . $labels . '</svg>', $s);

            return preg_replace('#(<table class="xp-table">.*?</table>)#s', '<div>$1' . $table . '</div>', $s, 1);
        }, $html);
        $this->printedRemnants = $list;

        return str_ireplace('</head>', '<style>.xp-rems{margin-top:12px}.xp-rems th:first-child{width:70px}.xp-keep{color:#2f6b3a;font-weight:700}.xp-used{color:#b4232f;font-weight:700}.xp-rem-code{display:flex;align-items:center;gap:10px}.xp-rem-code svg{flex:none;width:auto;max-height:48px}</style></head>', $html);
    }

    /**
     * Last page of the print sheets: all the remnants that come out of the box, sheet by sheet (the same R1, R2… of
     * each drawing), with their code and barcode when saved in Remnants. Scrap is not listed. Only adds a page:
     * the remnants still show on their sheets.
     */
    private function withRemnantsList(string $html, array $box): string
    {
        $list = $this->printedRemnants;
        if (! $list) {
            return $html;
        }
        $num  = static fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
        $rows = '';
        $area = 0.0;
        foreach ($list as $r) {
            $rem   = $r['rem'];
            $area += $r['w'] * $r['h'] / 144;
            $what  = match (true) {
                $rem && $rem['status'] === 'used' => '<span class="xp-used">' . esc($rem['code']) . ' · Used, not available</span>',
                $rem !== null                     => '<span class="gt-rl-code"><span class="xp-keep">' . esc($rem['code']) . ' · Available in Remnants</span>' . \App\Libraries\Barcode::svg($rem['code'], 1, 30) . '</span>',
                default                           => '<span class="xp-keep">Usable remnant</span>',
            };
            $rows .= '<tr><td>Sheet ' . (int) $r['sheet'] . '</td><td><b>' . esc($r['n']) . '</b></td><td>' . $num($r['w']) . '" × ' . $num($r['h']) . '"<small class="xp-mm">' . $r['wmm'] . ' × ' . $r['hmm'] . ' mm</small></td><td>' . $what . '</td></tr>';
        }
        $n    = count($list);
        $sec  = '<style>.gt-rem-list{break-before:page;page-break-before:always;background:#fff;box-sizing:border-box;padding:8mm;margin:18px 0;font:13px/1.4 system-ui,sans-serif}'
            . '.gt-rem-list h2{margin:0 0 4px;font-size:18px}.gt-rem-list table{width:100%;border-collapse:collapse;margin-top:10px}'
            . '.gt-rem-list th,.gt-rem-list td{text-align:left;padding:5px 8px;border-bottom:1px solid #e3e8eb;vertical-align:middle}.gt-rem-list th{font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:#55636e}'
            . '.gt-rem-list tr{break-inside:avoid}.gt-rem-list .xp-mm{display:block;color:#55636e}.gt-rl-code{display:flex;align-items:center;gap:10px}.gt-rl-code svg{flex:none;width:auto;max-height:48px}'
            . '@media screen{.gt-rem-list{box-shadow:0 2px 12px rgba(0,0,0,.18)}}@media print{.gt-rem-list{margin:0;padding:0}}</style>'
            . '<section class="gt-rem-list"><h2>Remnants from ' . esc($box['box_number']) . '</h2>'
            . '<div class="subtle">' . $n . ' remnant' . ($n === 1 ? '' : 's') . ' come out of this box · ' . $num(round($area, 2)) . ' sq ft · they also show on their sheets</div>'
            . '<table><thead><tr><th>Sheet</th><th>Remnant</th><th>Size</th><th></th></tr></thead><tbody>' . $rows . '</tbody></table></section>';
        $out  = str_ireplace('</body>', $sec . '</body>', $html, $c);

        return $c ? $out : $html . $sec;
    }

    /** Back from production: the box's glasses return to "Ordered", the box to its normal color. */
    public function unproduce(int $id)
    {
        $boxes = new ProductionBoxModel();
        $box   = $boxes->find($id) ?? throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        if ($denied = $this->boxCodeError($box, 'unproduce')) {
            return $denied;
        }
        // With glass already cut: every cut piece has to be in a rack. The cut glass stays in this box (with its sheets
        // and remnants) and the glass not cut yet goes back in a new box, ready to optimize again.
        if (self::cutPieces($id)) {
            if ($loose = self::cutNotRacked($id)) {
                return redirect()->to('/process-orders')->with('errors', ["{$box['box_number']} cannot go back from production: " . self::looseSummary($loose)]);
            }

            return $this->unproduceRest($box);
        }
        $items = (new QuoteItemModel())->where('box_id', $id)->where('status', 'in_production')->findAll();
        $db    = \Config\Database::connect();
        $db->transStart();
        foreach ($items as $line) {
            (new QuoteItemModel())->update($line['id'], ['status' => 'ordered']);
        }
        // An order goes back to "New" when none of its lines is still in production.
        foreach (array_unique(array_column($items, 'quote_id')) as $quoteId) {
            if (! (new QuoteItemModel())->where('quote_id', $quoteId)->where('status', 'in_production')->countAllResults()) {
                (new OrderModel())->where('quote_id', $quoteId)->where('status', 'in_production')->set('status', 'new')->update();
            }
        }
        // Sheets not cut yet leave the plan; a sheet already cut stays (it really left the stock).
        (new \App\Models\BoxSheetModel())->where('box_id', $id)->where('cut_at', null)->delete();
        // A remnant cut in this box gets back the size it had.
        (new \App\Models\RemnantModel())->undoRecut($id);
        // The remnants this optimization created are deleted. One used since as the sheet of another box, or cut
        // in another box, is real glass that left: it stays, and the message says so.
        $remModel = new \App\Models\RemnantModel();
        [$toDelete, $kept] = self::boxRemnants($id);
        $removed  = count($toDelete);
        if ($toDelete) {
            $remModel->whereIn('id', array_column($toDelete, 'id'))->delete();
        }
        $boxes->update($id, ['status' => 'open', 'produced_at' => null, 'sheets_html' => null]);
        $db->transComplete();
        $n = count($items);

        return redirect()->to('/process-orders')->with('success', "{$box['box_number']} is back from production: {$n} line" . ($n === 1 ? '' : 's') . ' returned to Ordered.'
            . ($removed ? " {$removed} remnant" . ($removed === 1 ? '' : 's') . ' it created ' . ($removed === 1 ? 'was' : 'were') . ' deleted from Remnants (' . implode(', ', array_column($toDelete, 'code')) . ').' : '')
            . ($kept ? ' Kept, already used in another box: ' . implode(', ', array_column($kept, 'code')) . '.' : ''));
    }

    /** Glass of a box with at least one piece cut: [uid => [cut, quantity]]. */
    public static function cutPieces(int $boxId): array
    {
        $out = [];
        foreach ((new QuoteItemModel())->where('box_id', $boxId)->findAll() as $l) {
            if ($n = count(QuoteItemModel::cutUnits($l))) {
                $out[$l['uid']] = [$n, (int) $l['quantity']];
            }
        }

        return $out;
    }

    /**
     * Process Orders: a piece cut and put in a rack leaves its box (it is still in the database and in Factory Point).
     * A line with only some of its pieces cut and in a rack shows the rest (quantity = pieces left). Delivered glass leaves too.
     */
    public static function withoutRacked(array $lines): array
    {
        $racked = self::rackedUnits(array_map('intval', array_column($lines, 'id')));
        $out    = [];
        foreach ($lines as $l) {
            $qty  = max(1, (int) $l['quantity']);
            $done = ($l['status'] ?? '') === 'delivered' ? $qty : min($qty, count(QuoteItemModel::cutUnits($l)), count($racked[(int) $l['id']] ?? []));
            if ($done >= $qty) {
                continue;
            }
            if ($done > 0) {
                $l['quantity']   = $qty - $done;
                $l['out_of_box'] = $done;
            }
            $out[] = $l;
        }

        return $out;
    }

    /** Rack pieces of these lines: [item_id => [units sorted]]. */
    private static function rackedUnits(array $itemIds): array
    {
        $out = [];
        if ($itemIds) {
            foreach (\Config\Database::connect()->table('rack_pieces')->select('item_id, unit')->whereIn('item_id', $itemIds)->orderBy('unit')->get()->getResultArray() as $r) {
                $out[(int) $r['item_id']][] = (int) $r['unit'];
            }
            foreach ($out as &$u) {
                $u = array_values(array_unique($u));
            }
            unset($u);
        }

        return $out;
    }

    /** Glass of a box with pieces cut but not in a rack (or in a rack but not cut): [uid => [cut, in rack]]. Delivered glass is fine. */
    public static function cutNotRacked(int $boxId): array
    {
        $lines  = (new QuoteItemModel())->where('box_id', $boxId)->findAll();
        $racked = self::rackedUnits(array_map('intval', array_column($lines, 'id')));
        $out    = [];
        foreach ($lines as $l) {
            if (($l['status'] ?? '') === 'delivered') {
                continue;
            }
            $c = count(QuoteItemModel::cutUnits($l));
            $r = count($racked[(int) $l['id']] ?? []);
            if ($c !== $r) {
                $out[$l['uid']] = [$c, $r];
            }
        }

        return $out;
    }

    /** "put the cut glass in a rack first (GL-000121 2 cut / 1 in rack)." */
    public static function looseSummary(array $loose): string
    {
        $list = [];
        foreach ($loose as $uid => [$c, $r]) {
            $list[] = "{$uid} {$c} cut / {$r} in rack";
        }

        return 'every cut piece has to be in a rack first (' . implode(', ', $list) . ').';
    }

    /**
     * Back from production of a box with glass already cut (every cut piece in a rack): the glass not cut yet goes
     * into a new box of the same glass (status Ordered, marked FROM this box), ready to optimize again. A line with
     * some pieces cut is split: this line keeps the pieces cut (Cut, units 1..n, racks renumbered the same way) and a
     * new line of the same order (new glass code) takes the rest, price and weight shared out as in "Move to a new box".
     * This box keeps the cut glass with its sheets already cut and their remnants, and is archived (all its glass is cut).
     */
    private function unproduceRest(array $box)
    {
        $id     = (int) $box['id'];
        $boxes  = new ProductionBoxModel();
        $items  = new QuoteItemModel();
        $db     = \Config\Database::connect();
        $lines  = $items->where('box_id', $id)->findAll();
        $byUid  = array_column($lines, null, 'uid');
        $racked = self::rackedUnits(array_map('intval', array_column($lines, 'id')));
        $sheetM = new \App\Models\BoxSheetModel();
        $sheets = $sheetM->where('box_id', $id)->findAll();
        // Sheets with a piece already cut ("touched") and sheets fully cut: what is left of a fully cut sheet is real glass.
        $touched = $fullCut = [];
        foreach ($sheets as $s) {
            if ($s['cut_at']) {
                $fullCut[(int) $s['plan_no']] = true;
            }
            foreach (json_decode((string) $s['pieces'], true) ?: [] as $p) {
                $l = $byUid[$p['uid'] ?? ''] ?? null;
                if ($l && in_array((int) $p['unit'], QuoteItemModel::cutUnits($l), true)) {
                    $touched[(int) $s['plan_no']] = true;
                }
            }
        }
        $partly = array_keys(array_diff_key($touched, $fullCut));
        sort($partly);
        if (! array_filter($lines, static fn ($l) => ! in_array($l['status'], ProductionBoxModel::CUT_STATUSES, true))) {
            return redirect()->to('/process-orders')->with('errors', ["{$box['box_number']} has no glass left to cut: nothing to take back from production."]);
        }
        $moved = $stay = 0;
        $quoteIds = [];
        $db->transStart();
        // The new box is a Super Rush box only when Super Rush glass goes into it.
        $rushBack = false;
        if ((int) ($box['is_rush'] ?? 0) === 1) {
            $left     = array_filter($lines, static fn ($l) => ! in_array($l['status'], ProductionBoxModel::CUT_STATUSES, true));
            $rushBack = $left && (new QuoteModel())->whereIn('id', array_unique(array_map('intval', array_column($left, 'quote_id'))))->where('super_rush', 1)->countAllResults() > 0;
        }
        $newId = $boxes->newFor((int) $box['glass_id'], (string) $box['glass_label'], (bool) $rushBack);
        if ($db->fieldExists('split_from', 'production_boxes') && $db->fieldExists('split_reason', 'production_boxes')) {
            $db->table('production_boxes')->where('id', $newId)->update(['split_from' => $box['box_number'], 'split_reason' => 'Back from production: glass not cut yet']);
        }
        foreach ($lines as $l) {
            $qty = max(1, (int) $l['quantity']);
            if (in_array($l['status'], ProductionBoxModel::CUT_STATUSES, true)) {
                $stay += $qty;
                continue;
            }
            $quoteIds[(int) $l['quote_id']] = true;
            $cut = QuoteItemModel::cutUnits($l);
            sort($cut);
            $d = count($cut);
            if ($d === 0) {
                $items->update($l['id'], ['box_id' => $newId, 'status' => 'ordered']);
                $moved += $qty;
                continue;
            }
            // Part of the line is cut: it keeps the cut pieces, a new line takes the rest.
            $n      = $qty - $d;
            $total  = round((float) $l['line_total'] * $n / $qty, 2);
            $weight = round((float) $l['weight_lb'] * $n / $qty, 2);
            $items->update($l['id'], ['quantity' => $d, 'status' => 'cut', 'cut_units' => json_encode(range(1, $d)), 'cut_qty' => $d,
                'line_total' => round((float) $l['line_total'] - $total, 2), 'weight_lb' => round((float) $l['weight_lb'] - $weight, 2)]);
            // Its pieces are numbered 1..cut again: in the sheets of this box and in the racks (and deliveries).
            $cutMap = array_combine($cut, range(1, $d));
            foreach ($sheets as &$s) {
                $ps = json_decode((string) $s['pieces'], true) ?: [];
                $ch = false;
                foreach ($ps as &$p) {
                    if (($p['uid'] ?? '') === $l['uid'] && isset($cutMap[(int) $p['unit']])) {
                        $p['unit'] = $cutMap[(int) $p['unit']];
                        $ch        = true;
                    }
                }
                unset($p);
                if ($ch) {
                    $s['pieces'] = json_encode($ps);
                    $sheetM->update($s['id'], ['pieces' => $s['pieces']]);
                }
            }
            unset($s);
            foreach (array_values($racked[(int) $l['id']] ?? []) as $k => $u) {
                foreach (['rack_pieces', 'delivered_pieces'] as $t) {
                    $db->table($t)->where('item_id', $l['id'])->where('unit', $u)->update(['unit' => 100000 + $k + 1]);
                }
            }
            foreach (['rack_pieces', 'delivered_pieces'] as $t) {
                $db->table($t)->set('unit', 'unit - 100000', false)->where('item_id', $l['id'])->where('unit >=', 100000)->update();
            }
            $items->insert([
                'quote_id' => $l['quote_id'], 'uid' => $items->nextUid(), 'position' => $l['position'], 'mark' => $l['mark'], 'reference' => $l['reference'] ?? null,
                'glass_id' => $l['glass_id'], 'glass_label' => $l['glass_label'], 'description' => $l['description'],
                'width' => $l['width'], 'height' => $l['height'], 'quantity' => $n,
                'price_sqft' => $l['price_sqft'], 'area_sqft' => $l['area_sqft'], 'line_total' => $total, 'weight_lb' => $weight,
                'status' => 'ordered', 'box_id' => $newId, 'cut_qty' => 0,
                'replaces_item_id' => $l['replaces_item_id'], 'replace_reason' => $l['replace_reason'], 'replaced_at' => $l['replaced_at'],
                'back_order' => $l['back_order'] ?? 0,
            ]);
            $moved += $n;
            $stay  += $d;
        }
        // An order goes back to "New" when none of its glass is in production nor cut any more.
        foreach (array_keys($quoteIds) as $quoteId) {
            if (! (new QuoteItemModel())->where('quote_id', $quoteId)->whereIn('status', ['in_production', 'cut', 'packaged', 'ready', 'delivered'])->countAllResults()) {
                (new OrderModel())->where('quote_id', $quoteId)->where('status', 'in_production')->set('status', 'new')->update();
            }
        }
        // Sheets not cut leave the plan; a sheet already cut stays (it really left the stock).
        $sheetM->where('box_id', $id)->where('cut_at', null)->delete();
        $remModel = new \App\Models\RemnantModel();
        // A remnant cut in this box gets back the size it had, unless a piece of its sheet was already cut.
        foreach ($remModel->where('recut_box_id', $id)->findAll() as $r) {
            if (empty($touched[(int) $r['recut_plan_no']])) {
                $was = json_decode((string) $r['recut_from'], true) ?: [];
                $remModel->update($r['id'], $was + ['status' => 'available', 'recut_box_id' => null, 'recut_plan_no' => null, 'recut_from' => null]);
            }
        }
        // Remnants of this optimization: the ones of sheets fully cut are real glass and stay; the rest are deleted
        // (one used since in another box stays, as before).
        [$toDelete, $kept] = self::boxRemnants($id);
        $toDelete = array_values(array_filter($toDelete, static fn ($r) => empty($fullCut[(int) $r['plan_no']])));
        if ($toDelete) {
            $remModel->whereIn('id', array_column($toDelete, 'id'))->delete();
        }
        $boxes->archiveIfAllCut($id);
        $db->transComplete();
        if (! $db->transStatus()) {
            return redirect()->to('/process-orders')->with('errors', ["{$box['box_number']} could not go back from production. Please try again."]);
        }
        $new     = $boxes->find($newId);
        $removed = count($toDelete);

        return redirect()->to('/process-orders')->with('success', "{$box['box_number']} is back from production: {$moved} piece" . ($moved === 1 ? '' : 's') . " not cut yet went to the new box {$new['box_number']}, ready to optimize again."
            . " The {$stay} piece" . ($stay === 1 ? '' : 's') . " already cut and in a rack stay in {$box['box_number']} with its cut sheets."
            . ($removed ? " {$removed} remnant" . ($removed === 1 ? '' : 's') . ' of sheets not cut ' . ($removed === 1 ? 'was' : 'were') . ' deleted from Remnants (' . implode(', ', array_column($toDelete, 'code')) . ').' : '')
            . ($partly ? ' Sheet' . (count($partly) === 1 ? ' ' : 's ') . implode(', ', $partly) . ' had only part of its pieces cut: what is left of ' . (count($partly) === 1 ? 'it' : 'them') . ' was not saved as a remnant, add it in Remnants if it can be used.' : ''));
    }

    /** "3 pieces are already cut (GL-000121 2/4, GL-000122 1/1)." */
    public static function cutSummary(array $cut): string
    {
        $n = array_sum(array_column($cut, 0));
        $list = [];
        foreach ($cut as $uid => [$c, $q]) {
            $list[] = "{$uid} {$c}/{$q}";
        }

        return "{$n} piece" . ($n === 1 ? ' is' : 's are') . ' already cut (' . implode(', ', $list) . ').';
    }

    /** Remnants this box's optimization created: [to delete, kept because used or cut in another box]. */
    public static function boxRemnants(int $boxId): array
    {
        $all = (new \App\Models\RemnantModel())->where('box_id', $boxId)->orderBy('id')->findAll();
        $kept = array_values(array_filter($all, static fn ($r) => $r['recut_box_id'] !== null || $r['status'] === 'used'));

        return [array_values(array_filter($all, static fn ($r) => ! in_array($r, $kept, true))), $kept];
    }
}
