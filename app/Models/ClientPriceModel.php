<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Per-client price list: one row per client + glass, starting at the glass base price.
 * Prices are independent afterwards (changing a glass base price does not touch client prices).
 */
class ClientPriceModel extends Model
{
    protected $table         = 'client_prices';
    protected $primaryKey    = 'id';
    protected $useTimestamps = true;
    protected $allowedFields = ['client_id', 'glass_id', 'price_sqft', 'price_super_rush_sqft'];

    /**
     * Super Rush price per sq ft for a listFor() row: the client's own one when set, else the glass's (0 = none).
     */
    public static function rushOf(array $row): float
    {
        $own = (float) ($row['rush'] ?? 0);

        return $own > 0 ? $own : (float) ($row['base_rush'] ?? 0);
    }

    /** A new client gets every existing glass at its current base price. */
    public function seedForClient(int $clientId): void
    {
        $now = date('Y-m-d H:i:s');
        $this->db->query(
            'INSERT INTO client_prices (client_id, glass_id, price_sqft, created_at, updated_at)
             SELECT ?, g.id, g.price_sqft, ?, ?
             FROM glass g
             WHERE NOT EXISTS (SELECT 1 FROM client_prices p WHERE p.client_id = ? AND p.glass_id = g.id)',
            [$clientId, $now, $now, $clientId]
        );
    }

    /** A new glass is added to every existing client at the price it was created with. */
    public function seedForGlass(int $glassId, float $price): void
    {
        $now = date('Y-m-d H:i:s');
        $this->db->query(
            'INSERT INTO client_prices (client_id, glass_id, price_sqft, created_at, updated_at)
             SELECT c.id, ?, ?, ?, ?
             FROM clients c
             WHERE NOT EXISTS (SELECT 1 FROM client_prices p WHERE p.glass_id = ? AND p.client_id = c.id)',
            [$glassId, $price, $now, $now, $glassId]
        );
    }

    /** Price list of one client joined with the glass specs and the glass base price. */
    public function listFor(int $clientId): array
    {
        return $this->select('client_prices.glass_id, client_prices.price_sqft AS price, glass.price_sqft AS base, client_prices.price_super_rush_sqft AS rush, glass.price_super_rush_sqft AS base_rush, glass.thickness, CASE WHEN COALESCE(glass.laminate, \'\') = \'\' THEN ' . \App\Libraries\Sql::concat('glass.category', "' · single sheet'") . ' ELSE glass.laminate END AS laminate, glass.interior_glass, glass.exterior_tint, glass.description, glass.is_active', false)
            ->join('glass', 'glass.id = client_prices.glass_id')
            ->where('client_prices.client_id', $clientId)
            ->orderBy('glass.thickness')->orderBy('glass.laminate')->orderBy('glass.interior_glass')->orderBy('glass.exterior_tint')
            ->findAll();
    }
}
