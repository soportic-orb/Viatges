<?php
/** @var \App\Core\View $view */
/** @var list<array<string, mixed>> $users */
$view->extends('admin.layout', ['title' => t('Usuaris')]);
?>
<div class="flex flex-wrap items-end justify-between gap-4">
  <h1 class="text-4xl"><em><?= e(t('Usuaris')) ?></em></h1>
  <a href="/admin/invitacions" class="btn-primary"><?= icon('bell', 'size-4') ?><?= e(t('Convida un usuari')) ?></a>
</div>
<div class="table-wrap mt-6">
  <table class="table">
    <thead><tr><th scope="col"><?= e(t('Nom')) ?></th><th scope="col"><?= e(t('Correu')) ?></th><th scope="col"><?= e(t('Famílies')) ?></th><th scope="col"><?= e(t('Estat')) ?></th><th scope="col"><?= e(t('Últim accés')) ?></th></tr></thead>
    <tbody>
      <?php foreach ($users as $u): ?>
        <tr>
          <td class="font-semibold"><a href="/admin/usuaris/<?= e($u['id']) ?>"><?= e($u['name']) ?></a><?php if ((int) $u['is_superadmin'] === 1): ?> <span class="tag"><?= e(t('Superadmin')) ?></span><?php endif; ?></td>
          <td><?= e($u['email']) ?></td>
          <td class="text-ink-soft"><?= e($u['families'] ?? '—') ?></td>
          <td><?= (int) $u['is_active'] === 1 ? '<span class="pill-ok">' . e(t('Actiu')) . '</span>' : '<span class="pill-off">' . e(t('Desactivat')) . '</span>' ?></td>
          <td class="whitespace-nowrap text-ink-soft"><?= e(format_datetime($u['last_login_at'] ?? null) ?: t('mai')) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
