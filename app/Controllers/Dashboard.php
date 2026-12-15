<?php

namespace App\Controllers;

use App\Libraries\Sql;

class Dashboard extends BaseController
{
    /** Menu sections: slug => [title, icon (Bootstrap Icons), route] */
    public const MENU = [
        'home'      => ['Home', 'bi-house', 'dashboard'],
        'orders'    => ['Orders', 'bi-box-seam', 'orders'],
        'deliveries' => ['Organize Deliveries', 'bi-truck', 'organize-deliveries'],
        'quotes'    => ['Quotes', 'bi-file-earmark-text', 'quotes'],
        'new-quote' => ['New Quote', 'bi-plus-circle', 'quotes/new'],
        'glass'     => ['Glass', 'bi-grid-1x2', 'glass'],
        'sheets'    => ['Glass Sheets', 'bi-layers', 'sheets'],
        'remnants'  => ['Remnants', 'bi-bounding-box', 'remnants'],
        'clients'   => ['Clients', 'bi-people', 'clients'],
        'suppliers' => ['Proveedores', 'bi-truck-flatbed', 'suppliers'],
        'products'  => ['Products', 'bi-boxes', 'products'],
        'racks'     => ['Racks', 'bi-bookshelf', 'racks'],
        'process'   => ['Process Orders', 'bi-gear-wide-connected', 'process-orders'],
        'move-order' => ['Move Order', 'bi-arrow-left-right', 'move-order'],
        'factory'   => ['Factory Point', 'bi-building-gear', 'factory-point'],
        'reports'   => ['Reports', 'bi-bar-chart-line', 'reports'],
        'accounting' => ['Contabilidad', 'bi-calculator', 'accounting'],
        'users'     => ['Users', 'bi-person-gear', 'users'],
        'settings'  => ['Settings', 'bi-sliders', 'settings'],
        'logs'      => ['System Log', 'bi-journal-text', 'system-log'],   // not /logs: hostings (IONOS) keep a real logs/ folder there
    ];

    public function home()
    {
        if (session('user_role') === 'dealer') {
            // Dealers see only their own client's quotes and orders.
            $client = $this->dealerClient();

            return view('dashboard/dealer_home', ['active' => 'home', 'title' => 'Home', 'client' => $client, 'd' => $client ? $this->dealerStats((int) $client['id']) : null]);
        }

        return view('dashboard/home', ['active' => 'home', 'title' => 'Home', 'd' => $this->stats()]);
    }

    /** Numbers for a dealer's Home: only the quotes and orders of their client. */
    private function dealerStats(int $clientId): array
    {
        $db = \Config\Database::connect();
        $d  = [];
        [$qty, $cutQty] = self::pieceSql();
        // Quotes that are not orders yet.
        $q = $db->query('SELECT q.status, COUNT(*) n, COALESCE(SUM(q.total), 0) v FROM quotes q LEFT JOIN orders o ON o.quote_id = q.id
                          WHERE q.client_id = ? AND o.id IS NULL GROUP BY q.status', [$clientId])->getResultArray();
        $d['quotes'] = array_column($q, null, 'status');
        $d['recentQuotes'] = $db->query('SELECT q.id, q.po_number, q.quote_date, q.project_name, q.status, q.total FROM quotes q LEFT JOIN orders o ON o.quote_id = q.id
                                          WHERE q.client_id = ? AND o.id IS NULL ORDER BY q.quote_date DESC, q.id DESC LIMIT 6', [$clientId])->getResultArray();

        $d['orders'] = array_column($db->query('SELECT o.status, COUNT(*) n FROM orders o JOIN quotes q ON q.id = o.quote_id WHERE q.client_id = ? GROUP BY o.status', [$clientId])->getResultArray(), 'n', 'status');
        // Open orders with how much of them is cut.
        $d['open'] = $db->query("SELECT o.id, o.order_number, o.status, o.created_at, q.po_number, q.project_name, q.total,
                                        COALESCE(SUM({$qty}), 0) pcs, COALESCE(SUM({$cutQty}), 0) cut
                                 FROM orders o JOIN quotes q ON q.id = o.quote_id LEFT JOIN quote_items i ON i.quote_id = q.id
                                 WHERE q.client_id = ? AND o.status IN ('new','in_production','ready')
                                 GROUP BY o.id, o.order_number, o.status, o.created_at, q.po_number, q.project_name, q.total ORDER BY o.created_at DESC", [$clientId])->getResultArray();
        $d['delivered'] = $db->query("SELECT o.id, o.order_number, o.updated_at, q.po_number, q.project_name, q.total FROM orders o JOIN quotes q ON q.id = o.quote_id
                                      WHERE q.client_id = ? AND o.status = 'delivered' ORDER BY o.updated_at DESC LIMIT 5", [$clientId])->getResultArray();

        $year = date('Y-01-01');
        $d['bought'] = $db->query("SELECT COUNT(*) n, COALESCE(SUM(q.total), 0) v FROM orders o JOIN quotes q ON q.id = o.quote_id
                                   WHERE q.client_id = ? AND o.status <> 'cancelled' AND o.created_at >= ?", [$clientId, $year])->getRowArray();

        return $d;
    }

    /** Numbers for the Home dashboard. Each block is only built when the user can open that section. */
    /** SQL for a line's pieces (at least 1) and how many of them are cut (all of them once the line is cut or later). Works on SQLite and MySQL. */
    private static function pieceSql(): array
    {
        $qty = Sql::greatest('i.quantity', '1');

        return [$qty, "CASE WHEN i.status IN ('cut','packaged','ready','delivered') THEN {$qty} ELSE " . Sql::least($qty, 'i.cut_qty') . ' END'];
    }

    private function stats(): array
    {
        $db  = \Config\Database::connect();
        $can = static fn (string ...$s) => \App\Libraries\MenuAccess::can(...$s);
        $d   = [];
        [$qty, $cutQty] = self::pieceSql();
        $active = ['new', 'in_production', 'ready'];

        if ($can('quotes', 'new-quote')) {
            $q = $db->query("SELECT status, COUNT(*) n, COALESCE(SUM(total), 0) v FROM quotes GROUP BY status")->getResultArray();
            $d['quotes'] = array_column($q, null, 'status');
            $month = date('Y-m-01');
            $d['quotesMonth'] = $db->query('SELECT COUNT(*) n, COALESCE(SUM(total), 0) v FROM quotes WHERE created_at >= ?', [$month])->getRowArray();
            $d['wonMonth']    = $db->query('SELECT COUNT(*) n, COALESCE(SUM(q.total), 0) v FROM orders o JOIN quotes q ON q.id = o.quote_id WHERE o.created_at >= ?', [$month])->getRowArray();
        }

        if ($can('orders', 'process', 'factory')) {
            $d['orders'] = array_column($db->query('SELECT status, COUNT(*) n FROM orders GROUP BY status')->getResultArray(), 'n', 'status');
            // Pieces (units) by where they are in the process.
            $rows = $db->query("SELECT i.status, i.box_id, i.quantity, i.cut_qty, b.status box_status FROM quote_items i JOIN orders o ON o.quote_id = i.quote_id
                                 LEFT JOIN production_boxes b ON b.id = i.box_id WHERE o.status IN ('new','in_production','ready')")->getResultArray();
            $p = ['waiting' => 0, 'boxed' => 0, 'production' => 0, 'cut' => 0, 'later' => 0];
            foreach ($rows as $r) {
                $qty = max(1, (int) $r['quantity']);
                $cut = min($qty, (int) $r['cut_qty']);
                $st  = $r['status'] ?: 'ordered';
                if (in_array($st, ['packaged', 'ready', 'delivered'], true)) {
                    $p['later'] += $qty;
                } elseif ($st === 'cut') {
                    $p['cut'] += $qty;
                } elseif (! $r['box_id']) {
                    $p['waiting'] += $qty - $cut;
                    $p['cut'] += $cut;
                } elseif ($r['box_status'] === 'production') {
                    $p['production'] += $qty - $cut;
                    $p['cut'] += $cut;
                } else {
                    $p['boxed'] += $qty - $cut;
                    $p['cut'] += $cut;
                }
            }
            $d['pieces'] = $p;

            // Orders still open, oldest first, with how much of them is cut.
            $d['oldest'] = $db->query("SELECT o.id, o.order_number, o.status, o.created_at, q.po_number, q.project_name, q.client_id, q.walkin_name, q.walkin_company,
                                              c.name client_name, c.company client_company,
                                              COALESCE(SUM({$qty}), 0) pcs, COALESCE(SUM({$cutQty}), 0) cut
                                       FROM orders o JOIN quotes q ON q.id = o.quote_id LEFT JOIN clients c ON c.id = q.client_id
                                       LEFT JOIN quote_items i ON i.quote_id = q.id
                                       WHERE o.status IN ('new','in_production','ready')
                                       GROUP BY o.id, o.order_number, o.status, o.created_at, q.po_number, q.project_name, q.client_id, q.walkin_name, q.walkin_company, c.name, c.company
                                       ORDER BY o.created_at ASC LIMIT 8")->getResultArray();

            // New orders per day, last 14 days.
            $from  = date('Y-m-d', strtotime('-13 days'));
            $daily = array_column($db->query("SELECT date(created_at) d, COUNT(*) n FROM orders WHERE created_at >= ? GROUP BY date(created_at)", [$from])->getResultArray(), 'n', 'd');
            $d['daily'] = [];
            for ($i = 13; $i >= 0; $i--) {
                $day = date('Y-m-d', strtotime("-{$i} days"));
                $d['daily'][$day] = (int) ($daily[$day] ?? 0);
            }
        }

        if ($can('process', 'factory')) {
            $d['boxes'] = $db->query("SELECT b.id, b.box_number, b.glass_label, b.status, b.produced_at,
                                             COALESCE(SUM({$qty}), 0) pcs,
                                             COALESCE(SUM({$cutQty}), 0) cut
                                      FROM production_boxes b LEFT JOIN quote_items i ON i.box_id = b.id
                                      WHERE b.status IN ('open','production') GROUP BY b.id, b.box_number, b.glass_label, b.status, b.produced_at
                                      HAVING COUNT(i.id) = 0 OR SUM(i.status = 'delivered') < COUNT(i.id) ORDER BY b.status DESC, b.id")->getResultArray();
            $d['sheetsCut'] = (int) $db->query("SELECT COUNT(*) n FROM box_sheets WHERE cut_at >= ?", [date('Y-m-d', strtotime('-6 days'))])->getRow()->n;
        }

        if ($can('sheets')) {
            $d['stock'] = $db->query("SELECT s.id, s.width, s.height, s.quantity, s.min_alert, s.supplier, g.thickness, g.glass_type, g.laminate, g.interior_glass, g.exterior_tint
                                      FROM glass_sheets s JOIN glass g ON g.id = s.glass_id WHERE s.is_active = 1
                                      ORDER BY (s.quantity <= s.min_alert) DESC, s.quantity ASC LIMIT 8")->getResultArray();
            $d['lowStock'] = (int) $db->query('SELECT COUNT(*) n FROM glass_sheets WHERE is_active = 1 AND quantity <= min_alert')->getRow()->n;
        }

        if ($can('racks', 'factory')) {
            $racks = (new \App\Models\RackModel())->occupancy();
            $d['racks'] = ['total' => count($racks), 'used' => count(array_filter($racks, static fn ($r) => (int) $r['pieces'] > 0)), 'pieces' => array_sum(array_column($racks, 'pieces'))];
            $by = [];
            foreach ($racks as $r) {
                if ((int) $r['pieces'] > 0) {
                    $by[$r['client_name']] = ($by[$r['client_name']] ?? 0) + (int) $r['pieces'];
                }
            }
            arsort($by);
            $d['rackClients'] = array_slice($by, 0, 5, true);
        }

        return $d;
    }

    /** Pages without functionality yet: filled in on later phases. */
    public function section(string $slug)
    {
        $item = self::MENU[$slug];

        return view('dashboard/placeholder', ['active' => $slug, 'title' => $item[0], 'icon' => $item[1]]);
    }
}
