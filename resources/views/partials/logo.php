<?php
/** Logotip: brúixola, «Viatges» i, a sota, «en família». $size: 'md' (capçalera) o 'lg' (pàgines d'accés). */
$large = ($size ?? 'md') === 'lg';
?>
<a href="/" class="<?= e($class ?? '') ?> flex min-h-11 items-center gap-2 text-ink no-underline">
  <?= icon('compass', $large ? 'size-9 shrink-0 text-blue' : 'size-7 shrink-0 text-blue') ?>
  <span class="flex flex-col leading-none">
    <span class="font-display <?= $large ? 'text-2xl' : 'text-xl' ?> font-semibold">Viatges</span>
    <span class="mt-0.5 <?= $large ? 'text-sm' : 'text-xs' ?> font-medium text-ink-soft"><?= e(t('en família')) ?></span>
  </span>
</a>
