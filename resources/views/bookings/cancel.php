<?php
/** @var \App\Core\View $view */
/** @var array<string, mixed> $b */
/** @var array<string, mixed> $details */
/** @var array{refundable: bool, refund_cents: ?int, fee_cents: ?int}|null $quote */
$view->extends('layouts.app', ['title' => t('Cancel·la la reserva')]);
$free = $b['kind'] === 'hotel' && !empty($b['free_cancel_until']) && strtotime((string) $b['free_cancel_until'] . ' UTC') > time();
?>
<a href="/reserves/<?= (int) $b['id'] ?>" class="inline-flex min-h-11 items-center text-sm">&larr; <?= e(t('Torna a la reserva')) ?></a>
<h1 class="mt-2 text-4xl"><?= e(t('Cancel·la la reserva')) ?></h1>
<div class="panel mt-6 max-w-2xl">
  <h2 class="text-lg font-semibold"><?= e((string) $b['title']) ?></h2>
  <p class="text-sm text-ink-soft"><?= e(format_date((string) $b['starts_on'])) ?> · <?= e(format_eur((int) $b['amount_cents'], true)) ?></p>
  <div class="mt-4" role="status">
    <?php if ($quote !== null): ?>
      <?php if ($quote['refundable'] && $quote['refund_cents'] !== null): ?>
        <p><?= e(t('Si la cancel·leu ara, Nuitee us retornarà :amount.', ['amount' => format_eur((int) $quote['refund_cents'], true)])) ?></p>
      <?php elseif ($quote['refundable']): ?>
        <p><?= e(t('Aquest vol es pot cancel·lar amb retorn. L\'import exacte el confirma la companyia.')) ?></p>
      <?php else: ?>
        <p><?= e(t('Aquest vol no és reemborsable: si el cancel·leu, no es retorna l\'import.')) ?></p>
      <?php endif; ?>
      <?php if ((int) ($quote['fee_cents'] ?? 0) > 0): ?><p class="mt-1 text-sm"><?= e(t('Despeses: :amount', ['amount' => format_eur((int) $quote['fee_cents'], true)])) ?></p><?php endif; ?>
    <?php elseif ($free): ?>
      <p><?= e(t('Encara sou a temps de cancel·lar-la gratis (fins al :date).', ['date' => format_datetime((string) $b['free_cancel_until'])])) ?></p>
    <?php elseif (empty($details['refundable'])): ?>
      <p><?= e(t('Tarifa no reemborsable: si la cancel·leu, no es retorna l\'import.')) ?></p>
    <?php else: ?>
      <p><?= e(t('Ja ha passat el termini de cancel·lació gratuïta: l\'hotel pot cobrar-ne una part o tot l\'import.')) ?></p>
    <?php endif; ?>
  </div>
  <form method="post" action="/reserves/<?= (int) $b['id'] ?>/cancela" class="mt-6 flex flex-wrap gap-3" x-data="busySubmit" @submit="submit">
    <?= csrf_field() ?>
    <button type="submit" class="btn-danger" :disabled="busy" :aria-busy="busy"><?= icon('x', 'size-4') ?><span x-show="idle"><?= e(t('Sí, cancel·la-la')) ?></span><span x-show="busy" x-cloak><?= e(t('Cancel·lant…')) ?></span></button>
    <a href="/reserves/<?= (int) $b['id'] ?>" class="btn-ghost"><?= e(t('No, mantén-la')) ?></a>
  </form>
</div>
