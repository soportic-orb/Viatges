<?php
/** @var \App\Core\View $view */
/** @var int $year */
/** @var list<int> $years */
/** @var list<array<string, mixed>> $holidays */
$view->extends('admin.layout', ['title' => t('Festius')]);
?>
<h1 class="text-4xl"><?= th('Festius de :em', ['em' => '<em>' . e(t('Catalunya')) . '</em>']) ?></h1>
<p class="mt-2 max-w-2xl text-ink-soft"><?= e(t('Festes laborals generals. S\'usen per allargar els caps de setmana al calendari de les famílies. Quan la Generalitat publiqui el calendari d\'un any nou al DOGC, afegiu-ne els festius aquí.')) ?></p>

<nav aria-label="<?= e(t('Any')) ?>" class="mt-6 flex flex-wrap gap-2">
  <?php foreach ($years as $y): ?>
    <a href="/admin/festius?any=<?= e($y) ?>" class="chip no-underline"<?= $y === $year ? ' aria-current="page" aria-pressed="true"' : '' ?>><?= e($y) ?></a>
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
  <h2 class="text-xl sm:col-span-2"><?= e(t('Afegeix un festiu')) ?></h2>
  <?= $view->partial('components.field', ['name' => 'date', 'label' => t('Data'), 'type' => 'date', 'required' => true]) ?>
  <?= $view->partial('components.field', ['name' => 'name', 'label' => t('Nom'), 'required' => true]) ?>
  <div class="sm:col-span-2"><button type="submit" class="btn-primary"><?= icon('plus', 'size-4') ?><?= e(t('Afegeix')) ?></button></div>
</form>
