<?php
/** @var \App\Core\View $view */
/** @var string|null $title */
?>
<!DOCTYPE html>
<html lang="<?= e(\App\Core\Lang::locale()) ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e(isset($title) ? $title . ' · Viatges' : 'Viatges') ?></title>
  <meta name="robots" content="noindex, nofollow">
  <link rel="preload" href="/assets/fonts/plus-jakarta-sans-latin-400-normal.woff2" as="font" type="font/woff2" crossorigin>
  <link rel="stylesheet" href="<?= e(asset('assets/css/app.css')) ?>">
  <script src="<?= e(asset('assets/js/theme.js')) ?>"></script>
</head>
<body class="min-h-screen">
  <main id="contingut" class="mx-auto flex min-h-screen w-full max-w-md flex-col justify-center px-4 py-10">
    <a href="/" class="mb-8 flex items-center gap-2 self-center font-display text-2xl font-semibold text-ink no-underline">
      <span class="size-3 rounded-full bg-blue" aria-hidden="true"></span>Viatges
    </a>
    <?= $view->partial('partials.language', ['class' => 'mb-6 flex self-center']) ?>
    <?= $view->partial('partials.flash') ?>
    <div class="card p-6 sm:p-8">
      <?= $view->section('content') ?>
    </div>
  </main>
</body>
</html>
