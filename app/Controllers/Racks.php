<?php

namespace App\Controllers;

use App\Models\RackModel;

/**
 * Racks: where cut glass waits. The number (scanned) is generated, GT-RACK-0000001 onwards, and never changes or
 * repeats; the name is unique. Each rack can have a photo and a 2 x 4 label.
 */
class Racks extends BaseController
{
    public function index()
    {
        // What each rack holds: customer (name and company), the orders' PO and the glass codes.
        $rows = \Config\Database::connect()->table('rack_pieces p')
            ->select('p.rack_id, i.uid, i.quantity, q.po_number, q.project_name, q.walkin_name, q.walkin_company, o.order_number, c.name client_name, c.company client_company')
            ->join('quote_items i', 'i.id = p.item_id')
            ->join('quotes q', 'q.id = i.quote_id')
            ->join('orders o', 'o.quote_id = q.id', 'left')
            ->join('clients c', 'c.id = q.client_id', 'left')
            ->orderBy('q.po_number')->orderBy('i.position')
            ->get()->getResultArray();
        $content = [];
        foreach ($rows as $r) {
            $c = &$content[$r['rack_id']];
            $c['name']    ??= (string) ($r['client_name'] ?: $r['walkin_name']);
            $c['company'] ??= (string) ($r['client_name'] ? $r['client_company'] : $r['walkin_company']);
            $c['orders'][$r['po_number']] = ['po' => $r['po_number'], 'order' => $r['order_number'], 'project' => $r['project_name']];
            $c['glass'][$r['uid']] = ['n' => ($c['glass'][$r['uid']]['n'] ?? 0) + 1, 'qty' => (int) $r['quantity'], 'po' => $r['po_number']];
            unset($c);
        }

        $model = new RackModel();

        return view('racks/index', ['active' => 'racks', 'title' => 'Racks', 'racks' => $model->occupancy(false), 'content' => $content, 'nextCode' => RackModel::format($model->nextNumber())]);
    }

    /** Empty rack: every piece leaves it, so it can take another order. */
    public function empty(int $id)
    {
        $rack = (new RackModel())->find($id) ?? throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        $db   = \Config\Database::connect();
        $n    = $db->table('rack_pieces')->where('rack_id', $id)->countAllResults();
        $db->table('rack_pieces')->where('rack_id', $id)->delete();

        return redirect()->to('/racks')->with('success', "Rack {$rack['code']} is empty" . ($n ? ": {$n} piece" . ($n === 1 ? '' : 's') . ' taken out.' : '.'));
    }

    public function create()
    {
        return $this->save(null);
    }

    public function update(int $id)
    {
        $rack = (new RackModel())->find($id) ?? throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();

        // Quick B/O switch from the rack card: only the mark changes, nothing else of the rack.
        if ($this->request->getPost('set_bo') !== null) {
            $bo = (int) $this->request->getPost('set_bo') === 1 ? 1 : 0;
            (new RackModel())->update($id, ['is_bo' => $bo]);

            return redirect()->to('/racks')->with('success', "Rack {$rack['code']} " . ($bo ? 'marked as B/O: it no longer shows in Organize Deliveries.' : 'is no longer B/O: it shows again in Organize Deliveries.'));
        }

        return $this->save($id);
    }

    private function save(?int $id)
    {
        $racks = new RackModel();
        // The rack number is never typed: a new rack gets the next one, an edit keeps its own (a posted number is ignored).
        $code  = $id ? (string) $racks->find($id)['code'] : '';
        $name  = trim((string) $this->request->getPost('name'));
        $fail  = fn (array $e) => redirect()->to('/racks')->withInput()->with('errors', $e);

        $errors = [];
        if (mb_strlen($name) > 120) {
            $errors[] = 'Name: up to 120 characters.';
        } elseif ($name !== '' && $racks->where('LOWER(name)', mb_strtolower($name))->where('id !=', $id ?? 0)->first()) {
            $errors[] = "A rack named “{$name}” already exists.";
        }
        $file = $this->request->getFile('photo_file');
        if ($file && $file->getError() !== UPLOAD_ERR_NO_FILE) {
            if (! $file->isValid() || ! in_array($file->getMimeType(), ['image/jpeg', 'image/png', 'image/webp'], true) || $file->getSize() > 8 * 1024 * 1024) {
                $errors[] = 'Photo: a JPG, PNG or WEBP image up to 8 MB.';
            }
        }
        if ($errors) {
            return $fail($errors);
        }
        if (! $id) {
            $seq  = $racks->nextNumber();
            $code = RackModel::format($seq);
            (new \App\Models\SettingModel())->put('rack_seq', (string) $seq);
        }

        $data = ['code' => $code, 'name' => $name !== '' ? $name : null, 'is_active' => 1, 'is_bo' => $this->request->getPost('is_bo') ? 1 : 0];
        if ($file && $file->isValid() && ! $file->hasMoved()) {
            $new = 'rack-' . bin2hex(random_bytes(6)) . '.' . $file->guessExtension();
            $file->move(FCPATH . 'uploads/racks', $new);
            $data['photo'] = 'uploads/racks/' . $new;
            $old = $id ? ($racks->find($id)['photo'] ?? null) : null;
        }
        if ($id) {
            $racks->update($id, $data);
        } else {
            $racks->insert($data + ['created_at' => date('Y-m-d H:i:s')]);
        }
        if (! empty($old) && is_file(FCPATH . $old)) {
            @unlink(FCPATH . $old);
        }

        return redirect()->to('/racks')->with('success', "Rack {$code} " . ($id ? 'updated.' : 'added.'));
    }

    /** Deletes an empty rack (and its photo). */
    public function delete(int $id)
    {
        $racks = new RackModel();
        $rack  = $racks->find($id) ?? throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        if (\Config\Database::connect()->table('rack_pieces')->where('rack_id', $id)->countAllResults()) {
            return redirect()->to('/racks')->with('errors', ["{$rack['code']} has glass in it; empty it before deleting."]);
        }
        $racks->delete($id);
        if ($rack['photo'] && is_file(FCPATH . $rack['photo'])) {
            @unlink(FCPATH . $rack['photo']);
        }

        return redirect()->to('/racks')->with('success', "Rack {$rack['code']} deleted.");
    }

    /** 4 x 2 in label with the rack number as a barcode, to stick on the rack. */
    public function label(int $id)
    {
        $rack = (new RackModel())->find($id) ?? throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();

        return view('racks/label', ['rack' => $rack]);
    }
}
