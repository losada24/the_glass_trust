<?php

namespace App\Models;

use CodeIgniter\Model;

class SupplierProductModel extends Model
{
    public const UNITS = ['ea' => 'Each', 'box' => 'Box', 'case' => 'Case', 'pack' => 'Pack', 'roll' => 'Roll', 'sheet' => 'Sheet', 'sqft' => 'Sq ft', 'ft' => 'Foot', 'lb' => 'Pound', 'gal' => 'Gallon'];

    protected $table         = 'supplier_products';
    protected $primaryKey    = 'id';
    protected $useTimestamps = true;
    protected $allowedFields = ['supplier_id', 'name', 'sku', 'our_code', 'unit', 'price', 'is_active'];
}
