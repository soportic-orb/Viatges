<?php
/** @var \App\Core\View $view */
/** @var string|null $title */
$view->extends('layouts.app', ['title' => $title ?? 'Administració']);
$path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
$items = [
    ['/admin', 'Resum', 'home'],
    ['/admin/families', 'Famílies', 'users'],
    ['/admin/usuaris', 'Usuaris', 'user'],
    ['/admin/invitacions', 'Invitacions', 'bell'],
    ['/admin/festius', 'Festius', 'calendar'],
    ['/admin/consum', 'Consum i quotes', 'coin-euro'],
    ['/admin/actualitzacions', 'Actualitzacions', 'refresh'],
    ['/admin/registre', 'Registre', 'clock'],
];
?>
<div class="grid grid-cols-[minmax(0,1fr)] gap-8 lg:grid-cols-[220px_minmax(0,1fr)]">
  <nav aria-label="Administració" class="min-w-0 lg:sticky lg:top-6 lg:self-start">
    <p class="kicker mb-2">Administració</p>
    <ul class="flex gap-1 overflow-x-auto lg:flex-col">
      <?php foreach ($items as [$href, $label, $ic]):
          $active = $href === '/admin' ? rtrim($path, '/') === '/admin' : str_starts_with($path, $href); ?>
        <li>
          <a href="<?= e($href) ?>" class="flex min-h-11 items-center gap-2 whitespace-nowrap rounded-full px-4 text-sm font-semibold no-underline <?= $active ? 'bg-brand text-white' : 'text-ink hover:bg-surface-alt' ?>"<?= $active ? ' aria-current="page"' : '' ?>>
            <?= icon($ic, 'size-4') ?><?= e($label) ?>
          </a>
        </li>
      <?php endforeach; ?>
    </ul>
  </nav>
  <div class="min-w-0"><?= $view->section('content') ?></div>
</div>
