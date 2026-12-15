<?php

namespace App\Models;

use CodeIgniter\Model;

/** Products used every day, bought from suppliers. A purchase order line whose code (SKU) equals a product's Code adds to its stock when received. */
class ProductModel extends Model
{
    protected $table         = 'products';
    protected $primaryKey    = 'id';
    protected $useTimestamps = true;
    protected $allowedFields = ['code', 'name', 'description', 'unit', 'quantity', 'min_alert', 'supplier_id', 'is_active'];

    /** Products with their supplier's name, by name. */
    public function withSupplier(): array
    {
        return $this->select('products.*, suppliers.name AS supplier_name')
            ->join('suppliers', 'suppliers.id = products.supplier_id', 'left')
            ->orderBy('products.name')
            ->findAll();
    }

    /** Another product already uses this code (ignoring case and spaces at the ends)? */
    public function codeTaken(string $code, ?int $ignoreId = null): bool
    {
        $q = $this->where('LOWER(TRIM(code))', strtolower(trim($code)));
        if ($ignoreId !== null) {
            $q->where('id !=', $ignoreId);
        }

        return $q->countAllResults() > 0;
    }
}
