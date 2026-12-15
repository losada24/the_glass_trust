<?php

namespace App\Controllers;

/** Company reports: sales, customers, glass, production, deliveries, material yield, inventory and dealers, for a chosen period. */
class Reports extends BaseController
{
    /** Period presets: key => label. */
    public const RANGES = ['this_month' => 'This month', 'last_month' => 'Last month', 'last_30' => 'Last 30 days', 'last_90' => 'Last 90 days', 'this_year' => 'This year', 'custom' => 'Custom'];

    public function index()
    {
        [$range, $from, $to] = $this->period();
        $db   = \Config\Database::connect();
        $end  = date('Y-m-d', strtotime($to . ' +1 day')); // exclusive end for datetimes
        $p    = [$from, $end];
        $name = "COALESCE(NULLIF(c.company, ''), NULLIF(c.name, ''), NULLIF(q.walkin_company, ''), NULLIF(q.walkin_name, ''), 'Walk-in')";
        $qty  = \App\Libraries\Sql::greatest('i.quantity', '1');
        $r    = [];

        // 1. Sales: quotes made, orders won, conversion.
        $r['quoted'] = $db->query('SELECT COUNT(*) n, COALESCE(SUM(total), 0) v FROM quotes WHERE quote_date >= ? AND quote_date < ?', $p)->getRowArray();
        $r['sold']   = $db->query("SELECT COUNT(*) n, COALESCE(SUM(q.total), 0) v, COALESCE(SUM(q.tax_amount), 0) tax FROM orders o JOIN quotes q ON q.id = o.quote_id
                                   WHERE o.status <> 'cancelled' AND o.created_at >= ? AND o.created_at < ?", $p)->getRowArray();
        $r['converted'] = (int) $db->query('SELECT COUNT(*) n FROM quotes q JOIN orders o ON o.quote_id = q.id WHERE q.quote_date >= ? AND q.quote_date < ?', $p)->getRow()->n;
        $r['cancelled'] = $db->query("SELECT COUNT(*) n, COALESCE(SUM(q.total), 0) v FROM orders o JOIN quotes q ON q.id = o.quote_id
                                      WHERE o.status = 'cancelled' AND o.created_at >= ? AND o.created_at < ?", $p)->getRowArray();

        // Sales by month, last 12 months (ignores the period: it shows the trend).
        $start = date('Y-m-01', strtotime('-11 months'));
        $ord   = array_column($db->query("SELECT substr(o.created_at, 1, 7) m, COUNT(*) n, SUM(q.total) v FROM orders o JOIN quotes q ON q.id = o.quote_id
                                          WHERE o.status <> 'cancelled' AND o.created_at >= ? GROUP BY m", [$start])->getResultArray(), null, 'm');
        $quo   = array_column($db->query("SELECT substr(quote_date, 1, 7) m, SUM(total) v FROM quotes WHERE quote_date >= ? GROUP BY m", [$start])->getResultArray(), 'v', 'm');
        $r['months'] = [];
        for ($i = 11; $i >= 0; $i--) {
            $m = date('Y-m', strtotime("first day of -{$i} months"));
            $r['months'][$m] = ['n' => (int) ($ord[$m]['n'] ?? 0), 'v' => (float) ($ord[$m]['v'] ?? 0), 'q' => (float) ($quo[$m] ?? 0)];
        }

        // 2. Top customers by what they ordered.
        $r['clients'] = $db->query("SELECT COALESCE(q.client_id, -q.id) k, MAX({$name}) name, COUNT(*) orders, SUM(q.total) v, MAX(o.created_at) last
                                    FROM orders o JOIN quotes q ON q.id = o.quote_id LEFT JOIN clients c ON c.id = q.client_id
                                    WHERE o.status <> 'cancelled' AND o.created_at >= ? AND o.created_at < ?
                                    GROUP BY k ORDER BY v DESC LIMIT 10", $p)->getResultArray();
        $sqft = array_column($db->query("SELECT COALESCE(q.client_id, -q.id) k, SUM(i.area_sqft * {$qty}) sqft FROM orders o JOIN quotes q ON q.id = o.quote_id JOIN quote_items i ON i.quote_id = q.id
                                         WHERE o.status <> 'cancelled' AND o.created_at >= ? AND o.created_at < ? AND i.replaces_item_id IS NULL GROUP BY k", $p)->getResultArray(), 'sqft', 'k');
        foreach ($r['clients'] as &$c) {
            $c['sqft'] = (float) ($sqft[$c['k']] ?? 0);
        }
        unset($c);
        $r['newClients'] = (int) $db->query('SELECT COUNT(*) n FROM clients WHERE created_at >= ? AND created_at < ?', $p)->getRow()->n;

        // 3. Glass sold, by type.
        $r['glass'] = $db->query("SELECT i.glass_label label, SUM({$qty}) pcs, SUM(i.area_sqft * {$qty}) sqft, SUM(i.line_total) v
                                  FROM quote_items i JOIN orders o ON o.quote_id = i.quote_id
                                  WHERE o.status <> 'cancelled' AND o.created_at >= ? AND o.created_at < ? AND i.replaces_item_id IS NULL
                                  GROUP BY i.glass_label ORDER BY v DESC", $p)->getResultArray();

        // 4. Production: pieces cut and sheets used in the period, and how long orders take.
        $sheets = $db->query('SELECT bs.width, bs.height, bs.pieces, bs.box_id, s.price, b.glass_label FROM box_sheets bs
                              LEFT JOIN glass_sheets s ON s.id = bs.sheet_id LEFT JOIN production_boxes b ON b.id = bs.box_id
                              WHERE bs.cut_at >= ? AND bs.cut_at < ?', $p)->getResultArray();
        $area   = [];
        foreach ($db->query('SELECT uid, area_sqft FROM quote_items WHERE uid IS NOT NULL')->getResultArray() as $it) {
            $area[$it['uid']] = (float) $it['area_sqft'];
        }
        $y = ['sheets' => count($sheets), 'sheetSqft' => 0.0, 'pieceSqft' => 0.0, 'pieces' => 0, 'cost' => 0.0, 'by' => []];
        foreach ($sheets as $s) {
            $sq  = ($s['width'] / 254) * ($s['height'] / 254) / 144; // the optimizer stores sizes in 1/10 mm
            $pcs = json_decode((string) $s['pieces'], true) ?: [];
            $ps  = array_sum(array_map(static fn ($x) => $area[$x['uid'] ?? ''] ?? 0, $pcs));
            $y['sheetSqft'] += $sq;
            $y['pieceSqft'] += $ps;
            $y['pieces']    += count($pcs);
            $y['cost']      += (float) $s['price'];
            $g = $s['glass_label'] ?: '—';
            $y['by'][$g] ??= ['sheets' => 0, 'sheetSqft' => 0.0, 'pieceSqft' => 0.0];
            $y['by'][$g]['sheets']++;
            $y['by'][$g]['sheetSqft'] += $sq;
            $y['by'][$g]['pieceSqft'] += $ps;
        }
        $r['yield']    = $y;
        $r['remSaved'] = $db->query("SELECT COUNT(*) n, COALESCE(SUM(width * height * quantity), 0) / 144.0 sqft FROM remnants WHERE created_at >= ? AND created_at < ?", $p)->getRowArray();
        $r['remUsed']  = (int) $db->query("SELECT COUNT(*) n FROM remnants WHERE status = 'used' AND updated_at >= ? AND updated_at < ?", $p)->getRow()->n;

        // Lead time: order created -> last piece delivered, for orders finished in the period.
        $done = $db->query("SELECT o.id, o.order_number, q.po_number, o.created_at, MAX(d.delivered_at) fin FROM orders o JOIN quotes q ON q.id = o.quote_id
                            JOIN quote_items i ON i.quote_id = q.id JOIN delivered_pieces d ON d.item_id = i.id
                            WHERE o.status = 'delivered' GROUP BY o.id, o.order_number, q.po_number, o.created_at HAVING fin >= ? AND fin < ?", $p)->getResultArray();
        $hrs = array_map(static fn ($o) => max(0, strtotime($o['fin']) - strtotime($o['created_at'])) / 3600, $done);
        $r['lead'] = ['n' => count($hrs), 'avg' => $hrs ? array_sum($hrs) / count($hrs) : 0, 'max' => $hrs ? max($hrs) : 0];
        $r['orderStatus'] = array_column($db->query('SELECT status, COUNT(*) n FROM orders GROUP BY status')->getResultArray(), 'n', 'status');
        $r['late'] = $db->query("SELECT o.order_number, o.status, o.created_at, q.po_number, {$name} name FROM orders o JOIN quotes q ON q.id = o.quote_id LEFT JOIN clients c ON c.id = q.client_id
                                 WHERE o.status IN ('new','in_production','ready') AND o.created_at < ? ORDER BY o.created_at LIMIT 8", [date('Y-m-d H:i:s', strtotime('-7 days'))])->getResultArray();

        // 5. Deliveries per day in the period.
        $r['delivered'] = $db->query("SELECT COUNT(*) pcs, COUNT(DISTINCT i.quote_id) orders, COUNT(DISTINCT d.load_id) loads FROM delivered_pieces d JOIN quote_items i ON i.id = d.item_id
                                      WHERE d.delivered_at >= ? AND d.delivered_at < ?", $p)->getRowArray();
        $r['deliveredDays'] = array_column($db->query('SELECT date(delivered_at) d, COUNT(*) n FROM delivered_pieces WHERE delivered_at >= ? AND delivered_at < ? GROUP BY d', $p)->getResultArray(), 'n', 'd');

        // 6. Inventory: what is on hand right now.
        $r['stock'] = $db->query("SELECT g.thickness, g.glass_type, g.interior_glass, g.exterior_tint, s.width, s.height, s.quantity, s.min_alert, s.price
                                  FROM glass_sheets s JOIN glass g ON g.id = s.glass_id WHERE s.is_active = 1 ORDER BY (s.quantity <= s.min_alert) DESC, s.quantity")->getResultArray();
        $r['remnants'] = $db->query("SELECT COUNT(*) n, COALESCE(SUM(quantity), 0) pcs, COALESCE(SUM(width * height * quantity), 0) / 144.0 sqft FROM remnants WHERE status = 'available'")->getRowArray();

        // 7. Open quotes: money still to win, and the ones about to expire.
        $r['open'] = $db->query("SELECT q.id, q.po_number, q.status, q.quote_date, q.valid_until, q.total, q.prod_requested_at, {$name} name
                                 FROM quotes q LEFT JOIN orders o ON o.quote_id = q.id LEFT JOIN clients c ON c.id = q.client_id
                                 WHERE o.id IS NULL AND q.status IN ('draft','sent','approved') ORDER BY q.valid_until IS NULL, q.valid_until LIMIT 10")->getResultArray();
        $r['openSum'] = $db->query("SELECT COUNT(*) n, COALESCE(SUM(q.total), 0) v FROM quotes q LEFT JOIN orders o ON o.quote_id = q.id
                                    WHERE o.id IS NULL AND q.status IN ('draft','sent','approved')")->getRowArray();

        // 8. Dealers: what each dealer brought in.
        $r['dealers'] = $db->query("SELECT u.id, u.name, COALESCE(NULLIF(c.company, ''), c.name) client,
                                           (SELECT COUNT(*) FROM quotes q WHERE q.created_by = u.id AND q.quote_date >= ? AND q.quote_date < ?) quotes,
                                           (SELECT COUNT(*) FROM quotes q WHERE q.client_id = u.client_id AND q.prod_requested_at >= ? AND q.prod_requested_at < ?) requests,
                                           (SELECT COUNT(*) FROM orders o JOIN quotes q ON q.id = o.quote_id WHERE q.client_id = u.client_id AND o.status <> 'cancelled' AND o.created_at >= ? AND o.created_at < ?) orders,
                                           (SELECT COALESCE(SUM(q.total), 0) FROM orders o JOIN quotes q ON q.id = o.quote_id WHERE q.client_id = u.client_id AND o.status <> 'cancelled' AND o.created_at >= ? AND o.created_at < ?) v
                                    FROM users u LEFT JOIN clients c ON c.id = u.client_id WHERE u.role = 'dealer' ORDER BY v DESC, u.name", [$from, $end, $from, $end, $from, $end, $from, $end])->getResultArray();

        return view('reports/index', ['active' => 'reports', 'title' => 'Reports', 'range' => $range, 'from' => $from, 'to' => $to, 'r' => $r]);
    }

    /** The chosen period: [preset, from Y-m-d, to Y-m-d (inclusive)]. */
    private function period(): array
    {
        $range = (string) $this->request->getGet('range');
        $range = isset(self::RANGES[$range]) ? $range : 'this_month';
        $today = date('Y-m-d');

        switch ($range) {
            case 'last_month': return [$range, date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('first day of last month'))];
            case 'last_30':    return [$range, date('Y-m-d', strtotime('-29 days')), $today];
            case 'last_90':    return [$range, date('Y-m-d', strtotime('-89 days')), $today];
            case 'this_year':  return [$range, date('Y-01-01'), $today];
            case 'custom':
                $ok   = static fn ($d) => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d);
                $from = $this->request->getGet('from');
                $to   = $this->request->getGet('to');
                $from = $ok($from) ? $from : date('Y-m-01');
                $to   = $ok($to) ? $to : $today;
                if ($from > $to) {
                    [$from, $to] = [$to, $from];
                }

                return [$range, $from, $to];
            default:           return ['this_month', date('Y-m-01'), $today];
        }
    }
}
