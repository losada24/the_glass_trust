<?php

namespace App\Controllers;

use App\Models\BoxSheetModel;
use App\Models\NotificationModel;
use App\Models\OrderModel;
use App\Models\QuoteItemModel;
use App\Models\QuoteModel;
use CodeIgniter\Exceptions\PageNotFoundException;

/** Move order manually: find an order by PO, set the status of each glass by hand, and the order's status follows. */
class MoveOrder extends BaseController
{
    /** Line statuses where every piece of the line is already cut. */
    private const CUT = ['cut', 'packaged', 'ready', 'delivered'];

    public function index()
    {
        $q     = trim((string) $this->request->getGet('po'));
        $order = null;
        $quote = null;
        $lines = [];
        if ($q !== '') {
            $order = (new OrderModel())->select('orders.*')->join('quotes', 'quotes.id = orders.quote_id')
                ->groupStart()->where('quotes.po_number', strtoupper($q))->orWhere('orders.order_number', strtoupper($q))->groupEnd()
                ->first();
            if ($order) {
                $quote = (new QuoteModel())->find($order['quote_id']);
                $lines = (new QuoteItemModel())->forQuote((int) $order['quote_id']);
            }
        }
        $client = $quote && $quote['client_id'] ? (new \App\Models\ClientModel())->find($quote['client_id']) : null;

        return view('move_order/index', [
            'active' => 'move-order',
            'title'  => 'Move Order',
            'q'      => $q,
            'order'  => $order,
            'quote'  => $quote,
            'cust'   => $quote ? QuoteModel::customer($quote, $client) : null,
            'lines'  => $lines,
            'recent' => (new OrderModel())->listing(),
        ]);
    }

    public function save(int $id)
    {
        if (! in_array(session('user_role'), ['admin', 'user'], true)) {
            return redirect()->to('/move-order')->with('errors', ['Only admins and users can move orders.']);
        }
        $orders = new OrderModel();
        $order  = $orders->find($id) ?? throw PageNotFoundException::forPageNotFound();
        $quote  = (new QuoteModel())->find($order['quote_id']);
        $back   = redirect()->to('/move-order?po=' . rawurlencode((string) $quote['po_number']));
        $posted = (array) $this->request->getPost('status');
        $items  = new QuoteItemModel();
        $db     = \Config\Database::connect();
        $msgs   = [];
        $moved  = 0;

        $db->transStart();
        foreach ($items->where('quote_id', $order['quote_id'])->findAll() as $line) {
            $old = (string) ($line['status'] ?: 'ordered');
            $new = (string) ($posted[$line['id']] ?? $old);
            if ($new === $old || ! isset(QuoteItemModel::STATUSES[$new])) {
                continue;
            }
            $qty  = max(1, (int) $line['quantity']);
            $data = ['status' => $new];
            if (in_array($new, self::CUT, true)) {
                $data += ['cut_qty' => $qty, 'cut_units' => json_encode(range(1, $qty))];   // every piece counts as cut
            } elseif (in_array($old, self::CUT, true)) {
                // Back before "Cut": nothing of the line is cut, so it can't sit in a rack either.
                $data += ['cut_qty' => 0, 'cut_units' => null];
                $db->table('rack_pieces')->where('item_id', $line['id'])->delete();
            }
            if ($old === 'delivered') {
                $db->table('delivered_pieces')->where('item_id', $line['id'])->delete();   // it can be loaded again in Factory Point
            }
            $items->update($line['id'], $data);
            $msgs = array_merge($msgs, (new BoxSheetModel())->syncFor((string) $line['uid']));
            $moved++;
        }
        $status = $this->syncOrder($order, (string) $quote['po_number']);
        $db->transComplete();

        if (! $moved) {
            return $back->with('success', 'Nothing changed.');
        }
        $text = "{$moved} glass line" . ($moved === 1 ? '' : 's') . " moved. Order {$order['order_number']} is now " . OrderModel::STATUSES[$status] . '.';

        return $back->with('success', implode(' ', array_merge([$text], $msgs)));
    }

    /**
     * The order's status from its lines: all delivered → Delivered; all cut or later → Ready (cut lines become
     * "Ready for delivery"); any line started → In production; otherwise New. A cancelled order stays cancelled.
     */
    private function syncOrder(array $order, string $po): string
    {
        if ($order['status'] === 'cancelled') {
            return 'cancelled';
        }
        $items = new QuoteItemModel();
        $st    = array_map(static fn ($l) => (string) ($l['status'] ?: 'ordered'), $items->where('quote_id', $order['quote_id'])->findAll());
        $new   = match (true) {
            $st && ! array_diff($st, ['delivered'])    => 'delivered',
            $st && ! array_diff($st, self::CUT)        => 'ready',
            (bool) array_diff($st, ['ordered'])        => 'in_production',
            default                                    => 'new',
        };
        if ($new === 'ready') {
            $items->where('quote_id', $order['quote_id'])->where('status', 'cut')->set('status', 'ready')->update();
        }
        if ($new === $order['status']) {
            return $new;
        }
        (new OrderModel())->update($order['id'], ['status' => $new]);

        $notes = new NotificationModel();
        if ($order['status'] === 'ready') {
            $notes->closeForQuote((int) $order['quote_id'], 'order_ready');
        }
        if ($order['status'] === 'delivered') {
            $notes->closeForQuote((int) $order['quote_id'], 'order_delivered');
        }
        $url = "orders/{$order['id']}";
        if ($new === 'ready') {
            $notes->toStaff(['type' => 'order_ready', 'title' => "{$order['order_number']} is ready for delivery", 'body' => "PO {$po}: moved manually.", 'url' => $url, 'quote_id' => $order['quote_id']]);
        } elseif ($new === 'delivered') {
            $notes->closeForQuote((int) $order['quote_id'], 'order_ready');
            $notes->toStaff(['type' => 'order_delivered', 'title' => "{$order['order_number']} delivered", 'body' => "PO {$po}: moved manually.", 'url' => $url, 'quote_id' => $order['quote_id']]);
        }

        return $new;
    }
}
