<?php /** @var \App\Core\View $view */ $view->extends('emails.layout', ['subject' => $subject]); ?>
<p><?= e(t('Hola, :name:', ['name' => $name])) ?></p>
<p><?= e(t('Teniu una escapada al calendari del :start al :end i us hem preparat aquestes idees:', ['start' => format_date((string) $startsOn, false), 'end' => format_date((string) $endsOn, false)])) ?></p>
<?php foreach ((array) $proposals as $i => $p): ?>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:12px 0;border:1px solid #E0E3E6;border-radius:12px;">
  <tr><td style="padding:14px 16px;">
    <p style="margin:0;font-family:Georgia,serif;font-size:18px;font-weight:bold;"><?= e(($i + 1) . '. ' . $p['name']) ?></p>
    <p style="margin:4px 0 0;"><?= e(format_eur((int) $p['total_cents'])) ?><?= !empty($p['is_estimate']) ? ' <span style="color:#5B6066;">(' . e(t('preu estimat')) . ')</span>' : '' ?></p>
    <?php $reason = (string) localized($p, 'reason'); ?><?php if ($reason !== ''): ?><p style="margin:6px 0 0;color:#5B6066;font-size:14px;"><?= e($reason) ?></p><?php endif; ?>
    <p style="margin:8px 0 0;"><a href="<?= e($p['url']) ?>" style="color:#006D9E;font-weight:bold;"><?= e(t('Mira el pla')) ?></a></p>
  </td></tr>
</table>
<?php endforeach; ?>
<?= $view->partial('emails.button', ['url' => $url, 'label' => t('Totes les escapades')]) ?>
<p style="font-size:13px;color:#5B6066;"><?= e(t('Rebeu aquest correu els divendres que teniu una escapada a prop sense propostes. Es pot desactivar a les preferències de la família.')) ?></p>
