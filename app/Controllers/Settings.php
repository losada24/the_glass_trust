<?php

namespace App\Controllers;

use App\Models\SettingModel;

class Settings extends BaseController
{
    public function index()
    {
        // /settings?print=optimizer opens the "Print parameters" sheet. It goes through the settings route, so it still
        // works if a Routes.php without settings/optimizer/print gets uploaded.
        if ($this->request->getGet('print') === 'optimizer') {
            return $this->printOptimizer();
        }

        $user = (new \App\Models\UserModel())->find(session('user_id'));

        return view('dashboard/settings', [
            'active'    => 'settings',
            'title'     => 'Settings',
            'mail'      => \App\Libraries\Mailer::settings(),
            'mailOk'    => \App\Libraries\Mailer::configured(),
            'userEmail' => $user['email'] ?? '',
            'qbo'       => new \App\Libraries\QuickBooks(),
        ]);
    }

    public function save()
    {
        $model = new SettingModel();

        $rules = [
            'app_name' => 'required|max_length[60]',
            'tagline'  => 'permit_empty|max_length[80]',
            'company_address' => 'permit_empty|max_length[255]',
            'company_city'    => 'permit_empty|max_length[80]',
            'company_state'   => 'permit_empty|in_list[' . implode(',', array_keys(\App\Models\ClientModel::STATES)) . ']',
            'company_zip'     => 'permit_empty|max_length[15]',
            'company_country' => 'permit_empty|max_length[60]',
            'company_phone'   => 'permit_empty|max_length[40]',
            'sales_tax_rate'  => 'permit_empty|decimal|greater_than_equal_to[0]|less_than_equal_to[100]',
            'company_email'   => 'permit_empty|valid_email|max_length[190]',
            'glass_min_width'  => 'required|decimal|greater_than[0]',
            'glass_min_height' => 'required|decimal|greater_than[0]',
            'glass_max_width'  => 'required|decimal|greater_than[0]',
            'glass_max_height' => 'required|decimal|greater_than[0]',
            'logo'    => 'permit_empty|max_size[logo,2048]|mime_in[logo,image/png,image/jpeg,image/webp,image/svg+xml]',
            'admin_code' => 'permit_empty|min_length[4]|max_length[60]',
            'optimizer_folder' => 'permit_empty|max_length[255]',
            'code_type' => 'permit_empty|in_list[barcode,qr]',
            'cut_file_separator' => 'permit_empty|in_list[' . implode(',', array_keys(\App\Models\ProductionBoxModel::SEPARATORS)) . ']',
            'favicon'  => 'permit_empty|max_size[favicon,2048]|mime_in[favicon,image/png,image/jpeg,image/webp,image/x-icon,image/vnd.microsoft.icon,image/svg+xml]',
        ];
        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $post  = $this->request->getPost();
        $sizes = [];
        foreach (['glass_min_width', 'glass_min_height', 'glass_max_width', 'glass_max_height'] as $k) {
            $sizes[$k] = (float) $post[$k];
        }
        $sizeErrors = [];
        if ($sizes['glass_min_width'] > $sizes['glass_max_width']) {
            $sizeErrors[] = 'The minimum width cannot be larger than the maximum width.';
        }
        if ($sizes['glass_min_height'] > $sizes['glass_max_height']) {
            $sizeErrors[] = 'The minimum height cannot be larger than the maximum height.';
        }
        if ($sizeErrors) {
            return redirect()->back()->withInput()->with('errors', $sizeErrors);
        }

        $model->put('app_name', $post['app_name']);
        $model->put('tagline', (string) $post['tagline']);
        foreach (['company_address', 'company_city', 'company_state', 'company_zip', 'company_country', 'company_phone', 'company_email', 'sales_tax_rate'] as $k) {
            $model->put($k, trim((string) ($post[$k] ?? '')));
        }
        foreach ($sizes as $k => $v) {
            $model->put($k, (string) $v);
        }
        $model->put('code_type', ($post['code_type'] ?? '') === 'qr' ? 'qr' : 'barcode');
        $model->put('optimizer_folder', trim((string) ($post['optimizer_folder'] ?? '')));
        $model->put('cut_file_separator', (string) ($post['cut_file_separator'] ?? 'xspaced') ?: 'xspaced');
        // Blank keeps the saved admin code; a new one is stored hashed.
        if (($post['admin_code'] ?? '') !== '') {
            $model->put('admin_code', password_hash((string) $post['admin_code'], PASSWORD_DEFAULT));
        }

        foreach (['logo', 'favicon'] as $field) {
            $file = $this->request->getFile($field);
            if ($file && $file->isValid() && ! $file->hasMoved()) {
                $name = $field . '-' . time() . '.' . $file->guessExtension();
                $file->move(FCPATH . 'uploads/branding', $name);
                $model->put($field, 'uploads/branding/' . $name);
            }
        }

        return redirect()->to('/settings')->with('success', 'Settings saved.');
    }

    /** Settings → Optimizer → Print parameters: a one-page sheet with every saved value (opens the print dialog). */
    public function printOptimizer()
    {
        return view('settings/optimizer_print');
    }

    /** Settings → Optimizer: the values "Send to optimizer" puts in the optimizer ("Back to defaults" saves the defaults). */
    public function saveOptimizer()
    {
        $model  = new SettingModel();
        $reset  = (bool) $this->request->getPost('reset');
        $values = [];
        $errors = [];
        foreach (\App\Libraries\OptimizerSettings::FIELDS as $key => $f) {
            [$v, $err] = $reset ? [(string) $f[3], null] : \App\Libraries\OptimizerSettings::clean($key, $this->request->getPost($key));
            if ($err) {
                $errors[$key] = $err;
            }
            $values[$key] = $v;
        }
        if ($errors) {
            return redirect()->to('/settings#optimizer')->withInput()->with('errors', $errors);
        }
        foreach ($values as $key => $v) {
            $model->put($key, $v);
        }

        return redirect()->to('/settings#optimizer')->with('success', $reset ? 'Optimizer settings are back to their defaults.' : 'Optimizer settings saved.');
    }

    /** Settings → Lead times: how long regular and Super Rush orders have to be ready, the warnings and the alert email. */
    public function saveLeadTimes()
    {
        $p      = $this->request->getPost();
        $errors = [];
        $values = [];
        foreach (\App\Libraries\LeadTimes::FIELDS as $key => [$label]) {
            $v = trim((string) ($p[$key . '_value'] ?? ''));
            $u = (string) ($p[$key . '_unit'] ?? '');
            if (! is_numeric($v) || (float) $v <= 0 || (float) $v > 9999) {
                $errors[] = "{$label}: enter a number greater than 0.";
            }
            if (! isset(\App\Libraries\LeadTimes::UNITS[$u])) {
                $errors[] = "{$label}: pick hours, days or weeks.";
            }
            $values[$key] = [$v, $u];
        }
        $email = trim((string) ($p['alert_email'] ?? ''));
        foreach (array_filter(array_map('trim', explode(',', $email))) as $e) {
            if (! filter_var($e, FILTER_VALIDATE_EMAIL)) {
                $errors[] = "“{$e}” is not a valid email address.";
            }
        }
        if ($errors) {
            return redirect()->to('/settings#leadtimes')->withInput()->with('errors', $errors);
        }

        $model = new SettingModel();
        foreach ($values as $key => [$v, $u]) {
            $model->put($key . '_value', (string) (float) $v);
            $model->put($key . '_unit', $u);
        }
        $model->put('alert_email', implode(', ', array_filter(array_map('trim', explode(',', $email)))));
        $model->put('alert_email_on', empty($p['alert_email_on']) ? '0' : '1');
        $model->put('alert_popup_on', empty($p['alert_popup_on']) ? '0' : '1');
        // The next page load checks the deadlines again with the new values.
        \Config\Services::cache()->delete('gt_deadline_check');

        return redirect()->to('/settings#leadtimes')->with('success', 'Lead times saved.');
    }

    /** Settings → Labels: size of every printed label and how it prints (browser dialog or ZPL for Zebra). */
    public function saveLabels()
    {
        $p    = $this->request->getPost();
        $size = (string) ($p['label_size'] ?? '2x4');
        $fmt  = (string) ($p['label_format'] ?? 'normal');
        $dpi  = (string) ($p['label_dpi'] ?? '203');
        if (! isset(\App\Libraries\LabelPrint::SIZES[$size], \App\Libraries\LabelPrint::FORMATS[$fmt], \App\Libraries\LabelPrint::DPIS[$dpi])) {
            return redirect()->to('/settings#labels')->with('errors', ['Pick a label size, a print format and a resolution.']);
        }

        $model = new SettingModel();
        $model->put('label_size', $size);
        $model->put('label_format', $fmt);
        $model->put('label_dpi', $dpi);

        return redirect()->to('/settings#labels')->with('success', 'Label settings saved: ' . \App\Libraries\LabelPrint::SIZES[$size][0] . ', ' . \App\Libraries\LabelPrint::FORMATS[$fmt][0] . '.');
    }

    /** Settings → Labels → Test: a sample glass, remnant or rack label with the saved size and format. */
    public function testLabel(string $type)
    {
        if ($type === 'rack') {
            return view('racks/label', ['rack' => ['code' => 'GT-RACK-0000001', 'name' => 'Sample rack']]);
        }
        $glass = ['category' => null, 'thickness' => '5/16"', 'glass_type' => 'Laminated', 'laminate' => '0.090 PVB', 'interior_glass' => 'Clear', 'exterior_tint' => 'Clear'];
        if ($type === 'remnant') {
            return view('remnants/label', ['r' => $glass + [
                'code' => 'REM-0001', 'shape' => 'rect', 'width' => 24.5, 'height' => 36.25, 'quantity' => 1,
                'notch_width' => 0, 'notch_height' => 0, 'notch_corner' => '', 'location' => 'A-1', 'source' => 'Sample',
            ]]);
        }

        return view('factory/label', ['g' => [
            'uid' => 'GL-000001', 'po_number' => 'PO-1001', 'order_number' => 'ORD-0001',
            'cust' => ['company' => 'Sample Client LLC', 'name' => ''], 'project_name' => 'Sample project',
            'width' => 25.625, 'height' => 36.125, 'quantity' => 1, 'weight_lb' => 26.4,
            'glass_label' => \App\Models\GlassModel::label($glass), 'description' => 'Sample label · Settings → Labels',
            'mark' => 'W1', 'reference' => 'Kitchen', 'line_no' => 1, 'line_count' => 3,
        ]]);
    }

    /** Settings → Email: SMTP account used to send quotes and other documents. */
    public function saveMail()
    {
        $rules = [
            'mail_from_name'  => 'permit_empty|max_length[80]',
            'mail_from_email' => 'permit_empty|valid_email|max_length[190]',
            'mail_reply_to'   => 'permit_empty|valid_email|max_length[190]',
            'mail_host'       => 'permit_empty|max_length[190]',
            'mail_port'       => 'permit_empty|is_natural_no_zero|less_than[65536]',
            'mail_crypto'     => 'required|in_list[' . implode(',', array_keys(\App\Libraries\Mailer::CRYPTO)) . ']',
            'mail_user'       => 'permit_empty|max_length[190]',
            'mail_pass'       => 'permit_empty|max_length[190]',
        ];
        if (! $this->validate($rules)) {
            return redirect()->to('/settings#email')->withInput()->with('errors', $this->validator->getErrors());
        }

        $p = $this->request->getPost();
        if (trim((string) $p['mail_host']) !== '' && trim((string) $p['mail_from_email']) === '') {
            return redirect()->to('/settings#email')->withInput()->with('errors', ['Enter the sender email address.']);
        }
        if (trim((string) $p['mail_host']) !== '' && trim((string) $p['mail_port']) === '') {
            return redirect()->to('/settings#email')->withInput()->with('errors', ['Enter the SMTP port.']);
        }

        $model = new SettingModel();
        foreach (['mail_from_name', 'mail_from_email', 'mail_reply_to', 'mail_host', 'mail_port', 'mail_crypto', 'mail_user'] as $k) {
            $model->put($k, trim((string) ($p[$k] ?? '')));
        }
        // Blank password keeps the saved one; a new value is stored encrypted.
        if (($p['mail_pass'] ?? '') !== '') {
            $model->put('mail_pass', \App\Libraries\Mailer::encryptPassword($p['mail_pass']));
        } elseif (! empty($p['mail_pass_clear'])) {
            $model->put('mail_pass', '');
        }

        return redirect()->to('/settings#email')->with('success', 'Email settings saved.');
    }

    public function testMail()
    {
        $to = trim((string) $this->request->getPost('test_to'));
        if (! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return redirect()->to('/settings#email')->with('errors', ['Enter a valid email address to send the test to.']);
        }

        $res = (new \App\Libraries\Mailer())->send([
            'to' => $to, 'subject' => 'Test email from ' . gt_setting('app_name', 'Glass Trust'),
            'view' => 'emails/test', 'data' => ['to' => $to],
        ]);

        return $res['ok']
            ? redirect()->to('/settings#email')->with('success', "Test email sent to {$to}.")
            : redirect()->to('/settings#email')->with('errors', ['The test email failed: ' . $res['error']]);
    }

    public function reset(string $field)
    {
        if (in_array($field, ['logo', 'favicon'], true)) {
            (new SettingModel())->put($field, "uploads/branding/{$field}-default.webp");
        }

        return redirect()->to('/settings')->with('success', ucfirst($field) . ' reset to default.');
    }
}
