<?= $this->extend('emails/layout') ?>

<?= $this->section('content') ?>
<h2 style="margin:0 0 8px;font-size:20px;">Your email is working ✔</h2>
<p style="margin:0 0 12px;">This is a test message sent from <strong><?= esc(gt_setting('app_name', 'Glass Trust')) ?></strong> to <?= esc($to) ?>.</p>
<p style="margin:0;color:#64768a;">Quotes and price lists can now be sent to your clients from the panel.</p>
<?= $this->endSection() ?>
