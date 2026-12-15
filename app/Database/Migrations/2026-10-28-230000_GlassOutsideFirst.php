<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * The outside lite goes first: "1/8 Ann Grey + 0.090 Clear PVB + 1/8 Ann Clear" and "… · Grey / Clear" (outside / inside).
 * Turns the saved descriptions (glass, quote lines) and glass names (quote lines, boxes) of laminated glass around.
 * Text already in the new order, or edited into another shape, stays as it is.
 */
class GlassOutsideFirst extends Migration
{
    public function up()
    {
        $this->swap(true);
    }

    public function down()
    {
        $this->swap(false);
    }

    private function swap(bool $outsideFirst): void
    {
        foreach ($this->db->table('glass')->get()->getResultArray() as $g) {
            $cat = (string) ($g['category'] ?? '');
            if (($cat !== '' && $cat !== 'Laminated') || (string) $g['interior_glass'] === (string) $g['exterior_tint']) {
                continue;
            }
            // Colours in the order they are written now => the order they get.
            [$first, $last] = $outsideFirst ? [$g['interior_glass'], $g['exterior_tint']] : [$g['exterior_tint'], $g['interior_glass']];

            $this->turnDescription('glass', ['id' => $g['id']], (string) $g['description'], $first, $last);
            foreach (['quote_items', 'production_boxes'] as $table) {
                $fields = $table === 'quote_items' ? ['description', 'glass_label'] : ['glass_label'];
                $rows   = $this->db->table($table)->select(implode(', ', $fields))->distinct()->where('glass_id', $g['id'])->get()->getResultArray();
                foreach ($rows as $r) {
                    if (isset($r['description'])) {
                        $this->turnDescription($table, ['glass_id' => $g['id']], (string) $r['description'], $first, $last);
                    }
                    $label = (string) $r['glass_label'];
                    $tail  = " · {$first} / {$last}";
                    if (str_ends_with($label, $tail)) {
                        $this->db->table($table)->where('glass_id', $g['id'])->where('glass_label', $label)
                            ->update(['glass_label' => substr($label, 0, -strlen($tail)) . " · {$last} / {$first}"]);
                    }
                }
            }
        }
    }

    /** "lite A + 0.090 PVB + lite B" => "lite B + 0.090 PVB + lite A", only when it starts with $first and ends with $last. */
    private function turnDescription(string $table, array $where, string $desc, string $first, string $last): void
    {
        $parts = explode(' + ', $desc);
        if (count($parts) !== 3 || ! str_ends_with($parts[0], ' ' . $first) || ! str_ends_with($parts[2], ' ' . $last)) {
            return;
        }
        $this->db->table($table)->where($where)->where('description', $desc)
            ->update(['description' => implode(' + ', [$parts[2], $parts[1], $parts[0]])]);
    }
}
