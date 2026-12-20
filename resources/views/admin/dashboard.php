<?php
/** @var \App\Core\View $view */
/** @var array<string, int> $stats */
/** @var array{ok: bool, version: string, checks: array<string, array{ok: bool, detail: string}>, warnings: list<string>} $health */
$view->extends('admin.layout', ['title' => t('Administració')]);
$cards = [['families', t('Famílies actives'), '/admin/families'], ['users', t('Usuaris actius'), '/admin/usuaris'], ['invitations', t('Invitacions pendents'), '/admin/invitacions'], ['jobs', t('Feines en cua'), '/admin/actualitzacions']];
?>
<h1 class="text-4xl"><?= th('Resum del :em', ['em' => '<em>' . e(t('sistema')) . '</em>']) ?></h1>
<ul class="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
  <?php foreach ($cards as [$key, $label, $href]): ?>
    <li><a href="<?= e($href) ?>" class="card block p-5 text-ink no-underline hover:bg-surface-alt">
      <p class="text-sm text-ink-soft"><?= e($label) ?></p>
      <p class="mt-1 font-display text-3xl font-semibold"><?= e($stats[$key]) ?></p>
    </a></li>
  <?php endforeach; ?>
</ul>
<section class="mt-10" aria-labelledby="salut">
  <?php $checkNames = ['php' => 'PHP', 'extensions' => t('Extensions'), 'database' => t('Base de dades'), 'migrations' => t('Migracions'),
      'storage' => t('Emmagatzematge'), 'assets' => t('Recursos'), 'dependencies' => t('Dependències')]; ?>
  <h2 id="salut" class="text-2xl"><?= e(t('Estat · versió :version', ['version' => $health['version']])) ?></h2>
  <ul class="mt-4 grid gap-2 sm:grid-cols-2">
    <?php foreach ($health['checks'] as $name => $check): ?>
      <li class="flex items-center gap-3 rounded-2xl border border-line bg-surface px-4 py-3">
        <span class="<?= $check['ok'] ? 'text-accent-ink' : 'text-danger' ?>"><?= icon($check['ok'] ? 'check' : 'alert-triangle', 'size-5', $check['ok'] ? t('Correcte') : t('Error')) ?></span>
        <span class="font-semibold"><?= e($checkNames[$name] ?? $name) ?></span>
        <span class="text-sm text-ink-soft"><?= e($check['detail']) ?></span>
      </li>
    <?php endforeach; ?>
  </ul>
  <?php foreach ($health['warnings'] as $w): ?>
    <p class="mt-3 flex gap-2 text-sm text-ink-soft"><?= icon('info-circle', 'size-4 shrink-0') ?><?= e($w) ?></p>
  <?php endforeach; ?>
</section>
