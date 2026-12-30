<?php
/** @var \App\Core\View $view */
/** @var array<string, mixed> $b */
/** @var array<string, mixed> $details */
/** @var array<string, mixed>|null $proposal */
$view->extends('layouts.app', ['title' => (string) $b['title']]);
$isFlight = $b['kind'] === 'flight';
$dates = format_date((string) $b['starts_on']) . ($b['ends_on'] !== null && $b['ends_on'] !== $b['starts_on'] ? ' – ' . format_date((string) $b['ends_on']) : '');
$canCancel = $b['status'] === 'confirmed' && (string) $b['starts_on'] >= date('Y-m-d') && (string) $b['provider_booking_id'] !== '';
$rows = [];
if ($isFlight) {
    $rows[t('Companyia')] = (string) ($details['airline'] ?? '');
    if (!empty($details['fare'])) { $rows[t('Tarifa')] = (string) $details['fare']; }
    if (isset($details['checked_bag']) && empty($details['baggage'])) { $rows[t('Maleta facturada')] = $details['checked_bag'] ? t('Inclosa') : t('No inclosa'); }
    $rows[t('Passatgers')] = implode(', ', array_map(static fn (array $p): string => (string) $p['name'], (array) ($details['passengers'] ?? [])));
} else {
    $rows[t('Habitació')] = trim((string) ($details['room'] ?? '') . (!empty($details['board']) ? ' · ' . $details['board'] : ''));
    $rows[t('Nits')] = (string) ($details['nights'] ?? '');
    $ages = (array) ($details['children_ages'] ?? []);
    $rows[t('Hostes')] = tn(':n adult', ':n adults', (int) ($details['adults'] ?? 0)) . ($ages !== [] ? ', ' . tn(':n infant', ':n infants', count($ages)) : '');
    if (!empty($details['travelers'])) {
        $rows[t('Qui hi va')] = implode(', ', array_map('strval', (array) $details['travelers']));
    }
    if (!empty($details['address'])) { $rows[t('Adreça')] = (string) $details['address']; }
}
$rows[t('Titular')] = (string) ($details['holder'] ?? '');
if (!empty($b['confirmation_code'])) { $rows[$isFlight ? t('Localitzador') : t('Codi de l\'hotel')] = (string) $b['confirmation_code']; }
if (!empty($b['provider_booking_id'])) { $rows[t('Referència de Nuitee')] = (string) $b['provider_booking_id']; }
?>
<a href="/reserves" class="inline-flex min-h-11 items-center text-sm">&larr; <?= e(t('Torna a les reserves')) ?></a>
<p class="kicker mt-2"><?= e($isFlight ? t('Vol') : t('Hotel')) ?> · <?= e($dates) ?></p>
<h1 class="mt-2 text-4xl"><?= e((string) $b['title']) ?></h1>
<div class="mt-3 flex flex-wrap items-center gap-3">
  <?= $view->partial('bookings._status', ['status' => (string) $b['status']]) ?>
  <span class="font-display text-3xl font-semibold"><?= e(format_eur((int) $b['amount_cents'], true)) ?></span>
</div>
<?php if ((int) $b['sandbox'] === 1): ?>
  <p class="mt-3 flex items-start gap-2 text-sm text-ink-soft"><?= icon('info-circle', 'size-4') ?><?= e(t('Reserva de proves: no s\'ha cobrat res i l\'hotel o la companyia no la reben.')) ?></p>
<?php endif; ?>

<div class="mt-6 grid gap-6 lg:grid-cols-[2fr_1fr]">
  <section class="panel" aria-labelledby="detall-reserva">
    <h2 id="detall-reserva" class="section-title"><?= e(t('Detall')) ?></h2>
    <?php if ($isFlight): ?>
      <div class="mt-4 flex items-center gap-3"><?= $view->partial('components.carriers', ['offer' => $details]) ?><span class="font-semibold"><?= e((string) ($details['airline'] ?? '')) ?></span></div>
      <div class="mt-4 grid gap-4 sm:grid-cols-2">
        <?= $view->partial('bookings._legs', ['legs' => (array) ($details['legs'] ?? []), 'label' => t('Anada')]) ?>
        <?= $view->partial('bookings._legs', ['legs' => (array) ($details['return_legs'] ?? []), 'label' => t('Tornada')]) ?>
      </div>
    <?php endif; ?>
    <dl class="mt-4 grid gap-3 sm:grid-cols-2">
      <?php foreach ($rows as $label => $value): if ($value === '') { continue; } ?>
        <div><dt class="text-sm text-ink-soft"><?= e($label) ?></dt><dd class="font-semibold break-words"><?= e($value) ?></dd></div>
      <?php endforeach; ?>
    </dl>
    <?php if ($isFlight && !empty($details['baggage'])): ?>
      <div class="mt-4"><p class="mb-2 text-sm text-ink-soft"><?= e(t('Inclòs a la tarifa')) ?></p><?= $view->partial('components.baggage', ['baggage' => (array) $details['baggage']]) ?></div>
    <?php endif; ?>
    <?php if ($isFlight && !empty($details['extras']['lines'])): ?>
      <div class="mt-4"><p class="mb-2 text-sm text-ink-soft"><?= e(t('Extres')) ?></p><?= $view->partial('bookings._extras-lines', ['lines' => (array) $details['extras']['lines']]) ?></div>
    <?php endif; ?>
  </section>

  <aside class="grid content-start gap-4">
    <div class="panel">
      <h2 class="section-title"><?= e(t('Cancel·lació')) ?></h2>
      <?php if ($b['status'] === 'cancelled' || $b['status'] === 'cancelled_with_charges'): ?>
        <p class="mt-2"><?= e(t('Cancel·lada el :date.', ['date' => format_datetime((string) $b['cancelled_at'])])) ?></p>
        <?php if ($b['refund_cents'] !== null): ?><p class="mt-1 text-sm"><?= e(t('Retorn: :amount', ['amount' => format_eur((int) $b['refund_cents'], true)])) ?></p><?php endif; ?>
        <?php if ((int) ($b['cancel_fee_cents'] ?? 0) > 0): ?><p class="mt-1 text-sm"><?= e(t('Despeses: :amount', ['amount' => format_eur((int) $b['cancel_fee_cents'], true)])) ?></p><?php endif; ?>
      <?php elseif (!$isFlight && !empty($b['free_cancel_until'])): ?>
        <p class="mt-2"><?= e(t('Cancel·lació gratuïta fins al :date.', ['date' => format_datetime((string) $b['free_cancel_until'])])) ?></p>
      <?php elseif (!$isFlight && empty($details['refundable'])): ?>
        <p class="mt-2"><?= e(t('Tarifa no reemborsable: si la cancel·leu, no es retorna l\'import.')) ?></p>
      <?php else: ?>
        <p class="mt-2 text-sm text-ink-soft"><?= e(t('Les condicions es consulten a Nuitee abans de cancel·lar.')) ?></p>
      <?php endif; ?>
      <?php if ($canCancel): ?>
        <a href="/reserves/<?= (int) $b['id'] ?>/cancela" class="btn-ghost mt-4 text-danger"><?= icon('x', 'size-4') ?><?= e(t('Cancel·la la reserva')) ?></a>
      <?php endif; ?>
    </div>
    <?php if ($b['status'] === 'pending_payment'): ?>
      <div class="panel">
        <p><?= e(t('Aquesta reserva encara no s\'ha pagat.')) ?></p>
        <div class="mt-3 flex flex-wrap gap-2">
          <a href="/reserves/<?= (int) $b['id'] ?>/pagament" class="btn-primary"><?= icon('credit-card', 'size-4') ?><?= e(t('Paga ara')) ?></a>
          <form method="post" action="/reserves/<?= (int) $b['id'] ?>/anula"><?= csrf_field() ?><button type="submit" class="btn-ghost"><?= e(t('Anul·la-la')) ?></button></form>
        </div>
      </div>
    <?php endif; ?>
    <?php if ($proposal !== null): ?>
      <a href="/propostes/<?= (int) $proposal['id'] ?>" class="btn-ghost"><?= icon('map-pin', 'size-4') ?><?= e(t('Mira el viatge')) ?></a>
    <?php endif; ?>
  </aside>
</div>
