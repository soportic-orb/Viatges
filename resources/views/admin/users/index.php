<?php
/** @var \App\Core\View $view */
/** @var list<array<string, mixed>> $users */
$view->extends('admin.layout', ['title' => 'Usuaris']);
?>
<div class="flex flex-wrap items-end justify-between gap-4">
  <h1 class="text-4xl"><em>Usuaris</em></h1>
  <a href="/admin/invitacions" class="btn-primary"><?= icon('bell', 'size-4') ?>Convida un usuari</a>
</div>
<div class="table-wrap mt-6">
  <table class="table">
    <thead><tr><th scope="col">Nom</th><th scope="col">Correu</th><th scope="col">Famílies</th><th scope="col">Estat</th><th scope="col">Últim accés</th></tr></thead>
    <tbody>
      <?php foreach ($users as $u): ?>
        <tr>
          <td class="font-semibold"><a href="/admin/usuaris/<?= e($u['id']) ?>"><?= e($u['name']) ?></a><?php if ((int) $u['is_superadmin'] === 1): ?> <span class="tag">Superadmin</span><?php endif; ?></td>
          <td><?= e($u['email']) ?></td>
          <td class="text-ink-soft"><?= e($u['families'] ?? '—') ?></td>
          <td><?= (int) $u['is_active'] === 1 ? '<span class="pill-ok">Actiu</span>' : '<span class="pill-off">Desactivat</span>' ?></td>
          <td class="whitespace-nowrap text-ink-soft"><?= e(format_datetime($u['last_login_at'] ?? null) ?: 'mai') ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
