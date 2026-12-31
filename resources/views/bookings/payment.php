<?php
/** @var \App\Core\View $view */
/** @var array<string, mixed> $b */
/** @var array<string, mixed> $details */
/** @var string $mode mock|sandbox|live|unavailable */
/** @var string|null $secret */
/** @var string $sdkUrl */
/** @var string $returnUrl */
/** @var bool $canChangeExtras Encara es poden triar extres del vol (0.19.0) */
$view->extends('layouts.app', ['title' => t('Pagament')]);
$amount = format_eur((int) $b['amount_cents'], true);
?>
<a href="/reserves/<?= (int) $b['id'] ?>" class="inline-flex min-h-11 items-center text-sm">&larr; <?= e(t('Torna a la reserva')) ?></a>
<p class="kicker mt-2"><?= e($b['kind'] === 'flight' ? t('Vol') : t('Hotel')) ?> · <?= e(format_date((string) $b['starts_on'], false)) ?></p>
<h1 class="mt-2 text-4xl"><?= e(t('Pagament')) ?></h1>
<div class="mt-6 grid max-w-3xl gap-6">
  <section class="panel">
    <div class="flex flex-wrap items-start justify-between gap-3">
      <div class="min-w-0">
        <h2 class="text-lg font-semibold"><?= e((string) $b['title']) ?></h2>
        <?php if ($b['kind'] === 'hotel'): ?><p class="text-sm text-ink-soft"><?= e(trim((string) ($details['room'] ?? '') . ' · ' . (string) ($details['board'] ?? ''), ' ·')) ?></p><?php endif; ?>
        <?php if (!empty($details['price_changed'])): ?><p class="mt-2 text-sm font-semibold" role="status"><?= e(t('El preu ha canviat des de la cerca: aquest és el preu d\'ara.')) ?></p><?php endif; ?>
      </div>
      <p class="font-display text-3xl font-semibold"><?= e($amount) ?></p>
    </div>
    <?php if ($b['kind'] === 'flight' && !empty($details['extras']['lines'])): ?>
      <div class="mt-4 border-t border-line pt-4">
        <p class="mb-2 text-sm text-ink-soft"><?= e(t('Inclou aquests extres:')) ?></p>
        <?= $view->partial('bookings._extras-lines', ['lines' => (array) $details['extras']['lines']]) ?>
      </div>
    <?php endif; ?>
    <?php if ($b['kind'] === 'flight' && ($details['extras'] ?? null) === null): ?>
      <p class="mt-4 flex items-start gap-2 border-t border-line pt-4 text-sm text-ink-soft" role="note"><?= icon('info-circle', 'size-4 mt-0.5 shrink-0') ?>
        <span><?= e(t('Per a aquest vol, la companyia no ofereix triar el seient ni afegir maletes a través de Nuitee. El seient l\'assigna la companyia en facturar, i les maletes es poden afegir després a la web de la companyia.')) ?></span></p>
    <?php endif; ?>
    <?php if (!empty($canChangeExtras)): ?>
      <a href="/reserves/<?= (int) $b['id'] ?>/extres" class="btn-ghost mt-4 text-sm"><?= icon('armchair', 'size-4') ?><?= e(empty($details['extras']['lines']) ? t('Tria seients, maletes i extres') : t('Canvia els extres')) ?></a>
    <?php endif; ?>
  </section>

  <?php if ($mode === 'mock'): ?>
    <section class="panel" aria-labelledby="pagament-simulat">
      <h2 id="pagament-simulat" class="section-title"><?= e(t('Pagament simulat')) ?></h2>
      <p class="mt-2 text-ink-soft"><?= e(t('Mode simulat: el pagament és una simulació i no es reserva res de debò.')) ?></p>
      <form method="post" action="/reserves/<?= (int) $b['id'] ?>/confirma" class="mt-4" x-data="busySubmit" @submit="submit">
        <?= csrf_field() ?>
        <button type="submit" class="btn-primary" :disabled="busy" :aria-busy="busy"><?= icon('credit-card', 'size-4') ?><span x-show="idle"><?= e(t('Simula el pagament de :amount', ['amount' => $amount])) ?></span><span x-show="busy" x-cloak><?= e(t('Fent la reserva…')) ?></span></button>
      </form>
    </section>
  <?php elseif ($mode === 'unavailable' || $secret === null): ?>
    <div class="panel" role="status"><p><?= e(t('El servei de reserves no respon ara mateix. Torneu-ho a provar d\'aquí a una estona.')) ?></p></div>
  <?php else: ?>
    <section class="panel" aria-labelledby="pagament-targeta">
      <h2 id="pagament-targeta" class="section-title"><?= e(t('Paga amb targeta')) ?></h2>
      <?= $view->partial('bookings._pay-note', ['paymentMode' => $mode]) ?>
      <div id="pagament-nuitee" class="mt-4" data-public-key="<?= e($mode) ?>" data-secret="<?= e($secret) ?>"
        data-return-url="<?= e($returnUrl) ?>" data-business="Viatges" data-pay-label="<?= e(t('Paga :amount', ['amount' => $amount])) ?>"></div>
      <p id="pagament-error" class="field-error mt-3" role="alert" hidden><?= e(t('No s\'ha pogut carregar el formulari de pagament. Torneu a carregar la pàgina.')) ?></p>
    </section>
    <script src="<?= e($sdkUrl) ?>" defer></script>
    <script src="<?= e(asset('assets/js/payment.js')) ?>" defer></script>
  <?php endif; ?>

  <form method="post" action="/reserves/<?= (int) $b['id'] ?>/anula">
    <?= csrf_field() ?>
    <button type="submit" class="btn-ghost"><?= e(t('Anul·la la reserva sense pagar')) ?></button>
  </form>
</div>
