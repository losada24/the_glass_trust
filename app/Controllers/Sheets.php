<?php

namespace App\Controllers;

use App\Models\GlassModel;
use App\Models\SheetModel;
use CodeIgniter\Exceptions\PageNotFoundException;

class Sheets extends BaseController
{
    private SheetModel $sheets;

    public function __construct()
    {
        $this->sheets = new SheetModel();
    }

    public function index()
    {
        $glass = new GlassModel();

        return view('sheets/index', [
            'active'    => 'sheets',
            'title'     => 'Glass Sheets',
            'sheets'    => $this->sheets->withGlass(),
            'glassList' => $glass->where('is_active', 1)->orderBy('thickness')->orderBy('laminate')->orderBy('interior_glass')->orderBy('exterior_tint')->findAll(),
            'codes'     => array_map(static fn ($s) => ['id' => (int) $s['id'], 'code' => (string) $s['code']], $this->sheets->select('id, code')->where('code IS NOT NULL', null, false)->where('code !=', '')->findAll()),
            'productCodes' => array_column(\Config\Database::connect()->table('products')->select('code')->get()->getResultArray(), 'code'),
            'suppliers' => array_column($this->sheets->select('supplier')->distinct()->orderBy('supplier')->findAll(), 'supplier'),
        ]);
    }

    public function create()
    {
        if (! $this->validate($this->rules())) {
            return redirect()->to('/sheets')->withInput()->with('errors', $this->validator->getErrors());
        }
        $data = $this->payload();
        if ($this->exists($data)) {
            return $this->duplicate($data);
        }
        if ($error = $this->codeTaken($data['code'])) {
            return redirect()->to('/sheets')->withInput()->with('errors', [$error]);
        }
        $this->sheets->insert($data);

        return redirect()->to('/sheets')->with('success', 'Sheet added successfully.');
    }

    public function update(int $id)
    {
        $this->sheets->find($id) ?? throw PageNotFoundException::forPageNotFound();

        if (! $this->validate($this->rules())) {
            return redirect()->to('/sheets')->withInput()->with('errors', $this->validator->getErrors());
        }
        $data = $this->payload();
        if ($this->exists($data, $id)) {
            return $this->duplicate($data);
        }
        if ($error = $this->codeTaken($data['code'], $id)) {
            return redirect()->to('/sheets')->withInput()->with('errors', [$error]);
        }
        $this->sheets->update($id, $data);

        return redirect()->to('/sheets')->with('success', 'Sheet updated successfully.');
    }

    public function delete(int $id)
    {
        $this->sheets->delete($id);

        return redirect()->to('/sheets')->with('success', 'Sheet deleted.');
    }

    private function rules(): array
    {
        return [
            'glass_id' => 'required|is_natural_no_zero|is_not_unique[glass.id]',
            'width'    => 'required|decimal|greater_than[0]',
            'height'   => 'required|decimal|greater_than[0]',
            'price'    => 'required|decimal|greater_than_equal_to[0]',
            'quantity' => 'required|is_natural|less_than[1000000]',
            'min_alert' => 'required|is_natural|less_than[1000000]',
            'supplier' => 'permit_empty|max_length[120]',
        ];
    }

    private function payload(): array
    {
        $post = $this->request->getPost();

        return [
            'glass_id'  => (int) $post['glass_id'],
            'width'     => round((float) $post['width'], 3),
            'height'    => round((float) $post['height'], 3),
            'price'     => round((float) $post['price'], 2),
            'quantity'  => (int) $post['quantity'],
            'min_alert' => (int) $post['min_alert'],
            'supplier'  => trim($post['supplier'] ?? ''), // optional; '' keeps the unique index working
            // Always generated from the glass and the size (GT01516ANNCLPVBCLCL8672); never typed.
            'code'      => GlassModel::sheetCode((new GlassModel())->find((int) $post['glass_id']) ?? [], (float) $post['width'], (float) $post['height']),
            'is_active' => isset($post['is_active']) ? 1 : 0,
        ];
    }

    /** A sheet is unique by glass + width + height + supplier. */
    private function exists(array $data, ?int $ignoreId = null): bool
    {
        $q = $this->sheets->where([
            'glass_id' => $data['glass_id'],
            'width'    => $data['width'],
            'height'   => $data['height'],
            'supplier' => $data['supplier'],
        ]);
        if ($ignoreId !== null) {
            $q->where('id !=', $ignoreId);
        }

        return $q->countAllResults() > 0;
    }

    /** Codes never repeat: not on another Glass Sheet, and not on a Product. Returns the alert text, or null when it is free. */
    private function codeTaken(string $code, ?int $ignoreId = null): ?string
    {
        $q = $this->sheets->where('LOWER(TRIM(code))', strtolower(trim($code)));
        if ($ignoreId !== null) {
            $q->where('id !=', $ignoreId);
        }
        if ($other = $q->first()) {
            $who = trim((string) $other['supplier']) !== '' ? ' (supplier ' . $other['supplier'] . ')' : '';

            return "The code {$code} is already used by another Glass Sheet{$who}. Codes cannot repeat: edit that sheet instead.";
        }
        if ((new \App\Models\ProductModel())->codeTaken($code)) {
            return "The code {$code} is already used by a Product. Codes cannot repeat.";
        }

        return null;
    }

    private function duplicate(array $data)
    {
        $glass = (new GlassModel())->find($data['glass_id']);

        return redirect()->to('/sheets')->withInput()
            ->with('duplicate_title', 'This sheet already exists')
            ->with('duplicate_text', 'A sheet with this glass, size and supplier (or no supplier) is already registered.')
            ->with('duplicate', [
                'Glass'    => \App\Models\GlassModel::label($glass),
                'Size'     => rtrim(rtrim(number_format($data['width'], 3, '.', ''), '0'), '.') . '" × ' . rtrim(rtrim(number_format($data['height'], 3, '.', ''), '0'), '.') . '"',
                'Supplier' => $data['supplier'] !== '' ? $data['supplier'] : '—',
            ]);
    }
}
