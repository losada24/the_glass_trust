<?php

namespace App\Controllers;

use App\Models\OrderModel;
use CodeIgniter\Exceptions\PageNotFoundException;

/**
 * Organize Deliveries: pick a customer with orders ready for delivery and print one sheet with every rack
 * that holds their glass. The sheet can be marked as printed (it can always be printed again).
 */
class Deliveries extends BaseController
{
    public function index()
    {
        $groups = $this->groups();
        $key    = (string) $this->request->getGet('c');

        return view('deliveries/index', [
            'active' => 'deliveries',
            'title'  => 'Organize Deliveries',
            'groups' => $groups,
            'sel'    => isset($groups[$key]) ? $key : '',
            'poRacks' => isset($groups[$key]) ? $this->racksByQuote($groups[$key]) : [],
        ]);
    }

    /** For the orders table: the racks where the glass of each PO is, [quote_id => [code => code, name, is_bo, pieces]]. */
    private function racksByQuote(array $group): array
    {
        $quoteIds = array_map('intval', array_column($group['orders'], 'quote_id'));
        $rows     = \Config\Database::connect()->table('rack_pieces p')
            ->select('i.quote_id, r.code, r.name, r.is_bo, COUNT(p.id) AS pieces')
            ->join('quote_items i', 'i.id = p.item_id')
            ->join('racks r', 'r.id = p.rack_id')
            ->whereIn('i.quote_id', $quoteIds ?: [0])
            ->groupBy('i.quote_id, r.code, r.name, r.is_bo')
            ->orderBy('r.code')
            ->get()->getResultArray();
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['quote_id']][$r['code']] = ['code' => $r['code'], 'name' => (string) $r['name'], 'is_bo' => (int) $r['is_bo'] === 1, 'pieces' => (int) $r['pieces']];
        }

        return $out;
    }

    /** The printable racks sheet of one customer. */
    public function sheet()
    {
        $groups = $this->groups();
        $key    = (string) $this->request->getGet('c');
        $group  = $groups[$key] ?? throw PageNotFoundException::forPageNotFound();

        return view('deliveries/sheet', ['g' => $group, 'key' => $key] + $this->racks($group));
    }

    /** Marks the sheet of a customer as printed: every ready order of it gets the date. */
    public function printed()
    {
        $groups = $this->groups();
        $key    = (string) $this->request->getPost('c');
        $group  = $groups[$key] ?? throw PageNotFoundException::forPageNotFound();
        (new OrderModel())->whereIn('id', array_column($group['orders'], 'id'))
            ->set(['racks_printed_at' => date('Y-m-d H:i:s'), 'racks_printed_by' => session('user_id')])->update();

        return redirect()->to('/organize-deliveries?c=' . rawurlencode($key))->with('success', "Racks sheet of {$group['label']} marked as printed.");
    }

    /** Customers with orders ready for delivery: [key => label, company, name, orders, printed info]. */
    private function groups(): array
    {
        $rows = (new OrderModel())->select("orders.*, quotes.po_number, quotes.project_name, quotes.job_address, quotes.client_id,
                COALESCE(clients.name, quotes.walkin_name, '') AS client_name, COALESCE(clients.company, quotes.walkin_company, '') AS client_company,
                users.name AS printed_by_name")
            ->join('quotes', 'quotes.id = orders.quote_id')
            ->join('clients', 'clients.id = quotes.client_id', 'left')
            ->join('users', 'users.id = orders.racks_printed_by', 'left')
            ->where('orders.status', 'ready')
            ->orderBy('orders.created_at')
            ->findAll();

        $groups = [];
        foreach ($rows as $o) {
            $company = trim((string) $o['client_company']);
            $name    = trim((string) $o['client_name']);
            $key     = $o['client_id'] ? 'c' . $o['client_id'] : 'w' . substr(md5(strtolower($company . '|' . $name)), 0, 10);
            $groups[$key] ??= ['label' => $company !== '' ? $company : $name, 'company' => $company, 'name' => $name, 'orders' => [], 'printed' => true, 'printed_at' => null, 'printed_by' => null];
            $g = &$groups[$key];
            $g['orders'][] = $o;
            // The sheet counts as printed only when every ready order of the customer was on a printed sheet.
            if (! $o['racks_printed_at']) {
                $g['printed'] = false;
            } elseif ($o['racks_printed_at'] > (string) $g['printed_at']) {
                $g['printed_at'] = $o['racks_printed_at'];
                $g['printed_by'] = $o['printed_by_name'];
            }
            unset($g);
        }
        uasort($groups, static fn ($a, $b) => [$a['printed'], strtolower($a['label'])] <=> [$b['printed'], strtolower($b['label'])]);

        return $groups;
    }

    /**
     * Racks holding the glass of a customer's ready orders, and the pieces still outside a rack.
     * Racks marked B/O (in Racks) are left out of the sheet, and their pieces are not counted as outside a rack.
     */
    private function racks(array $group): array
    {
        $quoteIds = array_map('intval', array_column($group['orders'], 'quote_id'));
        $db       = \Config\Database::connect();
        $rows     = $db->table('rack_pieces p')
            ->select('r.code, r.name, r.is_bo, i.uid, i.width, i.height, i.reference, q.po_number')
            ->join('quote_items i', 'i.id = p.item_id')
            ->join('quotes q', 'q.id = i.quote_id')
            ->join('racks r', 'r.id = p.rack_id')
            ->whereIn('i.quote_id', $quoteIds)
            ->orderBy('r.code')->orderBy('q.po_number')->orderBy('i.position')
            ->get()->getResultArray();
        $racks = [];
        foreach ($rows as $r) {
            if ((int) ($r['is_bo'] ?? 0) === 1) {
                continue;   // B/O rack: not on the delivery sheet (its pieces still count as racked, not loose)
            }
            $rk = &$racks[$r['code']];
            $rk ??= ['code' => $r['code'], 'name' => (string) $r['name'], 'pieces' => 0, 'pos' => []];
            $rk['pieces']++;
            $rk['pos'][$r['po_number']][$r['uid']] = ($rk['pos'][$r['po_number']][$r['uid']] ?? 0) + 1;
            // Each glass of the rack with its size and reference, for the sheet.
            $rk['glass'][$r['po_number']][$r['uid']] ??= ['width' => (float) $r['width'], 'height' => (float) $r['height'], 'reference' => trim((string) ($r['reference'] ?? ''))];
            unset($rk);
        }
        $total = (int) $db->query('SELECT COALESCE(SUM(' . \App\Libraries\Sql::greatest('quantity', '1') . '), 0) AS n FROM quote_items WHERE quote_id IN (' . implode(',', $quoteIds ?: [0]) . ')')->getRow()->n;

        return ['racks' => $racks, 'loose' => max(0, $total - count($rows))];
    }
}
