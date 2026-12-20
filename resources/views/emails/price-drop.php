<?php /** @var \App\Core\View $view */ $view->extends('emails.layout', ['subject' => $subject]); ?>
<p>Hola, <?= e($name) ?>:</p>
<p>El preu del viatge a <strong><?= e($destination) ?></strong> (<?= e(format_date((string) $startsOn, false)) ?> – <?= e(format_date((string) $endsOn, false)) ?>) ha baixat un <?= e($pct) ?> %.</p>
<table role="presentation" cellpadding="0" cellspacing="0" style="margin:12px 0;font-size:16px;">
  <tr><td style="padding:4px 16px 4px 0;color:#5B6066;">Quan el vas començar a vigilar</td><td style="padding:4px 0;"><?= e(format_eur((int) $baseline)) ?></td></tr>
  <tr><td style="padding:4px 16px 4px 0;color:#5B6066;">Ara</td><td style="padding:4px 0;font-weight:bold;"><?= e(format_eur((int) $total)) ?></td></tr>
</table>
<p>Són preus consultats avui; poden tornar a canviar. Viatges no reserva res: la reserva es fa a la web del proveïdor.</p>
<?= $view->partial('emails.button', ['url' => $url, 'label' => 'Mira la proposta']) ?>
<p style="font-size:13px;color:#5B6066;">Reps aquest avís perquè vigiles aquesta proposta amb un llindar del <?= e($threshold) ?> %. Pots canviar-lo o deixar de vigilar-la des de «Guardats».</p>
