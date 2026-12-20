<?php
/** @var \App\Core\View $view */
/** @var list<array<string, mixed>> $invitations */
/** @var list<array<string, mixed>> $families */
/** @var string $preselect */
$view->extends('admin.layout', ['title' => t('Invitacions')]);
$selFamily = (string) old('family_id', $preselect);
$selRole = (string) old('role', 'family_admin');
$stateLabels = ['pendent' => t('Pendent'), 'caducada' => t('Caducada'), 'acceptada' => t('Acceptada'), 'revocada' => t('Revocada')];
?>
<h1 class="text-4xl"><em><?= e(t('Invitacions')) ?></em></h1>
<p class="mt-2 max-w-2xl text-ink-soft"><?= e(t('La persona convidada rep un enllaç d\'un sol ús (72 hores) i hi tria la seva contrasenya. Si el correu ja té compte, s\'afegeix directament a la família.')) ?></p>

<form method="post" action="/admin/invitacions" class="card mt-6 grid gap-4 p-5 sm:grid-cols-2" novalidate>
  <?= csrf_field() ?>
  <div class="sm:col-span-2">
    <?= $view->partial('components.field', ['name' => 'email', 'label' => t('Correu'), 'type' => 'email', 'required' => true]) ?>
  </div>
  <div>
    <label class="field-label" for="camp-family_id"><?= e(t('Família')) ?></label>
    <select class="field-select" id="camp-family_id" name="family_id"<?= field_error('family_id') ? ' aria-invalid="true" aria-describedby="camp-family_id-error"' : '' ?>>
      <option value=""><?= e(t('Cap (només superadmin)')) ?></option>
      <?php foreach ($families as $f): ?>
        <option value="<?= e($f['id']) ?>"<?= (string) $f['id'] === $selFamily ? ' selected' : '' ?>><?= e($f['name']) ?></option>
      <?php endforeach; ?>
    </select>
    <?php if ($err = field_error('family_id')): ?><p class="field-error" id="camp-family_id-error"><?= e($err) ?></p><?php endif; ?>
  </div>
  <div>
    <label class="field-label" for="camp-role"><?= e(t('Rol a la família')) ?></label>
    <select class="field-select" id="camp-role" name="role">
      <option value="family_admin"<?= $selRole === 'family_admin' ? ' selected' : '' ?>><?= e(t('Administrador/a de la família')) ?></option>
      <option value="member"<?= $selRole === 'member' ? ' selected' : '' ?>><?= e(t('Membre')) ?></option>
    </select>
  </div>
  <div class="check sm:col-span-2">
    <input type="hidden" name="is_superadmin" value="0">
    <input type="checkbox" id="is_superadmin" name="is_superadmin" value="1"<?= old('is_superadmin') === '1' ? ' checked' : '' ?>>
    <label for="is_superadmin"><?= e(t('També superadmin del sistema')) ?></label>
  </div>
  <div class="sm:col-span-2"><button type="submit" class="btn-primary"><?= icon('bell', 'size-4') ?><?= e(t('Envia la invitació')) ?></button></div>
</form>

<div class="table-wrap mt-8">
  <table class="table">
    <thead><tr><th scope="col"><?= e(t('Correu')) ?></th><th scope="col"><?= e(t('Família i rol')) ?></th><th scope="col"><?= e(t('Estat')) ?></th><th scope="col"><?= e(t('Enviada')) ?></th><th scope="col"><span class="sr-only"><?= e(t('Accions')) ?></span></th></tr></thead>
    <tbody>
      <?php foreach ($invitations as $i): ?>
        <tr>
          <td class="font-semibold"><?= e($i['email']) ?></td>
          <td><?= e($i['family_name'] ?? '—') ?><?= $i['role'] ? ' · ' . e($i['role'] === 'family_admin' ? t('administrador/a') : t('membre')) : '' ?><?= (int) $i['is_superadmin'] === 1 ? ' · ' . e(t('superadmin')) : '' ?></td>
          <td><span class="<?= $i['state'] === 'pendent' ? 'pill-ok' : 'pill-off' ?>"><?= e($stateLabels[$i['state']] ?? ucfirst((string) $i['state'])) ?></span></td>
          <td class="whitespace-nowrap text-ink-soft"><?= e(format_datetime((string) $i['created_at'])) ?></td>
          <td>
            <?php if (in_array($i['state'], ['pendent', 'caducada'], true)): ?>
              <div class="flex justify-end gap-2">
                <form method="post" action="/admin/invitacions/<?= e($i['id']) ?>/reenvia"><?= csrf_field() ?><button class="btn-ghost"><?= e(t('Reenvia')) ?></button></form>
                <?php if ($i['state'] === 'pendent'): ?>
                  <form method="post" action="/admin/invitacions/<?= e($i['id']) ?>/revoca"><?= csrf_field() ?><button class="btn-ghost"><?= e(t('Revoca')) ?></button></form>
                <?php endif; ?>
              </div>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if ($invitations === []): ?><tr><td colspan="5" class="text-ink-soft"><?= e(t('Encara no s\'ha enviat cap invitació.')) ?></td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
