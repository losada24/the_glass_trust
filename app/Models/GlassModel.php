<?php

namespace App\Models;

use CodeIgniter\Model;

class GlassModel extends Model
{
    /** Laminated glass is two lites + interlayer; Monolithic glass is one single sheet. */
    public const CATEGORIES = ['Laminated', 'Monolithic'];

    /** No longer offered for new glass; glass that already has it keeps it until it is changed. */
    public const OLD_CATEGORIES = ['Shower'];

    /** Thicknesses offered for each category. */
    public const CATEGORY_THICKNESS = [
        'Laminated' => ['5/16"', '7/16"', '9/16"'],
        'Monolithic' => ['3/8"', '7/16"', '1/2"'],
        'Shower'     => ['3/8"'],
    ];

    public const THICKNESS = ['5/16"', '3/8"', '7/16"', '1/2"', '9/16"'];
    public const LAMINATE  = ['Clear PVB', 'White PVB', 'Grey PVB'];
    public const INTERIOR  = ['Clear', 'Grey', 'Green', 'Bronze'];
    public const EXTERIOR  = ['Clear', 'Grey', 'Green', 'Bronze', 'Low E 366'];
    public const TYPES     = ['Ann', 'HS', 'SGP', 'Tempered'];

    public static function isSingle(?string $category): bool
    {
        return $category !== null && $category !== '' && $category !== 'Laminated';
    }

    /** e.g. 5/16" · HS · Clear PVB · Low E 366 / Clear (outside / inside), or 3/8" · Monolithic · Tempered · Clear for a single sheet */
    public static function label(array $g): string
    {
        if (self::isSingle($g['category'] ?? null)) {
            return implode(' · ', array_filter([$g['thickness'] ?? '', $g['category'], $g['glass_type'] ?? '', $g['interior_glass'] ?? ''], static fn ($p) => $p !== ''));
        }

        return implode(' · ', array_filter([$g['thickness'] ?? '', $g['glass_type'] ?? '', $g['laminate'] ?? '', ($g['exterior_tint'] ?? '') . ' / ' . ($g['interior_glass'] ?? '')], static fn ($p) => $p !== ''));
    }

    /** Pieces of a Glass Sheet code: GT + category + thickness + glass type + laminate + exterior + interior + width + height. */
    public const CODE_CATEGORY = ['Laminated' => '01', 'Monolithic' => '02', 'Shower' => '02'];
    public const CODE_TYPE     = ['Ann' => 'ANN', 'HS' => 'HS', 'SGP' => 'SGP', 'Tempered' => 'TEMP'];
    public const CODE_LAMINATE = ['Clear PVB' => 'CLPVB', 'White PVB' => 'WHPVB', 'Grey PVB' => 'GRPVB'];
    public const CODE_COLOR    = ['Clear' => 'CL', 'Grey' => 'GR', 'Green' => 'GRE', 'Bronze' => 'BR', 'Low E 366' => 'LE366'];

    /**
     * The glass part of a Glass Sheet code, e.g. GT01516ANNCLPVBCLCL for 5/16" Laminated Ann, Clear PVB, Clear outside and inside.
     * Monolithic is one sheet, so it has no laminate and a single colour: GT0238TEMPCL.
     */
    public static function sheetCodePrefix(array $g): string
    {
        $cat   = (string) ($g['category'] ?? '') ?: 'Laminated';
        $color = static fn ($c) => self::CODE_COLOR[$c] ?? strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $c));
        $code  = 'GT' . (self::CODE_CATEGORY[$cat] ?? '02') . preg_replace('/\D/', '', (string) ($g['thickness'] ?? ''))
            . (self::CODE_TYPE[$g['glass_type'] ?? ''] ?? strtoupper((string) ($g['glass_type'] ?? '')));
        if (self::isSingle($cat)) {
            return $code . $color($g['interior_glass'] ?? '');
        }

        return $code . (self::CODE_LAMINATE[$g['laminate'] ?? ''] ?? strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($g['laminate'] ?? ''))))
            . $color($g['exterior_tint'] ?? '') . $color($g['interior_glass'] ?? '');
    }

    /** Full Glass Sheet code: the glass part + width + height in inches (decimals keep their point, e.g. 86.5). */
    public static function sheetCode(array $g, float $width, float $height): string
    {
        $num = static fn ($n) => rtrim(rtrim(number_format($n, 3, '.', ''), '0'), '.');

        return self::sheetCodePrefix($g) . $num($width) . $num($height);
    }

    /** Overall thickness in inches of each laminated build-up (used to compute weight). */
    public const THICKNESS_IN = ['5/16"' => 0.312, '3/8"' => 0.375, '7/16"' => 0.437, '1/2"' => 0.5, '9/16"' => 0.562];

    /** Glass weighs about 13 lb per square foot for every inch of thickness (density ≈ 2.5 g/cm³). */
    public const LB_PER_SQFT_PER_INCH = 13.0;

    /** Weight in pounds of a piece: area (sq ft) × thickness (in) × 13 lb. */
    public static function weightLb(float $areaSqft, ?string $thickness): float
    {
        return round($areaSqft * (self::THICKNESS_IN[$thickness] ?? 0) * self::LB_PER_SQFT_PER_INCH, 2);
    }

    /** Thickness => thickness of each glass lite in the laminated build-up. */
    public const LITE = ['5/16"' => '1/8', '7/16"' => '3/16', '9/16"' => '1/4'];

    /** e.g. "1/8 Ann Low E 366 + 0.090 Clear PVB + 1/8 Ann Clear": outside lite first, then the inside one (the glass type goes on each lite). */
    public static function defaultDescription(?string $thickness, ?string $laminate, ?string $interior, ?string $exterior, ?string $type = null, ?string $category = null): string
    {
        if (self::isSingle($category)) {
            // One sheet: "3/8 Tempered Clear"
            return trim(implode(' ', array_filter([trim((string) $thickness, '" '), $type, $interior])));
        }
        $lite = trim((self::LITE[$thickness] ?? '') . ' ' . ($type ?? ''));

        return trim(implode(' + ', array_filter([
            trim("{$lite} {$exterior}"),
            trim("0.090 {$laminate}"),
            trim("{$lite} {$interior}"),
        ], static fn ($p) => $p !== '' && $p !== '0.090')));
    }

    protected $table         = 'glass';
    protected $primaryKey    = 'id';
    protected $useTimestamps = true;
    protected $allowedFields = ['category', 'thickness', 'laminate', 'interior_glass', 'exterior_tint', 'glass_type', 'description', 'price_sqft', 'price_super_rush_sqft', 'is_active'];
}
