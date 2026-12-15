<?php

namespace App\Controllers;

use App\Libraries\MenuAccess;

/** Global search (top bar): a few matches per module, as JSON. */
class Search extends BaseController
{
    private const LIMIT = 5;

    public function index()
    {
        $q = trim((string) $this->request->getGet('q'));
        if (mb_strlen($q) < 2) {
            return $this->response->setJSON(['q' => $q, 'groups' => []]);
        }

        $db     = \Config\Database::connect();
        $groups = [];
        $trim   = static fn ($n) => rtrim(rtrim(number_format((float) $n, 3, '.', ''), '0'), '.');
        $url    = static fn (string $path) => site_url($path) . '?q=' . rawurlencode($q);

        // Glass
        $rows = ! MenuAccess::can('glass') ? [] : $db->table('glass')->groupStart()
            ->like('thickness', $q)->orLike('laminate', $q)->orLike('interior_glass', $q)->orLike('exterior_tint', $q)->orLike('glass_type', $q)->orLike('description', $q)
            ->groupEnd()->orderBy('thickness')->limit(self::LIMIT)->get()->getResultArray();
        if ($rows) {
            $groups[] = [
                'label' => 'Glass', 'icon' => 'bi-grid-1x2', 'url' => $url('glass'),
                'items' => array_map(static fn ($r) => [
                    'title' => \App\Models\GlassModel::label($r),
                    'sub'   => '$' . number_format((float) $r['price_sqft'], 2) . ' / sq ft',
                    'url'   => site_url('glass') . '?q=' . rawurlencode($r['description'] ?: $r['thickness']),
                ], $rows),
            ];
        }

        // Glass sheets (by supplier, size or glass specs)
        $rows = ! MenuAccess::can('sheets') ? [] : $db->table('glass_sheets s')->select('s.*, g.thickness, g.laminate, g.interior_glass, g.exterior_tint')
            ->join('glass g', 'g.id = s.glass_id')->groupStart()
            ->like('s.supplier', $q)->orLike('g.thickness', $q)->orLike('g.laminate', $q)->orLike('g.interior_glass', $q)->orLike('g.exterior_tint', $q)
            ->orLike('s.width', $q)->orLike('s.height', $q)
            ->groupEnd()->limit(self::LIMIT)->get()->getResultArray();
        if ($rows) {
            $groups[] = [
                'label' => 'Glass sheets', 'icon' => 'bi-layers', 'url' => $url('sheets'),
                'items' => array_map(static fn ($r) => [
                    'title' => "{$r['thickness']} {$r['laminate']} · {$r['exterior_tint']} / {$r['interior_glass']}",
                    'sub'   => $trim($r['width']) . '" × ' . $trim($r['height']) . '" · ' . (int) $r['quantity'] . ' in stock' . ($r['supplier'] !== '' ? ' · ' . $r['supplier'] : ''),
                    'url'   => site_url('sheets') . '?q=' . rawurlencode($r['supplier'] !== '' ? $r['supplier'] : $trim($r['width']) . 'x' . $trim($r['height'])),
                ], $rows),
            ];
        }

        // Clients
        $rows = ! MenuAccess::can('clients') ? [] : $db->table('clients')->groupStart()
            ->like('name', $q)->orLike('company', $q)->orLike('email', $q)->orLike('phone', $q)->orLike('mobile', $q)->orLike('city', $q)
            ->groupEnd()->orderBy('name')->limit(self::LIMIT)->get()->getResultArray();
        if ($rows) {
            $groups[] = [
                'label' => 'Clients', 'icon' => 'bi-people', 'url' => $url('clients'),
                'items' => array_map(static fn ($r) => [
                    'title' => $r['name'] . ($r['company'] !== '' ? ' — ' . $r['company'] : ''),
                    'sub'   => implode(' · ', array_filter([$r['email'], $r['phone']])),
                    'url'   => site_url('clients') . '?q=' . rawurlencode($r['name']),
                ], $rows),
            ];
        }

        // Users
        $rows = ! MenuAccess::can('users') ? [] : $db->table('users')->groupStart()
            ->like('name', $q)->orLike('username', $q)->orLike('email', $q)->orLike('company', $q)
            ->groupEnd()->orderBy('name')->limit(self::LIMIT)->get()->getResultArray();
        if ($rows) {
            $groups[] = [
                'label' => 'Users', 'icon' => 'bi-person-gear', 'url' => $url('users'),
                'items' => array_map(static fn ($r) => [
                    'title' => $r['name'],
                    'sub'   => $r['username'] . ' · ' . $r['email'],
                    'url'   => site_url('users') . '?q=' . rawurlencode($r['name']),
                ], $rows),
            ];
        }

        return $this->response->setJSON(['q' => $q, 'groups' => $groups]);
    }
}
