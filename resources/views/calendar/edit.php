<?php
/** @var \App\Core\View $view */
/** @var array<string, mixed> $window */
$view->extends('layouts.app', ['title' => 'Edita la finestra']);
?>
<a href="/calendari" class="inline-flex min-h-11 items-center text-sm">&larr; Torna al calendari</a>
<h1 class="mt-2 text-4xl">Edita la <em>finestra</em></h1>
<form method="post" action="/calendari/<?= e($window['id']) ?>" class="mt-6 grid max-w-2xl gap-5" novalidate>
  <?= csrf_field() ?>
  <?= $view->partial('calendar.window-fields', ['window' => $window, 'kinds' => $kinds, 'tripTypes' => $tripTypes, 'modes' => $modes]) ?>
  <div class="flex flex-wrap gap-3">
    <button type="submit" class="btn-primary">Desa</button>
    <a href="/calendari" class="btn-ghost">Cancel·la</a>
  </div>
</form>
<form method="post" action="/calendari/<?= e($window['id']) ?>/esborra" class="mt-10" x-data="confirmSubmit" data-message="Segur que vols esborrar aquesta finestra?" x-on:submit="confirm">
  <?= csrf_field() ?>
  <button type="submit" class="btn-ghost text-danger"><?= icon('trash', 'size-4') ?>Esborra la finestra</button>
</form>
