<?php

namespace App\Controllers;

use App\Libraries\Mailer;
use App\Models\SupplierModel;
use App\Models\SupplierOrderModel;
use App\Models\SupplierProductModel;
use CodeIgniter\Exceptions\PageNotFoundException;

/**
 * Proveedores: suppliers, their products, and purchase orders (SPO-0001…) emailed to them with attached files.
 */
class Suppliers extends BaseController
{
    private SupplierModel $suppliers;
    private SupplierProductModel $products;
    private SupplierOrderModel $orders;

    public function __construct()
    {
        $this->suppliers = new SupplierModel();
        $this->products  = new SupplierProductModel();
        $this->orders    = new SupplierOrderModel();
    }

    public function index()
    {
        $suppliers = $this->suppliers->orderBy('name')->findAll();
        $counts    = array_column(\Config\Database::connect()->query(
            'SELECT supplier_id, COUNT(*) n FROM supplier_products GROUP BY supplier_id'
        )->getResultArray(), 'n', 'supplier_id');

        // Active products per active supplier, for the purchase order form.
        $catalog = [];
        foreach ($suppliers as $s) {
            if (! $s['is_active']) {
                continue;
            }
            $catalog[] = [
                'id' => (int) $s['id'], 'name' => $s['name'], 'email' => $s['email'],
                'products' => array_map(static fn ($p) => [
                    'id' => (int) $p['id'], 'name' => $p['name'], 'sku' => (string) $p['sku'], 'our_code' => (string) $p['our_code'], 'unit' => $p['unit'], 'price' => (float) $p['price'],
                ], $this->products->where(['supplier_id' => $s['id'], 'is_active' => 1])->orderBy('name')->findAll()),
            ];
        }

        return view('suppliers/index', [
            'active'    => 'suppliers',
            'title'     => 'Proveedores',
            'tab'       => $this->request->getGet('tab') === 'orders' ? 'orders' : 'suppliers',
            'suppliers' => $suppliers,
            'counts'    => $counts,
            'catalog'   => $catalog,
            'ourCodes'  => $this->ourCodes(),
            'orders'    => $this->orders->listAll(),
            'mailOrder' => (int) $this->request->getGet('mail'),
        ]);
    }

    // ---------------------------------------------------------------- suppliers

    public function create()
    {
        if (! $this->validate($this->rules())) {
            return redirect()->to('/suppliers')->withInput()->with('errors', $this->validator->getErrors());
        }
        $data = $this->payload();
        if ($this->suppliers->where('name', $data['name'])->first()) {
            return redirect()->to('/suppliers')->withInput()->with('errors', ['A supplier with this name already exists.']);
        }
        $this->suppliers->insert($data);

        return redirect()->to('/suppliers')->with('success', 'Supplier added. Add the products you buy from them with the products button.');
    }

    public function update(int $id)
    {
        $this->suppliers->find($id) ?? throw PageNotFoundException::forPageNotFound();

        if (! $this->validate($this->rules())) {
            return redirect()->to('/suppliers')->withInput()->with('errors', $this->validator->getErrors());
        }
        $data = $this->payload();
        if ($this->suppliers->where('name', $data['name'])->where('id !=', $id)->first()) {
            return redirect()->to('/suppliers')->withInput()->with('errors', ['A supplier with this name already exists.']);
        }
        $this->suppliers->update($id, $data);

        return redirect()->to('/suppliers')->with('success', 'Supplier updated.');
    }

    public function delete(int $id)
    {
        if ($this->orders->where('supplier_id', $id)->countAllResults() > 0) {
            return redirect()->to('/suppliers')->with('errors', ['This supplier has purchase orders and cannot be deleted. Mark it as inactive instead.']);
        }
        $this->products->where('supplier_id', $id)->delete();
        $this->suppliers->delete($id);

        return redirect()->to('/suppliers')->with('success', 'Supplier deleted.');
    }

    // ---------------------------------------------------------------- products

    /** Our codes to pick from in the products modal: every Product Code and Glass Sheet Code, with what it is. */
    private function ourCodes(): array
    {
        $db  = \Config\Database::connect();
        $num = static fn ($n) => rtrim(rtrim(number_format((float) $n, 3, '.', ''), '0'), '.');
        $out = [];
        foreach ($db->table('products')->select('code, name')->where('code !=', '')->orderBy('code')->get()->getResultArray() as $p) {
            $out[] = ['code' => $p['code'], 'label' => 'Product: ' . $p['name']];
        }
        $sheets = $db->table('glass_sheets s')
            ->select('s.code, s.width, s.height, g.thickness, g.laminate, g.interior_glass, g.exterior_tint, g.category, g.glass_type')
            ->join('glass g', 'g.id = s.glass_id')
            ->where('s.code IS NOT NULL', null, false)->where('s.code !=', '')->orderBy('s.code')->get()->getResultArray();
        foreach ($sheets as $s) {
            $out[] = ['code' => $s['code'], 'label' => 'Glass Sheet: ' . \App\Models\GlassModel::label($s) . ' · ' . $num($s['width']) . '" × ' . $num($s['height']) . '"'];
        }

        return $out;
    }

    /** JSON: every product of the supplier (active and inactive), for the products modal. */
    public function products(int $id)
    {
        $s = $this->suppliers->find($id) ?? throw PageNotFoundException::forPageNotFound();

        return $this->response->setJSON([
            'supplier' => ['id' => (int) $s['id'], 'name' => $s['name']],
            'rows'     => array_map(static fn ($p) => [
                'id' => (int) $p['id'], 'name' => $p['name'], 'sku' => (string) $p['sku'], 'our_code' => (string) $p['our_code'], 'unit' => $p['unit'],
                'price' => (float) $p['price'], 'active' => (int) $p['is_active'],
            ], $this->products->where('supplier_id', $id)->orderBy('name')->findAll()),
        ]);
    }

    /** Saves the whole product list: rows with an id are updated, without one are added, missing ones are removed. */
    public function saveProducts(int $id)
    {
        $this->suppliers->find($id) ?? throw PageNotFoundException::forPageNotFound();

        $rows   = $this->request->getPost('products');
        $rows   = is_array($rows) ? array_values($rows) : [];
        $clean  = [];
        $names  = [];
        $skus   = [];
        foreach ($rows as $r) {
            $name = trim((string) ($r['name'] ?? ''));
            if ($name === '') {
                continue;   // empty rows are ignored
            }
            $price = trim((string) ($r['price'] ?? '0'));
            $unit  = (string) ($r['unit'] ?? 'ea');
            if (mb_strlen($name) > 160 || mb_strlen(trim((string) ($r['sku'] ?? ''))) > 60 || mb_strlen(trim((string) ($r['our_code'] ?? ''))) > 60) {
                return redirect()->to('/suppliers')->with('errors', ["\"{$name}\": the name (160) or a code (60) is too long."]);
            }
            if ($price === '') {
                $price = '0';
            }
            if (! is_numeric($price) || (float) $price < 0 || (float) $price > 9999999) {
                return redirect()->to('/suppliers')->with('errors', ["\"{$name}\": the price must be a number of 0 or more."]);
            }
            if (! isset(SupplierProductModel::UNITS[$unit])) {
                $unit = 'ea';
            }
            $key = mb_strtolower($name);
            if (isset($names[$key])) {
                return redirect()->to('/suppliers')->with('errors', ["\"{$name}\" is in the list twice."]);
            }
            $names[$key] = true;
            // The supplier's code cannot repeat within the same supplier.
            $sku = mb_strtolower(trim((string) ($r['sku'] ?? '')));
            if ($sku !== '') {
                if (isset($skus[$sku])) {
                    return redirect()->to('/suppliers')->with('errors', ['The supplier code ' . trim((string) $r['sku']) . " is used by \"{$skus[$sku]}\" and \"{$name}\". Codes cannot repeat."]);
                }
                $skus[$sku] = $name;
            }
            $clean[] = [
                'id'          => ctype_digit((string) ($r['id'] ?? '')) ? (int) $r['id'] : null,
                'supplier_id' => $id,
                'name'        => $name,
                'sku'         => trim((string) ($r['sku'] ?? '')) ?: null,
                'our_code'    => trim((string) ($r['our_code'] ?? '')) ?: null,
                'unit'        => $unit,
                'price'       => round((float) $price, 2),
                'is_active'   => ! empty($r['active']) ? 1 : 0,
            ];
        }

        // Our code is written the way the Product / Glass Sheet has it (matching ignores case and spaces).
        $known = [];
        foreach ($this->ourCodes() as $c) {
            $known[mb_strtolower(trim($c['code']))] ??= trim($c['code']);
        }
        foreach ($clean as &$p) {
            if ($p['our_code'] !== null) {
                $p['our_code'] = $known[mb_strtolower($p['our_code'])] ?? $p['our_code'];
            }
        }
        unset($p);

        $db = \Config\Database::connect();
        $db->transStart();
        $keep = [];
        foreach ($clean as $p) {
            $pid = $p['id'];
            unset($p['id']);
            if ($pid && $this->products->where(['id' => $pid, 'supplier_id' => $id])->first()) {
                $this->products->update($pid, $p);
                $keep[] = $pid;
            } else {
                $keep[] = (int) $this->products->insert($p);
            }
        }
        $gone = $this->products->where('supplier_id', $id);
        if ($keep) {
            $gone->whereNotIn('id', $keep);
        }
        $goneIds = array_column($gone->findAll(), 'id');
        if ($goneIds) {
            // Purchase orders keep their own copy of the line; just unlink it.
            $db->table('supplier_order_items')->whereIn('product_id', $goneIds)->update(['product_id' => null]);
            $this->products->delete($goneIds);
        }
        $db->transComplete();

        return redirect()->to('/suppliers')->with('success', 'Products saved (' . count($clean) . ').');
    }

    // ---------------------------------------------------------------- purchase orders

    /** JSON: one purchase order, for the edit form. */
    public function order(int $id)
    {
        $o = $this->orders->find($id) ?? throw PageNotFoundException::forPageNotFound();

        return $this->response->setJSON([
            'id' => (int) $o['id'], 'po_number' => $o['po_number'], 'supplier_id' => (int) $o['supplier_id'],
            'status' => $o['status'], 'notes' => (string) $o['notes'], 'received_at' => $o['received_at'] ?? null,
            'items' => array_map(static fn ($i) => [
                'id' => (int) $i['id'],
                'product_id' => $i['product_id'] !== null ? (int) $i['product_id'] : null, 'name' => $i['name'],
                'sku' => (string) $i['sku'], 'our_code' => (string) ($i['our_code'] ?? ''), 'unit' => $i['unit'], 'quantity' => (float) $i['quantity'], 'price' => (float) $i['price'],
            ], $this->orders->items($id)),
            'files' => array_map(static fn ($f) => [
                'id' => (int) $f['id'], 'name' => $f['name'], 'size' => (int) $f['size'], 'url' => site_url('suppliers/orders/files/' . $f['id']),
            ], $this->orders->files($id)),
        ]);
    }

    public function createOrder()
    {
        return $this->saveOrder(null);
    }

    public function updateOrder(int $id)
    {
        $this->orders->find($id) ?? throw PageNotFoundException::forPageNotFound();

        return $this->saveOrder($id);
    }

    private function saveOrder(?int $id)
    {
        $back       = redirect()->to('/suppliers?tab=orders');
        $supplierId = (int) $this->request->getPost('supplier_id');
        $supplier   = $this->suppliers->find($supplierId);
        if (! $supplier) {
            return $back->with('errors', ['Choose a supplier.']);
        }
        if ($id === null && ! $supplier['is_active']) {
            return $back->with('errors', ['This supplier is inactive.']);
        }

        // Lines: only products of this supplier, with a quantity above 0.
        $lines = [];
        foreach ((array) $this->request->getPost('items') as $r) {
            $pid = (int) ($r['product_id'] ?? 0);
            if (! $pid) {
                continue;
            }
            $qty   = (string) ($r['quantity'] ?? '');
            $price = trim((string) ($r['price'] ?? '')) === '' ? '0' : (string) $r['price'];
            if (! is_numeric($qty) || (float) $qty <= 0 || (float) $qty > 9999999) {
                return $back->with('errors', ['Every line needs a quantity above 0.']);
            }
            if (! is_numeric($price) || (float) $price < 0 || (float) $price > 9999999) {
                return $back->with('errors', ['Every price must be a number of 0 or more.']);
            }
            $p = $this->products->where(['id' => $pid, 'supplier_id' => $supplierId])->first();
            if (! $p) {
                return $back->with('errors', ['A product in the order does not belong to ' . $supplier['name'] . '.']);
            }
            $lines[] = [
                'product_id' => $pid, 'name' => $p['name'], 'sku' => $p['sku'], 'our_code' => $p['our_code'], 'unit' => $p['unit'],
                'quantity' => round((float) $qty, 2), 'price' => round((float) $price, 2),
            ];
        }
        if (! $lines) {
            return $back->with('errors', ['Add at least one product to the order.']);
        }
        $notes = trim((string) $this->request->getPost('notes'));
        if (mb_strlen($notes) > 2000) {
            return $back->with('errors', ['Notes can have up to 2000 characters.']);
        }

        // Files: check them all before saving anything.
        $removeIds = array_map('intval', (array) $this->request->getPost('remove_files'));
        $existing  = $id ? count(array_filter($this->orders->files($id), static fn ($f) => ! in_array((int) $f['id'], $removeIds, true))) : 0;
        [$uploads, $fileError] = $this->checkUploads($existing);
        if ($fileError !== null) {
            return $back->with('errors', [$fileError]);
        }

        $total = array_sum(array_map(static fn ($l) => $l['quantity'] * $l['price'], $lines));
        $db    = \Config\Database::connect();
        $db->transStart();
        if ($id === null) {
            $id = (int) $this->orders->insert([
                'po_number'   => $this->orders->nextNumber(),
                'supplier_id' => $supplierId,
                'status'      => 'open',
                'notes'       => $notes ?: null,
                'total'       => round($total, 2),
                'created_by'  => (int) session('user_id') ?: null,
            ]);
            $isNew = true;
        } else {
            $this->orders->update($id, ['supplier_id' => $supplierId, 'notes' => $notes ?: null, 'total' => round($total, 2)]);
            $db->table('supplier_order_items')->where('order_id', $id)->delete();
            $isNew = false;
        }
        foreach ($lines as $l) {
            $db->table('supplier_order_items')->insert($l + ['order_id' => $id]);
        }
        $this->removeFiles($id, $removeIds);
        $this->storeFiles($id, $uploads);
        $db->transComplete();

        $po  = $this->orders->find($id)['po_number'];
        $msg = $isNew ? "Purchase order {$po} created." : "Purchase order {$po} saved.";

        // "Save & email": come back with the email form open for this order.
        if ($this->request->getPost('then') === 'email' && Mailer::configured()) {
            return redirect()->to('/suppliers?tab=orders&mail=' . $id)->with('success', $msg);
        }

        return $back->with('success', $msg);
    }

    /** JSON for the "Mark as received" confirmation: the lines, and the Glass Sheets / Products whose Code matches each line's code. */
    public function receiveCheck(int $id)
    {
        $o = $this->orders->find($id) ?? throw PageNotFoundException::forPageNotFound();

        return $this->response->setJSON([
            'id' => (int) $o['id'], 'po_number' => $o['po_number'], 'status' => $o['status'],
            'lines' => array_map(fn ($i) => [
                'id' => (int) $i['id'], 'name' => $i['name'], 'sku' => (string) $i['sku'], 'our_code' => trim((string) ($i['our_code'] ?: $i['product_our_code'])),
                'unit' => $i['unit'], 'quantity' => (float) $i['quantity'],
                'targets' => array_values(array_map(static fn ($t) => [
                    'key' => $t['key'], 'kind' => $t['kind'], 'label' => $t['label'], 'stock' => $t['stock'], 'add' => $t['add'], 'unit' => $t['unit'],
                ], $this->stockTargets($id)[(int) $i['id']] ?? [])),
            ], $this->orders->matchItems($id)),
        ]);
    }

    /**
     * Where each line can add its quantity when received: Glass Sheets and Products whose Code equals the line's code
     * (our code, or the supplier's code when there is none).
     * Keyed by line id, then by "s:<sheet id>" / "p:<product id>". Sheets add whole sheets; products add the exact quantity.
     *
     * @return array<int, array<string, array>>
     */
    private function stockTargets(int $orderId): array
    {
        static $cache = [];
        if (isset($cache[$orderId])) {
            return $cache[$orderId];
        }
        $num   = static fn ($n) => rtrim(rtrim(number_format((float) $n, 3, '.', ''), '0'), '.');
        $lines = array_column($this->orders->matchItems($orderId), null, 'id');
        $out   = [];
        foreach ($this->orders->sheetMatches($orderId) as $lineId => $rows) {
            foreach ($rows as $s) {
                $stock = (int) $s['quantity'];
                $add   = (int) round((float) $lines[$lineId]['quantity']);
                // Weighted average cost: (sheets left × saved price + sheets bought × supplier price) / (sheets left + sheets bought).
                // Supplier price = the PO line's unit price, or the supplier product's price when the line has none. No price → keep it.
                $old  = round((float) $s['price'], 2);
                $buy  = (float) $lines[$lineId]['price'] > 0 ? (float) $lines[$lineId]['price'] : (float) ($lines[$lineId]['product_price'] ?? 0);
                $left = max(0, $stock);
                $new  = $buy > 0 && $left + $add > 0 ? round(($left * $old + $add * $buy) / ($left + $add), 2) : null;
                $out[$lineId]['s:' . $s['id']] = [
                    'key' => 's:' . $s['id'], 'kind' => 'sheet', 'table' => 'glass_sheets', 'id' => (int) $s['id'],
                    'stock' => $stock, 'add' => $add, 'unit' => 'sheets', 'old_price' => $old, 'new_price' => $new, 'buy_price' => $buy,
                    'label' => 'Glass Sheet: ' . \App\Models\GlassModel::label($s) . ' · ' . $num($s['width']) . '" × ' . $num($s['height']) . '"' . ($s['supplier'] !== '' ? ' · ' . $s['supplier'] : '')
                        . ($new !== null && $add > 0 ? ' · price $' . number_format($old, 2) . ' → $' . number_format($new, 2) : ''),
                ];
            }
        }
        foreach ($this->orders->productMatches($orderId) as $lineId => $rows) {
            foreach ($rows as $p) {
                $out[$lineId]['p:' . $p['id']] = [
                    'key' => 'p:' . $p['id'], 'kind' => 'product', 'table' => 'products', 'id' => (int) $p['id'],
                    'stock' => (float) $p['quantity'], 'add' => round((float) $lines[$lineId]['quantity'], 2), 'unit' => (string) $p['unit'],
                    'label' => 'Product: ' . $p['name'] . ((int) $p['is_active'] === 1 ? '' : ' (inactive)'),
                ];
            }
        }

        return $cache[$orderId] = $out;
    }

    public function receive(int $id)
    {
        $o    = $this->orders->find($id) ?? throw PageNotFoundException::forPageNotFound();
        $back = redirect()->to('/suppliers?tab=orders');
        if ($o['status'] === 'received') {
            return $back->with('errors', ["Purchase order {$o['po_number']} was already received."]);
        }

        $targets = $this->stockTargets($id);
        $lines   = array_column($this->orders->matchItems($id), null, 'id');
        $adds    = [];
        foreach ((array) $this->request->getPost('add') as $lineId => $key) {
            $lineId = (int) $lineId;
            $key    = (string) $key;
            if ($key === '' || ! isset($lines[$lineId])) {
                continue;
            }
            $t = $targets[$lineId][$key] ?? null;
            if (! $t) {
                return $back->with('errors', ['A line no longer matches that Glass Sheet or Product code. Nothing was changed; try again.']);
            }
            if ($t['add'] > 0) {
                $adds[] = $t + ['code' => SupplierOrderModel::matchCode($lines[$lineId])];
            }
        }

        $db = \Config\Database::connect();
        $db->transStart();
        $prices = [];
        foreach ($adds as $a) {
            $q = $db->table($a['table'])->set('quantity', 'quantity + ' . ($a['kind'] === 'sheet' ? (int) $a['add'] : (float) $a['add']), false)
                ->set('updated_at', date('Y-m-d H:i:s'))->where('id', $a['id']);
            if ($a['kind'] === 'sheet' && ($a['new_price'] ?? null) !== null) {
                // Recomputed from the stock in the database right now (before this add), in case it changed since the page was opened.
                $cur = $db->table('glass_sheets')->select('quantity, price')->where('id', $a['id'])->get()->getRowArray();
                if ($cur) {
                    $left = max(0, (int) $cur['quantity']);
                    $old  = round((float) $cur['price'], 2);
                    $buy  = $a['buy_price'];
                    $new  = round(($left * $old + $a['add'] * $buy) / ($left + $a['add']), 2);
                    $q->set('price', $new);
                    $prices[] = "{$a['code']} $" . number_format($old, 2) . ' → $' . number_format($new, 2);
                }
            }
            $q->update();
        }
        $this->orders->update($id, ['status' => 'received', 'received_at' => date('Y-m-d H:i:s'), 'received_by' => (int) session('user_id') ?: null]);
        $db->transComplete();

        if (! $db->transStatus()) {
            return $back->with('errors', ['The order could not be marked as received. Please try again.']);
        }

        $msg  = "Purchase order {$o['po_number']} received.";
        $list = static fn (string $kind) => implode(', ', array_map(static fn ($a) => rtrim(rtrim(number_format((float) $a['add'], 2, '.', ''), '0'), '.') . " × {$a['code']}", array_filter($adds, static fn ($a) => $a['kind'] === $kind)));
        if ($l = $list('sheet')) {
            $msg .= " Added to Glass Sheets stock: {$l}.";
        }
        if ($prices) {
            $msg .= ' Glass Sheet price (weighted average): ' . implode(', ', $prices) . '.';
        }
        if ($l = $list('product')) {
            $msg .= " Added to Products stock: {$l}.";
        }

        return $back->with('success', $msg);
    }

    /** Attach / remove files on an existing order (usually the supplier's documents when the goods are received). */
    public function attachFiles(int $id)
    {
        $o    = $this->orders->find($id) ?? throw PageNotFoundException::forPageNotFound();
        $back = redirect()->to('/suppliers?tab=orders');

        $removeIds = array_map('intval', (array) $this->request->getPost('remove_files'));
        $existing  = count(array_filter($this->orders->files($id), static fn ($f) => ! in_array((int) $f['id'], $removeIds, true)));
        [$uploads, $fileError] = $this->checkUploads($existing);
        if ($fileError !== null) {
            return $back->with('errors', [$fileError]);
        }
        if (! $uploads && ! $removeIds) {
            return $back->with('errors', ['Choose at least one file to attach.']);
        }

        $db = \Config\Database::connect();
        $db->transStart();
        $this->removeFiles($id, $removeIds);
        $this->storeFiles($id, $uploads);
        $db->transComplete();

        $parts = [];
        if ($uploads) {
            $parts[] = count($uploads) . ' file' . (count($uploads) > 1 ? 's' : '') . ' attached';
        }
        if ($removeIds) {
            $parts[] = count($removeIds) . ' removed';
        }

        return $back->with('success', "Purchase order {$o['po_number']}: " . implode(', ', $parts) . '.');
    }

    /**
     * Checks the posted files[] before anything is saved.
     *
     * @return array{0:list<\CodeIgniter\HTTP\Files\UploadedFile>,1:?string} [valid uploads, error message]
     */
    private function checkUploads(int $existing): array
    {
        $uploads = [];
        foreach ($this->request->getFileMultiple('files') ?? [] as $f) {
            if ($f->getError() === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            if (! $f->isValid()) {
                return [[], '"' . $f->getClientName() . '" could not be uploaded: ' . $f->getErrorString()];
            }
            $ext = strtolower($f->getClientExtension());
            if (! in_array($ext, SupplierOrderModel::FILE_TYPES, true)) {
                return [[], '"' . $f->getClientName() . '": this file type is not allowed. Allowed: ' . implode(', ', SupplierOrderModel::FILE_TYPES) . '.'];
            }
            if ($f->getSize() > SupplierOrderModel::FILE_MAX_MB * 1048576) {
                return [[], '"' . $f->getClientName() . '" is larger than ' . SupplierOrderModel::FILE_MAX_MB . ' MB.'];
            }
            $uploads[] = $f;
        }
        if ($existing + count($uploads) > SupplierOrderModel::FILES_MAX) {
            return [[], 'An order can have up to ' . SupplierOrderModel::FILES_MAX . ' files.'];
        }

        return [$uploads, null];
    }

    private function removeFiles(int $orderId, array $ids): void
    {
        if (! $ids) {
            return;
        }
        $db = \Config\Database::connect();
        foreach ($db->table('supplier_order_files')->where('order_id', $orderId)->whereIn('id', $ids)->get()->getResultArray() as $f) {
            @unlink(SupplierOrderModel::fileDir() . $f['stored_name']);
        }
        $db->table('supplier_order_files')->where('order_id', $orderId)->whereIn('id', $ids)->delete();
    }

    private function storeFiles(int $orderId, array $uploads): void
    {
        if (! $uploads) {
            return;
        }
        $db  = \Config\Database::connect();
        $dir = SupplierOrderModel::fileDir();
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        foreach ($uploads as $f) {
            $stored = $orderId . '-' . bin2hex(random_bytes(8)) . '.' . strtolower($f->getClientExtension());
            $mime   = $f->getMimeType() ?: 'application/octet-stream';
            $size   = $f->getSize();
            $f->move($dir, $stored);
            $db->table('supplier_order_files')->insert([
                'order_id' => $orderId, 'name' => mb_substr($f->getClientName(), 0, 200), 'stored_name' => $stored,
                'mime' => $mime, 'size' => $size, 'created_at' => date('Y-m-d H:i:s'),
            ]);
        }
    }

    public function deleteOrder(int $id)
    {
        $o  = $this->orders->find($id) ?? throw PageNotFoundException::forPageNotFound();
        $db = \Config\Database::connect();
        foreach ($this->orders->files($id) as $f) {
            @unlink(SupplierOrderModel::fileDir() . $f['stored_name']);
        }
        $db->table('supplier_order_files')->where('order_id', $id)->delete();
        $db->table('supplier_order_items')->where('order_id', $id)->delete();
        $this->orders->delete($id);

        return redirect()->to('/suppliers?tab=orders')->with('success', "Purchase order {$o['po_number']} deleted.");
    }

    /** Emails the purchase order to the supplier, with its files attached. */
    public function emailOrder(int $id)
    {
        $o    = $this->orders->find($id) ?? throw PageNotFoundException::forPageNotFound();
        $back = redirect()->to('/suppliers?tab=orders');
        if (! Mailer::configured()) {
            return $back->with('errors', ['Email is not configured. Set it up in Settings → Email.']);
        }

        $p       = $this->request->getPost();
        $to      = trim((string) ($p['mail_to'] ?? ''));
        $cc      = trim((string) ($p['mail_cc'] ?? ''));
        $subject = trim((string) ($p['mail_subject'] ?? ''));
        $errors  = [];
        if (! filter_var($to, FILTER_VALIDATE_EMAIL)) { $errors[] = 'Enter a valid recipient email.'; }
        if ($cc !== '' && ! filter_var($cc, FILTER_VALIDATE_EMAIL)) { $errors[] = 'Enter a valid CC email, or leave it empty.'; }
        if ($subject === '' || mb_strlen($subject) > 200) { $errors[] = 'Enter a subject (200 characters max).'; }
        if ($errors) {
            return $back->with('errors', $errors);
        }

        $attachments = [];
        foreach ($this->orders->files($id) as $f) {
            $path = SupplierOrderModel::fileDir() . $f['stored_name'];
            if (is_file($path)) {
                $attachments[] = ['content' => (string) file_get_contents($path), 'name' => $f['name'], 'mime' => $f['mime']];
            }
        }

        $res = (new Mailer())->send([
            'to' => $to, 'cc' => $cc, 'subject' => $subject, 'view' => 'emails/supplier_order',
            'data' => [
                'message'  => trim((string) ($p['mail_message'] ?? '')),
                'order'    => $o,
                'supplier' => $this->suppliers->find($o['supplier_id']),
                'items'    => $this->orders->items($id),
                'files'    => $this->orders->files($id),
            ],
            'attachments' => $attachments,
        ]);
        if (! $res['ok']) {
            return $back->with('errors', ['The email could not be sent: ' . $res['error']]);
        }

        // Sending does not change the status (Open until received); it only records when and to whom.
        $this->orders->update($id, ['sent_at' => date('Y-m-d H:i:s'), 'sent_to' => mb_substr($to . ($cc ? ", {$cc}" : ''), 0, 400)]);

        return $back->with('success', "Purchase order {$o['po_number']} sent to {$to}" . ($attachments ? ' with ' . count($attachments) . ' file' . (count($attachments) > 1 ? 's' : '') : '') . '.');
    }

    /** Printable purchase order. */
    public function printOrder(int $id)
    {
        $o = $this->orders->find($id) ?? throw PageNotFoundException::forPageNotFound();

        return view('suppliers/print_order', [
            'title'    => 'Purchase order ' . $o['po_number'],
            'order'    => $o,
            'supplier' => $this->suppliers->find($o['supplier_id']),
            'items'    => $this->orders->items($id),
            'files'    => $this->orders->files($id),
        ]);
    }

    /** Downloads an attached file. */
    public function file(int $id)
    {
        $f = \Config\Database::connect()->table('supplier_order_files')->where('id', $id)->get()->getRowArray()
            ?? throw PageNotFoundException::forPageNotFound();
        $path = SupplierOrderModel::fileDir() . $f['stored_name'];
        if (! is_file($path)) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $this->response->download($path, null)->setFileName($f['name']);
    }

    private function rules(): array
    {
        return [
            'name'         => 'required|max_length[120]',
            'contact_name' => 'permit_empty|max_length[120]',
            'email'        => 'required|valid_email|max_length[190]',
            'cc_email'     => 'permit_empty|valid_email|max_length[190]',
            'phone'        => 'permit_empty|max_length[40]',
            'address'      => 'permit_empty|max_length[255]',
            'notes'        => 'permit_empty|max_length[1000]',
        ];
    }

    private function payload(): array
    {
        $p     = $this->request->getPost();
        $clean = static fn (string $k) => trim((string) ($p[$k] ?? '')) ?: null;

        return [
            'name'         => trim((string) $p['name']),
            'contact_name' => $clean('contact_name'),
            'email'        => strtolower(trim((string) $p['email'])),
            'cc_email'     => $clean('cc_email') ? strtolower($clean('cc_email')) : null,
            'phone'        => $clean('phone'),
            'address'      => $clean('address'),
            'notes'        => $clean('notes'),
            'is_active'    => isset($p['is_active']) ? 1 : 0,
        ];
    }
}
