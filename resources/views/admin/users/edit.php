<?php
/** @var \App\Core\View $view */
/** @var array<string, mixed> $user */
/** @var list<array<string, mixed>> $memberships */
$view->extends('admin.layout', ['title' => $user['name']]);
$isSelf = (int) $user['id'] === \App\Core\Auth::id();
?>
<p class="kicker"><?= e(t('Usuari')) ?></p>
<h1 class="mt-1 text-4xl"><?= e($user['name']) ?></h1>
<p class="mt-1 text-ink-soft"><?= e($user['email']) ?></p>
<form method="post" action="/admin/usuaris/<?= e($user['id']) ?>" class="mt-6 grid max-w-xl gap-4" novalidate>
  <?= csrf_field() ?>
  <?= $view->partial('components.field', ['name' => 'name', 'label' => t('Nom'), 'required' => true, 'value' => old('name', $user['name'])]) ?>
  <div>
    <div class="check">
      <input type="hidden" name="is_active" value="0">
      <input type="checkbox" id="is_active" name="is_active" value="1"<?= (int) $user['is_active'] === 1 ? ' checked' : '' ?><?= $isSelf ? ' disabled' : '' ?>>
      <label for="is_active"><?= e(t('Compte actiu')) ?></label>
      <?php if ($isSelf): ?><input type="hidden" name="is_active" value="1"><?php endif; ?>
    </div>
    <?php if ($err = field_error('is_active')): ?><p class="field-error"><?= e($err) ?></p><?php endif; ?>
  </div>
  <div>
    <div class="check">
      <input type="hidden" name="is_superadmin" value="0">
      <input type="checkbox" id="is_superadmin" name="is_superadmin" value="1"<?= (int) $user['is_superadmin'] === 1 ? ' checked' : '' ?><?= $isSelf ? ' disabled' : '' ?>>
      <label for="is_superadmin"><?= e(t('Superadmin')) ?> <span class="text-ink-soft"><?= e(t('(accés a aquest panell)')) ?></span></label>
      <?php if ($isSelf): ?><input type="hidden" name="is_superadmin" value="1"><?php endif; ?>
    </div>
    <?php if ($err = field_error('is_superadmin')): ?><p class="field-error"><?= e($err) ?></p><?php endif; ?>
  </div>
  <p class="text-sm text-ink-soft"><?= e(t('Les contrasenyes no es poden veure ni canviar des d\'aquí: l\'usuari les canvia amb «Has oblidat la contrasenya?».')) ?></p>
  <div><button type="submit" class="btn-primary"><?= e(t('Desa')) ?></button></div>
</form>
<section class="mt-10" aria-labelledby="families">
  <h2 id="families" class="text-2xl"><?= e(t('Famílies')) ?></h2>
  <ul class="mt-4 grid gap-2">
    <?php foreach ($memberships as $m): ?>
      <li class="flex items-center justify-between gap-3 rounded-2xl border border-line bg-surface px-4 py-3">
        <a href="/admin/families/<?= e($m['id']) ?>" class="font-semibold"><?= e($m['name']) ?></a>
        <span class="tag"><?= e($m['role'] === 'family_admin' ? t('Administrador/a') : t('Membre')) ?></span>
      </li>
    <?php endforeach; ?>
    <?php if ($memberships === []): ?><li class="text-ink-soft"><?= e(t('No pertany a cap família.')) ?></li><?php endif; ?>
  </ul>
  <p class="mt-3 text-sm text-ink-soft"><?= th('Per afegir-lo a una família, convida el seu correu des de la pàgina :link: com que ja té compte, s\'hi afegirà directament.', ['link' => '<a href="/admin/invitacions">' . e(t('Invitacions')) . '</a>']) ?></p>
</section>
