<?php /** Tabs of the System Log: all the activity, or the tracking of each PO. $tab: 'activity' | 'po' */ ?>
<ul class="nav nav-pills mb-3 gap-1">
    <li class="nav-item"><a class="nav-link <?= $tab === 'activity' ? 'active' : '' ?>" href="<?= site_url('system-log') ?>"><i class="bi bi-journal-text me-1"></i>Activity</a></li>
    <li class="nav-item"><a class="nav-link <?= $tab === 'po' ? 'active' : '' ?>" href="<?= site_url('system-log/po') ?>"><i class="bi bi-signpost-split me-1"></i>PO tracking</a></li>
</ul>
