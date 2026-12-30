<?php
/** @var \App\Core\View $view */
/** @var array<string, mixed> $p */
/** @var int $n */
/** @var array<string, mixed> $offer */
/** @var array<string, mixed> $verified */
/** @var list<array<string, mixed>> $travelers Amb `doc` desxifrat */
/** @var array<string, string> $contact */
/** @var string $paymentMode */
$view->extends('layouts.app', ['title' => t('Reserva del vol')]);
$price = (int) ($verified['total_cents'] ?? 0) > 0 ? (int) $verified['total_cents'] : (int) $offer['price_cents'];
$docRequired = (bool) ($verified['document_required'] ?? true);
$docTypes = ['passport' => t('Passaport'), 'id_card' => t('DNI o document d\'identitat')];
$docTypes = array_intersect_key($docTypes, array_flip((array) ($verified['document_types'] ?? array_keys($docTypes)))) ?: $docTypes;
$genders = ['F' => t('Dona'), 'M' => t('Home')];
?>
<a href="/propostes/<?= (int) $p['id'] ?>#vols" class="inline-flex min-h-11 items-center text-sm">&larr; <?= e(t('Torna a la proposta')) ?></a>
<p class="kicker mt-2"><?= e((string) $p['destination_name']) ?> · <?= e(format_date((string) $p['starts_on'], false)) ?> – <?= e(format_date((string) $p['ends_on'], false)) ?></p>
<h1 class="mt-2 text-4xl"><?= e(t('Reserva del vol')) ?></h1>

<section class="panel mt-6 max-w-3xl" aria-labelledby="vol-triat">
  <div class="flex flex-wrap items-start justify-between gap-3">
    <div class="flex items-start gap-3">
    <?= $view->partial('components.carriers', ['offer' => $offer, 'size' => 'size-12']) ?>
    <div>
      <p class="kicker" id="vol-triat"><?= e((string) $offer['airline']) ?></p>
      <p class="mt-1 text-sm text-ink-soft"><?= e(tn(':n escala', ':n escales', (int) $offer['stops'])) ?><?= !empty($offer['fare']) ? ' · ' . e((string) $offer['fare']) : '' ?></p>
    </div>
    </div>
    <div class="text-right">
      <p class="font-display text-3xl font-semibold"><?= e(format_eur($price, true)) ?></p>
      <p class="text-xs text-ink-soft"><?= e(t('anada i tornada, tota la família')) ?></p>
    </div>
  </div>
  <?php if (!empty($verified['price_changed'])): ?><p class="mt-3 text-sm font-semibold" role="status"><?= e(t('El preu ha canviat des de la cerca: aquest és el preu d\'ara.')) ?></p><?php endif; ?>
  <div class="mt-4 grid gap-4 sm:grid-cols-2">
    <?= $view->partial('bookings._legs', ['legs' => (array) ($offer['legs'] ?? []), 'label' => t('Anada')]) ?>
    <?= $view->partial('bookings._legs', ['legs' => (array) ($offer['return_legs'] ?? []), 'label' => t('Tornada')]) ?>
  </div>
  <?php if (!empty($offer['baggage'])): ?>
    <div class="mt-4"><p class="mb-2 text-sm font-semibold"><?= e(t('Inclòs a la tarifa')) ?></p><?= $view->partial('components.baggage', ['baggage' => (array) $offer['baggage']]) ?></div>
  <?php endif; ?>
  <p class="mt-4 flex items-start gap-2 text-sm text-ink-soft"><?= icon('armchair', 'size-4 shrink-0') ?><?= e(t('Al pas següent podreu triar el seient i afegir maletes o altres extres, si la companyia els ofereix.')) ?></p>
</section>

<form method="post" action="/propostes/<?= (int) $p['id'] ?>/vols/<?= $n ?>/reserva" class="mt-6 grid max-w-3xl gap-6" novalidate x-data="busySubmit" @submit="submit">
  <?= csrf_field() ?>
  <div>
    <h2 class="section-title"><?= e(t('Passatgers')) ?></h2>
    <p class="mt-1 text-sm text-ink-soft"><?= e($docRequired
        ? t('La companyia demana el document de cada passatger. Les dades es desen xifrades a la fitxa de cada viatger i només s\'envien a Nuitee.')
        : t('Les dades es desen xifrades a la fitxa de cada viatger i només s\'envien a Nuitee.')) ?></p>
    <?php if ($err = field_error('pax')): ?><p class="field-error mt-2" role="alert"><?= e($err) ?></p><?php endif; ?>
  </div>
  <?php foreach ($travelers as $t): $tid = (int) $t['id']; $doc = $t['doc']; $k = static fn (string $f): string => "pax[{$tid}][{$f}]";
      $v = static fn (string $f): string => (string) old("pax.{$tid}.{$f}", $doc[$f] ?? ''); ?>
    <div class="panel"><fieldset class="grid gap-4">
      <legend class="text-lg font-semibold"><?= e((string) $t['display_name']) ?> <span class="text-sm font-normal text-ink-soft">· <?= e($t['kind'] === 'child' ? t('Infant') : t('Adult')) ?></span></legend>
      <?php if ($docRequired && !empty($t['doc_optional'])): ?>
        <p class="text-sm text-ink-soft"><?= e(t('Els menors de 14 anys que viatgen amb adults a la mateixa reserva no necessiten document: podeu deixar en blanc el document i la caducitat. Per a vols internacionals, consulteu els requisits del país de destinació.')) ?></p>
      <?php endif; ?>
      <div class="grid gap-4 sm:grid-cols-2">
        <?= $view->partial('components.field', ['name' => $k('first_name'), 'label' => t('Nom'), 'required' => true, 'value' => $v('first_name')]) ?>
        <?= $view->partial('components.field', ['name' => $k('last_name'), 'label' => t('Cognoms'), 'required' => true, 'value' => $v('last_name')]) ?>
        <?= $view->partial('components.field', ['name' => $k('birth_date'), 'label' => t('Data de naixement'), 'type' => 'date', 'required' => true, 'value' => $v('birth_date')]) ?>
        <?= $view->partial('components.select', ['name' => $k('gender'), 'label' => t('Sexe (com al document)'), 'options' => $genders, 'empty' => t('Tria'), 'value' => $v('gender')]) ?>
        <?= $view->partial('components.field', ['name' => $k('nationality'), 'label' => t('Nacionalitat'), 'required' => true, 'value' => $v('nationality') ?: 'ES', 'help' => t('Codi de país de 2 lletres (ES, FR…).')]) ?>
        <?= $view->partial('components.select', ['name' => $k('doc_type'), 'label' => t('Document'), 'options' => $docTypes, 'empty' => t('Tria'), 'value' => $v('doc_type')]) ?>
        <?= $view->partial('components.field', ['name' => $k('doc_number'), 'label' => t('Número del document'), 'value' => $v('doc_number')]) ?>
        <?= $view->partial('components.field', ['name' => $k('doc_country'), 'label' => t('País d\'expedició'), 'value' => $v('doc_country') ?: 'ES']) ?>
        <?= $view->partial('components.field', ['name' => $k('doc_expiry'), 'label' => t('Data de caducitat'), 'type' => 'date', 'value' => $v('doc_expiry')]) ?>
      </div>
    </fieldset></div>
  <?php endforeach; ?>
  <?= $view->partial('bookings._holder', ['prefix' => 'contact', 'holder' => $contact]) ?>
  <?= $view->partial('bookings._pay-note', ['paymentMode' => $paymentMode]) ?>
  <div class="flex flex-wrap gap-3">
    <button type="submit" class="btn-primary" :disabled="busy" :aria-busy="busy"><?= icon('credit-card', 'size-4') ?><span x-show="idle"><?= e(t('Continua al pagament')) ?></span><span x-show="busy" x-cloak><?= e(t('Preparant la reserva…')) ?></span></button>
    <a href="/propostes/<?= (int) $p['id'] ?>#vols" class="btn-ghost"><?= e(t('Cancel·la')) ?></a>
  </div>
</form>
