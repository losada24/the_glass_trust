<?= $this->extend('layouts/dashboard') ?>

<?= $this->section('content') ?>
<div class="gt-tabs" role="tablist">
    <button type="button" class="gt-tab active" data-tab="general" role="tab"><i class="bi bi-sliders"></i>General</button>
    <button type="button" class="gt-tab" data-tab="leadtimes" role="tab"><i class="bi bi-hourglass-split"></i>Lead times</button>
    <button type="button" class="gt-tab" data-tab="labels" role="tab"><i class="bi bi-tags"></i>Labels</button>
    <button type="button" class="gt-tab" data-tab="optimizer" role="tab"><i class="bi bi-grid-1x2"></i>Optimizer</button>
    <button type="button" class="gt-tab" data-tab="email" role="tab"><i class="bi bi-envelope-at"></i>Email
        <span class="gt-tab-dot <?= $mailOk ? 'ok' : '' ?>" title="<?= $mailOk ? 'Email is configured' : 'Email is not configured' ?>"></span></button>
    <button type="button" class="gt-tab" data-tab="quickbooks" role="tab"><i class="bi bi-calculator"></i>QuickBooks
        <span class="gt-tab-dot <?= $qbo->connected() ? 'ok' : '' ?>" title="<?= $qbo->connected() ? 'QuickBooks is connected' : 'QuickBooks is not connected' ?>"></span></button>
</div>

<div id="tab-general" class="gt-tabpane">
<form method="post" action="<?= site_url('settings') ?>" enctype="multipart/form-data" class="gt-card gt-settings">
    <?= csrf_field() ?>

    <div class="gt-settings-grid">
        <!-- Application identity -->
        <section class="gt-set-section">
            <h2 class="gt-set-title"><i class="bi bi-palette"></i>Application identity</h2>
            <div class="row g-2 mb-2">
                <div class="col-6">
                    <label class="form-label" for="app_name">Name</label>
                    <input class="form-control" id="app_name" name="app_name" value="<?= esc(old('app_name', gt_setting('app_name'))) ?>" required>
                </div>
                <div class="col-6">
                    <label class="form-label" for="tagline">Subtitle</label>
                    <input class="form-control" id="tagline" name="tagline" value="<?= esc(old('tagline', gt_setting('tagline'))) ?>">
                </div>
            </div>
            <div class="row g-2">
                <?php foreach (['logo' => 'Logo', 'favicon' => 'Favicon'] as $field => $label): ?>
                    <div class="col-6">
                        <div class="d-flex justify-content-between align-items-center">
                            <label class="form-label mb-1" for="<?= $field ?>"><?= $label ?></label>
                            <button type="submit" form="reset-<?= $field ?>" class="btn btn-link btn-sm p-0 gt-reset" title="Reset to default">Reset</button>
                        </div>
                        <div class="gt-preview <?= $field ?>"><img src="<?= gt_asset($field) ?>" alt="<?= $label ?>"></div>
                        <label class="btn btn-light btn-sm w-100 mt-2" for="<?= $field ?>"><i class="bi bi-upload me-1"></i>Change</label>
                        <input type="file" class="d-none" id="<?= $field ?>" name="<?= $field ?>" accept="image/*" data-preview>
                    </div>
                <?php endforeach ?>
            </div>
            <div class="form-text mt-1">PNG, JPG, WEBP, SVG &middot; 2 MB max</div>
        </section>

        <!-- Company information -->
        <section class="gt-set-section">
            <h2 class="gt-set-title"><i class="bi bi-building"></i>Company information</h2>
            <div class="mb-2">
                <label class="form-label" for="company_email">Email</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-envelope"></i></span>
                    <input type="email" class="form-control" id="company_email" name="company_email" value="<?= esc(old('company_email', gt_setting('company_email'))) ?>" maxlength="190">
                </div>
            </div>
            <div class="mb-2">
                <label class="form-label" for="company_phone">Phone</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-telephone"></i></span>
                    <input type="tel" class="form-control" id="company_phone" name="company_phone" value="<?= esc(old('company_phone', gt_setting('company_phone'))) ?>" maxlength="40">
                </div>
            </div>
            <div class="mb-2">
                <label class="form-label" for="company_address">Address</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-geo-alt"></i></span>
                    <input class="form-control" id="company_address" name="company_address" value="<?= esc(old('company_address', gt_setting('company_address'))) ?>" maxlength="255" placeholder="Street and number">
                </div>
            </div>
            <div class="row g-2">
                <div class="col-6">
                    <label class="form-label" for="company_city">City</label>
                    <input class="form-control" id="company_city" name="company_city" value="<?= esc(old('company_city', gt_setting('company_city'))) ?>" maxlength="80">
                </div>
                <div class="col-6">
                    <label class="form-label" for="company_state">State</label>
                    <?php $st = old('company_state', gt_setting('company_state')); ?>
                    <select class="form-select" id="company_state" name="company_state">
                        <option value="">—</option>
                        <?php foreach (\App\Models\ClientModel::STATES as $code => $label): ?>
                            <option value="<?= $code ?>" <?= $st === $code ? 'selected' : '' ?>><?= $code ?> — <?= $label ?></option>
                        <?php endforeach ?>
                    </select>
                </div>
                <div class="col-6">
                    <label class="form-label" for="company_zip">Zip code</label>
                    <input class="form-control" id="company_zip" name="company_zip" value="<?= esc(old('company_zip', gt_setting('company_zip'))) ?>" maxlength="15" inputmode="numeric">
                </div>
                <div class="col-6">
                    <label class="form-label" for="company_country">Country</label>
                    <input class="form-control" id="company_country" name="company_country" value="<?= esc(old('company_country', gt_setting('company_country', 'United States'))) ?>" maxlength="60">
                </div>
                <div class="col-6">
                    <label class="form-label" for="sales_tax_rate" title="Used as the default tax on new quotes">Sales tax</label>
                    <div class="input-group">
                        <input type="number" step="0.01" min="0" max="100" class="form-control" id="sales_tax_rate" name="sales_tax_rate" value="<?= esc(old('sales_tax_rate', gt_setting('sales_tax_rate', '7'))) ?>">
                        <span class="input-group-text">%</span>
                    </div>
                </div>
            </div>        </section>

        <!-- Glass size limits -->
        <section class="gt-set-section">
            <h2 class="gt-set-title"><i class="bi bi-aspect-ratio"></i>Glass size limits</h2>
            <p class="text-muted small mb-2">Smallest and largest piece you can make, in inches. Square or rectangular (width &times; height).</p>
            <?php
            $sizeFields = [
                'Minimum' => ['glass_min_width', 'glass_min_height', 'bi-arrows-collapse'],
                'Maximum' => ['glass_max_width', 'glass_max_height', 'bi-arrows-expand'],
            ];
            foreach ($sizeFields as $label => [$w, $h, $icon]): ?>
                <div class="gt-size-box">
                    <div class="gt-size-title"><i class="bi <?= $icon ?>"></i><?= $label ?> size<span class="gt-size-area ms-auto" data-area="<?= $w ?>,<?= $h ?>"></span></div>
                    <div class="gt-size-inputs">
                        <input type="number" step="0.001" min="0.001" class="form-control" id="<?= $w ?>" name="<?= $w ?>" value="<?= esc(old($w, gt_setting($w))) ?>" placeholder="Width" aria-label="<?= $label ?> width (in)" required>
                        <span class="text-muted">&times;</span>
                        <input type="number" step="0.001" min="0.001" class="form-control" id="<?= $h ?>" name="<?= $h ?>" value="<?= esc(old($h, gt_setting($h))) ?>" placeholder="Height" aria-label="<?= $label ?> height (in)" required>
                        <span class="text-muted small">in</span>
                    </div>
                </div>
            <?php endforeach ?>
        </section>

        <!-- Cutting file -->
        <section class="gt-set-section">
            <h2 class="gt-set-title"><i class="bi bi-file-earmark-code"></i>Cutting file (.dat)</h2>
            <p class="text-muted small mb-2">Each production box downloads as a .dat file, one line per piece: width, height, quantity and glass code.</p>
            <?php $sepNow = old('cut_file_separator', gt_setting('cut_file_separator', 'xspaced')); ?>
            <label class="form-label" for="cut_file_separator">Separator between the values</label>
            <select class="form-select" id="cut_file_separator" name="cut_file_separator">
                <?php foreach (\App\Models\ProductionBoxModel::SEPARATORS as $k => [$ch, $label]): ?>
                    <option value="<?= $k ?>" <?= $sepNow === $k ? 'selected' : '' ?>><?= esc($label) ?></option>
                <?php endforeach ?>
            </select>
            <div class="form-text" id="sepExample"></div>
            <label class="form-label mt-3" for="optimizer_folder">Optimizer folder</label>
            <input class="form-control" id="optimizer_folder" name="optimizer_folder" maxlength="255" spellcheck="false"
                   value="<?= esc(old('optimizer_folder', gt_setting('optimizer_folder'))) ?>">
            <div class="form-text">Optional. “Send to optimizer” also saves BOX-xxxx.dat here, for example C:\Optimizer\Import. The folder must already exist on this computer.</div>
            <div class="form-text mt-3"><i class="bi bi-grid-1x2 me-1"></i>The cutting pattern, minimum strip and every other optimizer value are in the <a href="#optimizer" data-goto-tab="optimizer">Optimizer</a> tab.</div>
        </section>

        <!-- Printed codes -->
        <section class="gt-set-section">
            <h2 class="gt-set-title"><i class="bi bi-upc-scan"></i>Printed codes</h2>
            <p class="text-muted small mb-2">The code printed on labels, cut lists, boxes, deliveries, racks, remnants and the optimizer sheets.</p>
            <?php $codeNow = old('code_type', gt_setting('code_type', 'barcode')); ?>
            <div class="gt-code-pick">
                <label class="gt-code-opt"><input class="form-check-input" type="radio" name="code_type" value="barcode" <?= $codeNow !== 'qr' ? 'checked' : '' ?>>
                    <span><i class="bi bi-upc"></i><b>Barcode</b><small>Code 128, for line scanners</small></span></label>
                <label class="gt-code-opt"><input class="form-check-input" type="radio" name="code_type" value="qr" <?= $codeNow === 'qr' ? 'checked' : '' ?>>
                    <span><i class="bi bi-qr-code"></i><b>QR code</b><small>For phones and 2D scanners</small></span></label>
            </div>
        </section>

        <!-- Admin code -->
        <section class="gt-set-section">
            <h2 class="gt-set-title"><i class="bi bi-shield-lock"></i>Admin code</h2>
            <p class="text-muted small mb-2">Asked before an order can be returned to quotes.</p>
            <?php $hasCode = (string) gt_setting('admin_code') !== ''; ?>
            <label class="form-label" for="admin_code">Admin code</label>
            <div class="input-group">
                <span class="input-group-text"><i class="bi bi-key"></i></span>
                <input type="password" class="form-control" id="admin_code" name="admin_code" maxlength="60" autocomplete="new-password"
                       placeholder="<?= $hasCode ? '•••••••• (saved — leave blank to keep)' : 'Not set yet' ?>">
                <button type="button" class="btn btn-light" data-toggle-code title="Show / hide"><i class="bi bi-eye"></i></button>
            </div>
            <div class="form-text"><?= $hasCode ? 'A code is saved. Type a new one to change it.' : 'At least 4 characters. Until you set one, orders cannot be returned to quotes.' ?> It is stored encrypted.</div>
        </section>
    </div>

    <div class="gt-settings-footer">
        <button type="submit" class="btn btn-gt"><i class="bi bi-check-lg me-1"></i>Save changes</button>
    </div>
</form>

<?php foreach (['logo', 'favicon'] as $field): ?>
    <form id="reset-<?= $field ?>" method="post" action="<?= site_url('settings/reset/' . $field) ?>"><?= csrf_field() ?></form>
<?php endforeach ?>
</div>

<!-- Optimizer: every value "Send to optimizer" puts in the optimizer (sizes in inches). -->
<div id="tab-leadtimes" class="gt-tabpane" hidden>
<form method="post" action="<?= site_url('settings/lead-times') ?>" class="gt-card gt-settings" autocomplete="off">
    <?= csrf_field() ?>
    <p class="text-muted small">Counted from the moment a quote becomes an order. Process Orders shows each order's deadline and puts the closest first; staff get an alert under the bell (and by email) when an order is due soon and when it is overdue, and again every day while it stays overdue.</p>
    <?php $leadRow = static function (string $key) {
        [$v, $u] = \App\Libraries\LeadTimes::get($key);
        $v = old($key . '_value', rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.'));
        $u = old($key . '_unit', $u); ?>
        <label class="form-label mt-2" for="<?= $key ?>_value"><?= esc(\App\Libraries\LeadTimes::FIELDS[$key][0]) ?></label>
        <div class="input-group" style="max-width:280px">
            <input type="number" step="any" min="0.01" max="9999" class="form-control" id="<?= $key ?>_value" name="<?= $key ?>_value" value="<?= esc((string) $v, 'attr') ?>" required>
            <select class="form-select" name="<?= $key ?>_unit" style="max-width:120px" aria-label="Unit">
                <?php foreach (\App\Libraries\LeadTimes::UNITS as $uk => $ul): ?><option value="<?= $uk ?>" <?= $u === $uk ? 'selected' : '' ?>><?= $ul ?></option><?php endforeach ?>
            </select>
        </div>
    <?php }; ?>
    <div class="gt-settings-grid">
        <section class="gt-set-section">
            <h2 class="gt-set-title"><i class="bi bi-calendar-check"></i>Delivery time</h2>
            <?php $leadRow('lead_regular'); ?>
            <div class="form-text">Default 3 weeks.</div>
            <?php $leadRow('lead_rush'); ?>
            <div class="form-text">Quotes marked Super Rush. Default 48 hours.</div>
        </section>
        <section class="gt-set-section">
            <h2 class="gt-set-title"><i class="bi bi-alarm"></i>Due soon warning</h2>
            <?php $leadRow('lead_regular_warn'); ?>
            <div class="form-text">Default 3 days before the deadline.</div>
            <?php $leadRow('lead_rush_warn'); ?>
            <div class="form-text">Default 12 hours before the deadline.</div>
        </section>
        <section class="gt-set-section">
            <h2 class="gt-set-title"><i class="bi bi-bell"></i>Alerts</h2>
            <div class="form-check form-switch mb-2">
                <input class="form-check-input" type="checkbox" role="switch" id="alert_popup_on" name="alert_popup_on" value="1" <?= old('alert_popup_on', gt_setting('alert_popup_on', '1')) === '1' ? 'checked' : '' ?>>
                <label class="form-check-label" for="alert_popup_on">Pop-up and sound when a new alert arrives</label>
                <div class="form-text mt-0">The bell refreshes every minute on any open page. New orders from the API and deadline alerts show a pop-up (and a desktop notification once the browser allows it).</div>
            </div>
            <div class="form-check form-switch mb-2">
                <input class="form-check-input" type="checkbox" role="switch" id="alert_email_on" name="alert_email_on" value="1" <?= old('alert_email_on', gt_setting('alert_email_on', '1')) === '1' ? 'checked' : '' ?>>
                <label class="form-check-label" for="alert_email_on">Send the alerts by email too</label>
            </div>
            <label class="form-label mt-1" for="alert_email">Alert email</label>
            <input class="form-control" id="alert_email" name="alert_email" maxlength="500" placeholder="<?= esc(gt_setting('company_email') ?: 'you@yourcompany.com', 'attr') ?>" value="<?= esc(old('alert_email', (string) gt_setting('alert_email', '')), 'attr') ?>">
            <div class="form-text">Several addresses separated by commas. Empty = the company email.<?= gt_mail_configured() ? '' : ' <b>Email is not configured yet</b>: set it up in the <a href="#email" data-goto-tab="email">Email</a> tab.' ?></div>
        </section>
    </div>
    <div class="gt-settings-footer">
        <button type="submit" class="btn btn-gt"><i class="bi bi-check-lg me-1"></i>Save lead times</button>
    </div>
</form>
</div>

<!-- Labels: size and print format of every label (glass, remnants, racks). -->
<?php $lblSize = \App\Libraries\LabelPrint::size(); $lblFmt = \App\Libraries\LabelPrint::format(); $lblDpi = (string) \App\Libraries\LabelPrint::dpi(); ?>
<div id="tab-labels" class="gt-tabpane" hidden>
<form method="post" action="<?= site_url('settings/labels') ?>" class="gt-card gt-settings" autocomplete="off">
    <?= csrf_field() ?>
    <p class="text-muted small">Used by every label the app prints: glass labels, remnants and racks, from Factory Point, Racks and Remnants. The code on them (barcode or QR) is chosen in <a href="#general" data-goto-tab="general">General → Printed codes</a>.</p>
    <div class="gt-settings-grid">
        <section class="gt-set-section">
            <h2 class="gt-set-title"><i class="bi bi-aspect-ratio"></i>Label size</h2>
            <div class="gt-code-pick">
                <?php foreach (\App\Libraries\LabelPrint::SIZES as $k => [$name, $w, $h, $hint]): ?>
                <label class="gt-code-opt"><input class="form-check-input" type="radio" name="label_size" value="<?= $k ?>" <?= $lblSize === $k ? 'checked' : '' ?>>
                    <span><i class="gt-lbl-shape" style="width:<?= 1.6 * $w / max($w, $h) ?>rem;height:<?= 1.6 * $h / max($w, $h) ?>rem"></i><b><?= esc($name) ?></b><small><?= esc($hint) ?></small></span></label>
                <?php endforeach ?>
            </div>
            <div class="form-text">Height × width, 4 in wide. Default 2 × 4 in.</div>
        </section>
        <section class="gt-set-section">
            <h2 class="gt-set-title"><i class="bi bi-printer"></i>Print format</h2>
            <div class="gt-code-pick">
                <?php foreach (\App\Libraries\LabelPrint::FORMATS as $k => [$name, $hint]): ?>
                <label class="gt-code-opt"><input class="form-check-input" type="radio" name="label_format" value="<?= $k ?>" <?= $lblFmt === $k ? 'checked' : '' ?>>
                    <span><i class="bi <?= $k === 'zpl' ? 'bi-upc-scan' : 'bi-printer' ?>"></i><b><?= esc($name) ?></b><small><?= esc($hint) ?></small></span></label>
                <?php endforeach ?>
            </div>
            <div id="lblZpl" <?= $lblFmt === 'zpl' ? '' : 'hidden' ?>>
                <label class="form-label mt-3" for="label_dpi">Zebra printer resolution</label>
                <select class="form-select" id="label_dpi" name="label_dpi" style="max-width:260px">
                    <?php foreach (\App\Libraries\LabelPrint::DPIS as $k => $name): ?><option value="<?= $k ?>" <?= $lblDpi === (string) $k ? 'selected' : '' ?>><?= esc($name) ?></option><?php endforeach ?>
                </select>
                <div class="form-text">Most Zebra desktop printers (ZD220, ZD421, GK420) are 203 dpi. ZPL labels go straight to the printer through <b>Zebra Browser Print</b>, installed on each computer that prints; without it the label can be downloaded as a .zpl file.</div>
            </div>
            <div class="form-text" id="lblNormal" <?= $lblFmt === 'zpl' ? 'hidden' : '' ?>>Opens the print dialog. In the dialog pick the label printer and the same paper size, with margins set to none.</div>
        </section>
        <section class="gt-set-section">
            <h2 class="gt-set-title"><i class="bi bi-eye"></i>Test label</h2>
            <p class="text-muted small mb-2">Prints a sample with the saved settings. Save first if you changed something.</p>
            <div class="d-flex flex-wrap gap-2">
                <?php foreach (['glass' => ['Glass', 'bi-bounding-box'], 'remnant' => ['Remnant', 'bi-scissors'], 'rack' => ['Rack', 'bi-hdd-rack']] as $t => [$tn, $ti]): ?>
                <a class="btn btn-light" href="<?= site_url('settings/labels/test/' . $t) ?>" target="_blank" rel="noopener"><i class="bi <?= $ti ?> me-1"></i><?= $tn ?></a>
                <?php endforeach ?>
            </div>
            <div class="form-text mt-2">Now: <b><?= esc(\App\Libraries\LabelPrint::SIZES[$lblSize][0]) ?></b> · <b><?= esc(\App\Libraries\LabelPrint::FORMATS[$lblFmt][0]) ?></b><?= $lblFmt === 'zpl' ? ' · ' . esc($lblDpi) . ' dpi' : '' ?>.</div>
        </section>
    </div>
    <div class="gt-settings-footer">
        <button type="submit" class="btn btn-gt"><i class="bi bi-check-lg me-1"></i>Save labels</button>
    </div>
</form>
</div>
<style>.gt-lbl-shape { display: inline-block; justify-self: center; border: 2px solid currentColor; border-radius: 3px; font-size: 1rem !important; }</style>

<div id="tab-optimizer" class="gt-tabpane" hidden>
<form method="post" action="<?= site_url('settings/optimizer') ?>" class="gt-card gt-settings" autocomplete="off">
    <?= csrf_field() ?>
    <p class="text-muted small">“Send to optimizer” in Process Orders opens the optimizer with these values. They can still be changed there for one box. Sizes are in inches.</p>
    <?php $groups = [];
    foreach (\App\Libraries\OptimizerSettings::FIELDS as $k => $f) { $groups[$f[0]][$k] = $f; } ?>
    <div class="gt-settings-grid">
    <?php foreach ($groups as $gName => $fields): ?>
        <section class="gt-set-section">
            <h2 class="gt-set-title"><i class="bi <?= ['Cutting' => 'bi-scissors', 'Processes' => 'bi-gear', 'Edge deletion (LE)' => 'bi-bounding-box-circles', 'Labels' => 'bi-tag', 'View & export' => 'bi-eye', 'Remnants' => 'bi-bounding-box'][$gName] ?? 'bi-sliders' ?>"></i><?= esc($gName) ?></h2>
            <?php foreach ($fields as $k => [, $label, $type, $def, , $opt, $help]):
                $val = old($k, \App\Libraries\OptimizerSettings::get($k)); ?>
                <?php if ($type === 'bool'): ?>
                    <div class="form-check form-switch mb-2">
                        <input type="hidden" name="<?= $k ?>" value="0">
                        <input class="form-check-input" type="checkbox" role="switch" id="<?= $k ?>" name="<?= $k ?>" value="1" <?= (string) $val === '1' ? 'checked' : '' ?>>
                        <label class="form-check-label" for="<?= $k ?>"><?= esc($label) ?></label>
                        <?php if ($help): ?><div class="form-text mt-0"><?= esc($help) ?></div><?php endif ?>
                    </div>
                <?php else: ?>
                    <label class="form-label mt-2" for="<?= $k ?>"><?= esc($label) ?></label>
                    <?php if ($type === 'select'): ?>
                        <select class="form-select" id="<?= $k ?>" name="<?= $k ?>" style="max-width:320px">
                            <?php foreach ($opt as $ov => $ol): ?><option value="<?= esc((string) $ov, 'attr') ?>" <?= (string) $val === (string) $ov ? 'selected' : '' ?>><?= esc($ol) ?></option><?php endforeach ?>
                        </select>
                    <?php elseif ($type === 'number'): ?>
                        <div class="input-group" style="max-width:220px">
                            <input type="number" step="any" min="0" max="999" class="form-control" id="<?= $k ?>" name="<?= $k ?>" value="<?= esc((string) $val, 'attr') ?>"
                                   placeholder="<?= esc($k === 'optimizer_remnant_min_w' ? (string) ((float) gt_setting('glass_min_width') ?: 6) : ($k === 'optimizer_remnant_min_h' ? (string) ((float) gt_setting('glass_min_height') ?: 6) : (string) $def), 'attr') ?>"
                                   <?= $k === 'optimizer_min_strip' ? 'list="optimizer_min_strip_list"' : '' ?>>
                            <span class="input-group-text"><?= esc((string) $opt) ?></span>
                        </div>
                        <?php if ($k === 'optimizer_min_strip'): ?>
                        <datalist id="optimizer_min_strip_list">
                            <?php foreach (['0' => '0 mm · off', '0.394' => '10 mm', '0.590' => '15 mm · machine X-Z min', '0.787' => '20 mm', '0.984' => '25 mm'] as $inOpt => $why): ?>
                                <option value="<?= $inOpt ?>" label="<?= $why ?>"></option>
                            <?php endforeach ?>
                        </datalist>
                        <?php endif ?>
                        <?php if ((string) $val !== '' && is_numeric($val)): ?><div class="form-text mt-0"><?= rtrim(rtrim(number_format((float) $val * 25.4, 1, '.', ''), '0'), '.') ?> mm</div><?php endif ?>
                    <?php else: ?>
                        <input class="form-control" id="<?= $k ?>" name="<?= $k ?>" maxlength="120" value="<?= esc((string) $val, 'attr') ?>" style="max-width:320px">
                    <?php endif ?>
                    <?php if ($help): ?><div class="form-text"><?= esc($help) ?></div><?php endif ?>
                <?php endif ?>
            <?php endforeach ?>
        </section>
    <?php endforeach ?>
    </div>
    <div class="gt-settings-footer d-flex gap-2">
        <button type="submit" class="btn btn-gt"><i class="bi bi-check-lg me-1"></i>Save optimizer settings</button>
        <button type="submit" class="btn btn-light" name="reset" value="1" formnovalidate><i class="bi bi-arrow-counterclockwise me-1"></i>Back to defaults</button>
        <a href="<?= site_url('settings?print=optimizer') ?>" target="_blank" rel="noopener" class="btn btn-light ms-auto"><i class="bi bi-printer me-1"></i>Print parameters</a>
    </div>
</form>
</div>

<div id="tab-email" class="gt-tabpane" hidden>
    <form method="post" action="<?= site_url('settings/mail') ?>" class="gt-card gt-settings" autocomplete="off">
        <?= csrf_field() ?>
        <div class="gt-settings-grid">
            <!-- SMTP server -->
            <section class="gt-set-section">
                <h2 class="gt-set-title"><i class="bi bi-hdd-network"></i>SMTP server</h2>
                <div class="gt-presets mb-2">
                    <span class="form-label mb-0">Quick fill</span>
                    <button type="button" class="gt-chip" data-preset="smtp.gmail.com|587|tls">Gmail</button>
                    <button type="button" class="gt-chip" data-preset="smtp.office365.com|587|tls">Microsoft 365</button>
                    <button type="button" class="gt-chip" data-preset="smtp-mail.outlook.com|587|tls">Outlook.com</button>
                    <button type="button" class="gt-chip" data-preset="smtp.mail.yahoo.com|465|ssl">Yahoo</button>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-8">
                        <label class="form-label" for="mail_host">Host</label>
                        <input class="form-control" id="mail_host" name="mail_host" maxlength="190" placeholder="smtp.example.com" value="<?= esc(old('mail_host', $mail['host'])) ?>">
                    </div>
                    <div class="col-4">
                        <label class="form-label" for="mail_port">Port</label>
                        <input type="number" min="1" max="65535" class="form-control" id="mail_port" name="mail_port" placeholder="587" value="<?= esc(old('mail_port', $mail['port'])) ?>">
                    </div>
                </div>
                <div class="mb-2">
                    <label class="form-label" for="mail_crypto">Encryption</label>
                    <?php $crypto = old('mail_crypto', $mail['crypto'] ?: 'tls'); ?>
                    <select class="form-select" id="mail_crypto" name="mail_crypto">
                        <?php foreach (\App\Libraries\Mailer::CRYPTO as $k => $label): ?>
                            <option value="<?= $k ?>" <?= $crypto === $k ? 'selected' : '' ?>><?= $label ?></option>
                        <?php endforeach ?>
                    </select>
                </div>
                <div class="mb-2">
                    <label class="form-label" for="mail_user">Username</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-person"></i></span>
                        <input class="form-control" id="mail_user" name="mail_user" maxlength="190" autocomplete="off" placeholder="Usually your email address" value="<?= esc(old('mail_user', $mail['user'])) ?>">
                    </div>
                </div>
                <div>
                    <label class="form-label" for="mail_pass">Password</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-key"></i></span>
                        <input type="password" class="form-control" id="mail_pass" name="mail_pass" maxlength="190" autocomplete="new-password"
                               placeholder="<?= $mail['has_pass'] ? '•••••••• (saved — leave blank to keep)' : 'App password or SMTP password' ?>">
                    </div>
                    <div class="form-text">Stored encrypted. Gmail and Microsoft need an <b>app password</b>.</div>
                </div>
            </section>

            <!-- Sender -->
            <section class="gt-set-section">
                <h2 class="gt-set-title"><i class="bi bi-send"></i>Sender</h2>
                <div class="mb-2">
                    <label class="form-label" for="mail_from_name">From name</label>
                    <input class="form-control" id="mail_from_name" name="mail_from_name" maxlength="80" placeholder="<?= esc(gt_setting('app_name', 'Glass Trust')) ?>" value="<?= esc(old('mail_from_name', $mail['from_name'])) ?>">
                </div>
                <div class="mb-2">
                    <label class="form-label" for="mail_from_email">From email</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-envelope"></i></span>
                        <input type="email" class="form-control" id="mail_from_email" name="mail_from_email" maxlength="190" placeholder="quotes@yourcompany.com" value="<?= esc(old('mail_from_email', $mail['from_email'])) ?>">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="mail_reply_to">Reply-to <span class="text-muted text-lowercase">(optional)</span></label>
                    <input type="email" class="form-control" id="mail_reply_to" name="mail_reply_to" maxlength="190" value="<?= esc(old('mail_reply_to', $mail['reply_to'])) ?>">
                </div>
                <div class="gt-mail-status <?= $mailOk ? 'ok' : '' ?>">
                    <i class="bi <?= $mailOk ? 'bi-check-circle-fill' : 'bi-exclamation-circle' ?>"></i>
                    <div>
                        <strong><?= $mailOk ? 'Email is configured' : 'Email is not configured' ?></strong>
                        <span><?= $mailOk ? 'The “Email” buttons for quotes and price lists are active.' : 'Fill the server, port and From email. The “Email” buttons stay disabled until then.' ?></span>
                    </div>
                </div>
            </section>

            <!-- Test -->
            <section class="gt-set-section">
                <h2 class="gt-set-title"><i class="bi bi-envelope-check"></i>Send a test</h2>
                <p class="text-muted small mb-2">Save your settings first, then send yourself a test message to make sure everything works.</p>
                <label class="form-label" for="test_to">Send the test to</label>
                <div class="input-group mb-2">
                    <span class="input-group-text"><i class="bi bi-at"></i></span>
                    <input type="email" class="form-control" id="test_to" name="test_to" form="testMailForm" placeholder="you@example.com" value="<?= esc($userEmail) ?>">
                </div>
                <button type="submit" class="btn btn-light w-100" form="testMailForm" <?= $mailOk ? '' : 'disabled' ?>><i class="bi bi-send-check me-1"></i>Send test email</button>
                <?php if (! $mailOk): ?><div class="form-text">Available once the email is configured and saved.</div><?php endif ?>
            </section>
        </div>

        <div class="gt-settings-footer">
            <button type="submit" class="btn btn-gt"><i class="bi bi-check-lg me-1"></i>Save email settings</button>
        </div>
    </form>
    <form id="testMailForm" method="post" action="<?= site_url('settings/mail/test') ?>"><?= csrf_field() ?></form>
</div>

<div id="tab-quickbooks" class="gt-tabpane" hidden>
    <div class="gt-card gt-settings">
        <div class="gt-settings-grid">
            <!-- Connection -->
            <section class="gt-set-section">
                <h2 class="gt-set-title"><i class="bi bi-plug"></i>QuickBooks Online</h2>
                <?php if ($qbo->connected()): ?>
                    <p class="mb-2"><span class="badge gt-st gt-st-approved"><i class="bi bi-check-circle me-1"></i>Connected</span>
                        <?php if ($qbo->env() === 'sandbox'): ?><span class="badge gt-st gt-st-requested ms-1">Sandbox</span><?php endif ?></p>
                    <p class="mb-1"><strong><?= esc($qbo->companyName() ?: 'QuickBooks company') ?></strong></p>
                    <p class="text-muted small mb-3">Company ID <?= esc($qbo->realm()) ?>. Orders are sent from Contabilidad.</p>
                    <form method="post" action="<?= site_url('accounting/disconnect') ?>" onsubmit="return confirm('Disconnect QuickBooks? Invoices already sent stay in QuickBooks.')">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-outline-danger btn-sm"><i class="bi bi-x-circle me-1"></i>Disconnect</button>
                    </form>
                <?php else: ?>
                    <p class="mb-2"><span class="badge gt-st gt-st-draft"><i class="bi bi-circle me-1"></i>Not connected</span></p>
                    <p class="text-muted small">Information goes one way: from Glass Trust to QuickBooks. Orders are sent as invoices, and their customers are created in QuickBooks when missing.</p>
                    <?php if ($qbo->hasKeys()): ?>
                        <a href="<?= site_url('accounting/connect') ?>" class="btn btn-gt"><i class="bi bi-box-arrow-up-right me-1"></i>Connect with QuickBooks</a>
                    <?php else: ?>
                        <p class="small mb-0">Save the keys of your Intuit app first, then connect.</p>
                    <?php endif ?>
                <?php endif ?>
            </section>

            <!-- Keys -->
            <section class="gt-set-section">
                <h2 class="gt-set-title"><i class="bi bi-key"></i>Intuit app keys</h2>
                <form method="post" action="<?= site_url('accounting/keys') ?>" autocomplete="off">
                    <?= csrf_field() ?>
                    <div class="row g-2 mb-2">
                        <div class="col-md-8">
                            <label class="form-label" for="qbo_client_id">Client ID</label>
                            <input class="form-control" id="qbo_client_id" name="qbo_client_id" maxlength="120" value="<?= esc(old('qbo_client_id', $qbo->clientId())) ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="qbo_env">Environment</label>
                            <?php $qboEnv = old('qbo_env', $qbo->env()); ?>
                            <select class="form-select" id="qbo_env" name="qbo_env">
                                <option value="sandbox" <?= $qboEnv === 'sandbox' ? 'selected' : '' ?>>Sandbox (tests)</option>
                                <option value="production" <?= $qboEnv === 'production' ? 'selected' : '' ?>>Production</option>
                            </select>
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label" for="qbo_client_secret">Client Secret</label>
                        <input type="password" class="form-control" id="qbo_client_secret" name="qbo_client_secret" maxlength="120" autocomplete="new-password"
                               placeholder="<?= $qbo->hasKeys() ? '•••••••• (saved — leave blank to keep)' : 'From Keys & credentials' ?>">
                        <div class="form-text">Stored encrypted. Changing the keys or the environment disconnects QuickBooks.</div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label" for="qbo_item_name">Product/service for the lines</label>
                        <input class="form-control" id="qbo_item_name" name="qbo_item_name" maxlength="100" value="<?= esc(old('qbo_item_name', $qbo->itemName())) ?>">
                        <div class="form-text">Used by the invoices sent and by the invoices CSV. Found by name in QuickBooks, or created as a service.</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="qbo_redirect">Redirect URI <span class="text-muted">(add it in your Intuit app)</span></label>
                        <div class="input-group">
                            <input class="form-control" id="qbo_redirect" value="<?= esc(\App\Libraries\QuickBooks::redirectUri()) ?>" readonly>
                            <button type="button" class="btn btn-outline-secondary" onclick="navigator.clipboard.writeText(document.getElementById('qbo_redirect').value)" title="Copy"><i class="bi bi-clipboard"></i></button>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-gt"><i class="bi bi-check-lg me-1"></i>Save QuickBooks keys</button>
                </form>
            </section>

            <!-- Invoicing rules -->
            <section class="gt-set-section">
                <h2 class="gt-set-title"><i class="bi bi-receipt"></i>Invoicing rules</h2>
                <form method="post" action="<?= site_url('accounting/keys') ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="form" value="options">
                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" role="switch" id="qbo_ready_only" name="qbo_ready_only" value="1" <?= $qbo->readyOnly() ? 'checked' : '' ?>>
                        <label class="form-check-label fw-semibold" for="qbo_ready_only">Active order ready delivery invoice</label>
                    </div>
                    <p class="form-text mt-0 mb-3">When on, an order is invoiced only once <strong>every glass</strong> of the order is <em>Ready for delivery</em> (or delivered): Contabilidad does not let you send it to QuickBooks before that, and the invoices CSV leaves it out. When off, any order can be invoiced at any time.</p>
                    <button type="submit" class="btn btn-gt"><i class="bi bi-check-lg me-1"></i>Save invoicing rules</button>
                </form>
            </section>
        </div>
    </div>
</div>


<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
// Instant preview of a newly chosen logo / favicon.
document.querySelectorAll('input[data-preview]').forEach(function (input) {
    input.addEventListener('change', function () {
        var file = input.files[0];
        var img = input.closest('.col-6').querySelector('.gt-preview img');
        if (file && img) img.src = URL.createObjectURL(file);
    });
});

// Live area (sq ft) next to each size box.
document.querySelectorAll('[data-area]').forEach(function (el) {
    var ids = el.dataset.area.split(',');
    var w = document.getElementById(ids[0]), h = document.getElementById(ids[1]);
    function update() {
        var a = (parseFloat(w.value) || 0) * (parseFloat(h.value) || 0) / 144;
        el.textContent = a > 0 ? a.toLocaleString('en-US', { maximumFractionDigits: 2 }) + ' sq ft' : '';
    }
    w.addEventListener('input', update); h.addEventListener('input', update); update();
});

// Tabs (General / Email / QuickBooks); the URL hash keeps the tab after saving.
(function () {
    var tabs = document.querySelectorAll('.gt-tab'), panes = { general: document.getElementById('tab-general'), leadtimes: document.getElementById('tab-leadtimes'), labels: document.getElementById('tab-labels'), optimizer: document.getElementById('tab-optimizer'), email: document.getElementById('tab-email'), quickbooks: document.getElementById('tab-quickbooks') };
    function show(name) {
        if (!panes[name]) name = 'general';
        tabs.forEach(function (t) { t.classList.toggle('active', t.dataset.tab === name); });
        Object.keys(panes).forEach(function (k) { panes[k].hidden = k !== name; });
        if (history.replaceState) history.replaceState(null, '', '#' + name);
    }
    tabs.forEach(function (t) { t.addEventListener('click', function () { show(t.dataset.tab); }); });
    document.querySelectorAll('[data-goto-tab]').forEach(function (a) { a.addEventListener('click', function (e) { e.preventDefault(); show(a.dataset.gotoTab); }); });
    show((location.hash || '').replace('#', '') || 'general');

    // Labels: the resolution only matters for ZPL.
    document.querySelectorAll('input[name="label_format"]').forEach(function (r) {
        r.addEventListener('change', function () { var z = r.value === 'zpl' && r.checked; document.getElementById('lblZpl').hidden = !z; document.getElementById('lblNormal').hidden = z; });
    });

    // Provider presets
    document.querySelectorAll('[data-preset]').forEach(function (b) {
        b.addEventListener('click', function () {
            var p = b.dataset.preset.split('|');
            document.getElementById('mail_host').value = p[0];
            document.getElementById('mail_port').value = p[1];
            document.getElementById('mail_crypto').value = p[2];
        });
    });
    // Port ↔ encryption hint
    document.getElementById('mail_crypto').addEventListener('change', function () {
        var port = document.getElementById('mail_port');
        if (!port.value || ['25', '465', '587'].indexOf(port.value) !== -1) port.value = { none: '25', tls: '587', ssl: '465' }[this.value];
    });
    // Cutting file: example line with the chosen separator
    var sepSel = document.getElementById('cut_file_separator'), sepMap = { xspaced: ' x ', comma: ',', semicolon: ';', tab: '⇥', x: 'x', pipe: '|' };
    function sepEx() { var s = sepMap[sepSel.value]; document.getElementById('sepExample').textContent = 'Example: ' + ['25.625', '36.125', '1', 'GL-000001'].join(s); }
    sepSel.addEventListener('change', sepEx); sepEx();
    // Admin code: show / hide
    document.querySelector('[data-toggle-code]').addEventListener('click', function () {
        var i = document.getElementById('admin_code'), show = i.type === 'password';
        i.type = show ? 'text' : 'password';
        this.innerHTML = '<i class="bi ' + (show ? 'bi-eye-slash' : 'bi-eye') + '"></i>';
    });
})();</script>
<?= $this->endSection() ?>
