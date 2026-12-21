<?php /** @var \App\Core\View $view */ $view->extends('emails.layout', ['subject' => $subject]); ?>
<p><?= e(t('Hola, :name:', ['name' => $name])) ?></p>
<?php if ((int) $level >= 100): ?>
  <p><?= th(':service ha arribat al pressupost d\'aquest mes i s\'ha aturat: fins al mes que ve, o fins que s\'amplii el pressupost, el sistema fa servir preus estimats en lloc de consultar-lo.', ['service' => '<strong>' . e($service) . '</strong>']) ?></p>
<?php else: ?>
  <p><?= th(':service ja ha gastat el :pct % del pressupost d\'aquest mes. Quan arribi al 100 % s\'aturarà i el sistema farà servir preus estimats.', ['service' => '<strong>' . e($service) . '</strong>', 'pct' => e($level)]) ?></p>
<?php endif; ?>
<table role="presentation" cellpadding="0" cellspacing="0" style="margin:12px 0;font-size:16px;">
  <tr><td style="padding:4px 16px 4px 0;color:#5B6066;"><?= e(t('Despesa del mes')) ?></td><td style="padding:4px 0;font-weight:bold;"><?= e($spent) ?></td></tr>
  <tr><td style="padding:4px 16px 4px 0;color:#5B6066;"><?= e(t('Pressupost')) ?></td><td style="padding:4px 0;"><?= e($budget) ?></td></tr>
</table>
<?= $view->partial('emails.button', ['url' => $url, 'label' => t('Revisa la despesa')]) ?>
<p style="font-size:13px;color:#5B6066;"><?= e(t('Reps aquest avís perquè ets administrador de Viatges.')) ?></p>
