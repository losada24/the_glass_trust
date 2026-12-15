<?php

namespace App\Controllers;

use App\Libraries\Signatures;
use App\Models\ClientModel;
use App\Models\OrderModel;
use App\Models\QuoteItemModel;
use App\Models\QuoteModel;
use CodeIgniter\Exceptions\PageNotFoundException;

/**
 * Public page the customer opens from the emailed link to review and sign a quote (works on a phone).
 * No login: access is the unguessable single-use token in the URL.
 */
class Sign extends BaseController
{
    public function show(string $token)
    {
        $quote = Signatures::findByToken($token);
        if (! $quote) {
            return $this->notice('Link not found', 'This signing link is not valid. Ask us to send you a new one.', 404);
        }
        if ((new OrderModel())->where('quote_id', $quote['id'])->countAllResults() > 0) {
            return $this->notice('Already processed', 'This quote has already been turned into an order. Nothing else is needed from you.');
        }
        if ($quote['sign_status'] === 'signed') {
            return $this->notice('Thank you!', 'This quote was signed on ' . date('F j, Y \a\t g:i A', strtotime((string) $quote['signed_at'])) . '. We will start working on your order.', 200, true);
        }
        if (! $quote['sign_expires_at'] || strtotime($quote['sign_expires_at']) < time()) {
            return $this->notice('Link expired', 'This signing link has expired. Ask us to send you a new one.', 410);
        }

        $client = $quote['client_id'] ? (new ClientModel())->find($quote['client_id']) : null;

        return view('sign/page', [
            'quote'  => $quote,
            'items'  => (new QuoteItemModel())->forQuote((int) $quote['id']),
            'cust'   => QuoteModel::customer($quote, $client),
            'token'  => $token,
        ]);
    }

    public function submit(string $token)
    {
        $quote = Signatures::findByToken($token);
        if (! $quote || $quote['sign_status'] !== 'pending' || ! $quote['sign_expires_at'] || strtotime($quote['sign_expires_at']) < time()) {
            return $this->json(['ok' => false, 'error' => 'This signing link is no longer valid.'], 410);
        }
        if ((new OrderModel())->where('quote_id', $quote['id'])->countAllResults() > 0) {
            return $this->json(['ok' => false, 'error' => 'This quote has already been processed.'], 409);
        }
        if (! $this->request->getPost('accept')) {
            return $this->json(['ok' => false, 'error' => 'Please confirm that you accept the quote and the cut list.'], 422);
        }

        $err = Signatures::store(
            $quote,
            (string) $this->request->getPost('signature'),
            (string) $this->request->getPost('name'),
            'email',
            $this->request->getIPAddress()
        );

        return $err
            ? $this->json(['ok' => false, 'error' => $err], 422)
            : $this->json(['ok' => true]);
    }

    private function json(array $payload, int $status = 200)
    {
        return $this->response->setStatusCode($status)->setJSON($payload + ['csrf' => ['name' => csrf_token(), 'hash' => csrf_hash()]]);
    }

    private function notice(string $title, string $text, int $status = 200, bool $ok = false)
    {
        return $this->response->setStatusCode($status)->setBody(view('sign/notice', ['title' => $title, 'text' => $text, 'ok' => $ok]));
    }
}
