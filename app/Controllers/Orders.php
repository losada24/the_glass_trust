<?php

namespace App\Controllers;

use App\Libraries\Xopt;
use App\Models\ClientModel;
use App\Models\ClientPriceModel;
use App\Models\GlassModel;
use App\Models\OrderModel;
use App\Models\QuoteItemModel;
use App\Models\QuoteModel;
use CodeIgniter\Exceptions\PageNotFoundException;

class Orders extends BaseController
{
    public function index()
    {
        // Dealers only see their own client's orders.
        $orders = (new OrderModel())->listing(session('user_role') === 'dealer' ? (int) ($this->dealerClient()['id'] ?? 0) : null);

        // Each order's glasses, for "Export XOPT" (one file per glass).
        $glassOf = [];
        $quoteIds = array_column($orders, 'quote_id');
        $rows = $quoteIds ? \Config\Database::connect()->table('quote_items')->select('quote_id, glass_id, glass_label, COUNT(*) AS line_count')
            ->whereIn('quote_id', $quoteIds)->where('replaces_item_id', null)->groupBy(['quote_id', 'glass_id', 'glass_label'])->orderBy('glass_label')->get()->getResultArray() : [];
        foreach ($rows as $r) {
            $glassOf[(int) $r['quote_id']][(int) $r['glass_id']] = $r['glass_label'];
        }

        return view('orders/index', [
            'active'    => 'orders',
            'title'     => 'Orders',
            'orders'    => $orders,
            'racks'     => OrderModel::racksFor($quoteIds),
            'glassOf'   => $glassOf,
            // Lines no Glass Sheet of their glass is big enough for, by quote.
            'noSheet'   => (new QuoteItemModel())->withoutSheet($quoteIds),
            'clients'   => $this->canEdit() ? (new ClientModel())->where('is_active', 1)->orderBy('name')->findAll() : [],
            'glassList' => $this->canEdit() ? (new GlassModel())->where('is_active', 1)->orderBy('thickness')->orderBy('description')->findAll() : [],
        ]);
    }

    /**
     * Creates an order from an XOPT 7.0 INP-2 file: a new approved quote (next PO) with one line per piece of the
     * file, priced at the customer's price for the chosen glass, passed straight to order without a signature.
     * With "create" = quote it only makes the quote (Draft), to review and send before it becomes an order.
     */
    public function importXopt()
    {
        if (! $this->canEdit()) {
            return $this->response->setStatusCode(403)->setBody('Only admins and users can import orders.');
        }
        $back   = static fn (array $errors) => redirect()->to('/orders')->withInput()->with('errors', $errors);
        $p      = $this->request->getPost();
        $asQuote = ($p['create'] ?? 'order') === 'quote';
        $file   = $this->request->getFile('xopt_file');
        $errors = [];

        if (! $file || ! $file->isValid()) {
            return $back(['Choose the XOPT file to import.']);
        }
        if ($file->getSize() > 2 * 1024 * 1024) {
            return $back(['The XOPT file is too big (2 MB max).']);
        }
        try {
            $xopt = Xopt::parse((string) file_get_contents($file->getTempName()));
        } catch (\RuntimeException $e) {
            return $back([$e->getMessage()]);
        }

        $glass = (new GlassModel())->find((int) ($p['glass_id'] ?? 0));
        if (! $glass) {
            $errors[] = 'Select the glass for the pieces.';
        }
        $client = null;
        $walkin = ['walkin_name' => null, 'walkin_company' => null, 'walkin_phone' => null, 'walkin_email' => null, 'walkin_address' => null, 'walkin_tax_exempt' => 0, 'walkin_tax_id' => null];
        if (($p['customer_type'] ?? 'client') === 'walkin') {
            $name = trim((string) ($p['walkin_name'] ?? ''));
            if ($name === '' || mb_strlen($name) > 120) {
                $errors[] = 'Enter the walk-in customer name (120 characters max).';
            }
            $walkin['walkin_name'] = $name;
        } else {
            $client = ctype_digit((string) ($p['client_id'] ?? '')) ? (new ClientModel())->find((int) $p['client_id']) : null;
            if (! $client) {
                $errors[] = 'Select a client.';
            }
        }
        if ($errors) {
            return $back($errors);
        }

        // The client's price for this glass, or the glass base price for a walk-in.
        $price = (float) $glass['price_sqft'];
        if ($client) {
            $row   = (new ClientPriceModel())->where(['client_id' => $client['id'], 'glass_id' => $glass['id']])->first();
            $price = $row ? (float) $row['price_sqft'] : $price;
        }
        $price = round($price, 2);
        $items = [];
        foreach ($xopt['pieces'] as $i => $piece) {
            // XOPT measures in millimetres; the app in inches, to the nearest 1/16".
            $w    = round($piece['width_mm'] / 25.4 * 16) / 16;
            $h    = round($piece['height_mm'] / 25.4 * 16) / 16;
            $area = round(ceil(round($w, 3)) * ceil(round($h, 3)) / 144, 4);
            $items[] = [
                'position'    => $i,
                'mark'        => '',
                'glass_id'    => (int) $glass['id'],
                'glass_label' => GlassModel::label($glass),
                'description' => $glass['description'],
                'width'       => round($w, 3),
                'height'      => round($h, 3),
                'quantity'    => $piece['qty'],
                'price_sqft'  => $price,
                'area_sqft'   => $area,
                'line_total'  => round($area * $piece['qty'] * $price, 2),
                'weight_lb'   => GlassModel::weightLb($area * $piece['qty'], $glass['thickness']),
                'status'      => 'ordered',
            ];
        }

        $taxRate  = gt_setting('sales_tax_rate');
        $tax      = ($client && (int) $client['tax_exempt'] === 1) ? 0.0 : (($taxRate === null || $taxRate === '') ? 7.0 : (float) $taxRate);
        $discount = $client ? (float) $client['discount_percent'] : 0.0;
        $subtotal = round(array_sum(array_column($items, 'line_total')), 2);
        $discAmt  = round($subtotal * $discount / 100, 2);
        $taxAmt   = round(($subtotal - $discAmt) * $tax / 100, 2);
        $source   = trim(implode(' ', array_filter([$xopt['glass'], $xopt['spec'] !== '' ? "({$xopt['spec']})" : ''])));
        $notes    = 'Imported from XOPT file ' . $file->getClientName() . ($source !== '' ? " · glass in the file: {$source}" : '')
            . ($xopt['description'] !== '' ? " · {$xopt['description']}" : '');

        $quotes = new QuoteModel();
        $orders = new OrderModel();
        $model  = new QuoteItemModel();
        $db     = \Config\Database::connect();
        $db->transStart();
        $quoteId = $quotes->insert([
            'po_number'        => $quotes->nextPo(),
            'client_id'        => $client ? (int) $client['id'] : null,
            'status'           => $asQuote ? 'draft' : 'approved',
            'quote_date'       => date('Y-m-d'),
            'project_name'     => mb_substr($xopt['job'], 0, 150) ?: null,
            'terms'            => QuoteModel::DEFAULT_TERMS,
            'notes'            => mb_substr($notes, 0, 2000),
            'subtotal'         => $subtotal,
            'discount_percent' => round($discount, 2),
            'discount_amount'  => $discAmt,
            'tax_percent'      => round($tax, 2),
            'tax_amount'       => $taxAmt,
            'total'            => round($subtotal - $discAmt + $taxAmt, 2),
            'total_weight'     => round(array_sum(array_column($items, 'weight_lb')), 2),
            'created_by'       => session('user_id'),
        ] + $walkin);
        foreach ($items as $row) {
            $model->insert(['uid' => $model->nextUid(), 'quote_id' => $quoteId] + $row);
        }
        $orderId = $asQuote ? null : $orders->insert([
            'order_number' => $orders->nextNumber(), 'quote_id' => $quoteId, 'signed' => 0,
            'unsigned_by'  => session('user_id'), 'status' => 'new', 'created_by' => session('user_id'),
        ]);
        $db->transComplete();

        if (! $db->transStatus()) {
            return $back(['The ' . ($asQuote ? 'quote' : 'order') . ' could not be imported. Please try again.']);
        }
        $count = array_sum(array_column($items, 'quantity'));
        if ($asQuote) {
            $po = $quotes->find($quoteId)['po_number'];

            return redirect()->to("/quotes/{$quoteId}/edit")->with('success', "{$file->getClientName()} was imported as quote {$po} (Draft): " . count($items) . ' lines, ' . $count . ' piece' . ($count === 1 ? '' : 's') . '. Review it and save.');
        }
        $order = $orders->find($orderId);

        return redirect()->to('/orders')->with('success', "{$file->getClientName()} was imported as order {$order['order_number']}: " . count($items) . ' lines, ' . $count . ' piece' . ($count === 1 ? '' : 's') . '.');
    }

    /** Downloads the order's pieces of one glass as an XOPT 7.0 INP-2 file (Windows-1252, CRLF), sizes in millimetres. */
    public function exportXopt(int $id)
    {
        $order = (new OrderModel())->find($id) ?? throw PageNotFoundException::forPageNotFound();
        $quote = $this->quoteOf($order);
        if (! $this->canEdit()) {
            return $this->response->setStatusCode(403)->setBody('Only admins and users can export orders.');
        }
        // Replacement glass made in the shop is not part of what the customer bought.
        $items = (new QuoteItemModel())->where('quote_id', $quote['id'])->where('replaces_item_id', null)->orderBy('position')->findAll();
        $byGlass = [];
        foreach ($items as $it) {
            $byGlass[(int) $it['glass_id']][] = $it;
        }
        if (! $byGlass) {
            return redirect()->to('/orders')->with('errors', ["Order {$order['order_number']} has no glass to export."]);
        }
        $glassId = (int) ($this->request->getGet('glass') ?? array_key_first($byGlass));
        $lines   = $byGlass[$glassId] ?? throw PageNotFoundException::forPageNotFound();
        $glass   = (new GlassModel())->find($glassId);
        $desc    = (string) ($glass['description'] ?? $lines[0]['description'] ?? $lines[0]['glass_label']);

        $body = Xopt::build($desc, Xopt::spec($desc), $quote['po_number'], (string) ($quote['project_name'] ?? ''), array_map(static fn ($l) => [
            'qty'       => (int) $l['quantity'],
            'width_mm'  => \App\Libraries\Xopt::inchesToMm((float) $l['width']),
            'height_mm' => \App\Libraries\Xopt::inchesToMm((float) $l['height']),
        ], $lines));
        // One file per glass, named like the files XOPT writes (no extension); a second glass gets -2, -3…
        $name = preg_replace('/[^A-Za-z0-9._-]+/', '_', $quote['po_number']);
        $n    = array_search($glassId, array_keys($byGlass), true);
        if ($n > 0) {
            $name .= '-' . ($n + 1);
        }

        return $this->response->setHeader('Content-Type', 'application/octet-stream')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $name . '"')
            ->setBody($body);
    }

    /** The order opened like a quote: items and customer are locked, only notes, delivery and the extra charge can change. */
    public function edit(int $id)
    {
        $order = (new OrderModel())->find($id) ?? throw PageNotFoundException::forPageNotFound();
        $quote = $this->quoteOf($order);
        // Replacement glass made in the shop is not part of what the customer bought.
        $items = (new QuoteItemModel())->where('quote_id', $quote['id'])->where('replaces_item_id', null)->orderBy('position')->findAll();

        $glassIds = array_map('intval', array_column($items, 'glass_id'));
        $glass    = $glassIds ? (new GlassModel())->whereIn('id', $glassIds)->findAll() : [];
        $clients  = $quote['client_id'] ? array_filter([(new ClientModel())->find($quote['client_id'])]) : [];

        return view('quotes/form', [
            'active'     => 'orders',
            'title'      => 'Order ' . $order['order_number'],
            'quote'      => $quote,
            'items'      => $items,
            'glassList'  => $glass,
            'clients'    => array_values($clients),
            'nextPo'     => $quote['po_number'],
            'order'      => $order,
            'orderEdit'  => true, // dealers only save the project, job site and notes (see update)
            'limits'     => null,
            // Active sheet sizes of each glass, to warn about pieces bigger than every sheet.
            'sheetSizes' => QuoteItemModel::sheetSizes($glassIds),
            'defaultTax' => (float) $quote['tax_percent'],
            'orderRacks' => OrderModel::racksFor([(int) $quote['id']])[(int) $quote['id']] ?? [],
            'lineRacks'  => $this->lineRacks(array_map('intval', array_column($items, 'id'))),
        ]);
    }

    /** The rack of each piece of the order's lines, as Factory Point placed them: [item id => [unit => rack code]]. */
    private function lineRacks(array $itemIds): array
    {
        if (! $itemIds) {
            return [];
        }
        $out = [];
        foreach (\Config\Database::connect()->table('rack_pieces p')->select('p.item_id, p.unit, r.code')->join('racks r', 'r.id = p.rack_id')
            ->whereIn('p.item_id', $itemIds)->orderBy('p.unit')->get()->getResultArray() as $r) {
            $out[(int) $r['item_id']][(int) $r['unit']] = (string) $r['code'];
        }

        return $out;
    }

    /** Printable delivery ticket: every line with a barcode of its glass code (GL-000123). */
    public function delivery(int $id)
    {
        $order  = (new OrderModel())->find($id) ?? throw PageNotFoundException::forPageNotFound();
        $quote  = $this->quoteOf($order);
        if (! $this->canEdit()) {
            return $this->response->setStatusCode(403)->setBody('Dealers can only view their orders.');
        }
        $items  = (new QuoteItemModel())->where('quote_id', $quote['id'])->orderBy('position')->findAll();
        $client = $quote['client_id'] ? (new ClientModel())->find($quote['client_id']) : null;

        // Where each piece is: [item_id => [rack code => [units]]].
        $placed = [];
        $rows   = $items ? \Config\Database::connect()->table('rack_pieces p')->select('p.item_id, p.unit, r.code')->join('racks r', 'r.id = p.rack_id')
            ->whereIn('p.item_id', array_column($items, 'id'))->orderBy('r.code')->orderBy('p.unit')->get()->getResultArray() : [];
        foreach ($rows as $r) {
            $placed[(int) $r['item_id']][$r['code']][] = (int) $r['unit'];
        }

        return view('orders/delivery', ['order' => $order, 'quote' => $quote, 'items' => $items, 'client' => $client,
            'placed' => $placed, 'racks' => OrderModel::racksFor([(int) $quote['id']])[(int) $quote['id']] ?? []]);
    }

    /** Saves the order's project, job site, notes, delivery and extra charge, and recomputes the total. */
    public function update(int $id)
    {
        $order = (new OrderModel())->find($id) ?? throw PageNotFoundException::forPageNotFound();
        $this->quoteOf($order);
        $quotes = new QuoteModel();
        $quote  = $quotes->find($order['quote_id']) ?? throw PageNotFoundException::forPageNotFound();

        $p        = $this->request->getPost();
        $num      = static fn ($v) => is_numeric($v) ? (float) $v : null;
        $delivery = $num($p['delivery_price'] ?? 0) ?? 0.0;
        $extra    = $num($p['extra_amount'] ?? 0) ?? 0.0;
        $extraLbl = trim((string) ($p['extra_label'] ?? ''));
        $notes    = trim((string) ($p['notes'] ?? ''));
        $project  = trim((string) ($p['project_name'] ?? ''));
        $address  = trim((string) ($p['job_address'] ?? ''));
        $errors   = [];
        if (mb_strlen($project) > 150 || mb_strlen($address) > 255) {
            $errors[] = 'The project name (150) or job site address (255) is too long.';
        }
        if ($delivery < 0 || $delivery > 9999999 || $extra < 0 || $extra > 9999999) {
            $errors[] = 'Delivery and the extra charge must be between 0 and 9,999,999.';
        }
        if (mb_strlen($extraLbl) > 60) {
            $errors[] = 'The extra charge label is too long (60 characters max).';
        }
        if (mb_strlen($notes) > 2000) {
            $errors[] = 'The notes are too long (2000 characters max).';
        }
        // Production time in days (admins and users): empty = the lead time of Settings → Lead times.
        $prodDays = \App\Libraries\LeadTimes::cleanDays($p['production_days'] ?? '');
        if ($this->canEdit() && $prodDays === false) {
            $errors[] = 'Production time must be a whole number of days from 1 to 365, or empty for the default.';
        }
        if ($errors) {
            return $this->json(['ok' => false, 'errors' => $errors], 422);
        }
        if ($extra > 0 && $extraLbl === '') {
            $extraLbl = 'Extra charge';
        }
        $delivery = round($delivery, 2);
        $extra    = round($extra, 2);

        // Items, discount and tax stay as they are: delivery and the extra charge are added after tax.
        $total = round((float) $quote['subtotal'] - (float) $quote['discount_amount'] + (float) $quote['tax_amount'] + $delivery + $extra, 2);
        $fields = [
            'notes'          => $notes !== '' ? $notes : null,
            'project_name'   => $project !== '' ? $project : null,
            'job_address'    => $address !== '' ? $address : null,
        ];
        if (! $this->canEdit()) {
            // A dealer only changes the project, job site and notes: delivery and the extra charge stay as staff set them.
            $quotes->update($quote['id'], $fields);

            return $this->json(['ok' => true, 'message' => "Order {$order['order_number']} updated.", 'po_number' => $quote['po_number']]);
        }
        // B/O checkbox of each line (only this changes on the items): checked = 1, unchecked = 0.
        $db = \Config\Database::connect();
        if (is_array($p['items'] ?? null) && $db->fieldExists('back_order', 'quote_items')) {
            foreach ($p['items'] as $r) {
                $uid = strtoupper(trim((string) ($r['uid'] ?? '')));
                if ($uid !== '') {
                    $db->table('quote_items')->where('quote_id', $quote['id'])->where('uid', $uid)->update(['back_order' => ! empty($r['back_order']) ? 1 : 0]);
                }
            }
        }
        $quotes->update($quote['id'], $fields + [
            'delivery_price' => $delivery,
            'extra_label'    => $extra > 0 ? $extraLbl : null,
            'extra_amount'   => $extra,
            'total'          => $total,
            'production_days' => $prodDays,
        ]);
        // The deadline alerts are checked again with the new production time.
        \Config\Services::cache()->delete('gt_deadline_check');

        return $this->json(['ok' => true, 'message' => "Order {$order['order_number']} updated.", 'po_number' => $quote['po_number']]);
    }

    /** Undoes "Pass to order": the order is removed and the quote goes back to Quotes, editable again. */
    public function toQuote(int $id)
    {
        $orders = new OrderModel();
        $order  = $orders->find($id) ?? throw PageNotFoundException::forPageNotFound();
        if (! in_array(session('user_role'), ['admin', 'user'], true)) {
            return redirect()->to("/orders/{$id}")->with('errors', ['Only admins and users can return an order to quotes.']);
        }
        // The admin code from Settings is required (checked here, on the server).
        if ($error = $this->adminCodeError()) {
            return redirect()->to("/orders/{$id}")->with('code_error', $error);
        }

        // An order with glass already cut (or in a rack, or delivered) cannot go back to quotes.
        if ($cut = self::cutGlass((int) $order['quote_id'])) {
            return redirect()->to("/orders/{$id}")->with('code_error', 'This order cannot return to quotes: it has glass already cut (' . implode(', ', $cut) . ').');
        }
        // Glass in a box that is in production: the box has to come back from production first (its cutting plan uses this glass).
        $db    = \Config\Database::connect();
        $inProd = $db->table('quote_items i')->select('i.uid, b.box_number')->join('production_boxes b', 'b.id = i.box_id')
            ->where('i.quote_id', $order['quote_id'])->groupStart()->where('b.status', 'production')->orWhere('i.status', 'in_production')->groupEnd()
            ->get()->getResultArray();
        if ($inProd) {
            $boxNums = array_values(array_unique(array_column($inProd, 'box_number')));

            return redirect()->to("/orders/{$id}")->with('code_error', 'This order cannot return to quotes yet: its glass is in ' . implode(', ', $boxNums)
                . ', which ' . (count($boxNums) === 1 ? 'is' : 'are') . ' in production. Use "Back from production" in Process Orders first.');
        }

        $quote = (new QuoteModel())->find($order['quote_id']);
        // The boxes in Process Orders that hold this order's glass: the glass leaves them.
        $boxIds = array_values(array_unique(array_map('intval', (new QuoteItemModel())->where('quote_id', $order['quote_id'])->where('box_id IS NOT NULL')->findColumn('box_id') ?? [])));
        $orders->delete($id);
        $db->query('DELETE FROM rack_pieces WHERE item_id IN (SELECT id FROM quote_items WHERE quote_id = ?)', [$order['quote_id']]);
        $reset = ['status' => null, 'box_id' => null, 'cut_qty' => 0, 'cut_units' => null];
        if ($db->fieldExists('opt_priority', 'quote_items')) {
            $reset['opt_priority'] = 0;   // the priority mark belonged to the box's optimization
        }
        (new QuoteItemModel())->where('quote_id', $order['quote_id'])->set($reset)->update();
        $emptied = $boxIds ? $this->leaveBoxes($boxIds) : [];
        // Sheets that were fully cut with these pieces put their Glass Sheet back in stock.
        foreach ((new QuoteItemModel())->where('quote_id', $order['quote_id'])->findColumn('uid') ?? [] as $uid) {
            (new \App\Models\BoxSheetModel())->syncFor((string) $uid);
        }

        $boxMsg = $boxIds ? ' Its glass left ' . count($boxIds) . ' box' . (count($boxIds) === 1 ? '' : 'es') . ' in Process Orders'
            . ($emptied ? ' (' . implode(', ', $emptied) . ' had nothing else and ' . (count($emptied) === 1 ? 'was' : 'were') . ' deleted)' : '')
            . (count($boxIds) > count($emptied) ? '; send the other boxes to the optimizer again' : '') . '.' : '';

        return redirect()->to("/quotes/{$order['quote_id']}/edit")
            ->with('success', "Order {$order['order_number']} was returned to quotes. Quote " . ($quote['po_number'] ?? '') . ' can be edited again.' . $boxMsg);
    }

    /** Glass of a quote already cut, in a rack or delivered: ["GL-000123 (2 cut)", ...]. Empty when nothing was cut. */
    public static function cutGlass(int $quoteId): array
    {
        $db    = \Config\Database::connect();
        $lines = (new QuoteItemModel())->where('quote_id', $quoteId)->findAll();
        if (! $lines) {
            return [];
        }
        $ids  = array_map('intval', array_column($lines, 'id'));
        $held = [];
        foreach (['rack_pieces', 'delivered_pieces'] as $t) {
            if ($db->tableExists($t)) {
                foreach ($db->table($t)->select('item_id')->whereIn('item_id', $ids)->get()->getResultArray() as $r) {
                    $held[(int) $r['item_id']] = true;
                }
            }
        }
        $out = [];
        foreach ($lines as $l) {
            $n = max(count(QuoteItemModel::cutUnits($l)), (int) ($l['cut_qty'] ?? 0));
            if ($n > 0 || isset($held[(int) $l['id']])) {
                $out[] = $l['uid'] . ($n > 0 ? " ({$n} cut)" : ' (in a rack)');
            }
        }

        return $out;
    }

    /**
     * The order's glass left these boxes: their cutting plans not cut yet have to be made again. A box left with no glass
     * (and nothing cut, no remnants) is deleted, as "Delete box" does. Returns the numbers of the boxes deleted.
     */
    private function leaveBoxes(array $boxIds): array
    {
        $db      = \Config\Database::connect();
        $boxes   = new \App\Models\ProductionBoxModel();
        $sheets  = new \App\Models\BoxSheetModel();
        $deleted = [];
        foreach ($boxIds as $boxId) {
            $box = $boxes->find($boxId);
            if (! $box) {
                continue;
            }
            $sheets->where('box_id', $boxId)->where('cut_at', null)->delete();
            $left = $db->table('quote_items')->where('box_id', $boxId)->countAllResults();
            $kept = $sheets->where('box_id', $boxId)->countAllResults()
                + ($db->tableExists('remnants') && $db->fieldExists('box_id', 'remnants') ? $db->table('remnants')->where('box_id', $boxId)->countAllResults() : 0);
            if (! $left && ! $kept && in_array($box['status'], ['open', 'closed'], true)) {
                $boxes->delete($boxId);
                $deleted[] = $box['box_number'];
            } else {
                $boxes->update($boxId, ['sent_at' => null, 'sheets_html' => null]);
            }
        }

        return $deleted;
    }

    /** The order's quote, or 404 when it is missing or belongs to another client than the signed-in dealer's. */
    private function quoteOf(array $order): array
    {
        $quote = (new QuoteModel())->find($order['quote_id']);
        if (! $quote || $this->notDealersClient($quote['client_id'])) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $quote;
    }

    private function canEdit(): bool
    {
        return session('user_role') !== 'dealer';
    }

    private function json(array $payload, int $status = 200)
    {
        return $this->response->setStatusCode($status)->setJSON($payload + ['csrf' => ['name' => csrf_token(), 'hash' => csrf_hash()]]);
    }
}
