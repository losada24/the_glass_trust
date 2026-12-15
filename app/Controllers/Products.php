<?php

namespace App\Controllers;

use App\Models\ProductModel;
use App\Models\SupplierModel;
use App\Models\SupplierProductModel;
use CodeIgniter\Exceptions\PageNotFoundException;

/** Products: daily-use supplier items with a Code and stock. Receiving a purchase order adds to the stock of the product with the same code. */
class Products extends BaseController
{
    private ProductModel $products;

    public function __construct()
    {
        $this->products = new ProductModel();
    }

    public function index()
    {
        $suppliers = (new SupplierModel())->select('id, name')->orderBy('name')->findAll();

        // The suppliers' own product codes, offered when typing a Code.
        $catalog = \Config\Database::connect()->table('supplier_products p')
            ->select('p.sku, p.name, p.unit, p.supplier_id')
            ->where('p.sku !=', '')->where('p.sku IS NOT NULL', null, false)->where('p.is_active', 1)
            ->orderBy('p.sku')->get()->getResultArray();

        return view('products/index', [
            'active'    => 'products',
            'title'     => 'Products',
            'products'  => $this->products->withSupplier(),
            'suppliers' => $suppliers,
            'catalog'   => $catalog,
            'units'     => SupplierProductModel::UNITS,
        ]);
    }

    public function create()
    {
        if (! $this->validate($this->rules())) {
            return redirect()->to('/products')->withInput()->with('errors', $this->validator->getErrors());
        }
        $data = $this->payload();
        if ($this->products->codeTaken($data['code'])) {
            return redirect()->to('/products')->withInput()->with('errors', ["Another product already uses the code {$data['code']}."]);
        }
        if ($this->sheetHasCode($data['code'])) {
            return redirect()->to('/products')->withInput()->with('errors', ["A Glass Sheet already uses the code {$data['code']}. Codes cannot repeat."]);
        }
        $this->products->insert($data);

        return redirect()->to('/products')->with('success', 'Product added successfully.');
    }

    public function update(int $id)
    {
        $this->products->find($id) ?? throw PageNotFoundException::forPageNotFound();

        if (! $this->validate($this->rules())) {
            return redirect()->to('/products')->withInput()->with('errors', $this->validator->getErrors());
        }
        $data = $this->payload();
        if ($this->products->codeTaken($data['code'], $id)) {
            return redirect()->to('/products')->withInput()->with('errors', ["Another product already uses the code {$data['code']}."]);
        }
        if ($this->sheetHasCode($data['code'])) {
            return redirect()->to('/products')->withInput()->with('errors', ["A Glass Sheet already uses the code {$data['code']}. Codes cannot repeat."]);
        }
        $this->products->update($id, $data);

        return redirect()->to('/products')->with('success', 'Product updated successfully.');
    }

    public function delete(int $id)
    {
        $this->products->delete($id);

        return redirect()->to('/products')->with('success', 'Product deleted.');
    }

    private function sheetHasCode(string $code): bool
    {
        return \Config\Database::connect()->table('glass_sheets')->where('LOWER(TRIM(code))', strtolower(trim($code)))->countAllResults() > 0;
    }

    private function rules(): array
    {
        return [
            'code'        => 'required|max_length[60]',
            'name'        => 'required|max_length[150]',
            'description' => 'permit_empty|max_length[1000]',
            'unit'        => 'required|in_list[' . implode(',', array_keys(SupplierProductModel::UNITS)) . ']',
            'quantity'    => 'required|decimal|greater_than_equal_to[0]|less_than[10000000]',
            'min_alert'   => 'required|decimal|greater_than_equal_to[0]|less_than[10000000]',
            'supplier_id' => 'permit_empty|is_natural_no_zero|is_not_unique[suppliers.id]',
        ];
    }

    private function payload(): array
    {
        $post = $this->request->getPost();

        return [
            'code'        => trim((string) $post['code']),
            'name'        => trim((string) $post['name']),
            'description' => trim((string) ($post['description'] ?? '')) ?: null,
            'unit'        => $post['unit'],
            'quantity'    => round((float) $post['quantity'], 2),
            'min_alert'   => round((float) $post['min_alert'], 2),
            'supplier_id' => (int) ($post['supplier_id'] ?? 0) ?: null,
            'is_active'   => isset($post['is_active']) ? 1 : 0,
        ];
    }
}
