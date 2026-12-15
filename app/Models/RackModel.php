<?php

namespace App\Models;

use CodeIgniter\Model;

class RackModel extends Model
{
    protected $table         = 'racks';
    protected $primaryKey    = 'id';
    protected $useTimestamps = false;
    protected $allowedFields = ['code', 'name', 'photo', 'is_active', 'is_bo', 'created_at'];

    /** Rack numbers: GT-RACK- and a 7-digit consecutive. The prefix never changes. */
    public const PREFIX = 'GT-RACK-';

    /** A scanned or typed rack number; "15", "0000015" or "GT-RACK-15" all mean GT-RACK-0000015. */
    public static function normalize(string $code): string
    {
        $code = strtoupper(trim($code));
        if (preg_match('/^(?:GT-RACK-)?0*(\d{1,7})$/', $code, $m)) {
            return self::format((int) $m[1]);
        }

        return $code;
    }

    public static function format(int $n): string
    {
        return self::PREFIX . sprintf('%07d', $n);
    }

    /** The number the next rack gets: one more than the last ever given (a deleted rack's number is not used again). */
    public function nextNumber(): int
    {
        $last = (int) (new SettingModel())->get('rack_seq', '0');
        foreach ($this->select('code')->like('code', self::PREFIX, 'after')->findAll() as $r) {
            $last = max($last, (int) substr($r['code'], strlen(self::PREFIX)));
        }

        return $last + 1;
    }

    /** Racks with what they hold: pieces (count) and the customer (client_key / client_name) when not empty. */
    public function occupancy(bool $activeOnly = true): array
    {
        $q = $this->db->table('racks r')
            ->select('r.id, r.code, r.name, r.photo, r.is_active, r.is_bo, r.created_at, COUNT(p.id) AS pieces, MAX(p.client_key) AS client_key, MAX(p.client_name) AS client_name')
            ->join('rack_pieces p', 'p.rack_id = r.id', 'left')
            ->groupBy('r.id, r.code, r.name, r.photo, r.is_active, r.is_bo, r.created_at')->orderBy('r.code');
        if ($activeOnly) {
            $q->where('r.is_active', 1);
        }

        return $q->get()->getResultArray();
    }

    /** The customer a rack belongs to while it holds pieces: one key per client, or per walk-in name. */
    public static function clientKey(array $glass): string
    {
        return $glass['client_id'] ? 'c:' . $glass['client_id'] : 'w:' . strtolower(trim(($glass['walkin_company'] ?? '') . '|' . ($glass['walkin_name'] ?? '')));
    }
}
