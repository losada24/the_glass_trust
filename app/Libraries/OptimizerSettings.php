<?php

namespace App\Libraries;

/**
 * Settings → Optimizer: every value "Send to optimizer" puts in the optimizer (V40 workbench), saved in the settings
 * table. Sizes are in inches, as the boxes are. Each field names the optimizer input it fills (id in v40.html).
 */
class OptimizerSettings
{
    /** key => [group, label, type, default, optimizer input id, options or unit, help] */
    public const FIELDS = [
        'optimizer_cut_mode'   => ['Cutting', 'Cutting pattern', 'select', 'turomas', 'cutMode', ['turomas' => 'Turomas X·Y·Z (machine)', 'free' => 'Free (fewest sheets)'], 'Turomas cuts full-height columns (X), rows (Y) and pieces (Z), the same way the machine optimizes. Free packs tighter but can leave cuts the machine would not make.'],
        'optimizer_min_strip'  => ['Cutting', 'Minimum leftover strip', 'number', '0.590', 'minStrip', 'in', 'No strip of glass narrower than this is left beside a piece. 0.590 in = 15 mm, the machine\'s "X-Z min". Empty or 0 sends 0.590; to turn it off, type 0 in the optimizer.'],
        'optimizer_max_strip'  => ['Cutting', 'Maximum X strip (Travesaño máx.)', 'number', '96.457', 'maxStrip', 'in', 'Turomas pattern: no column (X strip) wider than this; wider sheets are cut in rows. 96.457 in = 2450 mm, the "Travesaño máx." of the machine\'s LAM parameter (it cut a 2403 mm column in BOX-0024). Empty or 0 sends 96.457.'],
        'optimizer_margin'     => ['Cutting', 'Piece margin (sheet edge trim)', 'number', '0', 'margin', 'in', 'Glass trimmed off each edge of the sheet before placing pieces.'],
        'optimizer_gap'        => ['Cutting', 'Spacing between pieces', 'number', '0', 'gap', 'in', 'The Turomas machine cuts with 0 spacing.'],
        'optimizer_rotation'   => ['Cutting', 'Allow 90° rotation', 'bool', '1', 'allowRotation', null, 'Pieces can be turned to fit better.'],
        'optimizer_keep_free'  => ['Cutting', 'Keep free remnants', 'bool', '0', 'reusable', null, 'Marks the free leftovers as reusable in the machine file.'],

        'optimizer_process_cut' => ['Processes', 'CUT', 'bool', '1', 'processCUT', null, 'Cutting.'],
        'optimizer_process_le'  => ['Processes', 'LE · edge deletion', 'bool', '0', 'processLE', null, 'Low-E edge deletion passes.'],
        'optimizer_process_tpf' => ['Processes', 'TPF', 'bool', '0', 'processTPF', null, 'TPF process.'],
        'optimizer_process_lab' => ['Processes', 'LAB-PRINT · labels', 'bool', '0', 'processLAB', null, 'Labels printed on each piece.'],

        'optimizer_tool_width' => ['Edge deletion (LE)', 'Wheel width', 'number', '0.5905511811', 'toolWidth', 'in', ''],
        'optimizer_edge_width' => ['Edge deletion (LE)', 'Deletion band width', 'number', '1.1811023622', 'edgeWidth', 'in', ''],
        'optimizer_overlap'    => ['Edge deletion (LE)', 'Overlap between passes', 'number', '0', 'overlap', 'in', ''],

        'optimizer_label_x'        => ['Labels', 'Label X', 'number', '0.5905511811', 'labelX', 'in', 'From the piece corner.'],
        'optimizer_label_y'        => ['Labels', 'Label Y', 'number', '0.5905511811', 'labelY', 'in', ''],
        'optimizer_label_width'    => ['Labels', 'Label width', 'number', '1.968503937', 'labelWidth', 'in', ''],
        'optimizer_label_height'   => ['Labels', 'Label height', 'number', '0.9842519685', 'labelHeight', 'in', ''],
        'optimizer_label_rotation' => ['Labels', 'Label rotation', 'select', '0', 'labelRotation', ['0' => '0°', '90' => '90°', '180' => '180°', '270' => '270°'], ''],
        'optimizer_label_mirror'   => ['Labels', 'Mirror label (X)', 'bool', '0', 'mirrorX', null, ''],
        'optimizer_label_template' => ['Labels', 'Label template name', 'text', '', 'templateName', null, 'Optional, as named in the machine.'],

        'optimizer_display_unit'  => ['View & export', 'View unit', 'select', 'in', 'displayUnit', ['in' => 'Inches', 'mm' => 'Millimeters', 'dmm' => 'Tenths of mm'], 'Unit of the measures on the drawing.'],
        'optimizer_mirror_view'   => ['View & export', 'Like Turomas (from the right)', 'bool', '0', 'mirrorView', null, 'Draws the sheets as the Turomas optimizer does. Only the view and the print sheets; the file is not changed.'],
        'optimizer_show_remnants' => ['View & export', 'Show remnants', 'bool', '1', 'showRemnants', null, ''],
        'optimizer_show_cut'      => ['View & export', 'Show CUT', 'bool', '1', 'showCUT', null, ''],
        'optimizer_show_le'       => ['View & export', 'Show LE', 'bool', '0', 'showLE', null, ''],
        'optimizer_show_tpf'      => ['View & export', 'Show TPF', 'bool', '0', 'showTPF', null, ''],
        'optimizer_show_lab'      => ['View & export', 'Show labels', 'bool', '0', 'showLAB', null, ''],
        'optimizer_export_unit'   => ['View & export', 'Output unit', 'select', 'dmm', 'exportUnit', ['dmm' => 'Machine · dmm (0.1 mm)', 'mm' => 'Machine · whole mm', 'inch' => 'Reference · inch (not V40)'], 'dmm keeps tenths of a millimeter. Whole mm only exports when every measure is whole.'],
        'optimizer_export_json'   => ['View & export', 'Download file: JSON (V40 machine file)', 'bool', '0', 'exportJson', null, 'Ticked by default in "Sheets to export".'],
        'optimizer_export_xopt'   => ['View & export', 'Download file: XOPT (Turomas optimizer)', 'bool', '1', 'exportXopt', null, 'Ticked by default in "Sheets to export". Download file saves the files ticked: one or both.'],
        'optimizer_yield_min'     => ['View & export', 'Yield filter', 'select', '0', 'yieldMin', ['0' => 'Off · keep every sheet', '80' => 'Keep sheets > 80%', '85' => 'Keep sheets > 85%', '90' => 'Keep sheets > 90%', '95' => 'Keep sheets > 95%'], 'Preselected in the optimizer; the pieces only move to a new box when you press the button there.'],
        'optimizer_creator'       => ['View & export', 'Creator (in the file)', 'text', 'V40 Workbench', 'creator', null, ''],

        'optimizer_remnant_min_w' => ['Remnants', 'Smallest remnant kept · width', 'number', '', null, 'in', 'Leftovers this size or bigger are saved in Remnants; smaller ones are scrap. Empty uses the minimum glass size of General.'],
        'optimizer_remnant_min_h' => ['Remnants', 'Smallest remnant kept · height', 'number', '', null, 'in', ''],
    ];

    /** The saved value, or the default. */
    public static function get(string $key): string
    {
        $f = self::FIELDS[$key];
        $v = gt_setting($key, null);
        if ($v === null) {
            return (string) $f[3];
        }
        $v = (string) $v;
        if ($key === 'optimizer_min_strip' && (! is_numeric($v) || (float) $v <= 0)) {
            return '0.590';   // nothing saved or 0 (the old default) sends the machine's 15 mm
        }
        if ($key === 'optimizer_max_strip' && (! is_numeric($v) || (float) $v <= 0)) {
            return '96.457';  // nothing saved or 0 sends the machine's 2450 mm
        }

        return $v;
    }

    /** Optimizer input id => value, for "Send to optimizer". */
    public static function forOptimizer(): array
    {
        $out = [];
        foreach (self::FIELDS as $key => $f) {
            if ($f[4] === null) {
                continue;
            }
            $v = self::get($key);
            if ($f[2] === 'number' && ! is_numeric($v)) {
                $v = (string) $f[3];
            }
            $out[$f[4]] = $f[2] === 'bool' ? $v === '1' : $v;
        }

        return $out;
    }

    /** Smallest leftover saved as a remnant (inches): Optimizer setting, else the minimum glass size, else 6 x 6. */
    public static function remnantMin(): array
    {
        $w = (float) self::get('optimizer_remnant_min_w') ?: ((float) gt_setting('glass_min_width') ?: 6.0);
        $h = (float) self::get('optimizer_remnant_min_h') ?: ((float) gt_setting('glass_min_height') ?: 6.0);

        return [$w, $h];
    }

    /** Validated value to save, or an error. @return array{0:?string,1:?string} */
    public static function clean(string $key, $value): array
    {
        $f = self::FIELDS[$key];
        $v = trim((string) $value);
        switch ($f[2]) {
            case 'bool':
                return [$v === '1' ? '1' : '0', null];
            case 'select':
                return isset($f[5][$v]) ? [$v, null] : [(string) $f[3], null];
            case 'number':
                if ($v === '') {
                    return ['', null];
                }
                if (! is_numeric($v) || (float) $v < 0 || (float) $v > 999) {
                    return [null, $f[1] . ': enter a number from 0 to 999 (inches).'];
                }

                return [$v, null];   // kept as typed, e.g. 0.590
            default:
                return [mb_substr($v, 0, 120), null];
        }
    }
}
