<?php
/** @var \App\Core\View $view */
/** @var array<string, mixed>|null $traveler */
/** @var array<int, string> $members */
/** @var array<int, int> $years */
$view->extends('layouts.app', ['title' => $traveler ? 'Edita el viatger' : 'Nou viatger']);
$action = $traveler ? '/familia/viatgers/' . $traveler['id'] : '/familia/viatgers';
$kind = (string) old('kind', $traveler['kind'] ?? 'child');
$months = array_combine(range(1, 12), ['gener', 'febrer', 'març', 'abril', 'maig', 'juny', 'juliol', 'agost', 'setembre', 'octubre', 'novembre', 'desembre']);
?>
<a href="/familia" class="inline-flex min-h-11 items-center text-sm">&larr; Torna a la família</a>
<h1 class="mt-2 text-4xl"><?= $traveler ? 'Edita <em>' . e($traveler['display_name']) . '</em>' : 'Nou <em>viatger</em>' ?></h1>
<form method="post" action="<?= e($action) ?>" class="mt-6 grid max-w-xl gap-5" novalidate x-data="kindSwitch" data-initial="<?= e($kind) ?>">
  <?= csrf_field() ?>
  <fieldset class="fieldset">
    <legend class="field-label">Tipus</legend>
    <div class="flex flex-wrap gap-x-6">
      <div class="check"><input type="radio" id="kind-child" name="kind" value="child"<?= $kind === 'child' ? ' checked' : '' ?> x-on:change="setKind"><label for="kind-child">Infant</label></div>
      <div class="check"><input type="radio" id="kind-adult" name="kind" value="adult"<?= $kind === 'adult' ? ' checked' : '' ?> x-on:change="setKind"><label for="kind-adult">Adult</label></div>
    </div>
    <?php if ($err = field_error('kind')): ?><p class="field-error"><?= e($err) ?></p><?php endif; ?>
  </fieldset>

  <?= $view->partial('components.field', ['name' => 'display_name', 'label' => 'Nom o àlies', 'required' => true, 'value' => old('display_name', $traveler['display_name'] ?? ''), 'help' => 'Només el veu la vostra família. Pot ser un àlies; mai s\'envia a cap servei extern.']) ?>

  <div class="grid gap-4 sm:grid-cols-2" x-show="isChild">
    <?= $view->partial('components.select', ['name' => 'birth_month', 'label' => 'Mes de naixement', 'options' => $months, 'empty' => 'Tria el mes', 'value' => old('birth_month', $traveler['birth_month'] ?? '')]) ?>
    <?= $view->partial('components.select', ['name' => 'birth_year', 'label' => 'Any de naixement', 'options' => $years, 'empty' => 'Tria l\'any', 'value' => old('birth_year', $traveler['birth_year'] ?? '')]) ?>
    <p class="field-help sm:col-span-2">Dels infants només desem el mes i l'any de naixement, per calcular l'edat a la data de cada viatge.</p>
  </div>

  <div x-show="isAdult">
    <?php if ($members !== []): ?>
      <?= $view->partial('components.select', ['name' => 'user_id', 'label' => 'Compte vinculat (opcional)', 'options' => $members, 'empty' => 'Sense compte', 'value' => old('user_id', $traveler['user_id'] ?? ''), 'help' => 'Vincula l\'adult amb un membre de la família que tingui compte.']) ?>
    <?php else: ?>
      <p class="field-help">No hi ha cap membre amb compte per vincular.</p>
    <?php endif; ?>
  </div>

  <div class="flex flex-wrap gap-3">
    <button type="submit" class="btn-primary">Desa</button>
    <a href="/familia" class="btn-ghost">Cancel·la</a>
  </div>
</form>
<?php if ($traveler): ?>
  <form method="post" action="/familia/viatgers/<?= e($traveler['id']) ?>/esborra" class="mt-10" x-data="confirmSubmit" data-message="Segur que vols esborrar <?= e($traveler['display_name']) ?>?" x-on:submit="confirm">
    <?= csrf_field() ?>
    <button type="submit" class="btn-ghost text-danger"><?= icon('trash', 'size-4') ?>Esborra el viatger</button>
  </form>
<?php endif; ?>
