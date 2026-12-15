<?php

namespace App\Controllers;

use App\Models\GlassModel;
use CodeIgniter\Exceptions\PageNotFoundException;

class Glass extends BaseController
{
    private GlassModel $glass;

    public function __construct()
    {
        $this->glass = new GlassModel();
    }

    public function index()
    {
        return view('glass/index', [
            'active' => 'glass',
            'title'  => 'Glass',
            'errorsInModal' => true,
            'items'  => $this->glass->orderBy('category')->orderBy('thickness')->orderBy('laminate')->orderBy('interior_glass')->orderBy('exterior_tint')->orderBy('glass_type')->findAll(),
        ]);
    }

    public function create()
    {
        if (! $this->validate($this->rules())) {
            return redirect()->to('/glass')->withInput()->with('errors', $this->validator->getErrors());
        }
        $data = $this->payload();
        if ($this->exists($data)) {
            return $this->duplicate($data);
        }
        $id = $this->glass->insert($data);

        // Every client gets the new glass in their price list at this price (editable per client later).
        (new \App\Models\ClientPriceModel())->seedForGlass((int) $id, (float) $data['price_sqft']);

        return redirect()->to('/glass')->with('success', 'Glass added successfully.');
    }

    public function update(int $id)
    {
        $glass = $this->glass->find($id) ?? throw PageNotFoundException::forPageNotFound();

        if (! $this->validate($this->rules((string) $glass['category']))) {
            return redirect()->to('/glass')->withInput()->with('errors', $this->validator->getErrors());
        }
        $data = $this->payload();
        if ($this->exists($data, $id)) {
            return $this->duplicate($data);
        }
        $this->glass->update($id, $data);

        return redirect()->to('/glass')->with('success', 'Glass updated successfully.');
    }

    public function delete(int $id)
    {
        $usedBy = [];
        if ((new \App\Models\SheetModel())->where('glass_id', $id)->countAllResults() > 0) { $usedBy[] = 'glass sheets'; }
        if ((new \App\Models\QuoteItemModel())->where('glass_id', $id)->countAllResults() > 0) { $usedBy[] = 'quotes'; }
        if ($usedBy) {
            return redirect()->to('/glass')->with('errors', ['This glass is used by ' . implode(' and ', $usedBy) . ' and cannot be deleted. Deactivate it instead.']);
        }
        (new \App\Models\ClientPriceModel())->where('glass_id', $id)->delete();
        $this->glass->delete($id);

        return redirect()->to('/glass')->with('success', 'Glass deleted.');
    }

    /** $current: the category the glass has now; an old one (Shower) stays valid for that glass only. */
    private function rules(string $current = ''): array
    {
        $allowed  = GlassModel::CATEGORIES;
        if (in_array($current, GlassModel::OLD_CATEGORIES, true)) {
            $allowed[] = $current;
        }
        $category = (string) $this->request->getPost('category');
        $category = in_array($category, $allowed, true) ? $category : 'Laminated';
        $single   = GlassModel::isSingle($category);

        return [
            'category'       => 'required|in_list[' . implode(',', $allowed) . ']',
            'thickness'      => 'required|in_list[' . implode(',', GlassModel::CATEGORY_THICKNESS[$category]) . ']',
            'laminate'       => $single ? 'permit_empty' : 'required|in_list[' . implode(',', GlassModel::LAMINATE) . ']',
            'interior_glass' => 'required|in_list[' . implode(',', GlassModel::INTERIOR) . ']',
            'exterior_tint'  => $single ? 'permit_empty' : 'required|in_list[' . implode(',', GlassModel::EXTERIOR) . ']',
            'glass_type'     => 'required|in_list[' . implode(',', GlassModel::TYPES) . ']',
            'description'    => 'permit_empty|max_length[255]',
            'price_sqft'     => 'required|decimal|greater_than_equal_to[0]',
            'price_super_rush_sqft' => 'permit_empty|decimal|greater_than_equal_to[0]',
        ];
    }

    private function payload(): array
    {
        $post   = $this->request->getPost();
        $single = GlassModel::isSingle($post['category']);
        if ($single) {
            // A single sheet has no interlayer, and both faces are the same glass.
            $post['laminate']      = '';
            $post['exterior_tint'] = $post['interior_glass'];
        }

        $description = trim($post['description'] ?? '')
            ?: GlassModel::defaultDescription($post['thickness'], $post['laminate'], $post['interior_glass'], $post['exterior_tint'], $post['glass_type'] ?? null, $post['category']);

        return [
            'category'       => $post['category'],
            'thickness'      => $post['thickness'],
            'laminate'       => $post['laminate'],
            'interior_glass' => $post['interior_glass'],
            'exterior_tint'  => $post['exterior_tint'],
            'glass_type'     => $post['glass_type'],
            'description'    => $description,
            'price_sqft'     => (float) $post['price_sqft'],
            'price_super_rush_sqft' => (float) ($post['price_super_rush_sqft'] ?? 0),
            'is_active'      => isset($post['is_active']) ? 1 : 0,
        ];
    }

    /** A glass is unique by thickness + laminate + interior glass + exterior tint + glass type. */
    private function exists(array $data, ?int $ignoreId = null): bool
    {
        $q = $this->glass->where([
            'category'       => $data['category'],
            'thickness'      => $data['thickness'],
            'laminate'       => $data['laminate'],
            'interior_glass' => $data['interior_glass'],
            'exterior_tint'  => $data['exterior_tint'],
            'glass_type'     => $data['glass_type'],
        ]);
        if ($ignoreId !== null) {
            $q->where('id !=', $ignoreId);
        }

        return $q->countAllResults() > 0;
    }

    private function duplicate(array $data)
    {
        return redirect()->to('/glass')->withInput()->with('duplicate', [
            'Category'       => $data['category'],
            'Thickness'      => $data['thickness'],
            'Laminate'       => $data['laminate'],
            'Exterior tint'  => $data['exterior_tint'],
            'Interior glass' => $data['interior_glass'],
            'Glass type'     => $data['glass_type'],
        ]);
    }
}
