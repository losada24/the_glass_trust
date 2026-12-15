<?php

namespace App\Models;

use CodeIgniter\Model;

class SheetModel extends Model
{
    protected $table         = 'glass_sheets';
    protected $primaryKey    = 'id';
    protected $useTimestamps = true;
    protected $allowedFields = ['glass_id', 'width', 'height', 'price', 'quantity', 'min_alert', 'supplier', 'code', 'is_active'];

    /** Active sheets whose stock is at or below their min-alert threshold (most critical first). */
    public function lowStock(): array
    {
        return $this->select('glass_sheets.*, glass.thickness, glass.laminate, glass.interior_glass, glass.exterior_tint')
            ->join('glass', 'glass.id = glass_sheets.glass_id')
            ->where('glass_sheets.is_active', 1)
            ->where('glass_sheets.quantity <= glass_sheets.min_alert', null, false)
            ->orderBy('glass_sheets.quantity', 'ASC')
            ->findAll();
    }

    /** Sheets joined with their glass specs. */
    public function withGlass(): array
    {
        return $this->select('glass_sheets.*, glass.thickness, glass.glass_type, glass.category, glass.laminate, glass.interior_glass, glass.exterior_tint, glass.description')
            ->join('glass', 'glass.id = glass_sheets.glass_id')
            ->orderBy('glass.thickness')->orderBy('glass.laminate')->orderBy('glass.interior_glass')->orderBy('glass.exterior_tint')
            ->orderBy('glass_sheets.width')->orderBy('glass_sheets.height')
            ->findAll();
    }
}
