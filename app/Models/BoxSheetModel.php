<?php

namespace App\Models;

use CodeIgniter\Model;

/** Sheets of a box's exported cutting plan. pieces = JSON [{uid, unit}]. */
class BoxSheetModel extends Model
{
    protected $table         = 'box_sheets';
    protected $primaryKey    = 'id';
    protected $allowedFields = ['box_id', 'sheet_id', 'plan_no', 'width', 'height', 'pieces', 'deducted', 'cut_at', 'created_at'];

    /**
     * Saves the plan of a box: plans = [{w, h, codes: [uid, ...]}], one code per piece. Units of the
     * same glass code are handed out in plan order (sheet 1 gets units 1..n, the next one goes on).
     * Sheets already cut are kept; the rest are replaced.
     */
    public function savePlan(int $boxId, ?int $sheetId, array $plans): int
    {
        $this->where('box_id', $boxId)->where('cut_at', null)->delete();
        $next = [];
        $n    = 0;
        foreach ($plans as $i => $plan) {
            $pieces = [];
            foreach ((array) ($plan['codes'] ?? []) as $uid) {
                $uid = (string) $uid;
                if ($uid === '') {
                    continue;
                }
                $next[$uid] = ($next[$uid] ?? 0) + 1;
                $pieces[]   = ['uid' => $uid, 'unit' => $next[$uid]];
            }
            if (! $pieces) {
                continue;
            }
            $this->insert([
                'box_id' => $boxId, 'sheet_id' => $sheetId, 'plan_no' => $i + 1,
                'width'  => isset($plan['w']) ? (float) $plan['w'] : null, 'height' => isset($plan['h']) ? (float) $plan['h'] : null,
                'pieces' => json_encode($pieces), 'created_at' => date('Y-m-d H:i:s'),
            ]);
            $n++;
        }

        return $n;
    }

    /**
     * Checks the sheets that hold a glass code after a piece is cut or uncut. A sheet whose pieces
     * are all cut takes one off its Glass Sheet's stock (and its remnants are unlocked); uncutting one
     * of them puts it back. Returns messages for the user.
     */
    public function syncFor(string $uid): array
    {
        $boxIds = array_values(array_unique(array_map('intval', array_column($this->like('pieces', '"uid":"' . $uid . '"')->findAll(), 'box_id'))));

        return $boxIds ? $this->syncBoxes($boxIds) : [];
    }

    /**
     * Boxes in production with sheets not fully cut: their sheets are checked again, so remnants that stayed
     * locked by the old rule (pieces counted in plan order) are unlocked as soon as their sheet is cut.
     */
    public function syncOpen(): array
    {
        $ids = $this->db->table('box_sheets s')->select('s.box_id')->distinct()
            ->join('production_boxes b', 'b.id = s.box_id')->where('b.status', 'production')->where('s.cut_at', null)
            ->get()->getResultArray();
        $ids = array_values(array_unique(array_map('intval', array_column($ids, 'box_id'))));

        return $ids ? $this->syncBoxes($ids) : [];
    }

    /**
     * "Mark as cut" counts pieces of a glass code, not which sheet they came from, and the sheets are not always
     * cut in plan order. So each sheet is checked by counts: the pieces cut of each code are handed to the sheets,
     * and a sheet is fully cut when there are enough cut pieces of every code it holds. Order: sheets already cut
     * keep theirs first; then sheets surely started (they hold a code that is only on that sheet and has a piece cut)
     * keep the pieces cut for themselves; then the rest in plan order. A sheet that cannot be completed does not take
     * pieces from a later sheet, so a sheet cut before the ones before it is unlocked at once.
     */
    public function syncBoxes(array $boxIds): array
    {
        $rows = $boxIds ? $this->whereIn('box_id', $boxIds)->findAll() : [];
        if (! $rows) {
            return [];
        }
        $items = new QuoteItemModel();
        $stock = new SheetModel();
        $pool  = [];   // uid => pieces cut not handed to a sheet yet
        $need  = [];   // row => [uid => pieces of that code on the sheet]
        $total = [];   // uid => pieces of that code on all these sheets
        foreach ($rows as $k => $r) {
            $need[$k] = [];
            foreach (json_decode((string) $r['pieces'], true) ?: [] as $p) {
                $u = (string) ($p['uid'] ?? '');
                if ($u === '') {
                    continue;
                }
                $need[$k][$u] = ($need[$k][$u] ?? 0) + 1;
                $total[$u]    = ($total[$u] ?? 0) + 1;
                if (! isset($pool[$u])) {
                    $line     = $items->where('uid', $u)->first();
                    $pool[$u] = $line ? count(QuoteItemModel::cutUnits($line)) : 0;
                }
            }
        }
        $rank = [];
        foreach ($rows as $k => $r) {
            $started = false;
            foreach ($need[$k] as $u => $n) {
                if ($n === $total[$u] && $pool[$u] > 0) {
                    $started = true;
                    break;
                }
            }
            $rank[$k] = [$r['cut_at'] ? 0 : ($started ? 1 : 2), (int) $r['box_id'], (int) $r['plan_no'], (int) $r['id']];
        }
        $order = array_keys($rows);
        usort($order, static fn ($a, $b) => $rank[$a] <=> $rank[$b]);
        $done = [];
        foreach ($order as $k) {
            $ok = true;
            foreach ($need[$k] as $u => $n) {
                if ($pool[$u] < $n) {
                    $ok = false;
                    break;
                }
            }
            if ($ok || $rank[$k][0] < 2) {
                // Fully cut, or surely started: it keeps the pieces cut of its codes.
                foreach ($need[$k] as $u => $n) {
                    $pool[$u] -= min($pool[$u], $n);
                }
            }
            $done[$k] = $ok;
        }
        $msgs = [];
        foreach ($rows as $k => $r) {
            $sheet = $r['sheet_id'] ? $stock->find($r['sheet_id']) : null;
            $size  = $sheet ? rtrim(rtrim(number_format((float) $sheet['width'], 3, '.', ''), '0'), '.') . ' x ' . rtrim(rtrim(number_format((float) $sheet['height'], 3, '.', ''), '0'), '.') . ' in' : '';
            if ($done[$k] && ! $r['cut_at']) {
                $take = $sheet && (int) $sheet['quantity'] > 0;
                if ($take) {
                    $stock->update($sheet['id'], ['quantity' => (int) $sheet['quantity'] - 1]);
                }
                $this->update($r['id'], ['cut_at' => date('Y-m-d H:i:s'), 'deducted' => $take ? 1 : 0]);
                $msgs[] = "Sheet {$r['plan_no']} is fully cut" . ($take ? ": 1 sheet {$size} taken from Glass Sheets (" . ((int) $sheet['quantity'] - 1) . ' left).' : ($sheet ? ", but {$size} had no stock left to take." : ' (no Glass Sheet was picked).'));
            } elseif (! $done[$k] && $r['cut_at']) {
                if ($r['deducted'] && $sheet) {
                    $stock->update($sheet['id'], ['quantity' => (int) $sheet['quantity'] + 1]);
                }
                $this->update($r['id'], ['cut_at' => null, 'deducted' => 0]);
                $msgs[] = "Sheet {$r['plan_no']} is no longer fully cut" . ($r['deducted'] && $sheet ? ": 1 sheet {$size} back in Glass Sheets." : '.');
            }
        }

        return $msgs;
    }
}
