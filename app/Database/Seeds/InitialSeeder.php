<?php

namespace App\Database\Seeds;

use App\Models\SettingModel;
use CodeIgniter\Database\Seeder;

class InitialSeeder extends Seeder
{
    public function run()
    {
        // Initial admin user (change the password after signing in).
        $users = $this->db->table('users');
        if ($users->where('username', 'admin')->countAllResults() === 0) {
            $this->db->table('users')->insert([
                'name'       => 'Administrator',
                'username'   => 'admin',
                'email'      => 'admin@glassthrow.com',
                'password'   => password_hash('admin@2026', PASSWORD_DEFAULT),
                'role'       => 'admin',
                'is_active'  => 1,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }

        // Default settings (logo and favicon editable from the panel).
        $settings = new SettingModel();
        $defaults = [
            'app_name' => 'Glass Trust',
            'tagline'  => 'Glass Manufacturing',
            'logo'     => 'uploads/branding/logo-default.webp',
            'favicon'  => 'uploads/branding/favicon-default.webp',
        ];
        foreach ($defaults as $key => $value) {
            if ($settings->get($key) === null) {
                $settings->put($key, $value);
            }
        }
    }
}
