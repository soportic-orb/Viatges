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
  <script src="<?= e(asset('assets/js/ui.js')) ?>" defer></script>
<?= $view->partial('partials.app-head') ?>
</head>
<body class="min-h-screen">
  <main id="contingut" class="mx-auto flex min-h-screen w-full max-w-md flex-col justify-center px-4 py-10">
    <?= $view->partial('partials.logo', ['size' => 'lg', 'class' => 'mb-8 self-center']) ?>
    <?php if (empty($offline)): /* sense connexió, canviar d'idioma no funcionaria */ ?>
      <?= $view->partial('partials.language', ['class' => 'mb-6 flex self-center']) ?>
    <?php endif; ?>
    <?= $view->partial('partials.flash') ?>
    <div class="card p-6 sm:p-8">
      <?= $view->section('content') ?>
    </div>
  </main>
  <?= $view->partial('partials.busy') ?>
</body>
</html>
