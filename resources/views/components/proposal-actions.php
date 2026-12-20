<?php
/**
 * Botons de guardar i descartar d'una proposta (formularis amb CSRF).
 *
 * @var array{id: int, name: string, status: string} $p
 * @var string $back Camí de tornada
 */
$saved = $p['status'] === 'saved';
?>
<div class="flex items-center gap-1">
  <form method="post" action="/propostes/<?= e($p['id']) ?>/guarda">
    <?= csrf_field() ?>
    <input type="hidden" name="back" value="<?= e($back) ?>">
    <button type="submit" class="btn-ghost w-11 px-0<?= $saved ? ' border-accent-btn text-accent-ink' : '' ?>" aria-pressed="<?= $saved ? 'true' : 'false' ?>"
      aria-label="<?= e(t($saved ? 'Treu de les guardades: :name' : 'Guarda: :name', ['name' => $p['name']])) ?>"><?= icon($saved ? 'bookmark-filled' : 'bookmark', 'size-5') ?></button>
  </form>
  <?php if (!$saved): ?>
    <form method="post" action="/propostes/<?= e($p['id']) ?>/descarta">
      <?= csrf_field() ?>
      <input type="hidden" name="back" value="<?= e($back) ?>">
      <button type="submit" class="btn-ghost w-11 px-0" aria-label="<?= e(t('Descarta: :name', ['name' => $p['name']])) ?>"><?= icon('x', 'size-5') ?></button>
    </form>
  <?php endif; ?>
</div>
