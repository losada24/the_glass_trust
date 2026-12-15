<?php

namespace App\Models;

use CodeIgniter\Model;

class SettingModel extends Model
{
    protected $table         = 'app_settings';
    protected $primaryKey    = 'id';
    protected $allowedFields = ['key', 'value', 'updated_at'];

    public function get(string $key, ?string $default = null): ?string
    {
        $row = $this->where('key', $key)->first();

        return $row ? $row['value'] : $default;
    }

    public function put(string $key, ?string $value): void
    {
        $row  = $this->where('key', $key)->first();
        $data = ['key' => $key, 'value' => $value, 'updated_at' => date('Y-m-d H:i:s')];
        $row ? $this->update($row['id'], $data) : $this->insert($data);
    }

    /** @return array<string,string|null> */
    public function allKeyed(): array
    {
        $out = [];
        foreach ($this->findAll() as $row) {
            $out[$row['key']] = $row['value'];
        }

        return $out;
    }
}
