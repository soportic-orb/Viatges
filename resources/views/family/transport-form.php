<?php
/** @var \App\Core\View $view */
/** @var array<string, mixed>|null $profile */
/** @var array<string, string> $kinds */
/** @var array<string, string> $fuels */
$view->extends('layouts.app', ['title' => $profile ? 'Edita el vehicle' : 'Nou vehicle']);
$action = $profile ? '/familia/transport/' . $profile['id'] : '/familia/transport';
$kind = (string) old('kind', $profile['kind'] ?? 'car');
$num = static fn ($v): string => $v === null || $v === '' ? '' : str_replace('.', ',', (string) (float) $v);
$avoid = (string) old('avoid_tolls', isset($profile['avoid_tolls']) ? (string) $profile['avoid_tolls'] : '0') === '1';
?>
<a href="/familia" class="inline-flex min-h-11 items-center text-sm">&larr; Torna a la família</a>
<h1 class="mt-2 text-4xl"><?= $profile ? 'Edita <em>' . e($profile['name']) . '</em>' : 'Nou <em>vehicle</em>' ?></h1>
<form method="post" action="<?= e($action) ?>" class="mt-6 grid max-w-xl gap-5" novalidate x-data="kindSwitch" data-initial="<?= e($kind) ?>">
  <?= csrf_field() ?>
  <fieldset class="fieldset">
    <legend class="field-label">Tipus</legend>
    <div class="flex flex-wrap gap-x-6">
      <?php foreach ($kinds as $k => $label): ?>
        <div class="check"><input type="radio" id="kind-<?= e($k) ?>" name="kind" value="<?= e($k) ?>"<?= $kind === $k ? ' checked' : '' ?> x-on:change="setKind"><label for="kind-<?= e($k) ?>"><?= e($label) ?></label></div>
      <?php endforeach; ?>
    </div>
  </fieldset>
  <?= $view->partial('components.field', ['name' => 'name', 'label' => 'Nom', 'required' => true, 'value' => old('name', $profile['name'] ?? ''), 'help' => 'Per exemple, «Cotxe familiar».']) ?>
  <div class="grid gap-4 sm:grid-cols-2">
    <?= $view->partial('components.field', ['name' => 'consumption_l_100km', 'label' => 'Consum (l/100 km)', 'required' => true, 'value' => old('consumption_l_100km', $num($profile['consumption_l_100km'] ?? null)), 'help' => 'Mitjana real, per exemple 6,5.']) ?>
    <?= $view->partial('components.select', ['name' => 'fuel_type', 'label' => 'Combustible', 'options' => $fuels, 'value' => old('fuel_type', $profile['fuel_type'] ?? 'diesel')]) ?>
  </div>
  <div class="grid gap-4 sm:grid-cols-2" x-show="isCampervan">
    <?= $view->partial('components.field', ['name' => 'max_km_day', 'label' => 'Quilòmetres màxims per dia', 'value' => old('max_km_day', (string) ($profile['max_km_day'] ?? '')), 'help' => 'Opcional. Les rutes es parteixen en etapes.']) ?>
    <?= $view->partial('components.field', ['name' => 'height_m', 'label' => 'Alçada (m)', 'value' => old('height_m', $num($profile['height_m'] ?? null)), 'help' => 'Opcional. Per evitar túnels i ponts baixos.']) ?>
  </div>
  <div class="check">
    <input type="hidden" name="avoid_tolls" value="0">
    <input type="checkbox" id="avoid_tolls" name="avoid_tolls" value="1"<?= $avoid ? ' checked' : '' ?>>
    <label for="avoid_tolls">Evita els peatges</label>
  </div>
  <div class="flex flex-wrap gap-3">
    <button type="submit" class="btn-primary">Desa</button>
    <a href="/familia" class="btn-ghost">Cancel·la</a>
  </div>
</form>
<?php if ($profile): ?>
  <form method="post" action="/familia/transport/<?= e($profile['id']) ?>/esborra" class="mt-10" x-data="confirmSubmit" data-message="Segur que vols esborrar <?= e($profile['name']) ?>?" x-on:submit="confirm">
    <?= csrf_field() ?>
    <button type="submit" class="btn-ghost text-danger"><?= icon('trash', 'size-4') ?>Esborra el vehicle</button>
  </form>
<?php endif; ?>
