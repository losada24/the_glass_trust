<?php
/**
 * The pieces of a quote as a cut list: a drawing with the measures, the ID and the description.
 * Expects $items (QuoteItemModel::forQuote). Drawings are rendered by sheet-draw.js from data-sheet.
 */
$t = static fn ($n) => rtrim(rtrim(number_format((float) $n, 3, '.', ''), '0'), '.');
?>
<div class="cut-list">
<?php foreach ($items as $n => $i):
    $draw  = ['width' => (float) $i['width'], 'height' => (float) $i['height'], 'interior' => $i['interior_glass'], 'exterior' => $i['exterior_tint'], 'laminate' => $i['laminate'], 'legend' => false];
    $sqft  = (float) $i['area_sqft'] * (int) $i['quantity'];
?>
    <article class="cut-item">
        <div class="cut-draw" data-sheet="<?= esc(json_encode($draw), 'attr') ?>"></div>
        <div class="cut-info">
            <div class="cut-top">
                <span class="cut-n"><?= $n + 1 ?></span>
                <?php if ($i['mark'] !== ''): ?><span class="cut-mark"><?= esc($i['mark']) ?></span><?php endif ?>
                <span class="cut-uid"><?= esc($i['uid']) ?></span>
                <?php if (($i['reference'] ?? '') !== ''): ?><span class="cut-uid">Ref <?= esc($i['reference']) ?></span><?php endif ?>
            </div>
            <div class="cut-size"><?= $t($i['width']) ?>&Prime; &times; <?= $t($i['height']) ?>&Prime;<small>W &times; H</small></div>
            <div class="cut-glass"><?= esc($i['glass_label']) ?></div>
            <div class="cut-tints"><span>Outside <b><?= esc($i['exterior_tint']) ?></b></span><span>Laminate <b><?= esc($i['laminate']) ?></b></span><span>Inside <b><?= esc($i['interior_glass']) ?></b></span></div>
            <?php if ($i['description']): ?><div class="cut-desc"><?= esc($i['description']) ?></div><?php endif ?>
            <div class="cut-facts">
                <span class="qty">Qty <?= (int) $i['quantity'] ?></span>
                <span><?= number_format($sqft, 2) ?> sq ft</span>
                <?php if ((float) $i['weight_lb'] > 0): ?><span><?= number_format((float) $i['weight_lb'], 2) ?> lb</span><?php endif ?>
            </div>
        </div>
    </article>
<?php endforeach ?>
</div>
