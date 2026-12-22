<?php
/** Etiquetes de la webapp instal·lable (manifest, icones, color de la barra) i registre del service worker. */
use App\Http\Controllers\WebAppController;
?>
  <link rel="manifest" href="/app/manifest?lang=<?= e(\App\Core\Lang::locale()) ?>">
  <meta name="app-version" content="<?= e(\App\Core\Version::current()) ?>">
  <meta name="theme-color" content="<?= e(WebAppController::THEME_LIGHT) ?>" media="(prefers-color-scheme: light)">
  <meta name="theme-color" content="<?= e(WebAppController::THEME_DARK) ?>" media="(prefers-color-scheme: dark)">
  <link rel="icon" href="<?= e(asset('assets/app/icon.svg')) ?>" type="image/svg+xml">
  <link rel="icon" href="<?= e(asset('assets/app/favicon-32.png')) ?>" sizes="32x32" type="image/png">
  <link rel="apple-touch-icon" href="<?= e(asset('assets/app/apple-touch-icon.png')) ?>">
  <meta name="application-name" content="Viatges">
  <meta name="apple-mobile-web-app-title" content="Viatges">
  <meta name="mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="default">
  <script src="<?= e(asset('assets/js/pwa.js')) ?>" defer></script>
