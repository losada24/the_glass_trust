<?php

namespace App\Controllers;

use App\Models\ClientModel;
use App\Models\ClientPriceModel;
use CodeIgniter\Exceptions\PageNotFoundException;

class Clients extends BaseController
{
    private ClientModel $clients;

    public function __construct()
    {
        $this->clients = new ClientModel();
    }

    public function index()
    {
        return view('clients/index', [
            'active'  => 'clients',
            'title'   => 'Clients',
            'clients' => $this->clients->orderBy('name')->findAll(),
        ]);
    }

    public function create()
    {
        if (! $this->validate($this->rules())) {
            return redirect()->to('/clients')->withInput()->with('errors', $this->validator->getErrors());
        }
        $data = $this->payload();
        if ($dup = $this->duplicateOf($data)) {
            return $this->duplicate($dup);
        }
        $id = $this->clients->insert($data);

        // Start the client's price list with every glass at its base price.
        (new ClientPriceModel())->seedForClient((int) $id);

        return redirect()->to('/clients')->with('success', 'Client added successfully. Their price list was created from your glass.');
    }

    public function update(int $id)
    {
        $this->clients->find($id) ?? throw PageNotFoundException::forPageNotFound();

        if (! $this->validate($this->rules())) {
            return redirect()->to('/clients')->withInput()->with('errors', $this->validator->getErrors());
        }
        $data = $this->payload();
        if ($dup = $this->duplicateOf($data, $id)) {
            return $this->duplicate($dup);
        }
        $this->clients->update($id, $data);

        return redirect()->to('/clients')->with('success', 'Client updated successfully.');
    }

    public function delete(int $id)
    {
        if ((new \App\Models\QuoteModel())->where('client_id', $id)->countAllResults() > 0) {
            return redirect()->to('/clients')->with('errors', ['This client has quotes and cannot be deleted. Mark the client as inactive instead.']);
        }
        (new ClientPriceModel())->where('client_id', $id)->delete();
        $this->clients->delete($id);

        return redirect()->to('/clients')->with('success', 'Client deleted.');
    }

    /** JSON: the client's price list (also used by the quote form) (glass specs, base price and the client's price). */
    public function prices(int $id)
    {
        $client = $this->clients->find($id) ?? throw PageNotFoundException::forPageNotFound();
        if ($this->notDealersClient($id)) {
            throw PageNotFoundException::forPageNotFound(); // a dealer only reads their own client's prices
        }

        return $this->response->setJSON([
            'client' => ['id' => (int) $client['id'], 'name' => $client['name'], 'company' => $client['company']],
            'rows'   => array_map(static fn ($r) => [
                'glass_id'    => (int) $r['glass_id'],
                'thickness'   => $r['thickness'],
                'laminate'    => $r['laminate'],
                'interior'    => $r['interior_glass'],
                'exterior'    => $r['exterior_tint'],
                'description' => $r['description'],
                'active'      => (int) $r['is_active'],
                'base'        => (float) $r['base'],
                'price'       => (float) $r['price'],
                // Super Rush: the glass's price (comp) and what this client pays (their own, else the glass's).
                'base_rush'   => (float) ($r['base_rush'] ?? 0),
                'rush'        => ClientPriceModel::rushOf($r),
            ], (new ClientPriceModel())->listFor($id)),
        ]);
    }

    /** Printable price list: company data + logo from Settings, the client's data and only active glass. */
    public function printPrices(int $id)
    {
        $client = $this->clients->find($id) ?? throw PageNotFoundException::forPageNotFound();

        $rows = array_values(array_filter(
            (new ClientPriceModel())->listFor($id),
            static fn ($r) => (int) $r['is_active'] === 1
        ));

        return view('clients/print_prices', ['client' => $client, 'rows' => $rows, 'title' => 'Price list — ' . $client['name']]);
    }

    /** Sends the client's price list (active glass) by email (needs Settings → Email). */
    public function emailPrices(int $id)
    {
        $client = $this->clients->find($id) ?? throw PageNotFoundException::forPageNotFound();

        if (! \App\Libraries\Mailer::configured()) {
            return redirect()->to('/clients')->with('errors', ['Email is not configured. Set it up in Settings → Email.']);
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
            return redirect()->to('/clients')->with('errors', $errors);
        }

        $rows = array_values(array_filter((new ClientPriceModel())->listFor($id), static fn ($r) => (int) $r['is_active'] === 1));
        $res  = (new \App\Libraries\Mailer())->send([
            'to' => $to, 'cc' => $cc, 'subject' => $subject, 'view' => 'emails/price_list',
            'data' => ['message' => trim((string) ($p['mail_message'] ?? '')), 'client' => $client, 'rows' => $rows],
        ]);

        return $res['ok']
            ? redirect()->to('/clients')->with('success', "Price list sent to {$to}.")
            : redirect()->to('/clients')->with('errors', ['The email could not be sent: ' . $res['error']]);
    }

    public function savePrices(int $id)
    {
        $this->clients->find($id) ?? throw PageNotFoundException::forPageNotFound();

        $prices = $this->request->getPost('prices');
        if (! is_array($prices) || ! $prices) {
            return redirect()->to('/clients')->with('errors', ['There are no prices to save.']);
        }

        $rush = $this->request->getPost('rush');
        $rush = is_array($rush) ? $rush : [];
        foreach ($prices as $glassId => $value) {
            if (! ctype_digit((string) $glassId) || ! is_numeric($value) || (float) $value < 0 || (float) $value > 99999999) {
                return redirect()->to('/clients')->with('errors', ['Every price must be a number of 0 or more.']);
            }
            $r = trim((string) ($rush[$glassId] ?? ''));
            if ($r !== '' && (! is_numeric($r) || (float) $r < 0 || (float) $r > 99999999)) {
                return redirect()->to('/clients')->with('errors', ['Every Super Rush price must be a number of 0 or more, or empty.']);
            }
        }

        // A Super Rush price equal to the glass's (or empty) is stored as empty, so it keeps following the glass's price.
        $glassRush = array_map('floatval', array_column((new \App\Models\GlassModel())->select('id, price_super_rush_sqft')->findAll(), 'price_super_rush_sqft', 'id'));
        $db = \Config\Database::connect();
        $db->transStart();
        foreach ($prices as $glassId => $value) {
            $r   = trim((string) ($rush[$glassId] ?? ''));
            $own = $r === '' || abs(round((float) $r, 2) - round($glassRush[(int) $glassId] ?? 0, 2)) < 0.005 ? null : round((float) $r, 2);
            $db->table('client_prices')
                ->where(['client_id' => $id, 'glass_id' => (int) $glassId])
                ->update(['price_sqft' => round((float) $value, 2), 'price_super_rush_sqft' => $own, 'updated_at' => date('Y-m-d H:i:s')]);
        }
        $db->transComplete();

        return redirect()->to('/clients')->with('success', 'Price list saved.');
    }

    /**
     * Update prices (admins, on demand): shows every quote of the client (not orders) with its total at the client's
     * current price list, so the ones made before a price change can be brought up to date in one go.
     */
    public function reprice(int $id)
    {
        if (session('user_role') !== 'admin') {
            return redirect()->to('/clients')->with('errors', ['Only administrators can update the prices of quotes.']);
        }
        $client = $this->clients->find($id) ?? throw PageNotFoundException::forPageNotFound();

        return view('clients/reprice', [
            'active' => 'clients',
            'title'  => 'Update prices — ' . $client['name'],
            'client' => $client,
            'rows'   => $this->repricePlan($id),
        ]);
    }

    /** Applies the client's current prices to the quotes ticked on the Update prices page. */
    public function applyReprice(int $id)
    {
        if (session('user_role') !== 'admin') {
            return redirect()->to('/clients')->with('errors', ['Only administrators can update the prices of quotes.']);
        }
        $this->clients->find($id) ?? throw PageNotFoundException::forPageNotFound();
        if ($error = $this->adminCodeError()) {
            return redirect()->to("/clients/{$id}/reprice")->with('errors', [$error]);
        }

        $picked = array_map('intval', (array) ($this->request->getPost('quotes') ?? []));
        $plan   = array_filter($this->repricePlan($id), static fn ($r) => in_array($r['id'], $picked, true) && $r['changed']);
        if (! $plan) {
            return redirect()->to("/clients/{$id}/reprice")->with('errors', ['Select at least one quote with a price change.']);
        }

        $db    = \Config\Database::connect();
        $items = new \App\Models\QuoteItemModel();
        $now   = date('Y-m-d H:i:s');
        $db->transStart();
        foreach ($plan as $r) {
            foreach ($r['lines'] as $lineId => $l) {
                $items->update($lineId, ['price_sqft' => $l['price'], 'line_total' => $l['total']]);
            }
            $db->table('quotes')->where('id', $r['id'])->update([
                'subtotal' => $r['new']['subtotal'], 'discount_amount' => $r['new']['discount'], 'tax_amount' => $r['new']['tax'], 'total' => $r['new']['total'], 'updated_at' => $now,
            ]);
        }
        $db->transComplete();
        if (! $db->transStatus()) {
            return redirect()->to("/clients/{$id}/reprice")->with('errors', ['The prices could not be updated. Nothing was changed.']);
        }

        $pos = implode(', ', array_column($plan, 'po'));

        return redirect()->to("/clients/{$id}/reprice")->with('success', count($plan) . ' updated with the current prices: ' . $pos . '.');
    }

    /**
     * Every quote of the client that is not an order yet, with what its lines and totals would be at today's price list
     * (the client's price, else the glass base price, like a new quote). Discount %, tax %, delivery and the
     * extra charge stay as saved. Super Rush quotes use the client's Super Rush price (else the glass's).
     */
    private function repricePlan(int $clientId): array
    {
        $db     = \Config\Database::connect();
        $prices = [];
        foreach ($db->table('client_prices')->select('glass_id, price_sqft')->where('client_id', $clientId)->get()->getResultArray() as $p) {
            $prices[(int) $p['glass_id']] = round((float) $p['price_sqft'], 2);
        }
        $base = [];
        foreach ($db->table('glass')->select('id, price_sqft')->get()->getResultArray() as $g) {
            $base[(int) $g['id']] = round((float) $g['price_sqft'], 2);
        }
        $rushes = []; // the client's Super Rush price, else the glass's
        foreach ((new ClientPriceModel())->listFor($clientId) as $r) {
            $rushes[(int) $r['glass_id']] = ClientPriceModel::rushOf($r);
        }
        $quotes = $db->table('quotes q')
            ->select('q.*')
            ->join('orders o', 'o.quote_id = q.id', 'left')
            ->where('q.client_id', $clientId)
            ->where('o.id', null) // orders are never re-priced here
            ->orderBy('q.quote_date', 'DESC')->orderBy('q.id', 'DESC')
            ->get()->getResultArray();
        if (! $quotes) {
            return [];
        }
        $lines = [];
        foreach ($db->table('quote_items')->whereIn('quote_id', array_map('intval', array_column($quotes, 'id')))->where('replaces_item_id', null)->orderBy('position')->get()->getResultArray() as $l) {
            $lines[(int) $l['quote_id']][] = $l;
        }

        $out = [];
        foreach ($quotes as $q) {
            $qid     = (int) $q['id'];
            $rush    = (int) ($q['super_rush'] ?? 0) === 1;
            $changed = [];
            $sub     = 0.0;
            $items   = 0;
            foreach ($lines[$qid] ?? [] as $l) {
                $items++;
                $old   = round((float) $l['price_sqft'], 2);
                $gid   = (int) $l['glass_id'];
                $new   = $rush ? (($rushes[$gid] ?? 0) > 0 ? $rushes[$gid] : $old) : ($prices[$gid] ?? $base[$gid] ?? $old);
                $total = round((float) $l['area_sqft'] * (int) $l['quantity'] * $new, 2);
                $sub  += $total;
                if (abs($new - $old) >= 0.005 || abs($total - (float) $l['line_total']) >= 0.005) {
                    $changed[(int) $l['id']] = ['price' => $new, 'total' => $total, 'old' => $old, 'label' => (string) $l['glass_label'], 'uid' => (string) $l['uid']];
                }
            }
            $sub    = round($sub, 2);
            $disc   = round($sub * (float) $q['discount_percent'] / 100, 2);
            $tax    = round(($sub - $disc) * (float) $q['tax_percent'] / 100, 2);
            $total  = round($sub - $disc + $tax + (float) $q['delivery_price'] + (float) $q['extra_amount'], 2);
            $out[]  = [
                'id'       => $qid,
                'po'       => (string) $q['po_number'],
                'date'     => (string) $q['quote_date'],
                'project'  => (string) ($q['project_name'] ?? ''),
                'status'   => (string) $q['status'],
                'rush'     => $rush,
                'items'    => $items,
                'lines'    => $changed,
                'changed'  => $changed || abs($total - (float) $q['total']) >= 0.005,
                'old'      => ['subtotal' => (float) $q['subtotal'], 'total' => (float) $q['total']],
                'new'      => ['subtotal' => $sub, 'discount' => $disc, 'tax' => $tax, 'total' => $total],
            ];
        }

        return $out;
    }

    private function rules(): array
    {
        return [
            'client_type'      => 'required|in_list[' . implode(',', array_keys(ClientModel::TYPES)) . ']',
            'name'             => 'required|max_length[120]',
            'company'          => 'permit_empty|max_length[120]',
            'email'            => 'permit_empty|valid_email|max_length[190]',
            'phone'            => 'permit_empty|max_length[40]',
            'mobile'           => 'permit_empty|max_length[40]',
            'address'          => 'permit_empty|max_length[255]',
            'city'             => 'permit_empty|max_length[80]',
            'state'            => 'permit_empty|in_list[' . implode(',', array_keys(ClientModel::STATES)) . ']',
            'zip'              => 'permit_empty|max_length[15]',
            'tax_id'           => 'permit_empty|max_length[40]',
            'payment_terms'    => 'required|in_list[' . implode(',', ClientModel::TERMS) . ']',
            'notes'            => 'permit_empty|max_length[1000]',
        ];
    }

    private function payload(): array
    {
        $p     = $this->request->getPost();
        $clean = static fn (string $k) => trim((string) ($p[$k] ?? '')) ?: null;

        return [
            'client_type'      => $p['client_type'],
            'name'             => trim($p['name']),
            'company'          => trim((string) ($p['company'] ?? '')), // '' keeps the unique index working
            'email'            => $clean('email') ? strtolower($clean('email')) : null,
            'phone'            => $clean('phone'),
            'mobile'           => $clean('mobile'),
            'address'          => $clean('address'),
            'city'             => $clean('city'),
            'state'            => $clean('state'),
            'zip'              => $clean('zip'),
            'tax_id'           => $clean('tax_id'),
            'tax_exempt'       => isset($p['tax_exempt']) ? 1 : 0,
            'payment_terms'    => $p['payment_terms'],
            'notes'            => $clean('notes'),
            'is_active'        => isset($p['is_active']) ? 1 : 0,
        ];
    }

    /**
     * A client is a duplicate when the email is already used, or the same contact name + company exists.
     *
     * @return array{reason:string,client:array}|null
     */
    private function duplicateOf(array $data, ?int $ignoreId = null): ?array
    {
        if ($data['email']) {
            $q = $this->clients->where('email', $data['email']);
            if ($ignoreId !== null) {
                $q->where('id !=', $ignoreId);
            }
            if ($found = $q->first()) {
                return ['reason' => 'email', 'client' => $found];
            }
        }

        $q = $this->clients->where(['name' => $data['name'], 'company' => $data['company']]);
        if ($ignoreId !== null) {
            $q->where('id !=', $ignoreId);
        }
        if ($found = $q->first()) {
            return ['reason' => 'name', 'client' => $found];
        }

        return null;
    }

    private function duplicate(array $dup)
    {
        $c = $dup['client'];

        return redirect()->to('/clients')->withInput()
            ->with('duplicate_title', 'This client already exists')
            ->with('duplicate_text', $dup['reason'] === 'email'
                ? 'A client with this email is already registered.'
                : 'A client with this name and company is already registered.')
            ->with('duplicate', array_filter([
                'Name'    => $c['name'],
                'Company' => $c['company'],
                'Email'   => $c['email'],
                'Phone'   => $c['phone'],
            ], static fn ($v) => $v !== null && $v !== ''));
    }
}
