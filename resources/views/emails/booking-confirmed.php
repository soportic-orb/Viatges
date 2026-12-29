<?php /** @var \App\Core\View $view */ $view->extends('emails.layout', ['subject' => $subject]);
$isFlight = $booking['kind'] === 'flight';
?>
<p><?= e(t('Hola, :name:', ['name' => $name])) ?></p>
<p><?= th('La reserva :title està confirmada.', ['title' => '<strong>' . e((string) $booking['title']) . '</strong>']) ?></p>
<table role="presentation" cellpadding="0" cellspacing="0" style="margin:12px 0;font-size:16px;">
  <tr><td style="padding:4px 16px 4px 0;color:#5B6066;"><?= e(t('Dates')) ?></td><td style="padding:4px 0;"><?= e(format_date((string) $booking['starts_on'], false)) ?><?= $booking['ends_on'] !== null ? ' – ' . e(format_date((string) $booking['ends_on'], false)) : '' ?></td></tr>
  <?php if (!$isFlight && !empty($details['room'])): ?><tr><td style="padding:4px 16px 4px 0;color:#5B6066;"><?= e(t('Habitació')) ?></td><td style="padding:4px 0;"><?= e(trim((string) $details['room'] . ' · ' . (string) ($details['board'] ?? ''), ' ·')) ?></td></tr><?php endif; ?>
  <?php if ($isFlight && !empty($details['passengers'])): ?><tr><td style="padding:4px 16px 4px 0;color:#5B6066;"><?= e(t('Passatgers')) ?></td><td style="padding:4px 0;"><?= e(implode(', ', array_map(static fn (array $p): string => (string) $p['name'], (array) $details['passengers']))) ?></td></tr><?php endif; ?>
  <?php if (!empty($booking['confirmation_code'])): ?><tr><td style="padding:4px 16px 4px 0;color:#5B6066;"><?= e($isFlight ? t('Localitzador') : t('Codi de l\'hotel')) ?></td><td style="padding:4px 0;font-weight:bold;"><?= e((string) $booking['confirmation_code']) ?></td></tr><?php endif; ?>
  <tr><td style="padding:4px 16px 4px 0;color:#5B6066;"><?= e(t('Referència de Nuitee')) ?></td><td style="padding:4px 0;"><?= e((string) $booking['provider_booking_id']) ?></td></tr>
  <tr><td style="padding:4px 16px 4px 0;color:#5B6066;"><?= e(t('Import')) ?></td><td style="padding:4px 0;font-weight:bold;"><?= e(format_eur((int) $booking['amount_cents'], true)) ?></td></tr>
</table>
<?php if ((int) $booking['sandbox'] === 1): ?><p><?= e(t('Reserva de proves: no s\'ha cobrat res i l\'hotel o la companyia no la reben.')) ?></p><?php endif; ?>
<p><?= e(t('El pagament l\'ha cobrat Nuitee. Podeu veure la reserva i cancel·lar-la des de Viatges.')) ?></p>
<?= $view->partial('emails.button', ['url' => $url, 'label' => t('Mira la reserva')]) ?>
