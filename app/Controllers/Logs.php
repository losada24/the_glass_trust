<?php

namespace App\Controllers;

use App\Libraries\PoTracker;
use App\Models\OrderModel;
use App\Models\SystemLogModel;

/** System log: everything that happens in the app and in the API, and the tracking of every PO. Admins only. */
class Logs extends BaseController
{
    private const PER_PAGE = 100;

    public function index()
    {
        if (session('user_role') !== 'admin') {
            return redirect()->to('/dashboard')->with('errors', ['Only administrators can open the system log.']);
        }

        $f = [
            'from'   => (string) $this->request->getGet('from'),
            'to'     => (string) $this->request->getGet('to'),
            'source' => (string) $this->request->getGet('source'),
            'result' => (string) $this->request->getGet('result'),
            'user'   => (string) $this->request->getGet('user'),
            'q'      => trim((string) $this->request->getGet('q')),
        ];
        $isDate = static fn ($d) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d);
        if (! $isDate($f['from'])) {
            $f['from'] = date('Y-m-d', strtotime('-7 days'));
        }
        if (! $isDate($f['to'])) {
            $f['to'] = date('Y-m-d');
        }

        $model = new SystemLogModel();
        $apply = static function ($m) use ($f) {
            $m->where('created_at >=', $f['from'] . ' 00:00:00')->where('created_at <=', $f['to'] . ' 23:59:59');
            if (isset(SystemLogModel::SOURCES[$f['source']])) {
                $m->where('source', $f['source']);
            }
            if ($f['result'] === 'ok') {
                $m->where('ok', 1);
            } elseif ($f['result'] === 'error') {
                $m->where('ok', 0);
            }
            if (ctype_digit($f['user'])) {
                $m->where('user_id', (int) $f['user']);
            }
            if ($f['q'] !== '') {
                $m->groupStart()->like('path', $f['q'])->orLike('message', $f['q'])->orLike('user_name', $f['q'])->orLike('ip', $f['q'])->orLike('details', $f['q'])->groupEnd();
            }

            return $m;
        };

        $total = $apply($model)->countAllResults();
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page  = min($pages, max(1, (int) $this->request->getGet('page')));
        $rows  = $apply($model)->orderBy('id', 'DESC')->findAll(self::PER_PAGE, ($page - 1) * self::PER_PAGE);
        $errors = $apply($model)->where('ok', 0)->countAllResults();

        $users = (new \App\Models\UserModel())->select('id, name')->orderBy('name')->findAll();

        // POs changed by each action, to open their timeline: [log id => [[quote_id, po_number, changes]]]
        $poChanges = [];
        $db        = \Config\Database::connect();
        if ($rows && $db->tableExists('po_events')) {
            foreach ($db->table('po_events')->select('log_id, quote_id, MAX(po_number) AS po_number, COUNT(*) AS n')->whereIn('log_id', array_column($rows, 'id'))
                ->groupBy('log_id, quote_id')->get()->getResultArray() as $r) {
                $poChanges[(int) $r['log_id']][] = $r;
            }
        }

        return view('logs/index', [
            'active' => 'logs', 'title' => 'System Log',
            'rows' => $rows, 'f' => $f, 'total' => $total, 'errors' => $errors, 'page' => $page, 'pages' => $pages, 'users' => $users, 'poChanges' => $poChanges,
        ]);
    }

    /** PO tracking: the POs with changes (or the ones found by the search), newest change first. */
    public function po()
    {
        if (session('user_role') !== 'admin') {
            return redirect()->to('/dashboard')->with('errors', ['Only administrators can open the system log.']);
        }
        $db = \Config\Database::connect();
        $f  = [
            'q'    => trim((string) $this->request->getGet('q')),
            'from' => (string) $this->request->getGet('from'),
            'to'   => (string) $this->request->getGet('to'),
            'kind' => (string) $this->request->getGet('kind'),
            'user' => (string) $this->request->getGet('user'),
        ];
        $isDate = static fn ($d) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d);
        if (! $isDate($f['from'])) {
            $f['from'] = date('Y-m-d', strtotime('-30 days'));
        }
        if (! $isDate($f['to'])) {
            $f['to'] = date('Y-m-d');
        }
        $ready = $db->tableExists('po_events');

        $ids = null; // null = every PO with changes in the dates
        if ($ready && $f['q'] !== '') {
            $like = '%' . $f['q'] . '%';
            $ids  = array_map('intval', array_column($db->query(
                'SELECT q.id FROM quotes q LEFT JOIN orders o ON o.quote_id = q.id LEFT JOIN clients c ON c.id = q.client_id
                 WHERE q.po_number LIKE ? OR o.order_number LIKE ? OR q.accept_reference LIKE ? OR q.project_name LIKE ? OR c.name LIKE ? OR c.company LIKE ? OR q.walkin_name LIKE ?
                    OR q.id IN (SELECT quote_id FROM quote_items WHERE uid LIKE ?)
                 UNION SELECT quote_id FROM po_events WHERE po_number LIKE ? OR order_number LIKE ? OR uid LIKE ?',
                [$like, $like, $like, $like, $like, $like, $like, $like, $like, $like, $like]
            )->getResultArray(), 'id'));
            if (count($ids) === 1) {
                return redirect()->to('/system-log/po/' . $ids[0]);
            }
        }

        $rows = [];
        if ($ready && $ids !== []) {
            $b = $db->table('po_events')->select('quote_id, MAX(id) AS last_id, MAX(created_at) AS last_at, COUNT(*) AS changes');
            if ($ids !== null) {
                $b->whereIn('quote_id', array_slice($ids, 0, 300));
            } else {
                $b->where('created_at >=', $f['from'] . ' 00:00:00')->where('created_at <=', $f['to'] . ' 23:59:59');
            }
            if (isset(PoTracker::KINDS[$f['kind']])) {
                $b->where('kind', $f['kind']);
            }
            if (ctype_digit($f['user'])) {
                $b->where('user_id', (int) $f['user']);
            }
            $stats = $b->groupBy('quote_id')->orderBy('last_at', 'DESC')->limit(300)->get()->getResultArray();
            $byId  = array_column($stats, null, 'quote_id');
            if ($ids !== null) { // found by the search: list them even without changes yet
                foreach (array_slice($ids, 0, 300) as $id) {
                    $byId[$id] ??= ['quote_id' => $id, 'last_id' => null, 'last_at' => null, 'changes' => 0];
                }
            }
            $rows = $this->poRows($byId);
        }

        $users = (new \App\Models\UserModel())->select('id, name')->orderBy('name')->findAll();

        return view('logs/po', [
            'active' => 'logs', 'title' => 'System Log · PO tracking',
            'rows' => $rows, 'f' => $f, 'users' => $users, 'ready' => $ready,
        ]);
    }

    /** List rows: the stats of each PO with its quote, order, customer and last change. */
    private function poRows(array $byId): array
    {
        if (! $byId) {
            return [];
        }
        $db     = \Config\Database::connect();
        $ids    = array_map('intval', array_keys($byId));
        $quotes = array_column($db->query('SELECT q.id, q.po_number, q.status, q.total, q.created_at, o.id AS order_id, o.order_number, o.status AS order_status,
                    COALESCE(c.name, q.walkin_name) AS client_name
                FROM quotes q LEFT JOIN orders o ON o.quote_id = q.id LEFT JOIN clients c ON c.id = q.client_id
                WHERE q.id IN (' . implode(',', $ids) . ')')->getResultArray(), null, 'id');
        $lastIds = array_filter(array_map(static fn ($r) => (int) $r['last_id'], $byId));
        $last    = $lastIds ? array_column($db->table('po_events')->select('id, po_number, order_number, message, user_name, kind')->whereIn('id', $lastIds)->get()->getResultArray(), null, 'id') : [];

        $rows = [];
        foreach ($byId as $id => $s) {
            $q = $quotes[$id] ?? null;
            $e = $last[(int) $s['last_id']] ?? null;
            $rows[] = [
                'id' => (int) $id, 'po' => $q['po_number'] ?? ($e['po_number'] ?? '?'), 'order' => $q['order_number'] ?? ($e['order_number'] ?? null),
                'order_status' => $q['order_status'] ?? null, 'quote_status' => $q['status'] ?? null, 'client' => $q['client_name'] ?? '', 'total' => $q['total'] ?? null,
                'deleted' => $q === null, 'changes' => (int) $s['changes'], 'last_at' => $s['last_at'] ?? null, 'last' => $e,
            ];
        }
        usort($rows, static fn ($a, $b) => strcmp((string) $b['last_at'], (string) $a['last_at']) ?: $b['id'] <=> $a['id']);

        return $rows;
    }

    /** Timeline of one PO: from the quote to the delivery, every change with who made it and when. */
    public function poTimeline(int $id)
    {
        if (session('user_role') !== 'admin') {
            return redirect()->to('/dashboard')->with('errors', ['Only administrators can open the system log.']);
        }
        $db = \Config\Database::connect();
        if (! $db->tableExists('po_events')) {
            return redirect()->to('/system-log/po');
        }

        $quote = $db->query('SELECT q.*, o.id AS order_id, o.order_number, o.status AS order_status, COALESCE(c.name, q.walkin_name) AS client_name,
                    COALESCE(c.company, q.walkin_company) AS client_company
                FROM quotes q LEFT JOIN orders o ON o.quote_id = q.id LEFT JOIN clients c ON c.id = q.client_id WHERE q.id = ?', [$id])->getRowArray();
        $events = $db->table('po_events')->where('quote_id', $id)->orderBy('id')->get()->getResultArray();
        if (! $quote && ! $events) {
            return redirect()->to('/system-log/po')->with('errors', ['That PO was not found.']);
        }

        $glass = strtoupper(trim((string) $this->request->getGet('glass')));
        $kind  = (string) $this->request->getGet('kind');

        // What the records already say about the time before tracking started.
        $firstAt    = $events[0]['created_at'] ?? null;
        $milestones = $quote ? array_values(array_filter(PoTracker::milestones($id), static fn ($m) => $firstAt === null || $m['at'] < $firstAt)) : [];

        // Messages of the actions (system log rows) behind the changes.
        $logIds = array_values(array_unique(array_filter(array_map(static fn ($e) => (int) $e['log_id'], $events))));
        $logs   = $logIds ? array_column($db->table('system_logs')->select('id, message, ok')->whereIn('id', $logIds)->get()->getResultArray(), null, 'id') : [];

        // One block per action: the changes made at the same time by the same request.
        $blocks = [];
        foreach ($events as $e) {
            if ($glass !== '' && strtoupper((string) $e['uid']) !== $glass) {
                continue;
            }
            if (isset(PoTracker::KINDS[$kind]) && $e['kind'] !== $kind) {
                continue;
            }
            $key = $e['created_at'] . '|' . ($e['log_id'] ?? '') . '|' . ($e['user_id'] ?? '') . '|' . ($e['action'] ?? '');
            $blocks[$key] ??= ['at' => $e['created_at'], 'user' => $e['user_name'], 'role' => $e['user_role'], 'action' => $e['action'],
                'log' => $logs[(int) $e['log_id']] ?? null, 'kinds' => [], 'changes' => []];
            $blocks[$key]['kinds'][$e['kind']] = true;
            // The same change on several glasses is shown once with the list of glasses.
            if ($e['uid'] !== null && ! in_array($e['field'], ['added', 'removed'], true)) {
                $ck = $e['field'] . '|' . $e['old_value'] . '|' . $e['new_value'];
                $c  = &$blocks[$key]['changes'][$ck];
                $c ??= ['kind' => $e['kind'], 'field' => $e['field'], 'old' => $e['old_value'], 'new' => $e['new_value'], 'uids' => [], 'message' => null];
                $c['uids'][] = $e['uid'];
                unset($c);
            } else {
                $blocks[$key]['changes'][] = ['kind' => $e['kind'], 'field' => $e['field'], 'old' => $e['old_value'], 'new' => $e['new_value'], 'uids' => $e['uid'] ? [$e['uid']] : [], 'message' => $e['message']];
            }
        }

        $stateRow = $db->table('po_states')->select('state, updated_at')->where('quote_id', $id)->get()->getRowArray();
        $state    = json_decode((string) ($stateRow['state'] ?? ''), true) ?: null;

        return view('logs/po_timeline', [
            'active' => 'logs', 'title' => 'PO ' . ($quote['po_number'] ?? ($events[0]['po_number'] ?? '')), 'quoteId' => $id,
            'quote' => $quote, 'blocks' => array_reverse(array_values($blocks)), 'milestones' => array_reverse($milestones), 'state' => $state,
            'keyDates' => $this->keyDates($events, PoTracker::milestones($id)), 'glass' => $glass, 'kind' => $kind, 'total' => count($events),
        ]);
    }

    /** Dates of the big steps of a PO: created, order, production, first cut, ready, delivered. */
    private function keyDates(array $events, array $milestones): array
    {
        $d   = ['created' => null, 'order' => null, 'production' => null, 'cut' => null, 'ready' => null, 'delivered' => null];
        $set = static function (string $k, ?string $at) use (&$d) {
            if ($at && ($d[$k] === null || $at < $d[$k])) {
                $d[$k] = $at;
            }
        };
        foreach ($milestones as $m) {
            if ($m['kind'] === 'created') {
                $set('created', $m['at']);
            } elseif ($m['kind'] === 'order') {
                $set('order', $m['at']);
            } elseif ($m['kind'] === 'process' && str_starts_with($m['message'], 'Box ')) {
                $set('production', $m['at']);
            } elseif ($m['kind'] === 'rack') {
                $set('cut', $m['at']); // in a rack = already cut
            }
        }
        $lastDelivered = null;
        foreach ($events as $e) {
            $new = (string) $e['new_value'];
            if ($e['kind'] === 'created') {
                $set('created', $e['created_at']);
            } elseif ($e['field'] === 'order' && $e['old_value'] === '' && $new !== '') {
                $set('order', $e['created_at']);
            } elseif ($e['field'] === 'box' && preg_match('/Sent to optimizer|In production/', $new)) {
                $set('production', $e['created_at']);
            } elseif ($e['field'] === 'cut' && $new !== '') {
                $set('cut', $e['created_at']);
            } elseif ($e['field'] === 'order_status' && str_starts_with($new, 'Ready')) {
                $set('ready', $e['created_at']);
            } elseif ($e['field'] === 'order_status' && str_starts_with($new, 'Delivered')) {
                $lastDelivered = $e['created_at'];
            }
        }
        foreach ($milestones as $m) {
            if ($m['kind'] === 'delivery' && str_contains($m['message'], 'delivered')) {
                $lastDelivered = max((string) $lastDelivered, $m['at']);
            }
        }
        $d['delivered'] = $lastDelivered;

        return $d;
    }
}
