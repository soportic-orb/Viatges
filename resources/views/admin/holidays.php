<?php
/** @var \App\Core\View $view */
/** @var int $year */
/** @var list<int> $years */
/** @var list<array<string, mixed>> $holidays */
/** @var string $region */
/** @var array<string, string> $regions */
$view->extends('admin.layout', ['title' => t('Festius')]);
$regionName = $regions[$region] ?? $region;
?>
<h1 class="text-4xl"><?= th('Festius de :em', ['em' => '<em>' . e($regionName) . '</em>']) ?></h1>
<p class="mt-2 max-w-2xl text-ink-soft"><?= e(t('Festes laborals generals de cada comunitat autònoma (les nacionals i les pròpies). S\'usen per allargar els caps de setmana al calendari de les famílies d\'aquella comunitat. Quan el BOE publiqui la relació de festes d\'un any nou (cap a l\'octubre), afegiu-ne els festius aquí.')) ?></p>

<form method="get" action="/admin/festius" class="mt-6 flex flex-wrap items-end gap-3">
  <div class="min-w-60">
    <?= $view->partial('components.select', ['name' => 'comunitat', 'label' => t('Comunitat autònoma'), 'options' => $regions, 'value' => $region]) ?>
  </div>
  <input type="hidden" name="any" value="<?= e($year) ?>">
  <button type="submit" class="btn-ghost"><?= e(t('Mostra')) ?></button>
</form>

<nav aria-label="<?= e(t('Any')) ?>" class="mt-6 flex flex-wrap gap-2">
  <?php foreach ($years as $y): ?>
    <a href="/admin/festius?<?= e(http_build_query(['comunitat' => $region, 'any' => $y])) ?>" class="chip no-underline"<?= $y === $year ? ' aria-current="page" aria-pressed="true"' : '' ?>><?= e($y) ?></a>
  <?php endforeach; ?>
</nav>

<div class="table-wrap mt-6">
  <table class="table">
    <caption class="sr-only"><?= e(t('Festius de :year', ['year' => $year])) ?></caption>
    <thead><tr><th scope="col"><?= e(t('Data')) ?></th><th scope="col"><?= e(t('Festiu')) ?></th><th scope="col"><span class="sr-only"><?= e(t('Accions')) ?></span></th></tr></thead>
    <tbody>
      <?php if ($holidays === []): ?>
        <tr><td colspan="3" class="text-ink-soft"><?= e(t('No hi ha festius carregats per a :year.', ['year' => $year])) ?></td></tr>
      <?php endif; ?>
      <?php foreach ($holidays as $h): ?>
        <tr>
          <td class="whitespace-nowrap"><?= e(format_date((string) $h['date'])) ?></td>
          <td><?= e($h['name']) ?></td>
          <td class="text-right">
            <form method="post" action="/admin/festius/<?= e($h['id']) ?>/esborra" x-data="confirmSubmit" data-message="<?= e(t('Segur que vols esborrar :name?', ['name' => $h['name']])) ?>" x-on:submit="confirm">
              <?= csrf_field() ?>
              <button type="submit" class="btn-ghost w-11 px-0" aria-label="<?= e(t('Esborra :name', ['name' => $h['name']])) ?>"><?= icon('trash', 'size-4') ?></button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<form method="post" action="/admin/festius" class="panel mt-8 grid max-w-2xl gap-4 sm:grid-cols-2" novalidate>
  <?= csrf_field() ?>
  <input type="hidden" name="region" value="<?= e($region) ?>">
  <h2 class="text-xl sm:col-span-2"><?= e(t('Afegeix un festiu (:region)', ['region' => $regionName])) ?></h2>
  <?= $view->partial('components.field', ['name' => 'date', 'label' => t('Data'), 'type' => 'date', 'required' => true]) ?>
  <?= $view->partial('components.field', ['name' => 'name', 'label' => t('Nom'), 'required' => true]) ?>
  <div class="sm:col-span-2"><button type="submit" class="btn-primary"><?= icon('plus', 'size-4') ?><?= e(t('Afegeix')) ?></button></div>
</form>
