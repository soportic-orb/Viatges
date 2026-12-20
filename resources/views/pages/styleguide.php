<?php
/** @var \App\Core\View $view */
/** @var list<array<string, mixed>> $proposals */
/** @var list<array{name: string, var: string, hex: string}> $colors */
$view->extends('layouts.app', ['title' => t('Guia d\'estil')]);
?>
<section class="mb-10">
  <p class="kicker"><?= e(t('Fase F0 · Pàgina de prova')) ?></p>
  <h1 class="mt-2 text-4xl sm:text-5xl"><?= th('Propostes per a :em', ['em' => '<em>' . e(t('Setmana Santa')) . '</em>']) ?></h1>
  <p class="mt-3 max-w-2xl text-ink-soft"><?= e(t('Aquesta pàgina comprova el tema de Soportic, les fonts locals, les icones i els components base. Les dades són d\'exemple.')) ?></p>
</section>

<div class="grid gap-8 lg:grid-cols-[280px_1fr]">
  <aside class="space-y-6">
    <section class="card p-5" aria-labelledby="disp">
      <h2 id="disp" class="text-xl"><?= e(t('Disponibilitat')) ?></h2>
      <ul class="mt-3 space-y-2 text-sm">
        <li class="flex items-center gap-2"><span class="size-2.5 rounded-full bg-blue" aria-hidden="true"></span><?= e(t('29 mar – 6 abr · Viatge')) ?></li>
        <li class="flex items-center gap-2"><span class="size-2.5 rounded-full bg-brand" aria-hidden="true"></span><?= e(t('1 – 4 mai · Autocaravana')) ?></li>
        <li class="flex items-center gap-2"><span class="size-2.5 rounded-full border-2 border-blue" aria-hidden="true"></span><?= e(t('23 – 24 mai · Escapada')) ?></li>
      </ul>
    </section>
    <section class="on-dark rounded-card bg-dark p-5 text-on-dark" aria-labelledby="alertes">
      <p class="kicker"><?= e(t('Alertes de preu')) ?></p>
      <h2 id="alertes" class="mt-1 text-xl"><?= e(t(':destination ha baixat', ['destination' => 'Lisboa'])) ?></h2>
      <p class="mt-2 text-sm text-on-dark-soft"><?= e(t('El total ha baixat :amount des de la setmana passada.', ['amount' => '64 €'])) ?></p>
      <a href="#" class="btn-on-dark mt-4"><?= e(t('Veure la proposta')) ?></a>
    </section>
  </aside>

  <div class="space-y-6">
    <div x-data="filterChips" class="flex flex-wrap gap-2" role="group" aria-label="<?= e(t('Filtres de transport')) ?>">
      <?php foreach (['avio' => [t('Avió'), 'plane'], 'tren' => [t('Tren'), 'train'], 'cotxe' => [t('Cotxe'), 'car'], 'autocaravana' => [t('Autocaravana'), 'caravan'], 'lowcost' => [t('Low cost'), 'coin-euro']] as $key => [$label, $ic]): ?>
        <button type="button" class="chip" data-filter="<?= e($key) ?>" aria-pressed="false" x-on:click="toggleChip"><?= icon($ic, 'size-4') ?><?= e($label) ?></button>
      <?php endforeach; ?>
    </div>
    <div class="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
      <?php foreach ($proposals as $p): ?>
        <?= $view->partial('components.proposal-card', ['p' => $p, 'view' => $view]) ?>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<section class="mt-12" aria-labelledby="components">
  <h2 id="components" class="text-3xl"><?= e(t('Components')) ?></h2>
  <div class="mt-5 flex flex-wrap gap-3">
    <button type="button" class="btn-primary"><?= icon('bookmark', 'size-4') ?><?= e(t('Guardar i vigilar')) ?></button>
    <button type="button" class="btn-dark"><?= icon('share', 'size-4') ?><?= e(t('Compartir')) ?></button>
    <button type="button" class="btn-ghost"><?= icon('refresh', 'size-4') ?><?= e(t('Una altra foto')) ?></button>
    <span class="tag"><?= e(t('Cultura · 6+ anys')) ?></span>
    <span class="tag"><?= e(t('Esport · 7+ anys')) ?></span>
    <span class="badge-estimate"><?= e(t('Preu estimat')) ?></span>
  </div>

  <form class="mt-8 grid max-w-xl gap-4" action="#" method="post" novalidate>
    <?= csrf_field() ?>
    <div>
      <label class="field-label" for="origen"><?= e(t('Població de sortida')) ?></label>
      <input class="field-input" id="origen" name="origen" type="text" autocomplete="address-level2" placeholder="<?= e(t('p. ex. Girona')) ?>">
      <p class="field-help"><?= e(t('Per calcular les rutes en cotxe o autocaravana.')) ?></p>
    </div>
    <div>
      <label class="field-label" for="pressupost"><?= e(t('Pressupost màxim per escapada (€)')) ?></label>
      <input class="field-input" id="pressupost" name="pressupost" type="number" inputmode="numeric" min="0" step="10" value="300">
    </div>
  </form>

  <h3 class="mt-10 text-lg font-bold"><?= e(t('Colors')) ?></h3>
  <ul class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-6">
    <?php foreach ($colors as $c): ?>
      <li class="rounded-xl border border-line bg-surface p-2 text-xs">
        <span class="block h-10 rounded-lg border border-line swatch-<?= e($c['var']) ?>" aria-hidden="true"></span>
        <span class="mt-1 block font-semibold"><?= e($c['name']) ?></span>
        <code class="text-ink-soft">--<?= e($c['var']) ?></code>
      </li>
    <?php endforeach; ?>
  </ul>
</section>
