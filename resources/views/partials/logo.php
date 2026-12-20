<?php
/** Logotip: brúixola i «Viatges». $size: 'md' (capçalera) o 'lg' (pàgines d'accés). */
$large = ($size ?? 'md') === 'lg';
?>
<a href="/" class="<?= e($class ?? '') ?> flex min-h-11 items-center gap-2 font-display <?= $large ? 'text-2xl' : 'text-xl' ?> font-semibold text-ink no-underline">
  <?= icon('compass', $large ? 'size-8 shrink-0 text-blue' : 'size-6 shrink-0 text-blue') ?>
  Viatges
</a>
