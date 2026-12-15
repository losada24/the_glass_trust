<?php

namespace App\Controllers;

use App\Models\ClientModel;
use App\Models\GlassModel;
use App\Models\QuoteItemModel;
use App\Models\QuoteModel;
use CodeIgniter\Exceptions\PageNotFoundException;

class Quotes extends BaseController
{
    private QuoteModel $quotes;

    /** New email an admin typed for the quote's client (null = no change). */
    private ?string $clientEmail = null;

    public function __construct()
    {
        $this->quotes = new QuoteModel();
    }

    public function index()
    {
        // Dealers only see their own client's quotes.
        $quotes = $this->quotes->listing(session('user_role') === 'dealer' ? (int) ($this->dealerClient()['id'] ?? 0) : null);

        return view('quotes/index', [
            'active'  => 'quotes',
            'title'   => 'Quotes',
            'quotes'  => $quotes,
            // Lines no Glass Sheet of their glass is big enough for, by quote.
            'noSheet' => (new QuoteItemModel())->withoutSheet(array_column($quotes, 'id')),
        ]);
    }

    public function new()
    {
        return $this->form(null, [], 'new-quote', 'New Quote');
    }

    public function edit(int $id)
    {
        $quote = $this->own($id);
        if ($order = (new \App\Models\OrderModel())->where('quote_id', $id)->first()) {
            return redirect()->to("/orders/{$order['id']}"); // it lives in Orders now
        }
        $items = (new QuoteItemModel())->where('quote_id', $id)->orderBy('position')->findAll();

        return $this->form($quote, $items, 'quotes', 'Edit Quote');
    }

    /** Printable quote: company data + logo from Settings, customer, items, totals and terms. */
    public function printQuote(int $id)
    {
        $quote = $this->own($id);
        $items = (new QuoteItemModel())->where('quote_id', $id)->where('replaces_item_id', null)->orderBy('position')->findAll();
        $client = $quote['client_id'] ? (new ClientModel())->find($quote['client_id']) : null;

        return view('quotes/print', ['quote' => $quote, 'items' => $items, 'client' => $client, 'title' => 'Quote ' . $quote['po_number']]);
    }

    // ------------------------------------------------------------------ pass to order

    /** Printable cut list: every piece with a drawing of its measures, ID and description. */
    public function cutList(int $id)
    {
        $quote = $this->own($id);
        if (! $this->isStaff()) {
            return $this->response->setStatusCode(403)->setBody('Only admins and users can open the cut list.');
        }
        $items = (new QuoteItemModel())->forQuote($id);
        $client = $quote['client_id'] ? (new ClientModel())->find($quote['client_id']) : null;

        return view('quotes/cutlist', ['quote' => $quote, 'items' => $items, 'client' => $client, 'embed' => (bool) $this->request->getGet('embed')]);
    }

    /** JSON for the "Pass to order" wizard: signature status, existing order and what this user may do. */
    public function orderState(int $id)
    {
        $quote  = $this->own($id);
        $client = $quote['client_id'] ? (new ClientModel())->find($quote['client_id']) : null;
        $cust   = QuoteModel::customer($quote, $client);
        $order  = (new \App\Models\OrderModel())->where('quote_id', $id)->first();
        $fmt    = static fn ($d) => $d ? date('M j, Y g:i A', strtotime($d)) : null;

        return $this->json([
            'ok'       => true,
            'id'       => (int) $quote['id'],
            'po'       => $quote['po_number'],
            'items'    => (new QuoteItemModel())->where('quote_id', $id)->countAllResults(),
            'customer' => ['name' => $cust['name'], 'email' => (string) $cust['email']],
            'sign'     => [
                'status'    => $quote['sign_status'],
                'signedAt'  => $fmt($quote['signed_at']),
                'signer'    => $quote['signer_name'],
                'via'       => $quote['signed_via'],
                'sentTo'    => $quote['sign_sent_to'],
                'sentAt'    => $fmt($quote['sign_sent_at']),
                'expired'   => $quote['sign_status'] === 'pending' && $quote['sign_expires_at'] && strtotime($quote['sign_expires_at']) < time(),
            ],
            'ack'      => ['sentAt' => $fmt($quote['ack_sent_at']), 'sentTo' => $quote['ack_sent_to']],
            // Lines taken off because no Glass Sheet fits them: the acknowledgement email tells the customer.
            'removed'  => array_map(static fn ($r) => [
                'mark'  => (string) ($r['mark'] ?? ''),
                'glass' => (string) ($r['glass_label'] ?? ''),
                'size'  => rtrim(rtrim(number_format((float) $r['width'], 3, '.', ''), '0'), '.') . '" x ' . rtrim(rtrim(number_format((float) $r['height'], 3, '.', ''), '0'), '.') . '"',
                'qty'   => (int) $r['quantity'],
            ], (new \App\Models\QuoteRemovedItemModel())->forQuote($id)),
            'accept'   => [
                'name'      => $quote['accept_name'],
                'reference' => $quote['accept_reference'],
                'date'      => $quote['accept_date'],
                // Suggested values for the form: the signer and the day they signed.
                'defaultName' => $quote['signer_name'],
                'defaultReference' => $quote['po_number'],
                'defaultDate' => $quote['signed_at'] ? date('Y-m-d', strtotime($quote['signed_at'])) : date('Y-m-d'),
            ],
            'request'  => $quote['prod_requested_at'] ? ['at' => $fmt($quote['prod_requested_at']), 'by' => $this->userName($quote['prod_requested_by'])] : null,
            'order'    => $order ? ['id' => (int) $order['id'], 'number' => $order['order_number'], 'signed' => (int) $order['signed'] === 1] : null,
            'staff'    => $this->isStaff(),
            'canSkip'  => $this->canPassUnsigned(),
            'mailOk'   => \App\Libraries\Mailer::configured(),
            'role'     => session('user_role'),
            // Files attached when passing to order (not on quotes that came from the API).
            'viaApi'   => (int) ($quote['via_api'] ?? 0) === 1,
            'filesOk'  => \App\Models\QuoteFileModel::ready(),
            'files'    => (new \App\Models\QuoteFileModel())->forQuote($id),
            'fileTypes' => \App\Models\QuoteFileModel::FILE_TYPES,
            'fileMaxMb' => \App\Models\QuoteFileModel::FILE_MAX_MB,
        ]);
    }

    // ------------------------------------------------------------------ attached files

    /** Attach files to the quote while passing it to order (admins and users; not on quotes from the API). JSON. */
    public function attachFiles(int $id)
    {
        $quote = $this->own($id);
        if (! $this->isStaff()) {
            return $this->forbidden();
        }
        if (! \App\Models\QuoteFileModel::ready()) {
            return $this->json(['ok' => false, 'error' => 'Attachments are not set up yet: run the database update (quote_files).'], 500);
        }
        if ((int) ($quote['via_api'] ?? 0) === 1) {
            return $this->json(['ok' => false, 'error' => 'This quote came from the API: it takes no attachments.'], 422);
        }

        $files    = new \App\Models\QuoteFileModel();
        $existing = $files->where('quote_id', $id)->countAllResults();
        $uploads  = [];
        foreach ($this->request->getFileMultiple('files') ?? [] as $f) {
            if ($f->getError() === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            if (! $f->isValid()) {
                return $this->json(['ok' => false, 'error' => '"' . $f->getClientName() . '" could not be uploaded: ' . $f->getErrorString()], 422);
            }
            $ext = strtolower($f->getClientExtension());
            if (! in_array($ext, \App\Models\QuoteFileModel::FILE_TYPES, true)) {
                return $this->json(['ok' => false, 'error' => '"' . $f->getClientName() . '": this file type is not allowed. Allowed: ' . implode(', ', \App\Models\QuoteFileModel::FILE_TYPES) . '.'], 422);
            }
            if ($f->getSize() > \App\Models\QuoteFileModel::FILE_MAX_MB * 1048576) {
                return $this->json(['ok' => false, 'error' => '"' . $f->getClientName() . '" is larger than ' . \App\Models\QuoteFileModel::FILE_MAX_MB . ' MB.'], 422);
            }
            $uploads[] = $f;
        }
        if (! $uploads) {
            return $this->json(['ok' => false, 'error' => 'Choose at least one file to attach.'], 422);
        }
        if ($existing + count($uploads) > \App\Models\QuoteFileModel::FILES_MAX) {
            return $this->json(['ok' => false, 'error' => 'A quote can have up to ' . \App\Models\QuoteFileModel::FILES_MAX . ' files.'], 422);
        }

        $dir = \App\Models\QuoteFileModel::fileDir();
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        foreach ($uploads as $f) {
            $stored = $id . '-' . bin2hex(random_bytes(8)) . '.' . strtolower($f->getClientExtension());
            $mime   = $f->getMimeType() ?: 'application/octet-stream';
            $size   = $f->getSize();
            $f->move($dir, $stored);
            $files->insert([
                'quote_id' => $id, 'name' => mb_substr($f->getClientName(), 0, 200), 'stored_name' => $stored,
                'mime' => mb_substr($mime, 0, 120), 'size' => $size, 'uploaded_by' => session('user_id') ?: null, 'created_at' => date('Y-m-d H:i:s'),
            ]);
        }

        return $this->json(['ok' => true, 'message' => count($uploads) . ' file' . (count($uploads) > 1 ? 's' : '') . ' attached to ' . $quote['po_number'] . '.', 'files' => $files->forQuote($id)]);
    }

    /** Removes one attached file (admins and users). JSON. */
    public function deleteFile(int $fileId)
    {
        $files = new \App\Models\QuoteFileModel();
        $f     = \App\Models\QuoteFileModel::ready() ? $files->find($fileId) : null;
        if (! $f) {
            throw PageNotFoundException::forPageNotFound();
        }
        $this->own((int) $f['quote_id']);
        if (! $this->isStaff()) {
            return $this->forbidden();
        }
        @unlink(\App\Models\QuoteFileModel::fileDir() . $f['stored_name']);
        $files->delete($fileId);

        return $this->json(['ok' => true, 'message' => '"' . $f['name'] . '" removed.', 'files' => $files->forQuote((int) $f['quote_id'])]);
    }

    /** Downloads an attached file (anyone who can open its quote / order). */
    public function file(int $fileId)
    {
        $f = \App\Models\QuoteFileModel::ready() ? (new \App\Models\QuoteFileModel())->find($fileId) : null;
        if (! $f) {
            throw PageNotFoundException::forPageNotFound();
        }
        $this->own((int) $f['quote_id']);
        $path = \App\Models\QuoteFileModel::fileDir() . $f['stored_name'];
        if (! is_file($path)) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $this->response->download($path, null)->setFileName($f['name']);
    }

    /**
     * Admins and users run the whole "Pass to order" process (cut list, acknowledgement, signature, order).
     * Dealers only sign: that sends the quote to production and notifies the admins and users.
     */
    private function isStaff(): bool
    {
        return in_array(session('user_role'), ['admin', 'user'], true);
    }

    /** Admins and users may pass a quote to an order without a signature; dealers never. */
    private function canPassUnsigned(): bool
    {
        return $this->isStaff();
    }

    private function userName($id): ?string
    {
        $u = $id ? (new \App\Models\UserModel())->select('name')->find($id) : null;

        return $u['name'] ?? null;
    }

    /** The quote, or 404 when it does not exist or belongs to another client than the signed-in dealer's. */
    private function own(int $id): array
    {
        $quote = $this->quotes->find($id);
        if (! $quote || $this->notDealersClient($quote['client_id'])) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $quote;
    }

    /** A dealer's quote that was sent to production: like an order, they only change the project, job site and notes. */
    private function dealerLocked(array $quote): bool
    {
        return session('user_role') === 'dealer' && ! empty($quote['prod_requested_at']);
    }

    private function forbidden()
    {
        return $this->json(['ok' => false, 'error' => 'Only admins and users can do this.'], 403);
    }

    /** The customer signs on this screen. */
    public function saveSignature(int $id)
    {
        $quote = $this->own($id);
        if ($this->hasOrder($id)) {
            return $this->json(['ok' => false, 'error' => 'This quote is already an order.'], 409);
        }
        if ($this->dealerLocked($quote)) {
            return $this->json(['ok' => false, 'error' => 'This quote was already sent to production.'], 409);
        }
        if (! $this->request->getPost('accept')) {
            return $this->json(['ok' => false, 'error' => 'Confirm that the customer accepts the quote and the cut list.'], 422);
        }

        $err = \App\Libraries\Signatures::store($quote, (string) $this->request->getPost('signature'), (string) $this->request->getPost('name'), 'in_person', $this->request->getIPAddress());
        if ($err) {
            return $this->json(['ok' => false, 'error' => $err], 422);
        }

        // A dealer's signature is their request to send the quote to production.
        if (! $this->isStaff()) {
            $this->requestProduction($quote);

            return $this->json(['ok' => true, 'requested' => true]);
        }

        return $this->json(['ok' => true]);
    }

    /** Marks the quote as waiting for production and tells every admin and user. */
    private function requestProduction(array $quote): void
    {
        $this->quotes->update($quote['id'], ['prod_requested_at' => date('Y-m-d H:i:s'), 'prod_requested_by' => session('user_id')]);

        $client = $quote['client_id'] ? (new ClientModel())->find($quote['client_id']) : null;
        $cust   = QuoteModel::customer($quote, $client);
        $who    = $cust['company'] !== '' ? $cust['company'] : $cust['name'];

        $notes = new \App\Models\NotificationModel();
        $notes->closeForQuote((int) $quote['id'], 'production_request');   // a new request replaces an older one
        $notes->toStaff([
            'type'     => 'production_request',
            'title'    => "{$who} wants to send {$quote['po_number']} to production",
            'body'     => 'Signed by ' . trim((string) $this->request->getPost('name')) . ' · requested by ' . session('user_name'),
            'url'      => 'quotes?order=' . $quote['id'],
            'quote_id' => $quote['id'],
        ]);
    }

    /** After the signature: name, PO / reference and date printed on the quote's acceptance lines. */
    public function saveAcceptance(int $id)
    {
        $quote = $this->own($id);
        if (! $this->isStaff()) {
            return $this->forbidden();
        }
        if ($quote['sign_status'] !== 'signed') {
            return $this->json(['ok' => false, 'error' => 'The quote has to be signed first.'], 422);
        }

        $name = trim((string) $this->request->getPost('name'));
        $ref  = trim((string) $this->request->getPost('reference'));
        $date = trim((string) $this->request->getPost('date'));
        if ($name === '' || mb_strlen($name) > 120) {
            return $this->json(['ok' => false, 'error' => 'Type the name of the person who accepted the quote.'], 422);
        }
        if (mb_strlen($ref) > 120) {
            return $this->json(['ok' => false, 'error' => 'The PO / reference is too long (120 characters max).'], 422);
        }
        if (! $this->isDate($date)) {
            return $this->json(['ok' => false, 'error' => 'Choose a valid date.'], 422);
        }

        $this->quotes->update($id, ['accept_name' => $name, 'accept_reference' => $ref !== '' ? $ref : null, 'accept_date' => $date]);

        return $this->json(['ok' => true, 'message' => 'Acceptance details saved. They now print on the quote.']);
    }

    /** Emails the customer a link to review and sign from their phone. */
    public function requestSignature(int $id)
    {
        $quote = $this->own($id);
        if (! $this->isStaff()) {
            return $this->forbidden();
        }
        if ($this->hasOrder($id)) {
            return $this->json(['ok' => false, 'error' => 'This quote is already an order.'], 409);
        }
        if (! \App\Libraries\Mailer::configured()) {
            return $this->json(['ok' => false, 'error' => 'Email is not configured. Set it up in Settings → Email.'], 422);
        }

        $to      = trim((string) $this->request->getPost('to'));
        $message = trim((string) $this->request->getPost('message'));
        if (! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return $this->json(['ok' => false, 'error' => 'Enter a valid email for the customer.'], 422);
        }
        if (mb_strlen($message) > 3000) {
            return $this->json(['ok' => false, 'error' => 'The message is too long.'], 422);
        }

        // A new link replaces any earlier one.
        $token  = \App\Libraries\Signatures::newToken($id, $to);
        $client = $quote['client_id'] ? (new ClientModel())->find($quote['client_id']) : null;
        $res    = (new \App\Libraries\Mailer())->send([
            'to' => $to, 'subject' => 'Please review and sign quote ' . $quote['po_number'] . ' — ' . gt_setting('app_name', 'Glass Trust'),
            'view' => 'emails/sign_request',
            'data' => [
                'message' => $message, 'quote' => $quote, 'cust' => QuoteModel::customer($quote, $client),
                'items' => (new QuoteItemModel())->where('quote_id', $id)->orderBy('position')->findAll(),
                'link' => site_url('sign/' . $token), 'days' => \App\Libraries\Signatures::TTL_DAYS,
            ],
        ]);

        if (! $res['ok']) {
            $this->quotes->update($id, ['sign_status' => 'none', 'sign_token_hash' => null, 'sign_sent_to' => null, 'sign_sent_at' => null, 'sign_expires_at' => null]);

            return $this->json(['ok' => false, 'error' => 'The email could not be sent: ' . $res['error']], 502);
        }

        return $this->json(['ok' => true, 'message' => "Signature request sent to {$to}."]);
    }

    /** The saved signature image (only for signed-in users). */
    public function signatureImage(int $id)
    {
        $quote = $this->own($id);
        $path  = \App\Libraries\Signatures::path($quote['signature_file']);
        if (! $path) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $this->response->setHeader('Content-Type', 'image/png')->setHeader('Cache-Control', 'private, max-age=3600')->setBody(file_get_contents($path));
    }

    /** Turns the quote into an order. Signed quotes only — except admins/users, who may skip the signature. */
    public function toOrder(int $id)
    {
        $quote  = $this->own($id);
        $orders = new \App\Models\OrderModel();
        if (! $this->isStaff()) {
            return $this->forbidden();
        }

        if ($existing = $orders->where('quote_id', $id)->first()) {
            return $this->json(['ok' => false, 'error' => "This quote is already order {$existing['order_number']}."], 409);
        }
        if (! (new QuoteItemModel())->where('quote_id', $id)->countAllResults()) {
            return $this->json(['ok' => false, 'error' => 'The quote has no items.'], 422);
        }

        $signed = $quote['sign_status'] === 'signed';
        if (! $signed) {
            if (! $this->canPassUnsigned()) {
                return $this->json(['ok' => false, 'error' => 'Dealers must have the quote signed before it becomes an order.'], 403);
            }
            if (! $this->request->getPost('unsigned')) {
                return $this->json(['ok' => false, 'error' => 'The quote needs to be signed first.'], 422);
            }
        }

        $db = \Config\Database::connect();
        $db->transStart();
        $orderId = $orders->insert([
            'order_number' => $orders->nextNumber(), 'quote_id' => $id, 'signed' => $signed ? 1 : 0,
            'unsigned_by'  => $signed ? null : session('user_id'), 'status' => 'new', 'created_by' => session('user_id'),
        ]);
        $this->quotes->update($id, ['status' => 'approved']);
        (new QuoteItemModel())->where('quote_id', $id)->set('status', 'ordered')->update();
        $db->transComplete();

        if (! $db->transStatus()) {
            return $this->json(['ok' => false, 'error' => 'The order could not be created. Please try again.'], 500);
        }
        $order = $orders->find($orderId);
        $notes = new \App\Models\NotificationModel();
        $notes->closeForQuote($id, 'production_request');
        // The customer's dealers hear that their quote went to production.
        if ($quote['client_id']) {
            $notes->toDealers((int) $quote['client_id'], [
                'type'     => 'order_created',
                'title'    => "{$quote['po_number']} was passed to production",
                'body'     => "It is now order {$order['order_number']}" . ($quote['project_name'] ? " · {$quote['project_name']}" : '') . '.',
                'url'      => "orders/{$orderId}",
                'quote_id' => $id,
            ]);
        }

        return $this->json(['ok' => true, 'order' => ['id' => (int) $orderId, 'number' => $order['order_number']], 'url' => site_url('orders')]);
    }

    /** The order acknowledgement PDF (preview / download). */
    public function acknowledgement(int $id)
    {
        $quote = $this->own($id);
        if (! $this->isStaff()) {
            return $this->response->setStatusCode(403)->setBody('Only admins and users can open the acknowledgement.');
        }
        $name = \App\Libraries\Acknowledgement::fileName($quote);

        return $this->response
            ->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', ($this->request->getGet('download') ? 'attachment' : 'inline') . '; filename="' . $name . '"')
            ->setHeader('Cache-Control', 'private, no-store')
            ->setBody((new \App\Libraries\Acknowledgement())->build($quote));
    }

    /** Emails the acknowledgement PDF to the customer. */
    public function sendAcknowledgement(int $id)
    {
        $quote = $this->own($id);
        if (! $this->isStaff()) {
            return $this->forbidden();
        }
        if (! \App\Libraries\Mailer::configured()) {
            return $this->json(['ok' => false, 'error' => 'Email is not configured. Set it up in Settings → Email.'], 422);
        }

        $to      = trim((string) $this->request->getPost('to'));
        $cc      = trim((string) $this->request->getPost('cc'));
        $message = trim((string) $this->request->getPost('message'));
        if (! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return $this->json(['ok' => false, 'error' => 'Enter a valid email for the customer.'], 422);
        }
        if ($cc !== '' && ! filter_var($cc, FILTER_VALIDATE_EMAIL)) {
            return $this->json(['ok' => false, 'error' => 'Enter a valid CC email, or leave it empty.'], 422);
        }
        if (mb_strlen($message) > 3000) {
            return $this->json(['ok' => false, 'error' => 'The message is too long.'], 422);
        }

        $client = $quote['client_id'] ? (new ClientModel())->find($quote['client_id']) : null;
        $res    = (new \App\Libraries\Mailer())->send([
            'to' => $to, 'cc' => $cc, 'subject' => 'Order acknowledgement ' . $quote['po_number'] . ' — ' . gt_setting('app_name', 'Glass Trust'),
            'view' => 'emails/acknowledgement',
            'data' => [
                'message' => $message, 'quote' => $quote, 'cust' => QuoteModel::customer($quote, $client),
                'items' => (new QuoteItemModel())->where('quote_id', $id)->where('replaces_item_id', null)->orderBy('position')->findAll(),
            ],
            'attachments' => [[
                'content' => (new \App\Libraries\Acknowledgement())->build($quote),
                'name'    => \App\Libraries\Acknowledgement::fileName($quote),
                'mime'    => 'application/pdf',
            ]],
        ]);
        if (! $res['ok']) {
            return $this->json(['ok' => false, 'error' => 'The email could not be sent: ' . $res['error']], 502);
        }

        $this->quotes->update($id, ['ack_sent_at' => date('Y-m-d H:i:s'), 'ack_sent_to' => $to]);

        return $this->json(['ok' => true, 'message' => "Acknowledgement sent to {$to}."]);
    }

    private function hasOrder(int $id): bool
    {
        return (new \App\Models\OrderModel())->where('quote_id', $id)->countAllResults() > 0;
    }

    /** Sends the quote by email (needs Settings → Email). */
    public function sendEmail(int $id)
    {
        $quote = $this->own($id);
        $back  = '/quotes';
        if (session('user_role') === 'dealer' && ($this->hasOrder($id) || $this->dealerLocked($quote))) {
            return redirect()->to($back)->with('errors', ['Dealers can only view their orders and quotes sent to production.']);
        }

        if (! \App\Libraries\Mailer::configured()) {
            return redirect()->to($back)->with('errors', ['Email is not configured. Set it up in Settings → Email.']);
        }
        [$to, $cc, $subject, $message, $errors] = $this->mailFields();
        if ($errors) {
            return redirect()->to($back)->with('errors', $errors);
        }

        $items  = (new QuoteItemModel())->where('quote_id', $id)->orderBy('position')->findAll();
        $client = $quote['client_id'] ? (new ClientModel())->find($quote['client_id']) : null;

        $res = (new \App\Libraries\Mailer())->send([
            'to' => $to, 'cc' => $cc, 'subject' => $subject, 'view' => 'emails/quote',
            'data' => ['message' => $message, 'quote' => $quote, 'items' => $items, 'cust' => QuoteModel::customer($quote, $client)],
        ]);

        return $res['ok']
            ? redirect()->to($back)->with('success', "Quote {$quote['po_number']} sent to {$to}.")
            : redirect()->to($back)->with('errors', ['The email could not be sent: ' . $res['error']]);
    }

    /** @return array{0:string,1:string,2:string,3:string,4:string[]} to, cc, subject, message, errors */
    private function mailFields(): array
    {
        $p       = $this->request->getPost();
        $to      = trim((string) ($p['mail_to'] ?? ''));
        $cc      = trim((string) ($p['mail_cc'] ?? ''));
        $subject = trim((string) ($p['mail_subject'] ?? ''));
        $message = trim((string) ($p['mail_message'] ?? ''));
        $errors  = [];

        if (! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Enter a valid recipient email.';
        }
        if ($cc !== '' && ! filter_var($cc, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Enter a valid CC email, or leave it empty.';
        }
        if ($subject === '' || mb_strlen($subject) > 200) {
            $errors[] = 'Enter a subject (200 characters max).';
        }
        if (mb_strlen($message) > 3000) {
            $errors[] = 'The message is too long (3000 characters max).';
        }

        return [$to, $cc, $subject, $message, $errors];
    }

    public function create()
    {
        [$quote, $items, $errors, $newClient] = $this->collect(null);
        if ($errors) {
            return redirect()->to('/quotes/new')->withInput()->with('errors', $errors);
        }
        if ($dup = $this->quotes->poExists($quote['po_number'])) {
            return $this->duplicate('/quotes/new', $dup);
        }

        $db = \Config\Database::connect();
        $db->transStart();
        $quote = $this->withNewClient($quote, $newClient);
        $id = $this->quotes->insert($quote + ['created_by' => session('user_id')]);
        $this->saveItems((int) $id, $items);
        $this->saveClientEmail($quote);
        $db->transComplete();

        if (! $db->transStatus()) {
            return redirect()->to('/quotes/new')->withInput()->with('errors', ['The quote could not be saved. Please try again.']);
        }

        // Stay on the quote: the same form, now in edit mode (no jump to the list).
        return redirect()->to("/quotes/{$id}/edit")->with('success', "Quote {$quote['po_number']} created.");
    }

    /**
     * Saves the quote. The edit form calls this with fetch (AJAX) and gets JSON back, so the page
     * stays exactly where it is; a normal form post falls back to redirecting to the edit page.
     */
    public function update(int $id)
    {
        $current = $this->own($id);
        $ajax    = $this->request->isAJAX();
        $back    = "/quotes/{$id}/edit";

        if ($order = (new \App\Models\OrderModel())->where('quote_id', $id)->first()) {
            $msg = ["This quote is already order {$order['order_number']} and can no longer be edited."];

            return $ajax ? $this->json(['ok' => false, 'errors' => $msg], 423) : redirect()->to($back)->with('errors', $msg);
        }
        if ($this->dealerLocked($current)) {
            return $this->saveLockedFields($current, $ajax, $back);
        }

        [$quote, $items, $errors, $newClient] = $this->collect($id);
        if ($errors) {
            return $ajax ? $this->json(['ok' => false, 'errors' => $errors], 422) : redirect()->to($back)->withInput()->with('errors', $errors);
        }
        if ($dup = $this->quotes->poExists($quote['po_number'], $id)) {
            return $ajax ? $this->json(['ok' => false, 'duplicate' => $this->dupInfo($dup)], 409) : $this->duplicate($back, $dup);
        }

        $itemModel = new QuoteItemModel();
        $before    = $itemModel->where('quote_id', $id)->findAll();
        $existing  = array_column($before, 'uid');

        $db = \Config\Database::connect();
        $db->transStart();
        $quote = $this->withNewClient($quote, $newClient);
        $this->quotes->update($id, $quote);
        $itemModel->where('quote_id', $id)->delete();
        // Lines that were already on the quote keep their ID; new lines get a fresh one.
        $uids = $this->saveItems($id, $items, $existing);
        // Lines taken off because no Glass Sheet can hold them are kept for the acknowledgement.
        (new \App\Models\QuoteRemovedItemModel())->recordRemoved($id, $before, $uids);
        $this->saveClientEmail($quote);
        $db->transComplete();

        if (! $db->transStatus()) {
            $msg = ['The quote could not be saved. Please try again.'];

            return $ajax ? $this->json(['ok' => false, 'errors' => $msg], 500) : redirect()->to($back)->withInput()->with('errors', $msg);
        }

        $message = "Quote {$quote['po_number']} updated." . ($this->clientEmail !== null ? ' The client email was updated.' : '');
        // An admin may change a quote the customer sent to production (emails, items...): it stays "Production requested".
        $keepRequest = session('user_role') === 'admin' && ! empty($current['prod_requested_at']);
        if ($keepRequest) {
            $message .= ' It is still Production requested.';
        } elseif ($current['sign_status'] !== 'none') {
            // The customer signed (or was sent) a different version: the signature no longer applies.
            \App\Libraries\Signatures::reset($current);
            $message .= ' The signature was cleared because the quote changed.';
        }
        if (! $ajax) {
            return redirect()->to($back)->with('success', $message);
        }
        if ($newClient) {
            // A walk-in was saved as a client: reload so the form shows the new client.
            session()->setFlashdata('success', $message . ' The client was created.');

            return $this->json(['ok' => true, 'reload' => true]);
        }

        return $this->json(['ok' => true, 'message' => $message, 'po_number' => $quote['po_number'], 'uids' => $uids]);
    }

    /** Saves the client email an admin changed on the quote (it is the client's email in Clients too). */
    private function saveClientEmail(array $quote): void
    {
        if ($this->clientEmail !== null && ! empty($quote['client_id'])) {
            (new ClientModel())->update((int) $quote['client_id'], ['email' => $this->clientEmail !== '' ? $this->clientEmail : null]);
        }
    }

    /** Sent to production: a dealer saves only the project, job site and notes (items, prices and signature stay). */
    private function saveLockedFields(array $quote, bool $ajax, string $back)
    {
        $p       = $this->request->getPost();
        $notes   = trim((string) ($p['notes'] ?? ''));
        $project = trim((string) ($p['project_name'] ?? ''));
        $address = trim((string) ($p['job_address'] ?? ''));
        $errors  = [];
        if (mb_strlen($project) > 150 || mb_strlen($address) > 255) {
            $errors[] = 'The project name (150) or job site address (255) is too long.';
        }
        if (mb_strlen($notes) > 2000) {
            $errors[] = 'The notes are too long (2000 characters max).';
        }
        if ($errors) {
            return $ajax ? $this->json(['ok' => false, 'errors' => $errors], 422) : redirect()->to($back)->with('errors', $errors);
        }

        $this->quotes->update($quote['id'], [
            'notes'        => $notes !== '' ? $notes : null,
            'project_name' => $project !== '' ? $project : null,
            'job_address'  => $address !== '' ? $address : null,
        ]);
        $message = "Quote {$quote['po_number']} updated.";

        return $ajax ? $this->json(['ok' => true, 'message' => $message, 'po_number' => $quote['po_number']]) : redirect()->to($back)->with('success', $message);
    }

    private function json(array $payload, int $status = 200)
    {
        // The CSRF token rotates on every request: hand the next one back so the form can keep saving.
        return $this->response->setStatusCode($status)->setJSON($payload + ['csrf' => ['name' => csrf_token(), 'hash' => csrf_hash()]]);
    }
    public function delete(int $id)
    {
        $quote = $this->own($id);
        if ((new \App\Models\OrderModel())->where('quote_id', $id)->countAllResults() > 0) {
            return redirect()->to('/quotes')->with('errors', ['This quote became an order and cannot be deleted.']);
        }
        if ($this->dealerLocked($quote)) {
            return redirect()->to('/quotes')->with('errors', ['This quote was sent to production and cannot be deleted.']);
        }
        // A quote sent to production by the customer: tell them the order was rejected (built before the items are deleted).
        $rejectMail = ! empty($quote['prod_requested_at']) ? $this->rejectionMail($quote) : null;

        \App\Libraries\Signatures::reset($this->own($id));
        (new QuoteItemModel())->where('quote_id', $id)->delete();
        (new \App\Models\QuoteRemovedItemModel())->where('quote_id', $id)->delete();
        (new \App\Models\QuoteFileModel())->removeAll($id);
        $this->quotes->delete($id);

        if ($rejectMail === null) {
            return redirect()->to('/quotes')->with('success', 'Quote deleted.');
        }
        (new \App\Models\NotificationModel())->closeForQuote($id, 'production_request');
        if ($rejectMail['to'] === '') {
            return redirect()->to('/quotes')->with('success', 'Quote deleted.')->with('errors', ['No rejection email was sent: the customer has no email address.']);
        }
        if (! \App\Libraries\Mailer::configured()) {
            return redirect()->to('/quotes')->with('success', 'Quote deleted.')->with('errors', ['No rejection email was sent: email is not configured (Settings → Email).']);
        }
        $res = (new \App\Libraries\Mailer())->send($rejectMail);

        return $res['ok']
            ? redirect()->to('/quotes')->with('success', "Quote deleted. The customer was notified at {$rejectMail['to']} that order {$quote['po_number']} was rejected.")
            : redirect()->to('/quotes')->with('success', 'Quote deleted.')->with('errors', ['The rejection email could not be sent: ' . $res['error']]);
    }

    /** Email for the customer who sent the quote to production: their order was rejected. Goes to the dealer who requested it, CC the client's email. */
    private function rejectionMail(array $quote): array
    {
        $client = $quote['client_id'] ? (new ClientModel())->find($quote['client_id']) : null;
        $cust   = QuoteModel::customer($quote, $client);
        $user   = $quote['prod_requested_by'] ? (new \App\Models\UserModel())->select('name, email')->find($quote['prod_requested_by']) : null;

        $valid = static fn ($e) => filter_var(trim((string) $e), FILTER_VALIDATE_EMAIL) ? trim((string) $e) : '';
        $to    = $valid($user['email'] ?? '');
        $cc    = $valid($cust['email'] ?? '');
        if ($to === '') {
            [$to, $cc] = [$cc, ''];
        }
        if (strcasecmp($to, $cc) === 0) {
            $cc = '';
        }

        return [
            'to' => $to, 'cc' => $cc,
            'subject' => 'Order ' . $quote['po_number'] . ' rejected — ' . gt_setting('app_name', 'Glass Trust'),
            'view' => 'emails/production_rejected',
            'data' => [
                'quote' => $quote, 'cust' => $cust,
                'name' => ($user['name'] ?? '') ?: $cust['name'],
                'requestedAt' => date('M j, Y', strtotime((string) $quote['prod_requested_at'])),
                'items' => (new QuoteItemModel())->where('quote_id', $quote['id'])->where('replaces_item_id', null)->orderBy('position')->findAll(),
            ],
        ];
    }

    /** JSON: is this PO free? Also returns the next suggested PO. */
    public function checkPo()
    {
        $po    = (string) $this->request->getGet('po');
        $id    = $this->request->getGet('id');
        $found = $po !== '' ? $this->quotes->poExists($po, $id ? (int) $id : null) : null;

        return $this->response->setJSON([
            'exists' => (bool) $found,
            'next'   => $this->quotes->nextPo(),
        ]);
    }

    // ------------------------------------------------------------------

    private function form(?array $quote, array $items, string $active, string $title)
    {
        $glass = (new GlassModel())->orderBy('thickness')->orderBy('laminate')->orderBy('interior_glass')->orderBy('exterior_tint')->findAll();
        // Only active glass can be picked, plus any glass this quote already uses.
        $used  = array_column($items, 'glass_id');
        $glass = array_values(array_filter($glass, static fn ($g) => (int) $g['is_active'] === 1 || in_array((int) $g['id'], array_map('intval', $used), true)));

        $clients = (new ClientModel())->orderBy('name')->findAll();
        $current = $quote['client_id'] ?? null;
        $clients = array_values(array_filter($clients, static fn ($c) => (int) $c['is_active'] === 1 || (int) $c['id'] === (int) $current));
        $dealer  = session('user_role') === 'dealer';
        if ($dealer) {
            // A dealer quotes only for the client their user is linked to.
            $clients = array_values(array_filter([$this->dealerClient()]));
        }

        return view('quotes/form', [
            'active'     => $active,
            'title'      => $title,
            'quote'      => $quote,
            'items'      => $items,
            'glassList'  => $glass,
            'clients'    => $clients,
            'nextPo'     => $this->quotes->nextPo(),
            'order'      => $quote ? (new \App\Models\OrderModel())->where('quote_id', $quote['id'])->first() : null,
            'limits'     => $this->limits(),
            // Active sheet sizes of each glass, to warn about pieces bigger than every sheet.
            'sheetSizes' => QuoteItemModel::sheetSizes(),
            'defaultTax' => $this->defaultTax(),
            'dealer'     => $dealer,
            'requestLock' => $quote !== null && $this->dealerLocked($quote),
        ]);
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

    /**
     * Validates the posted quote and computes every amount on the server.
     *
     * @return array{0:array,1:array,2:string[]} [quote row, item rows, errors]
     */
    private function collect(?int $id): array
    {
        $p      = $this->request->getPost();
        $errors = [];
        $num    = static fn ($v) => is_numeric($v) ? (float) $v : null;

        // --- header ---
        // The PO is generated when the quote is created and never changes: a posted value is ignored.
        $po = $id !== null ? (string) ($this->quotes->find($id)['po_number'] ?? '') : $this->quotes->nextPo();

        // A dealer always quotes for their own client, at that client's prices, with no discount or charges of their own.
        $dealer = session('user_role') === 'dealer';
        if ($dealer) {
            $own = $this->dealerClient();
            if (! $own) {
                return [[], [], ['Your user is not linked to a client yet. Ask an admin to link it in Users.'], null];
            }
            $p['customer_type'] = 'client';
            $p['client_id']     = (string) $own['id'];
            unset($p['save_client']);
            // Dates and status are set by staff: a new quote starts today, valid 30 days, as a draft.
            $saved = $id !== null ? $this->quotes->find($id) : null;
            $p['status']      = $saved['status'] ?? 'draft';
            $p['quote_date']  = $saved['quote_date'] ?? date('Y-m-d');
            $p['valid_until'] = $saved ? (string) ($saved['valid_until'] ?? '') : date('Y-m-d', strtotime('+30 days'));
        }

        // Customer: a client from the list, or a walk-in typed in (optionally saved as a new client).
        $type      = ($p['customer_type'] ?? 'client') === 'walkin' ? 'walkin' : 'client';
        $client    = null;
        $newClient = null;
        $walkin    = ['walkin_name' => null, 'walkin_company' => null, 'walkin_phone' => null, 'walkin_email' => null, 'walkin_address' => null, 'walkin_tax_exempt' => 0, 'walkin_tax_id' => null];
        $walkinExempt = false;

        if ($type === 'client') {
            $client = ctype_digit((string) ($p['client_id'] ?? '')) ? (new ClientModel())->find((int) $p['client_id']) : null;
            if (! $client) {
                $errors[] = 'Select a client.';
            } elseif (session('user_role') === 'admin' && array_key_exists('client_email', $p)) {
                // An admin may change the client's email right on the quote (also on a quote sent to production).
                $ce = strtolower(trim((string) $p['client_email']));
                if ($ce !== strtolower(trim((string) $client['email']))) {
                    if ($ce !== '' && (! filter_var($ce, FILTER_VALIDATE_EMAIL) || mb_strlen($ce) > 190)) {
                        $errors[] = 'Enter a valid client email.';
                    } elseif ($ce !== '' && (new ClientModel())->where('email', $ce)->where('id !=', (int) $client['id'])->first()) {
                        $errors[] = 'Another client already uses this email.';
                    } else {
                        $this->clientEmail = $ce;
                    }
                }
            }
        } else {
            $name    = trim((string) ($p['walkin_name'] ?? ''));
            $company = trim((string) ($p['walkin_company'] ?? ''));
            $phone   = trim((string) ($p['walkin_phone'] ?? ''));
            $email   = strtolower(trim((string) ($p['walkin_email'] ?? '')));
            $address = trim((string) ($p['walkin_address'] ?? ''));
            $walkinExempt = ! empty($p['walkin_tax_exempt']);
            $taxId   = $walkinExempt ? trim((string) ($p['walkin_tax_id'] ?? '')) : '';
            if (mb_strlen($taxId) > 40) {
                $errors[] = 'The tax ID / resale certificate can have up to 40 characters.';
            }

            if ($name === '') {
                $errors[] = 'Enter the customer name for the walk-in quote.';
            } elseif (mb_strlen($name) > 120 || mb_strlen($company) > 120) {
                $errors[] = 'The customer name and company can have up to 120 characters.';
            }
            if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Enter a valid customer email.';
            }
            if (mb_strlen($phone) > 40 || mb_strlen($address) > 255) {
                $errors[] = 'The customer phone or address is too long.';
            }

            $walkin = [
                'walkin_name' => $name ?: null, 'walkin_company' => $company ?: null, 'walkin_phone' => $phone ?: null,
                'walkin_email' => $email ?: null, 'walkin_address' => $address ?: null,
                'walkin_tax_exempt' => $walkinExempt ? 1 : 0, 'walkin_tax_id' => $taxId ?: null,
            ];

            // "Also save as a client": create it with its own price list, unless it already exists.
            if (! empty($p['save_client']) && $name !== '' && ! $errors) {
                $clients = new ClientModel();
                if ($email !== '' && $clients->where('email', $email)->first()) {
                    $errors[] = 'A client with this email already exists. Switch to “Existing client” and pick them from the list.';
                } elseif ($clients->where(['name' => $name, 'company' => $company])->first()) {
                    $errors[] = 'A client with this name and company already exists. Switch to “Existing client” and pick them from the list.';
                } else {
                    $newClient = [
                        'client_type' => $company !== '' ? 'company' : 'individual', 'name' => $name, 'company' => $company,
                        'email' => $email ?: null, 'phone' => $phone ?: null, 'address' => $address ?: null,
                        'payment_terms' => 'Due on receipt', 'tax_exempt' => $walkinExempt ? 1 : 0, 'tax_id' => $taxId ?: null, 'is_active' => 1,
                    ];
                }
            }
        }
        $status = $p['status'] ?? 'draft';
        if (! isset(QuoteModel::STATUSES[$status])) {
            $errors[] = 'Select a valid status.';
        }

        $date = $p['quote_date'] ?? '';
        if (! $this->isDate($date)) {
            $errors[] = 'Enter a valid quote date.';
        }
        $valid = trim((string) ($p['valid_until'] ?? ''));
        if ($valid !== '' && ! $this->isDate($valid)) {
            $errors[] = 'Enter a valid “valid until” date.';
        } elseif ($valid !== '' && $this->isDate($date) && $valid < $date) {
            $errors[] = 'The “valid until” date cannot be before the quote date.';
        }

        $discount = $num($p['discount_percent'] ?? 0) ?? 0.0;
        $tax      = $num($p['tax_percent'] ?? 0) ?? 0.0;
        $delivery = $num($p['delivery_price'] ?? 0) ?? 0.0;
        $extra    = $num($p['extra_amount'] ?? 0) ?? 0.0;
        $extraLbl = trim((string) ($p['extra_label'] ?? ''));
        // Super Rush: every item is priced with the glass's super rush price per sq ft.
        $rush     = ! empty($p['super_rush']);
        // Production time in days (admins and users): empty = the lead time of Settings. Dealers never change it.
        $staff    = in_array(session('user_role'), ['admin', 'user'], true);
        $prodDays = $staff ? \App\Libraries\LeadTimes::cleanDays($p['production_days'] ?? '') : null;
        if ($prodDays === false) {
            $errors[] = 'Production time must be a whole number of days from 1 to 365, or empty for the default.';
            $prodDays = null;
        }
        if ($delivery < 0 || $delivery > 9999999 || $extra < 0 || $extra > 9999999) {
            $errors[] = 'Delivery and the extra charge must be between 0 and 9,999,999.';
        }
        if ($dealer) {
            // Only staff set these: a new quote gets the standard tax and nothing else, an edit keeps what staff saved.
            $discount = (float) ($saved['discount_percent'] ?? 0);
            $tax      = $saved ? (float) $saved['tax_percent'] : $this->defaultTax();
            $delivery = (float) ($saved['delivery_price'] ?? 0);
            $extra    = (float) ($saved['extra_amount'] ?? 0);
            $extraLbl = (string) ($saved['extra_label'] ?? '');
            $p['terms'] = $saved ? (string) ($saved['terms'] ?? '') : QuoteModel::DEFAULT_TERMS;
        }
        if (mb_strlen($extraLbl) > 60) {
            $errors[] = 'The extra charge label is too long (60 characters max).';
        }
        if ($extra > 0 && $extraLbl === '') {
            $extraLbl = 'Extra charge';
        }

        if ($discount < 0 || $discount > 100 || $tax < 0 || $tax > 100) {
            $errors[] = 'Discount and tax must be between 0 and 100%.';
        }
        if (($client && (int) $client['tax_exempt'] === 1) || $walkinExempt) {
            $tax = 0.0; // tax-exempt customers are never taxed
        }

        // --- items ---
        $glassMap = [];
        foreach ((new GlassModel())->findAll() as $g) {
            $glassMap[(int) $g['id']] = $g;
        }
        $limits = $this->limits();
        $items  = [];
        // Price per sq ft: the client's price list, else the glass's base (street) price; Super Rush overrides both.
        // Only admins may type another price; for everyone else a posted price is ignored.
        $admin        = session('user_role') === 'admin';
        $clientPrices = [];
        $clientRush   = [];   // the client's own Super Rush price (0 = use the glass's)
        if ($client) {
            foreach ((new \App\Models\ClientPriceModel())->listFor((int) $client['id']) as $r) {
                $clientPrices[(int) $r['glass_id']] = (float) $r['price'];
                $clientRush[(int) $r['glass_id']]   = \App\Models\ClientPriceModel::rushOf($r);
            }
        }
        // Editing: a line that keeps its glass, client and Super Rush keeps the price it was saved with (an admin may have set it).
        $savedPrices = [];
        if (! $admin && $id !== null) {
            $before = $this->quotes->find($id);
            if ($before && (int) ($before['super_rush'] ?? 0) === ($rush ? 1 : 0) && (int) ($before['client_id'] ?? 0) === (int) ($client['id'] ?? 0)) {
                foreach ((new QuoteItemModel())->where('quote_id', $id)->findAll() as $r) {
                    $savedPrices[$r['uid'] . ':' . $r['glass_id']] = (float) $r['price_sqft'];
                }
            }
        }
        // B/O (back order) checkbox of each line: only admins and users change it; anyone else keeps what was saved.
        $hasBo   = \Config\Database::connect()->fieldExists('back_order', 'quote_items');
        $savedBo = [];
        if ($hasBo && ! $staff && $id !== null) {
            foreach ((new QuoteItemModel())->where('quote_id', $id)->findAll() as $r) {
                $savedBo[$r['uid']] = (int) ($r['back_order'] ?? 0);
            }
        }
        $rows   = is_array($p['items'] ?? null) ? array_values($p['items']) : [];
        if (! $rows) {
            $errors[] = 'Add at least one item to the quote.';
        }

        foreach ($rows as $i => $r) {
            $n    = $i + 1;
            $gid  = (int) ($r['glass_id'] ?? 0);
            $w    = $num($r['width'] ?? null);
            $h    = $num($r['height'] ?? null);
            $qty  = ctype_digit((string) ($r['quantity'] ?? '')) ? (int) $r['quantity'] : 0;
            $pr   = $num($r['price'] ?? null);
            $mark = trim((string) ($r['mark'] ?? ''));
            $ref  = trim((string) ($r['reference'] ?? ''));
            $uid  = strtoupper(trim((string) ($r['uid'] ?? '')));
            if (! preg_match('/^GL-\d{6,}$/', $uid)) {
                $uid = '';
            }

            if (! isset($glassMap[$gid])) { $errors[] = "Item {$n}: select a glass."; continue; }
            $rushPrice = ($clientRush[$gid] ?? 0) > 0 ? $clientRush[$gid] : (float) ($glassMap[$gid]['price_super_rush_sqft'] ?? 0);
            if ($rush && $rushPrice <= 0) { $errors[] = "Item {$n}: this glass has no super rush price yet. Set it in Glass."; continue; }
            $listPrice = $rush ? $rushPrice : ($clientPrices[$gid] ?? (float) $glassMap[$gid]['price_sqft']);
            if (! $admin) {
                $pr = $savedPrices[$uid . ':' . $gid] ?? $listPrice;
            } elseif ($pr === null) {
                $pr = $listPrice; // never empty: an admin who clears the box gets the list price back
            }
            if ($w === null || $h === null || $w <= 0 || $h <= 0 || $w > 9999 || $h > 9999) { $errors[] = "Item {$n}: enter a valid width and height."; continue; }
            if ($limits && ! $this->fits($w, $h, $limits)) {
                $errors[] = sprintf('Item %d: %s" × %s" is outside the size you can make (%s" × %s" to %s" × %s").', $n, $this->t($w), $this->t($h), $this->t($limits['minW']), $this->t($limits['minH']), $this->t($limits['maxW']), $this->t($limits['maxH']));
                continue;
            }
            if ($qty < 1 || $qty > 99999) { $errors[] = "Item {$n}: quantity must be 1 or more."; continue; }
            if ($pr === null || $pr < 0 || $pr > 99999999) { $errors[] = "Item {$n}: enter a valid price."; continue; }
            if (mb_strlen($mark) > 60) { $errors[] = "Item {$n}: the mark is too long (60 characters max)."; continue; }
            if (mb_strlen($ref) > 180) { $errors[] = "Item {$n}: the reference is too long (180 characters max)."; continue; }

            $g    = $glassMap[$gid];
            // Billed square feet: each dimension is rounded up to the next whole inch (32 -> 32, 32.75 -> 33).
            $area = round(ceil(round($w, 3)) * ceil(round($h, 3)) / 144, 4);
            $items[] = [
                'uid'         => $uid,
                'position'    => $i,
                'mark'        => $mark,
                'reference'   => $ref !== '' ? $ref : null,
                'glass_id'    => $gid,
                'glass_label' => GlassModel::label($g),
                'description' => $g['description'],
                'width'       => round($w, 3), // measures keep 3 decimals
                'height'      => round($h, 3),
                'quantity'    => $qty,
                'price_sqft'  => round($pr, 2),
                'area_sqft'   => $area,
                'line_total'  => round($area * $qty * round($pr, 2), 2),
                'weight_lb'   => GlassModel::weightLb($area * $qty, $g['thickness']),
            ] + ($hasBo ? ['back_order' => $staff ? (! empty($r['back_order']) ? 1 : 0) : ($savedBo[$uid] ?? 0)] : []);
        }

        // --- totals ---
        $subtotal  = round(array_sum(array_column($items, 'line_total')), 2);
        $weight    = round(array_sum(array_column($items, 'weight_lb')), 2);
        $discAmt   = round($subtotal * $discount / 100, 2);
        $taxAmt    = round(($subtotal - $discAmt) * $tax / 100, 2);
        $delivery  = round(max(0, $delivery), 2);
        $extra     = round(max(0, $extra), 2);
        // Delivery and the extra charge are added after tax.
        $total     = round($subtotal - $discAmt + $taxAmt + $delivery + $extra, 2);

        $quote = [
            'po_number'        => $po,
            'client_id'        => $client ? (int) $client['id'] : null,
            'status'           => $status,
        ] + $walkin + [
            'quote_date'       => $date,
            'valid_until'      => $valid !== '' ? $valid : null,
            'project_name'     => trim((string) ($p['project_name'] ?? '')) ?: null,
            'job_address'      => trim((string) ($p['job_address'] ?? '')) ?: null,
            'terms'            => trim((string) ($p['terms'] ?? '')) ?: null,
            'notes'            => trim((string) ($p['notes'] ?? '')) ?: null,
            'subtotal'         => $subtotal,
            'discount_percent' => round($discount, 2),
            'discount_amount'  => $discAmt,
            'tax_percent'      => round($tax, 2),
            'tax_amount'       => $taxAmt,
            'delivery_price'   => $delivery,
            'extra_label'      => $extra > 0 ? $extraLbl : null,
            'extra_amount'     => $extra,
            'super_rush'       => $rush ? 1 : 0,
            'total'            => $total,
            'total_weight'     => $weight,
        ] + ($staff ? ['production_days' => $prodDays] : []);

        return [$quote, $items, $errors, $newClient];
    }

    /** Creates the client typed in a walk-in quote and links the quote to it. */
    private function withNewClient(array $quote, ?array $newClient): array
    {
        if (! $newClient) {
            return $quote;
        }
        $cid = (new ClientModel())->insert($newClient);
        (new \App\Models\ClientPriceModel())->seedForClient((int) $cid);

        return ['client_id' => (int) $cid, 'walkin_name' => null, 'walkin_company' => null, 'walkin_phone' => null, 'walkin_email' => null, 'walkin_address' => null, 'walkin_tax_exempt' => 0, 'walkin_tax_id' => null] + $quote;
    }

    /**
     * Inserts the quote's lines. A line keeps its ID when the ID already belongs to this quote;
     * otherwise it gets the next unique ID. Returns the IDs in line order.
     *
     * @param string[] $existing IDs this quote already had
     *
     * @return string[]
     */
    private function saveItems(int $quoteId, array $items, array $existing = []): array
    {
        $model = new QuoteItemModel();
        $used  = [];
        $uids  = [];

        foreach ($items as $i => $row) {
            $uid = (string) ($row['uid'] ?? '');
            if ($uid === '' || ! in_array($uid, $existing, true) || isset($used[$uid])) {
                $uid = $model->nextUid();
            }
            $used[$uid] = true;
            $uids[]     = $uid;
            $model->insert(['uid' => $uid, 'quote_id' => $quoteId, 'position' => $i] + $row);
        }

        return $uids;
    }
    private function isDate(string $v): bool
    {
        $d = \DateTime::createFromFormat('Y-m-d', $v);

        return $d && $d->format('Y-m-d') === $v;
    }

    private function t(float $n): string
    {
        return rtrim(rtrim(number_format($n, 3, '.', ''), '0'), '.');
    }

    /** Title, text and details of the quote that already uses a PO (for the "already exists" dialog). */
    private function dupInfo(array $existing): array
    {
        $client = $existing['client_id'] ? (new ClientModel())->find($existing['client_id']) : null;

        return [
            'title' => 'This PO already exists',
            'text'  => 'Every quote needs a unique PO number. Use a different one.',
            'rows'  => array_filter([
                'PO'     => $existing['po_number'],
                'Client' => $client ? $client['name'] . ($client['company'] !== '' ? ' — ' . $client['company'] : '') : ($existing['walkin_name'] ? $existing['walkin_name'] . ' (walk-in)' : null),
                'Date'   => $existing['quote_date'],
                'Total'  => '$' . number_format((float) $existing['total'], 2),
                'Status' => QuoteModel::STATUSES[$existing['status']] ?? $existing['status'],
            ]),
        ];
    }

    private function duplicate(string $back, array $existing)
    {
        $info = $this->dupInfo($existing);

        return redirect()->to($back)->withInput()
            ->with('duplicate_title', $info['title'])
            ->with('duplicate_text', $info['text'])
            ->with('duplicate', $info['rows']);
    }}
