<?php

namespace App\Controllers;

use App\Libraries\QuickBooks;
use App\Models\ClientModel;
use App\Models\OrderModel;
use App\Models\QuoteModel;
use CodeIgniter\Exceptions\PageNotFoundException;

/**
 * Contabilidad: orders sent to QuickBooks Online as invoices (one way), and CSV files in the formats the
 * QuickBooks Online import accepts. The connection itself is set up in Settings → QuickBooks.
 */
class Accounting extends BaseController
{
    private QuickBooks $qbo;

    public function __construct()
    {
        $this->qbo = new QuickBooks();
    }

    public function index()
    {
        $db = \Config\Database::connect();
        if (! $db->tableExists('qbo_links')) {
            service('migrations')->latest();   // first visit after installing: create the table
        }

        $orders = session('user_role') === 'dealer' ? [] : (new OrderModel())->listing();
        $ready  = QuickBooks::readyQuotes(array_column($orders, 'quote_id'));
        $links  = [];
        if ($this->qbo->realm() !== '') {
            foreach ($db->table('qbo_links')->where(['entity' => 'order', 'realm_id' => $this->qbo->realm()])->get()->getResultArray() as $l) {
                $links[(int) $l['local_id']] = $l;
            }
        }

        // Preview of the file to export: the same rows the CSV will have.
        [$from, $to] = $this->range();
        $type    = $this->request->getGet('type');
        $all     = (bool) $this->request->getGet('all');
        $orderId = $this->orderId();
        $preview = null;
        if (session('user_role') !== 'dealer' && in_array($type, ['invoices', 'customers'], true)) {
            $preview = $type === 'invoices' ? $this->invoicesData($from, $to, $orderId) : $this->customersData($from, $to, $all);
        }

        return view('accounting/index', [
            'active'   => 'accounting',
            'title'    => 'Contabilidad',
            'qbo'      => $this->qbo,
            'isAdmin'  => session('user_role') === 'admin',
            'orders'   => $orders,
            'links'    => $links,
            'ready'    => $ready,
            'readyOnly' => $this->qbo->readyOnly(),
            'from'     => $from,
            'to'       => $to,
            'type'     => in_array($type, ['invoices', 'customers'], true) ? $type : 'invoices',
            'all'      => $all,
            'orderId'  => $orderId,
            'preview'  => $preview,
        ]);
    }

    public function saveKeys()
    {
        if (session('user_role') !== 'admin') {
            return redirect()->to('/settings#quickbooks')->with('errors', ['Only admins can change the QuickBooks keys.']);
        }
        $p        = $this->request->getPost();
        if (($p['form'] ?? '') === 'options') {   // Invoicing rules (its own form in the same tab)
            $this->qbo->setReadyOnly(! empty($p['qbo_ready_only']));

            return redirect()->to('/settings#quickbooks')->with('success', 'QuickBooks invoicing rules saved.');
        }
        $clientId = trim((string) ($p['qbo_client_id'] ?? ''));
        $secret   = trim((string) ($p['qbo_client_secret'] ?? ''));
        $item     = trim((string) ($p['qbo_item_name'] ?? ''));
        $errors   = [];
        if ($clientId === '' || strlen($clientId) > 120) {
            $errors[] = 'Enter the Client ID of your Intuit app.';
        }
        if ($secret === '' && ! $this->qbo->hasKeys()) {
            $errors[] = 'Enter the Client Secret of your Intuit app.';
        }
        if (strlen($secret) > 120 || mb_strlen($item) > 100) {
            $errors[] = 'One of the values is too long.';
        }
        if ($errors) {
            return redirect()->to('/settings#quickbooks')->withInput()->with('errors', $errors);
        }
        $this->qbo->saveKeys($clientId, $secret, (string) ($p['qbo_env'] ?? 'sandbox'), $item ?: QuickBooks::DEFAULT_ITEM);

        return redirect()->to('/settings#quickbooks')->with('success', 'QuickBooks keys saved.');
    }

    public function connect()
    {
        if (session('user_role') !== 'admin' || ! $this->qbo->hasKeys()) {
            return redirect()->to('/settings#quickbooks')->with('errors', ['Save the Client ID and Client Secret first (admins only).']);
        }
        $state = bin2hex(random_bytes(16));
        session()->set('qbo_state', $state);

        return redirect()->to($this->qbo->authorizeUrl($state));
    }

    /** Intuit sends the user back here (Redirect URI) after they authorize the app. */
    public function callback()
    {
        $q     = $this->request->getGet();
        $state = (string) session('qbo_state');
        session()->remove('qbo_state');
        if (! empty($q['error'])) {
            return redirect()->to('/settings#quickbooks')->with('errors', ['QuickBooks did not connect: ' . $q['error']]);
        }
        if ($state === '' || ! hash_equals($state, (string) ($q['state'] ?? '')) || empty($q['code']) || empty($q['realmId'])) {
            return redirect()->to('/settings#quickbooks')->with('errors', ['The QuickBooks answer was not valid. Try connecting again.']);
        }
        try {
            $this->qbo->finishConnect((string) $q['code'], (string) $q['realmId']);
        } catch (\Throwable $e) {
            return redirect()->to('/settings#quickbooks')->with('errors', [$e->getMessage()]);
        }

        return redirect()->to('/settings#quickbooks')->with('success', 'Connected to QuickBooks' . ($this->qbo->companyName() ? ': ' . $this->qbo->companyName() : '') . '.');
    }

    public function disconnect()
    {
        if (session('user_role') !== 'admin') {
            return redirect()->to('/settings#quickbooks')->with('errors', ['Only admins can disconnect QuickBooks.']);
        }
        $this->qbo->disconnect();

        return redirect()->to('/settings#quickbooks')->with('success', 'QuickBooks disconnected.');
    }

    /** Sends one order to QuickBooks as an invoice (or updates the one sent before). */
    public function send(int $id)
    {
        if (session('user_role') === 'dealer') {
            throw PageNotFoundException::forPageNotFound();
        }
        $order = (new OrderModel())->find($id) ?? throw PageNotFoundException::forPageNotFound();
        if (! $this->qbo->connected()) {
            return redirect()->to('/accounting')->with('errors', ['Connect QuickBooks first.']);
        }
        if ($this->qbo->readyOnly() && ! QuickBooks::readyQuotes([(int) $order['quote_id']])) {
            return redirect()->to('/accounting')->with('errors', ["{$order['order_number']} was not sent: not every glass is Ready for delivery yet (Settings → QuickBooks → Active order ready delivery invoice)."]);
        }
        try {
            $r = $this->qbo->sendOrder($order);
        } catch (\Throwable $e) {
            $msg = mb_substr($e->getMessage(), 0, 480);
            $this->qbo->saveLink('order', $id, ['status' => 'error', 'error' => $msg]);

            return redirect()->to('/accounting')->with('errors', ["{$order['order_number']} was not sent: {$msg}"]);
        }
        $this->qbo->saveLink('order', $id, ['qbo_id' => $r['id'], 'doc_number' => $r['doc'], 'status' => 'sent', 'error' => null]);

        return redirect()->to('/accounting')->with('success', "{$order['order_number']} " . ($r['updated'] ? 'updated' : 'sent') . " to QuickBooks as invoice {$r['doc']}.");
    }

    // ---------------------------------------------------------------- CSV for the QuickBooks Online import

    /** Customers CSV (QuickBooks → Sales → Customers → Import): customers with orders in the range, or every active client. */
    public function exportCustomers()
    {
        if (session('user_role') === 'dealer') {
            throw PageNotFoundException::forPageNotFound();
        }
        [$from, $to] = $this->range();
        [$head, $rows] = $this->customersData($from, $to, (bool) $this->request->getGet('all'));

        return $this->csv("quickbooks-customers-{$from}-{$to}.csv", $head, $rows);
    }

    /** @return array{0:list<string>,1:list<list<mixed>>} header and rows of the customers file */
    private function customersData(string $from, string $to, bool $all): array
    {
        $rows = [];
        $add  = static function (array $c, ?array $client) use (&$rows) {
            $name = QuickBooks::displayName($c);
            $rows[mb_strtolower($name)] ??= [
                $name, $c['company'], (string) $c['email'], (string) ($client['phone'] ?? $c['phone']), (string) ($client['mobile'] ?? ''),
                (string) ($client['address'] ?? ($c['lines'][0] ?? '')), (string) ($client['city'] ?? ''), (string) ($client['state'] ?? ''), (string) ($client['zip'] ?? ''),
                'USA', (string) $c['taxId'], (string) ($client['payment_terms'] ?? ''), $c['exempt'] ? 'Tax exempt' : '',
            ];
        };
        if ($all) {
            foreach ((new ClientModel())->where('is_active', 1)->orderBy('name')->findAll() as $client) {
                $add(QuoteModel::customer([], $client), $client);
            }
        } else {
            $clients = [];
            foreach ($this->ordersIn($from, $to) as $o) {
                $cid    = (int) $o['quote']['client_id'];
                $client = $cid ? ($clients[$cid] ??= (new ClientModel())->find($cid)) : null;
                $add(QuoteModel::customer($o['quote'], $client), $client);
            }
        }

        return [['Name', 'Company', 'Email', 'Phone', 'Mobile', 'Street', 'City', 'State', 'ZIP', 'Country', 'Resale No', 'Terms', 'Notes'], self::clean(array_values($rows))];
    }

    /** Invoices CSV (QuickBooks → New → Import data → Invoices): one row per line, orders created in the range (or only the chosen order: ?order=id). */
    public function exportInvoices()
    {
        if (session('user_role') === 'dealer') {
            throw PageNotFoundException::forPageNotFound();
        }
        [$from, $to] = $this->range();
        $orderId = $this->orderId();
        [$head, $rows] = $this->invoicesData($from, $to, $orderId);
        $name = "quickbooks-invoices-{$from}-{$to}.csv";
        if ($orderId) {
            $o    = (new OrderModel())->find($orderId);
            $name = 'quickbooks-invoice-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) ($o['order_number'] ?? $orderId)) . '.csv';
        }

        return $this->csv($name, $head, $rows);
    }

    /** @return array{0:list<string>,1:list<list<mixed>>} header and rows of the invoices file; $orderId: only that order, whatever its date */
    private function invoicesData(string $from, string $to, int $orderId = 0): array
    {
        $item    = $this->qbo->itemName();
        $clients = [];
        $rows    = [];
        foreach ($this->ordersIn($from, $to, ! $orderId && $this->qbo->readyOnly(), $orderId) as $o) {
            $q      = $o['quote'];
            $cid    = (int) $q['client_id'];
            $client = $cid ? ($clients[$cid] ??= (new ClientModel())->find($cid)) : null;
            $date   = strtotime($o['created_at'] ?: 'now');
            $terms  = (string) ($client['payment_terms'] ?? '');
            $due    = preg_match('/^Net (\d+)$/', $terms, $m) ? strtotime("+{$m[1]} days", $date) : $date;
            $memo   = trim('PO ' . $q['po_number'] . ($q['project_name'] ? ' - ' . $q['project_name'] : ''));
            $tax    = (float) $q['tax_amount'] > 0 ? 'Y' : 'N';
            foreach (QuickBooks::invoiceLines($q, $o['items']) as $l) {
                $rows[] = [
                    $o['order_number'], QuickBooks::displayName(QuoteModel::customer($q, $client)), date('m/d/Y', $date), date('m/d/Y', $due),
                    in_array($terms, ['Due on receipt', 'Net 15', 'Net 30', 'Net 60'], true) ? $terms : '', $memo,
                    $l['discount'] ? 'Discount' : $item, $l['desc'], $l['qty'], rtrim(rtrim(number_format($l['rate'], 5, '.', ''), '0'), '.'), number_format($l['amount'], 2, '.', ''), $l['discount'] ? 'N' : $tax,
                ];
            }
        }

        return [['InvoiceNo', 'Customer', 'InvoiceDate', 'DueDate', 'Terms', 'Memo', 'Item(Product/Service)', 'ItemDescription', 'ItemQuantity', 'ItemRate', 'ItemAmount', 'Taxable'], self::clean($rows)];
    }

    /** "·" shows as "Â·" when Excel opens the file: use " - " instead, in every text cell. */
    private static function clean(array $rows): array
    {
        return array_map(static fn ($r) => array_map(static fn ($v) => is_string($v) ? str_replace([' · ', '·'], [' - ', '-'], $v) : $v, $r), $rows);
    }

    /** From / to dates of the export (Y-m-d), this month by default. */
    private function range(): array
    {
        $ok   = static fn ($d) => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;
        $from = $this->request->getGet('from');
        $to   = $this->request->getGet('to');
        $from = $ok($from) ? $from : date('Y-m-01');
        $to   = $ok($to) ? $to : date('Y-m-d');

        return $from <= $to ? [$from, $to] : [$to, $from];
    }

    /** The one order chosen to export (?order=id), 0 = every order in the dates. */
    private function orderId(): int
    {
        $id = $this->request->getGet('order');

        return is_string($id) && ctype_digit($id) ? (int) $id : 0;
    }

    /** Orders created between the dates (not cancelled), each with its quote and lines; $readyOnly: only those with every glass Ready for delivery; $orderId: only that order (dates ignored). */
    private function ordersIn(string $from, string $to, bool $readyOnly = false, int $orderId = 0): array
    {
        $model  = new OrderModel();
        $orders = $orderId
            ? $model->where('id', $orderId)->where('status !=', 'cancelled')->findAll()
            : $model->where('created_at >=', $from . ' 00:00:00')->where('created_at <=', $to . ' 23:59:59')
                ->where('status !=', 'cancelled')->orderBy('id')->findAll();
        $quotes = new QuoteModel();
        $ready  = $readyOnly ? QuickBooks::readyQuotes(array_column($orders, 'quote_id')) : [];
        foreach ($orders as $k => $o) {
            if ($readyOnly && ! isset($ready[(int) $o['quote_id']])) {
                unset($orders[$k]);

                continue;
            }
            $orders[$k]['quote'] = $quotes->find((int) $o['quote_id']);
            $orders[$k]['items'] = QuickBooks::itemsOf((int) $o['quote_id']);
            if (! $orders[$k]['quote'] || ! $orders[$k]['items']) {
                unset($orders[$k]);
            }
        }

        return $orders;
    }

    private function csv(string $name, array $head, array $rows)
    {
        $f = fopen('php://temp', 'r+');
        fputcsv($f, $head);
        foreach ($rows as $r) {
            // A text cell starting with = + - @ would run as a formula in Excel: prefix it with '
            fputcsv($f, array_map(static fn ($v) => is_string($v) && $v !== '' && ! is_numeric($v) && strpbrk($v[0], '=+-@') !== false ? "'" . $v : $v, $r));
        }
        rewind($f);
        $out = stream_get_contents($f);
        fclose($f);

        return $this->response->download($name, $out)->setContentType('text/csv; charset=utf-8');
    }

}
