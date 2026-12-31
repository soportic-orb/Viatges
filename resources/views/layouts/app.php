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
  <link rel="preload" href="/assets/fonts/fraunces-latin-600-normal.woff2" as="font" type="font/woff2" crossorigin>
  <link rel="stylesheet" href="<?= e(asset('assets/css/app.css')) ?>">
  <script src="<?= e(asset('assets/js/theme.js')) ?>"></script>
  <script src="<?= e(asset('assets/js/app.js')) ?>" defer></script>
  <script src="<?= e(asset('assets/js/ui.js')) ?>" defer></script>
<?= $view->partial('partials.app-head') ?>
  <script src="<?= e(asset('assets/js/alpine-csp.min.js')) ?>" defer></script>
  <?= $view->section('head') ?>
</head>
<body class="min-h-screen">
  <a href="#contingut" class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50 btn-primary"><?= e(t('Salta al contingut')) ?></a>
  <?= $view->partial('partials.header') ?>
  <main id="contingut" class="mx-auto w-full max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
    <?= $view->partial('partials.flash') ?>
    <?= $view->section('content') ?>
  </main>
  <?= $view->partial('partials.footer') ?>
  <?= $view->partial('partials.busy') ?>
</body>
</html>
