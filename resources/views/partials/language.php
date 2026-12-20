<?php
/**
 * Selector d'idioma: dos botons (CA / ES) que envien el formulari a /idioma i tornen a la pàgina actual.
 *
 * @var string|null $class Classes del formulari
 */
use App\Core\Lang;

$current = Lang::locale();
$back = $_SERVER['REQUEST_URI'] ?? '/';
?>
<form method="post" action="/idioma" class="<?= e($class ?? 'flex') ?>" aria-label="<?= e(t('Idioma')) ?>">
  <?= csrf_field() ?>
  <input type="hidden" name="back" value="<?= e($back) ?>">
  <div class="flex rounded-full border border-line p-0.5" role="group" aria-label="<?= e(t('Idioma')) ?>">
    <?php foreach (Lang::NAMES as $code => $name): ?>
      <button type="submit" name="locale" value="<?= e($code) ?>" lang="<?= e($code) ?>"
        class="min-h-10 min-w-11 rounded-full px-2 text-sm font-semibold <?= $code === $current ? 'bg-accent-btn text-white' : 'text-ink hover:bg-surface-alt' ?>"
        aria-pressed="<?= $code === $current ? 'true' : 'false' ?>" aria-label="<?= e($name) ?>"><?= e(strtoupper($code)) ?></button>
    <?php endforeach; ?>
  </div>
</form>
