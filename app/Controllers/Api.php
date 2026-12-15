<?php

namespace App\Controllers;

use App\Libraries\SystemLock;
use App\Models\ClientModel;
use App\Models\ClientPriceModel;
use App\Models\GlassModel;
use App\Models\NotificationModel;
use App\Models\OrderModel;
use App\Models\QuoteItemModel;
use App\Models\QuoteModel;
use App\Models\UserModel;

/**
 * JSON API for other systems to send orders. Every call signs in with HTTP Basic auth using the
 * username (or email) and password of a dealer user: only client accounts may use it, and each one
 * works with the client its user is linked to. A posted order follows the dealer flow of the app:
 * it is saved as a quote at the client's prices and sent to production (staff are notified and pass it to order).
 */
class Api extends BaseController
{
    /** Failed sign-ins allowed per IP before it has to wait. */
    private const MAX_FAILS = 10;

    private const FAIL_WINDOW = 900; // seconds

    private const MAX_ITEMS = 500;

    private ?array $user = null;

    private ?array $client = null;

    /** GET api/v1/glass — the glass this client can order, with their price per sq ft. */
    public function glass()
    {
        if ($denied = $this->authenticate()) {
            return $denied;
        }
        $rows  = (new ClientPriceModel())->listFor((int) $this->client['id']);
        $glass = array_column((new GlassModel())->findAll(), null, 'id');
        $out   = [];
        foreach ($rows as $r) {
            if ((int) $r['is_active'] !== 1) {
                continue;
            }
            $out[] = [
                'glass_id'    => (int) $r['glass_id'],
                'label'       => GlassModel::label($glass[$r['glass_id']]),
                'description' => (string) $r['description'],
                'price_sqft'  => round((float) $r['price'], 2),
                // Used instead of price_sqft when the order is sent with "super_rush": true (0 = not available).
                'price_super_rush_sqft' => round(ClientPriceModel::rushOf($r), 2),
            ];
        }

        return $this->reply(['ok' => true, 'glass' => $out]);
    }

    /** POST api/v1/orders — creates the quote and sends it to production. */
    public function create()
    {
        if ($denied = $this->authenticate()) {
            return $denied;
        }
        try {
            $p = $this->request->getJSON(true);
        } catch (\Throwable $e) {
            $p = null;
        }
        if (! is_array($p)) {
            return $this->reply(['ok' => false, 'error' => 'Send the order as a JSON object (Content-Type: application/json).'], 400);
        }

        $quotes = new QuoteModel();
        $client = $this->client;
        $errors = [];
        $num    = static fn ($v) => is_numeric($v) ? (float) $v : null;
        $text   = static fn ($v) => is_scalar($v) ? trim((string) $v) : '';

        $reference = $text($p['reference'] ?? '');
        $project   = $text($p['project_name'] ?? '');
        $address   = $text($p['job_address'] ?? '');
        $notes     = $text($p['notes'] ?? '');
        // Super Rush: every item is priced with the glass's super rush price instead of the client's price.
        $rush      = filter_var($p['super_rush'] ?? false, FILTER_VALIDATE_BOOLEAN);
        if (mb_strlen($reference) > 120) {
            $errors[] = 'reference: 120 characters max.';
        }
        if (mb_strlen($project) > 150 || mb_strlen($address) > 255) {
            $errors[] = 'project_name (150) or job_address (255) is too long.';
        }
        if (mb_strlen($notes) > 2000) {
            $errors[] = 'notes: 2000 characters max.';
        }

        // The same reference twice from this client is the same order: never create it again.
        if ($reference !== '' && ($dup = $quotes->where(['client_id' => $client['id'], 'accept_reference' => $reference])->first())) {
            return $this->reply(['ok' => false, 'error' => "Reference {$reference} was already received as {$dup['po_number']}.", 'po_number' => $dup['po_number']], 409);
        }

        // --- items: the client's price for each glass, like a dealer quoting in the app ---
        $glassMap = [];
        foreach ((new GlassModel())->findAll() as $g) {
            $glassMap[(int) $g['id']] = $g;
        }
        $prices = [];
        $rushes = [];
        foreach ((new ClientPriceModel())->listFor((int) $client['id']) as $r) {
            $prices[(int) $r['glass_id']] = (float) $r['price'];
            $rushes[(int) $r['glass_id']] = ClientPriceModel::rushOf($r);
        }
        $limits = $this->limits();
        $rows   = is_array($p['items'] ?? null) ? array_values($p['items']) : [];
        if (! $rows) {
            $errors[] = 'items: add at least one item.';
        } elseif (count($rows) > self::MAX_ITEMS) {
            $errors[] = 'items: ' . self::MAX_ITEMS . ' items max per order.';
            $rows     = [];
        }

        $items = [];
        foreach ($rows as $i => $r) {
            $n    = $i + 1;
            $r    = is_array($r) ? $r : [];
            $gid  = filter_var($r['glass_id'] ?? null, FILTER_VALIDATE_INT);
            $w    = $num($r['width'] ?? null);
            $h    = $num($r['height'] ?? null);
            $qty  = filter_var($r['quantity'] ?? null, FILTER_VALIDATE_INT);
            $mark = $text($r['mark'] ?? '');
            $ref  = $text($r['reference'] ?? '');

            if ($gid === false || ! isset($glassMap[$gid]) || (int) $glassMap[$gid]['is_active'] !== 1) { $errors[] = "Item {$n}: glass_id is not a glass you can order (see GET api/v1/glass)."; continue; }
            if ($w === null || $h === null || $w <= 0 || $h <= 0 || $w > 9999 || $h > 9999) { $errors[] = "Item {$n}: enter a valid width and height in inches."; continue; }
            if ($limits && ! $this->fits($w, $h, $limits)) {
                $errors[] = sprintf('Item %d: %s" × %s" is outside the size we can make (%s" × %s" to %s" × %s").', $n, $this->t($w), $this->t($h), $this->t($limits['minW']), $this->t($limits['minH']), $this->t($limits['maxW']), $this->t($limits['maxH']));
                continue;
            }
            if ($qty === false || $qty < 1 || $qty > 99999) { $errors[] = "Item {$n}: quantity must be a whole number, 1 or more."; continue; }
            if (mb_strlen($mark) > 60) { $errors[] = "Item {$n}: mark is too long (60 characters max)."; continue; }
            if (mb_strlen($ref) > 180) { $errors[] = "Item {$n}: reference is too long (180 characters max)."; continue; }

            $g     = $glassMap[$gid];
            $rushPrice = ($rushes[$gid] ?? 0) > 0 ? $rushes[$gid] : (float) ($g['price_super_rush_sqft'] ?? 0);
            if ($rush && $rushPrice <= 0) { $errors[] = "Item {$n}: this glass has no super rush price."; continue; }
            $price = round($rush ? $rushPrice : ($prices[$gid] ?? (float) $g['price_sqft']), 2);
            // Billed square feet: each dimension is rounded up to the next whole inch.
            $area    = round(ceil(round($w, 3)) * ceil(round($h, 3)) / 144, 4);
            $items[] = [
                'position'    => $i,
                'mark'        => $mark,
                'reference'   => $ref !== '' ? $ref : null,
                'glass_id'    => $gid,
                'glass_label' => GlassModel::label($g),
                'description' => $g['description'],
                'width'       => round($w, 3),
                'height'      => round($h, 3),
                'quantity'    => $qty,
                'price_sqft'  => $price,
                'area_sqft'   => $area,
                'line_total'  => round($area * $qty * $price, 2),
                'weight_lb'   => GlassModel::weightLb($area * $qty, $g['thickness']),
            ];
        }
        if ($errors) {
            return $this->reply(['ok' => false, 'errors' => $errors], 422);
        }

        // --- totals: standard tax (none for tax-exempt clients), no discount or charges, as for a dealer ---
        $tax      = (int) $client['tax_exempt'] === 1 ? 0.0 : $this->defaultTax();
        $subtotal = round(array_sum(array_column($items, 'line_total')), 2);
        $taxAmt   = round($subtotal * $tax / 100, 2);
        $now      = date('Y-m-d H:i:s');
        $quote    = [
            'po_number'        => $quotes->nextPo(),
            'client_id'        => (int) $client['id'],
            'status'           => 'draft',
            'quote_date'       => date('Y-m-d'),
            'valid_until'      => date('Y-m-d', strtotime('+30 days')),
            'project_name'     => $project ?: null,
            'job_address'      => $address ?: null,
            'terms'            => QuoteModel::DEFAULT_TERMS,
            'notes'            => $notes ?: null,
            'subtotal'         => $subtotal,
            'discount_percent' => 0,
            'discount_amount'  => 0,
            'tax_percent'      => round($tax, 2),
            'tax_amount'       => $taxAmt,
            'delivery_price'   => 0,
            'extra_amount'     => 0,
            'super_rush'       => $rush ? 1 : 0,
            'total'            => round($subtotal + $taxAmt, 2),
            'total_weight'     => round(array_sum(array_column($items, 'weight_lb')), 2),
            'accept_reference' => $reference ?: null,
            'created_by'       => (int) $this->user['id'],
            // Sent to production right away, like a dealer signing in the app.
            'prod_requested_at' => $now,
            'prod_requested_by' => (int) $this->user['id'],
        ];
        // Marks the quote as coming from the API (those quotes take no attachments when passed to order).
        if (\Config\Database::connect()->fieldExists('via_api', 'quotes')) {
            $quote['via_api'] = 1;
        }

        $itemModel = new QuoteItemModel();
        $db        = \Config\Database::connect();
        $db->transStart();
        $id   = (int) $quotes->insert($quote);
        $uids = [];
        foreach ($items as $row) {
            $uid    = $itemModel->nextUid();
            $uids[] = $uid;
            $itemModel->insert(['uid' => $uid, 'quote_id' => $id] + $row);
        }
        $db->transComplete();

        if (! $db->transStatus() || $id === 0) {
            return $this->reply(['ok' => false, 'error' => 'The order could not be saved. Please try again.'], 500);
        }

        $who = (string) ($client['company'] ?? '') !== '' ? $client['company'] : $client['name'];
        // Staff hear about it right away: under the bell (pop-up within a minute on any open page) and by email.
        $pcs  = array_sum(array_column($items, 'quantity'));
        $note = [
            'type'     => 'production_request',
            'title'    => "New API order {$quote['po_number']} from {$who}" . ($rush ? ' · SUPER RUSH' : ''),
            'body'     => 'Received through the API · sent by ' . $this->user['name'] . ($reference !== '' ? " · ref. {$reference}" : '')
                . " · {$pcs} pc" . ($pcs === 1 ? '' : 's') . ' · $' . number_format((float) $quote['total'], 2) . ' · pass it to order to start the ' . \App\Libraries\LeadTimes::label($rush ? 'lead_rush' : 'lead_regular') . ' lead time',
            'url'      => 'quotes?order=' . $id,
            'quote_id' => $id,
        ];
        (new NotificationModel())->toStaff($note);
        NotificationModel::mailAlerts("New API order {$quote['po_number']}", 'New order received through the API', "{$who} sent a new order. It is waiting to be passed to order.", [
            ['state' => $rush ? 'late' : 'new', 'tag' => $rush ? 'SUPER RUSH' : 'NEW ORDER', 'title' => $note['title'], 'body' => $note['body'], 'url' => $note['url']],
        ]);

        return $this->reply([
            'ok'        => true,
            'po_number' => $quote['po_number'],
            'reference' => $reference ?: null,
            'status'    => 'production_requested',
            'super_rush' => $rush,
            'subtotal'  => $subtotal,
            'tax'       => $taxAmt,
            'total'     => $quote['total'],
            'items'     => array_map(static fn ($row, $uid) => ['uid' => $uid, 'mark' => $row['mark'], 'reference' => $row['reference'], 'glass_id' => $row['glass_id'], 'width' => $row['width'], 'height' => $row['height'], 'quantity' => $row['quantity'], 'price_sqft' => $row['price_sqft'], 'line_total' => $row['line_total']], $items, $uids),
        ], 201);
    }

    /** GET api/v1/orders/{PO or reference} — where an order is: requested, passed to order, and each piece's status. */
    public function show(string $key)
    {
        if ($denied = $this->authenticate()) {
            return $denied;
        }
        $key   = urldecode($key);
        $quote = (new QuoteModel())->where('client_id', $this->client['id'])
            ->groupStart()->where('po_number', QuoteModel::normalizePo($key))->orWhere('accept_reference', $key)->groupEnd()
            ->orderBy('id', 'DESC')->first();
        if (! $quote) {
            return $this->reply(['ok' => false, 'error' => 'Order not found.'], 404);
        }
        $order = (new OrderModel())->where('quote_id', $quote['id'])->first();
        $items = (new QuoteItemModel())->where('quote_id', $quote['id'])->orderBy('position')->findAll();

        return $this->reply([
            'ok'           => true,
            'po_number'    => $quote['po_number'],
            'reference'    => $quote['accept_reference'],
            'status'       => $order ? $order['status'] : ($quote['prod_requested_at'] ? 'production_requested' : 'quote'),
            'order_number' => $order['order_number'] ?? null,
            'super_rush'   => (int) ($quote['super_rush'] ?? 0) === 1,
            'total'        => (float) $quote['total'],
            'created_at'   => $quote['created_at'],
            'items'        => array_map(static fn ($l) => [
                'uid' => $l['uid'], 'mark' => (string) $l['mark'], 'reference' => $l['reference'] ?? null, 'glass_id' => (int) $l['glass_id'], 'width' => (float) $l['width'], 'height' => (float) $l['height'],
                'quantity' => (int) $l['quantity'], 'status' => $order ? $l['status'] : null,
            ], $items),
        ]);
    }

    /**
     * GET api/v1/racks/{code} — the glass in a rack (the code printed on its label, as scanned).
     * Staff accounts see every piece; a client account sees only its own glass.
     */
    public function rack(string $code)
    {
        if ($denied = $this->authenticate(true)) {
            return $denied;
        }
        $code = \App\Models\RackModel::normalize(urldecode($code));
        $rack = (new \App\Models\RackModel())->where('code', $code)->first();
        if (! $rack) {
            return $this->reply(['ok' => false, 'error' => "Rack {$code} not found."], 404);
        }

        $q = \Config\Database::connect()->table('rack_pieces p')
            ->select('p.unit, p.placed_at, i.id AS item_id, i.uid, i.mark, i.reference, i.glass_id, i.glass_label, i.description, i.width, i.height, i.quantity, i.status, q.po_number, q.accept_reference, q.project_name, o.order_number')
            ->join('quote_items i', 'i.id = p.item_id')
            ->join('quotes q', 'q.id = i.quote_id')
            ->join('orders o', 'o.quote_id = q.id', 'left')
            ->where('p.rack_id', $rack['id']);
        if ($this->client) {
            $q->where('q.client_id', $this->client['id']);
        }
        $rows = $q->orderBy('q.po_number')->orderBy('i.position')->orderBy('p.unit')->get()->getResultArray();

        // One entry per glass line, with the pieces (units) of that line that are in this rack.
        $glass = [];
        foreach ($rows as $r) {
            $g = &$glass[$r['item_id']];
            $g ??= [
                'uid' => $r['uid'], 'po_number' => $r['po_number'], 'order_number' => $r['order_number'], 'order_reference' => $r['accept_reference'],
                'project_name' => $r['project_name'], 'mark' => (string) $r['mark'], 'reference' => $r['reference'],
                'glass_id' => (int) $r['glass_id'], 'glass' => $r['glass_label'], 'description' => (string) $r['description'],
                'width' => (float) $r['width'], 'height' => (float) $r['height'], 'quantity' => (int) $r['quantity'],
                'status' => $r['status'] ?: 'ordered', 'units_in_rack' => [], 'placed_at' => $r['placed_at'],
            ];
            $g['units_in_rack'][] = $r['unit'] !== null ? (int) $r['unit'] : count($g['units_in_rack']) + 1;
            $g['placed_at'] = max((string) $g['placed_at'], (string) $r['placed_at']) ?: null;
            unset($g);
        }

        return $this->reply([
            'ok'     => true,
            'rack'   => ['code' => $rack['code'], 'name' => (string) ($rack['name'] ?? ''), 'active' => (int) $rack['is_active'] === 1],
            'pieces' => count($rows),
            'glass'  => array_values($glass),
        ]);
    }

    // ------------------------------------------------------------------

    /**
     * Signs in from the Basic auth header; returns the error response, or null when signed in.
     * Only client (dealer) accounts may sign in, unless $staffToo allows staff accounts (then $this->client stays null).
     */
    private function authenticate(bool $staffToo = false)
    {
        if (SystemLock::isLocked()) {
            return $this->reply(['ok' => false, 'error' => SystemLock::MESSAGE], 503);
        }
        $cache = cache();
        $key   = 'api_fails_' . md5((string) $this->request->getIPAddress());
        $fails = array_filter((array) ($cache->get($key) ?? []), static fn ($t) => $t > time() - self::FAIL_WINDOW);
        if (count($fails) >= self::MAX_FAILS) {
            return $this->reply(['ok' => false, 'error' => 'Too many failed sign-ins. Wait 15 minutes and try again.'], 429);
        }

        [$login, $password] = $this->credentials();
        if ($login === '' && $password === '') {
            // Nothing arrived: the client sent no Basic auth, or the server (PHP as CGI/FastCGI) dropped the header.
            return $this->reply(['ok' => false, 'error' => 'No credentials received. Send the username and password with HTTP Basic auth. If you do, the server is not passing the Authorization header to PHP.'], 401)->setHeader('WWW-Authenticate', 'Basic realm="Glass Trust API"');
        }
        $user = null;
        if ($login !== '' && $password !== '') {
            $user = (new UserModel())->groupStart()->where('username', $login)->orWhere('email', $login)->groupEnd()->first();
        }
        if (! $user || ! $user['is_active'] || ! password_verify($password, (string) $user['password'])) {
            $fails[] = time();
            $cache->save($key, array_values($fails), self::FAIL_WINDOW);

            return $this->reply(['ok' => false, 'error' => 'Invalid credentials.'], 401)->setHeader('WWW-Authenticate', 'Basic realm="Glass Trust API"');
        }
        if ($user['role'] !== 'dealer') {
            if ($staffToo) {
                $this->user = $user;

                return null;
            }

            return $this->reply(['ok' => false, 'error' => 'Only client accounts can use the API.'], 403);
        }
        $client = ! empty($user['client_id']) ? (new ClientModel())->find((int) $user['client_id']) : null;
        if (! $client || (int) $client['is_active'] !== 1) {
            return $this->reply(['ok' => false, 'error' => 'This account is not linked to an active client. Ask an admin to link it in Users.'], 403);
        }

        $this->user   = $user;
        $this->client = $client;

        return null;
    }

    /** [login, password] from "Authorization: Basic …" (or PHP's own auth variables). */
    private function credentials(): array
    {
        // On CGI/FastCGI hostings (IONOS) the header may only arrive as HTTP_AUTHORIZATION or REDIRECT_HTTP_AUTHORIZATION,
        // copied there by the RewriteRule of public/.htaccess.
        $header = $this->request->getHeaderLine('Authorization');
        foreach (['HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION'] as $var) {
            if ($header === '') {
                $header = (string) ($_SERVER[$var] ?? getenv($var) ?: '');
            }
        }
        if (stripos($header, 'Basic ') === 0) {
            $decoded = base64_decode(trim(substr($header, 6)), true);
            if ($decoded !== false && str_contains($decoded, ':')) {
                [$login, $password] = explode(':', $decoded, 2);

                return [trim($login), $password];
            }
        }

        return [trim((string) $this->request->getServer('PHP_AUTH_USER')), (string) $this->request->getServer('PHP_AUTH_PW')];
    }

    private function reply(array $payload, int $status = 200)
    {
        return $this->response->setStatusCode($status)->setJSON($payload);
    }

    /** Sales tax from Settings (7% when it was never set). */
    private function defaultTax(): float
    {
        $t = gt_setting('sales_tax_rate');

        return ($t === null || $t === '') ? 7.0 : (float) $t;
    }

    /** Allowed piece size from Settings, or null when not configured. */
    private function limits(): ?array
    {
        $l = [
            'minW' => (float) gt_setting('glass_min_width'), 'minH' => (float) gt_setting('glass_min_height'),
            'maxW' => (float) gt_setting('glass_max_width'), 'maxH' => (float) gt_setting('glass_max_height'),
        ];

        return $l['maxW'] > 0 && $l['maxH'] > 0 ? $l : null;
    }

    /** A piece fits when it is inside the min/max size in either orientation. */
    private function fits(float $w, float $h, array $l): bool
    {
        $ok = static fn ($a, $b) => $a >= $l['minW'] && $b >= $l['minH'] && $a <= $l['maxW'] && $b <= $l['maxH'];

        return $ok($w, $h) || $ok($h, $w);
    }

    private function t(float $n): string
    {
        return rtrim(rtrim(number_format($n, 3, '.', ''), '0'), '.');
    }
}
