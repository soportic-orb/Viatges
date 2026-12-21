<?php
/** @var \App\Core\View $view */
/** @var array<string, mixed> $data */
/** @var array{trip: int, getaway: int, activity: int} $counts */
/** @var list<string> $visible */
/** @var string $zone */
/** @var string $regionKey Zona «tota la comunitat» de la família */
/** @var string $regionName */
$view->extends('layouts.app', ['title' => t('Mapa')]);
$view->start('head');
echo $view->partial('partials.map-assets');
$view->end();
$filters = [
    'trip' => [t('Viatges'), 'plane'],
    'getaway' => [t('Escapades'), 'tent'],
    'activity' => [t('Activitats'), 'ticket'],
];
?>
<p class="kicker"><?= e(t('Mapa')) ?></p>
<h1 class="mt-2 text-4xl"><?= e(t('Tot el que teniu en marxa, en un mapa')) ?></h1>
<p class="mt-2 max-w-2xl text-ink-soft"><?= e(t('Viatges i escapades proposats i activitats per als petits. Toqueu una marca per veure les dates, el preu i l\'enllaç a la fitxa.')) ?></p>

<div class="mt-6" data-map-scope>
  <fieldset class="flex flex-wrap items-center gap-2">
    <legend class="sr-only"><?= e(t('Què es mostra al mapa')) ?></legend>
    <?php foreach ($filters as $type => [$label, $ic]): ?>
      <label class="chip cursor-pointer has-checked:border-brand has-checked:bg-brand has-checked:text-white">
        <input type="checkbox" class="sr-only" data-map-filter="<?= e($type) ?>" <?= in_array($type, $visible, true) ? 'checked' : '' ?>>
        <span class="map-pin map-pin--<?= e($type) ?> size-6 border"><?= icon($ic, 'size-3') ?></span>
        <?= e($label) ?> <span class="text-xs opacity-80">(<?= e($counts[$type]) ?>)</span>
      </label>
    <?php endforeach; ?>
    <?php if (in_array('activity', $visible, true) && $zone !== $regionKey): ?>
      <a class="btn-ghost text-sm" href="/mapa?tipus=activitats"><?= e(t('Activitats de tota la comunitat (:region)', ['region' => $regionName])) ?></a>
    <?php endif; ?>
  </fieldset>
  <div class="mt-4">
    <?= $view->partial('components.map', ['id' => 'mapa-general', 'label' => t('Mapa de viatges, escapades i activitats'), 'data' => $data]) ?>
  </div>
</div>
<p class="mt-4 text-sm text-ink-soft"><?= e(t('Al mapa surten les activitats preferides i les més properes a casa; la llista completa és a Activitats.')) ?></p>
