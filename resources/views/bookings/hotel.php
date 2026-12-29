<?php
/** @var \App\Core\View $view */
/** @var array<string, mixed> $p */
/** @var string $hotelId */
/** @var array<string, mixed> $hotel */
/** @var list<array<string, mixed>> $offers */
/** @var array<string, mixed> $guests */
/** @var array<string, string> $holder */
/** @var string $paymentMode */
$view->extends('layouts.app', ['title' => t('Reserva: :name', ['name' => (string) $hotel['name']])]);
$nights = max(1, (int) (new DateTimeImmutable((string) $p['starts_on']))->diff(new DateTimeImmutable((string) $p['ends_on']))->days);
$chosen = (string) old('offer_id', $offers[0]['offer_id'] ?? '');
?>
<a href="/propostes/<?= (int) $p['id'] ?>#on-dormir" class="inline-flex min-h-11 items-center text-sm">&larr; <?= e(t('Torna a la proposta')) ?></a>
<p class="kicker mt-2"><?= e((string) $p['destination_name']) ?> · <?= e(format_date((string) $p['starts_on'], false)) ?> – <?= e(format_date((string) $p['ends_on'], false)) ?> · <?= e(tn(':n nit', ':n nits', $nights)) ?></p>
<h1 class="mt-2 text-4xl"><?= e((string) $hotel['name']) ?></h1>
<?php if (!empty($hotel['address'])): ?><p class="mt-1 text-ink-soft"><?= e((string) $hotel['address']) ?></p><?php endif; ?>
<p class="mt-2 text-sm text-ink-soft"><?= e(tn(':n adult', ':n adults', (int) $guests['adults'])) ?><?= $guests['ages'] !== [] ? ' · ' . e(tn(':n infant', ':n infants', count($guests['ages']))) . ' (' . e(implode(', ', $guests['ages'])) . ')' : '' ?></p>

<?php if ($offers === []): ?>
  <div class="panel mt-6" role="status">
    <p><?= e(t('Aquest hotel no té habitacions lliures per a aquestes dates.')) ?></p>
    <a href="/propostes/<?= (int) $p['id'] ?>/hotels" class="btn-primary mt-4"><?= icon('search', 'size-4') ?><?= e(t('Mira altres hotels')) ?></a>
  </div>
<?php else: ?>
<form method="post" action="/propostes/<?= (int) $p['id'] ?>/hotels/<?= e(rawurlencode($hotelId)) ?>" class="mt-6 grid max-w-3xl gap-6" novalidate x-data="busySubmit" @submit="submit">
  <?= csrf_field() ?>
  <fieldset class="grid gap-3">
    <legend class="section-title"><?= e(t('Tria l\'habitació')) ?></legend>
    <p class="text-sm text-ink-soft"><?= e(t('Preus d\'ara per a tota l\'estada, amb impostos. El preu final es confirma abans de pagar.')) ?></p>
    <?php foreach ($offers as $i => $o): $oid = 'habitacio-' . $i; ?>
      <label for="<?= e($oid) ?>" class="panel flex cursor-pointer flex-wrap items-start justify-between gap-3 has-[:checked]:border-accent-btn">
        <span class="flex items-start gap-3">
          <input type="radio" id="<?= e($oid) ?>" name="offer_id" value="<?= e((string) $o['offer_id']) ?>" class="mt-1 size-5"<?= $o['offer_id'] === $chosen ? ' checked' : '' ?>>
          <span>
            <span class="block font-semibold"><?= e((string) $o['room']) ?></span>
            <span class="block text-sm text-ink-soft"><?= e((string) $o['board']) ?></span>
            <span class="mt-1 block text-sm"><?= $o['refundable']
                ? e(!empty($o['free_cancel_until']) ? t('Cancel·lació gratuïta fins al :date', ['date' => format_datetime((string) $o['free_cancel_until'])]) : t('Cancel·lació gratuïta'))
                : e(t('No reemborsable')) ?></span>
          </span>
        </span>
        <span class="font-display text-2xl font-semibold"><?= e(format_eur((int) $o['total_cents'], true)) ?></span>
      </label>
    <?php endforeach; ?>
  </fieldset>
  <?= $view->partial('bookings._holder', ['prefix' => 'holder', 'holder' => $holder]) ?>
  <?= $view->partial('bookings._pay-note', ['paymentMode' => $paymentMode]) ?>
  <div class="flex flex-wrap gap-3">
    <button type="submit" class="btn-primary" :disabled="busy" :aria-busy="busy"><?= icon('credit-card', 'size-4') ?><span x-show="idle"><?= e(t('Continua al pagament')) ?></span><span x-show="busy" x-cloak><?= e(t('Preparant la reserva…')) ?></span></button>
    <a href="/propostes/<?= (int) $p['id'] ?>/hotels" class="btn-ghost"><?= e(t('Mira altres hotels')) ?></a>
  </div>
</form>
<?php endif; ?>
