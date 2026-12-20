<?php
/** @var \App\Core\View $view */
/** @var list<array<string, mixed>> $families */
$view->extends('admin.layout', ['title' => t('Famílies')]);
?>
<div class="flex flex-wrap items-end justify-between gap-4">
  <h1 class="text-4xl"><em><?= e(t('Famílies')) ?></em></h1>
  <a href="/admin/families/nova" class="btn-primary"><?= icon('users', 'size-4') ?><?= e(t('Nova família')) ?></a>
</div>
<div class="table-wrap mt-6">
  <table class="table">
    <thead><tr><th scope="col"><?= e(t('Nom')) ?></th><th scope="col"><?= e(t('Membres amb compte')) ?></th><th scope="col"><?= e(t('Estat')) ?></th><th scope="col"><span class="sr-only"><?= e(t('Accions')) ?></span></th></tr></thead>
    <tbody>
      <?php foreach ($families as $f): ?>
        <tr>
          <td class="font-semibold"><a href="/admin/families/<?= e($f['id']) ?>"><?= e($f['name']) ?></a></td>
          <td><?= e($f['members']) ?></td>
          <td><?= (int) $f['is_active'] === 1 ? '<span class="pill-ok">' . e(t('Activa')) . '</span>' : '<span class="pill-off">' . e(t('Desactivada')) . '</span>' ?></td>
          <td class="text-right"><a href="/admin/families/<?= e($f['id']) ?>/edita" class="btn-ghost"><?= e(t('Edita')) ?></a></td>
        </tr>
      <?php endforeach; ?>
      <?php if ($families === []): ?><tr><td colspan="4" class="text-ink-soft"><?= e(t('Encara no hi ha cap família.')) ?></td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
