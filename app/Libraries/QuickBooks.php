<?php

namespace App\Libraries;

use App\Models\ClientModel;
use App\Models\QuoteItemModel;
use App\Models\QuoteModel;
use App\Models\SettingModel;
use CodeIgniter\HTTP\CURLRequest;
use RuntimeException;

/**
 * QuickBooks Online, one way (Glass Trust → QuickBooks): OAuth 2 connection, and sending an order as an Invoice
 * (its customer is created or found first). Keys and tokens live in app_settings; the secret and the tokens encrypted.
 */
class QuickBooks
{
    private const AUTH_URL   = 'https://appcenter.intuit.com/connect/oauth2';
    private const TOKEN_URL  = 'https://oauth.platform.intuit.com/oauth2/v1/tokens/bearer';
    private const REVOKE_URL = 'https://developer.api.intuit.com/v2/oauth2/tokens/revoke';
    private const API        = ['sandbox' => 'https://sandbox-quickbooks.api.intuit.com', 'production' => 'https://quickbooks.api.intuit.com'];
    private const SCOPE      = 'com.intuit.quickbooks.accounting';
    private const MINOR      = 75;

    public const DEFAULT_ITEM = 'Glass';

    private SettingModel $settings;

    public function __construct()
    {
        $this->settings = new SettingModel();
    }

    // ---------------------------------------------------------------- settings

    public function env(): string
    {
        return $this->settings->get('qbo_env') === 'production' ? 'production' : 'sandbox';
    }

    public function clientId(): string
    {
        return (string) $this->settings->get('qbo_client_id', '');
    }

    public function hasKeys(): bool
    {
        return $this->clientId() !== '' && $this->secret('qbo_client_secret') !== '';
    }

    public function connected(): bool
    {
        return $this->realm() !== '' && $this->secret('qbo_refresh_token') !== '';
    }

    public function realm(): string
    {
        return (string) $this->settings->get('qbo_realm_id', '');
    }

    public function companyName(): string
    {
        return (string) $this->settings->get('qbo_company_name', '');
    }

    public function itemName(): string
    {
        return trim((string) $this->settings->get('qbo_item_name', '')) ?: self::DEFAULT_ITEM;
    }

    /** "Active order ready delivery invoice": invoices go to QuickBooks (API or CSV) only once every glass of the order is Ready for delivery. */
    public function readyOnly(): bool
    {
        return $this->settings->get('qbo_ready_only') === '1';
    }

    public function setReadyOnly(bool $on): void
    {
        $this->settings->put('qbo_ready_only', $on ? '1' : '0');
    }

    /**
     * Quotes whose every line is Ready for delivery (or already delivered): [quote_id => true].
     *
     * @param list<int> $quoteIds
     */
    public static function readyQuotes(array $quoteIds): array
    {
        $quoteIds = array_values(array_unique(array_filter(array_map('intval', $quoteIds))));
        if (! $quoteIds) {
            return [];
        }
        $rows = \Config\Database::connect()->table('quote_items')
            ->select("quote_id, COUNT(*) AS n, SUM(CASE WHEN status IN ('ready', 'delivered') THEN 1 ELSE 0 END) AS ok", false)
            ->whereIn('quote_id', $quoteIds)->groupBy('quote_id')->get()->getResultArray();
        $out = [];
        foreach ($rows as $r) {
            if ((int) $r['n'] > 0 && (int) $r['ok'] === (int) $r['n']) {
                $out[(int) $r['quote_id']] = true;
            }
        }

        return $out;
    }

    /** Must match, character by character, a Redirect URI of the app in developer.intuit.com. */
    public static function redirectUri(): string
    {
        return site_url('accounting/callback');
    }

    public function saveKeys(string $clientId, string $secret, string $env, string $item): void
    {
        $changed = $clientId !== $this->clientId() || $env !== $this->env();
        $this->settings->put('qbo_client_id', $clientId);
        if ($secret !== '') {
            $this->settings->put('qbo_client_secret', $this->encrypt($secret));
            $changed = true;
        }
        $this->settings->put('qbo_env', $env === 'production' ? 'production' : 'sandbox');
        if ($item !== $this->itemName()) {
            $this->settings->put('qbo_item_name', $item);
            $this->settings->put('qbo_item_id', '');
        }
        if ($changed) {
            $this->forget();   // other keys or another environment: connect again
        }
    }

    // ---------------------------------------------------------------- OAuth

    public function authorizeUrl(string $state): string
    {
        return self::AUTH_URL . '?' . http_build_query([
            'client_id' => $this->clientId(), 'response_type' => 'code', 'scope' => self::SCOPE,
            'redirect_uri' => self::redirectUri(), 'state' => $state,
        ]);
    }

    /** Exchanges the code Intuit sends back for tokens and remembers the company. */
    public function finishConnect(string $code, string $realmId): void
    {
        $this->storeTokens($this->tokenRequest(['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => self::redirectUri()]));
        $this->settings->put('qbo_realm_id', $realmId);
        $this->settings->put('qbo_item_id', '');

        $info = $this->api('GET', "companyinfo/{$realmId}");
        $this->settings->put('qbo_company_name', (string) ($info['CompanyInfo']['CompanyName'] ?? ''));
    }

    public function disconnect(): void
    {
        $token = $this->secret('qbo_refresh_token');
        if ($token !== '') {
            try {   // best effort: the connection is forgotten here even if Intuit does not answer
                $this->http()->post(self::REVOKE_URL, [
                    'auth' => [$this->clientId(), $this->secret('qbo_client_secret')],
                    'headers' => ['Accept' => 'application/json', 'Content-Type' => 'application/json'],
                    'body' => json_encode(['token' => $token]),
                ]);
            } catch (\Throwable $e) {
            }
        }
        $this->forget();
    }

    private function forget(): void
    {
        foreach (['qbo_realm_id', 'qbo_company_name', 'qbo_access_token', 'qbo_access_expires', 'qbo_refresh_token', 'qbo_item_id'] as $k) {
            $this->settings->put($k, '');
        }
    }

    private function tokenRequest(array $form): array
    {
        $res  = $this->http()->post(self::TOKEN_URL, [
            'auth' => [$this->clientId(), $this->secret('qbo_client_secret')],
            'headers' => ['Accept' => 'application/json'],
            'form_params' => $form,
        ]);
        $body = json_decode((string) $res->getBody(), true) ?: [];
        if ($res->getStatusCode() !== 200 || empty($body['access_token'])) {
            $why = $body['error_description'] ?? $body['error'] ?? ('HTTP ' . $res->getStatusCode());
            if (($body['error'] ?? '') === 'invalid_grant' && $form['grant_type'] === 'refresh_token') {
                $this->forget();
                throw new RuntimeException('The QuickBooks connection expired. Connect again.');
            }
            throw new RuntimeException('QuickBooks did not accept the request: ' . $why);
        }

        return $body;
    }

    private function storeTokens(array $t): void
    {
        $this->settings->put('qbo_access_token', $this->encrypt($t['access_token']));
        $this->settings->put('qbo_access_expires', (string) (time() + (int) ($t['expires_in'] ?? 3600)));
        if (! empty($t['refresh_token'])) {   // Intuit may rotate it: always keep the newest
            $this->settings->put('qbo_refresh_token', $this->encrypt($t['refresh_token']));
        }
    }

    private function accessToken(): string
    {
        if (! $this->connected()) {
            throw new RuntimeException('QuickBooks is not connected.');
        }
        if ((int) $this->settings->get('qbo_access_expires', '0') - 120 < time()) {
            $this->storeTokens($this->tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => $this->secret('qbo_refresh_token')]));
        }

        return $this->secret('qbo_access_token');
    }

    // ---------------------------------------------------------------- API

    private function api(string $method, string $path, ?array $body = null, array $query = []): array
    {
        $url = self::API[$this->env()] . '/v3/company/' . $this->realm() . '/' . $path . '?' . http_build_query($query + ['minorversion' => self::MINOR]);
        $opt = ['headers' => ['Authorization' => 'Bearer ' . $this->accessToken(), 'Accept' => 'application/json']];
        if ($body !== null) {
            $opt['headers']['Content-Type'] = 'application/json';
            $opt['body'] = json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }
        $res  = $this->http()->request($method, $url, $opt);
        $data = json_decode((string) $res->getBody(), true) ?: [];
        if ($res->getStatusCode() >= 400 || isset($data['Fault'])) {
            $err = $data['Fault']['Error'][0] ?? $data['fault']['error'][0] ?? [];
            $msg = trim(($err['Message'] ?? $err['message'] ?? 'HTTP ' . $res->getStatusCode()) . ': ' . ($err['Detail'] ?? $err['detail'] ?? ''), ': ');
            throw new QuickBooksError($msg, (int) ($err['code'] ?? 0));
        }

        return $data;
    }

    /** First row of a QuickBooks query ("select * from Customer where …"), or null. */
    private function queryOne(string $entity, string $where): ?array
    {
        $res = $this->api('GET', 'query', null, ['query' => "select * from {$entity} where {$where} maxresults 1"]);

        return $res['QueryResponse'][$entity][0] ?? null;
    }

    private static function quote(string $s): string
    {
        return "'" . str_replace(['\\', "'"], ['\\\\', "\\'"], $s) . "'";
    }

    // ---------------------------------------------------------------- sending

    /**
     * Sends an order as an Invoice (number = order number). Sent again, the same invoice is updated.
     *
     * @return array{id:string,doc:string,updated:bool}
     */
    public function sendOrder(array $order): array
    {
        $quote  = (new QuoteModel())->find((int) $order['quote_id']) ?? throw new RuntimeException('The order has no quote.');
        $client = $quote['client_id'] ? (new ClientModel())->find((int) $quote['client_id']) : null;
        $lines  = self::itemsOf((int) $quote['id']);
        if (! $lines) {
            throw new RuntimeException('The order has no lines.');
        }

        $taxCode = (float) $quote['tax_amount'] > 0 ? 'TAX' : 'NON';
        $item    = ['value' => $this->itemId()];
        $out     = [];
        foreach (self::invoiceLines($quote, $lines) as $l) {
            $out[] = $l['discount']
                ? ['DetailType' => 'DiscountLineDetail', 'Amount' => -$l['amount'], 'DiscountLineDetail' => ['PercentBased' => false]]
                : $this->salesLine($l['desc'], $l['amount'], $item, $taxCode, $l['qty'], $l['rate']);
        }

        $invoice = [
            'DocNumber'    => $order['order_number'],
            'TxnDate'      => date('Y-m-d', strtotime($order['created_at'] ?: 'now')),
            'CustomerRef'  => ['value' => $this->customerId($quote, $client)],
            'Line'         => $out,
            'PrivateNote'  => 'Glass Trust ' . $order['order_number'] . ' - PO ' . $quote['po_number'],
            'CustomerMemo' => ['value' => mb_substr(trim('PO ' . $quote['po_number'] . ($quote['project_name'] ? ' - ' . $quote['project_name'] : '')), 0, 1000)],
        ];
        $email = $client['email'] ?? $quote['walkin_email'] ?? '';
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $invoice['BillEmail'] = ['Address' => $email];
        }

        $link     = $this->link('order', (int) $order['id']);
        $existing = $link && $link['qbo_id'] ? $this->queryOne('Invoice', 'Id = ' . self::quote($link['qbo_id'])) : null;
        $existing ??= $this->queryOne('Invoice', 'DocNumber = ' . self::quote($order['order_number']));
        if ($existing) {
            $invoice += ['Id' => $existing['Id'], 'SyncToken' => $existing['SyncToken']];
        }
        $saved = $this->api('POST', 'invoice', $invoice)['Invoice'];

        return ['id' => (string) $saved['Id'], 'doc' => (string) ($saved['DocNumber'] ?? $order['order_number']), 'updated' => $existing !== null];
    }

    /**
     * Invoice lines of a quote, shared by the API and the CSV export: one per glass line, then delivery, extra
     * and the discount (negative amount, discount = true). Amount is always Qty × Rate exactly.
     *
     * @return list<array{desc:string,qty:int,rate:float,amount:float,discount:bool}>
     */
    public static function invoiceLines(array $quote, array $items): array
    {
        $num = static fn ($n) => rtrim(rtrim(number_format((float) $n, 3, '.', ''), '0'), '.');
        $out = [];
        foreach ($items as $l) {
            $qty   = max(1, (int) $l['quantity']);
            $total = round((float) $l['line_total'], 2);
            // e.g. "GL-000001 1/8 Ann Clear + 0.090 Clear PVB + 1/8 Ann Clear (25.63 x 71 in)"
            $glass = trim((string) ($l['glass_description'] ?? '')) ?: trim((string) $l['description']) ?: (string) $l['glass_label'];
            $desc  = trim($l['uid'] . ' ' . $glass) . ' (' . $num($l['width']) . ' x ' . $num($l['height']) . ' in)';
            if ($note = QuoteItemModel::replacementNote($l)) {
                $desc .= ' - ' . str_replace(' · ', ' - ', $note);
            }
            $rate = round($total / $qty, 5);
            if (round($rate * $qty, 2) !== $total) {   // QuickBooks wants Amount = Qty × Rate exactly
                [$rate, $desc, $qty] = [$total, $desc . " (qty {$qty})", 1];
            }
            $out[] = ['desc' => $desc, 'qty' => $qty, 'rate' => $rate, 'amount' => $total, 'discount' => false];
        }
        foreach ([['Delivery', $quote['delivery_price']], [$quote['extra_label'] ?: 'Extra', $quote['extra_amount']]] as [$desc, $amount]) {
            if ((float) $amount > 0) {
                $out[] = ['desc' => (string) $desc, 'qty' => 1, 'rate' => round((float) $amount, 2), 'amount' => round((float) $amount, 2), 'discount' => false];
            }
        }
        if ((float) $quote['discount_amount'] > 0) {
            $d     = -round((float) $quote['discount_amount'], 2);
            $out[] = ['desc' => 'Discount' . ((float) $quote['discount_percent'] > 0 ? ' ' . $num($quote['discount_percent']) . '%' : ''), 'qty' => 1, 'rate' => $d, 'amount' => $d, 'discount' => true];
        }

        return $out;
    }

    /** A quote's lines with the description of their glass (for the invoice line text). */
    public static function itemsOf(int $quoteId): array
    {
        return (new QuoteItemModel())->select('quote_items.*, glass.description AS glass_description')
            ->join('glass', 'glass.id = quote_items.glass_id', 'left')
            ->where('quote_items.quote_id', $quoteId)->orderBy('quote_items.position')->findAll();
    }

    /** QuickBooks display name of the quote's customer (person's name, else the company). */
    public static function displayName(array $c): string
    {
        return mb_substr(trim($c['name']) ?: trim($c['company']) ?: 'Walk-in customer', 0, 100);
    }

    private function salesLine(string $desc, float $amount, array $item, string $taxCode, int $qty = 1, ?float $unit = null): array
    {
        return ['DetailType' => 'SalesItemLineDetail', 'Amount' => $amount, 'Description' => mb_substr($desc, 0, 4000),
            'SalesItemLineDetail' => ['ItemRef' => $item, 'Qty' => $qty, 'UnitPrice' => $unit ?? $amount, 'TaxCodeRef' => ['value' => $taxCode]]];
    }

    /** The product/service every line uses ("Glass" by default): found by name, or created as a Service. */
    private function itemId(): string
    {
        $id = (string) $this->settings->get('qbo_item_id', '');
        if ($id !== '') {
            return $id;
        }
        $name = $this->itemName();
        $item = $this->queryOne('Item', 'Name = ' . self::quote($name));
        if (! $item) {
            $income = $this->queryOne('Account', "AccountType = 'Income'") ?? throw new RuntimeException('QuickBooks has no income account for the "' . $name . '" item.');
            $item   = $this->api('POST', 'item', ['Name' => $name, 'Type' => 'Service', 'IncomeAccountRef' => ['value' => $income['Id']]])['Item'];
        }
        $this->settings->put('qbo_item_id', (string) $item['Id']);

        return (string) $item['Id'];
    }

    /** QuickBooks Customer of the quote: a saved client is linked once; a walk-in is found or created by name. */
    private function customerId(array $quote, ?array $client): string
    {
        $c = QuoteModel::customer($quote, $client);
        if ($client) {
            $link = $this->link('client', (int) $client['id']);
            if ($link && $link['qbo_id'] && $this->queryOne('Customer', 'Id = ' . self::quote($link['qbo_id']))) {
                return $link['qbo_id'];
            }
        }
        $display = self::displayName($c);
        $found   = $this->queryOne('Customer', 'DisplayName = ' . self::quote($display));
        if (! $found) {
            $data = ['DisplayName' => $display];
            if ($c['company'] !== '') {
                $data['CompanyName'] = mb_substr($c['company'], 0, 100);
            }
            if (filter_var($c['email'], FILTER_VALIDATE_EMAIL)) {
                $data['PrimaryEmailAddr'] = ['Address' => $c['email']];
            }
            if ($c['phone']) {
                $data['PrimaryPhone'] = ['FreeFormNumber' => mb_substr($c['phone'], 0, 30)];
            }
            if ($client) {
                $data['BillAddr'] = array_filter(['Line1' => $client['address'], 'City' => $client['city'], 'CountrySubDivisionCode' => $client['state'], 'PostalCode' => $client['zip']]);
                if ($client['tax_id']) {
                    $data['ResaleNum'] = mb_substr($client['tax_id'], 0, 16);
                }
            } elseif ($c['lines']) {
                $data['BillAddr'] = ['Line1' => mb_substr($c['lines'][0], 0, 500)];
            }
            try {
                $found = $this->api('POST', 'customer', $data)['Customer'];
            } catch (QuickBooksError $e) {
                if ($e->getCode() !== 6240) {   // 6240 = the name is taken by a vendor/employee: use a distinct one
                    throw $e;
                }
                $data['DisplayName'] = mb_substr($display, 0, 90) . ' (GT' . ($client['id'] ?? 'W' . $quote['id']) . ')';
                $found = $this->api('POST', 'customer', $data)['Customer'];
            }
        }
        if ($client) {
            $this->saveLink('client', (int) $client['id'], ['qbo_id' => (string) $found['Id'], 'doc_number' => null, 'status' => 'sent', 'error' => null]);
        }

        return (string) $found['Id'];
    }

    // ---------------------------------------------------------------- links

    public function link(string $entity, int $id): ?array
    {
        return \Config\Database::connect()->table('qbo_links')->where(['entity' => $entity, 'local_id' => $id, 'realm_id' => $this->realm()])->get()->getRowArray();
    }

    public function saveLink(string $entity, int $id, array $data): void
    {
        $t    = \Config\Database::connect()->table('qbo_links');
        $now  = date('Y-m-d H:i:s');
        $data += ['sent_by' => session('user_id'), 'updated_at' => $now];
        if ($row = $this->link($entity, $id)) {
            if (($data['status'] ?? '') === 'error') {   // keep the id of an earlier successful send
                unset($data['qbo_id'], $data['doc_number']);
            }
            $t->where('id', $row['id'])->update($data);
        } else {
            $t->insert($data + ['entity' => $entity, 'local_id' => $id, 'realm_id' => $this->realm(), 'created_at' => $now]);
        }
    }

    // ---------------------------------------------------------------- helpers

    private function http(): CURLRequest
    {
        return \Config\Services::curlrequest(['http_errors' => false, 'timeout' => 30, 'connect_timeout' => 10], null, null, false);
    }

    private function encrypt(string $plain): string
    {
        return base64_encode(service('encrypter')->encrypt($plain));
    }

    private function secret(string $key): string
    {
        $v = (string) $this->settings->get($key, '');
        if ($v === '') {
            return '';
        }
        try {
            return service('encrypter')->decrypt(base64_decode($v, true) ?: '');
        } catch (\Throwable $e) {
            return '';
        }
    }
}

/** An error answered by the QuickBooks API (code = QuickBooks error code). */
class QuickBooksError extends RuntimeException
{
}
