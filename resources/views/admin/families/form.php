<?php
/** @var \App\Core\View $view */
/** @var array<string, mixed>|null $family */
$view->extends('admin.layout', ['title' => $family ? t('Edita la família') : t('Nova família')]);
$action = $family ? '/admin/families/' . $family['id'] : '/admin/families';
$active = $family ? (int) $family['is_active'] === 1 : true;
?>
<h1 class="text-4xl"><?= $family ? th('Edita :name', ['name' => '<em>' . e($family['name']) . '</em>']) : th('Nova :em', ['em' => '<em>' . e(t('família')) . '</em>']) ?></h1>
<form method="post" action="<?= e($action) ?>" class="mt-6 grid max-w-xl gap-4" novalidate>
  <?= csrf_field() ?>
  <?= $view->partial('components.field', ['name' => 'name', 'label' => t('Nom de la família'), 'required' => true, 'value' => old('name', $family['name'] ?? '')]) ?>
  <?= $view->partial('components.field', ['name' => 'share_display_name', 'label' => t('Nom visible en compartir viatges (opcional)'), 'value' => old('share_display_name', $family['share_display_name'] ?? ''), 'help' => t('És l\'únic que veuran les altres famílies quan compartiu un viatge. Si el deixeu buit, es mostrarà el nom de la família.')]) ?>
  <?php if ($family): ?>
    <div class="check">
      <input type="hidden" name="is_active" value="0">
      <input type="checkbox" id="is_active" name="is_active" value="1"<?= $active ? ' checked' : '' ?>>
      <label for="is_active"><?= e(t('Família activa')) ?> <span class="text-ink-soft"><?= e(t('(si la desactives, els membres no hi podran accedir)')) ?></span></label>
    </div>
  <?php else: ?>
    <input type="hidden" name="is_active" value="1">
  <?php endif; ?>
  <div class="flex gap-3">
    <button type="submit" class="btn-primary"><?= e(t('Desa')) ?></button>
    <a href="<?= e($family ? '/admin/families/' . $family['id'] : '/admin/families') ?>" class="btn-ghost"><?= e(t('Cancel·la')) ?></a>
  </div>
</form>
