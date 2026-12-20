<?php
/** @var \App\Core\View $view */
/** @var array<string, mixed>|null $family */
$view->extends('admin.layout', ['title' => $family ? 'Edita la família' : 'Nova família']);
$action = $family ? '/admin/families/' . $family['id'] : '/admin/families';
$active = $family ? (int) $family['is_active'] === 1 : true;
?>
<h1 class="text-4xl"><?= $family ? 'Edita <em>' . e($family['name']) . '</em>' : 'Nova <em>família</em>' ?></h1>
<form method="post" action="<?= e($action) ?>" class="mt-6 grid max-w-xl gap-4" novalidate>
  <?= csrf_field() ?>
  <?= $view->partial('components.field', ['name' => 'name', 'label' => 'Nom de la família', 'required' => true, 'value' => old('name', $family['name'] ?? '')]) ?>
  <?= $view->partial('components.field', ['name' => 'share_display_name', 'label' => 'Nom visible en compartir viatges (opcional)', 'value' => old('share_display_name', $family['share_display_name'] ?? ''), 'help' => 'És l\'únic que veuran les altres famílies quan compartiu un viatge. Si el deixeu buit, es mostrarà el nom de la família.']) ?>
  <?php if ($family): ?>
    <div class="check">
      <input type="hidden" name="is_active" value="0">
      <input type="checkbox" id="is_active" name="is_active" value="1"<?= $active ? ' checked' : '' ?>>
      <label for="is_active">Família activa <span class="text-ink-soft">(si la desactives, els membres no hi podran accedir)</span></label>
    </div>
  <?php else: ?>
    <input type="hidden" name="is_active" value="1">
  <?php endif; ?>
  <div class="flex gap-3">
    <button type="submit" class="btn-primary">Desa</button>
    <a href="<?= e($family ? '/admin/families/' . $family['id'] : '/admin/families') ?>" class="btn-ghost">Cancel·la</a>
  </div>
</form>
