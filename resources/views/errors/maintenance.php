<!DOCTYPE html>
<html lang="<?= e(\App\Core\Lang::locale()) ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e(t('Actualitzant') . ' · Viatges') ?></title>
  <link rel="stylesheet" href="<?= e(asset('assets/css/app.css')) ?>">
</head>
<body class="flex min-h-screen items-center justify-center p-6">
  <main class="max-w-md text-center">
    <p class="kicker"><?= e(t('Manteniment')) ?></p>
    <h1 class="mt-2 text-4xl"><?= th('Estem :em Viatges', ['em' => '<em>' . e(t('actualitzant')) . '</em>']) ?></h1>
    <p class="mt-4 text-ink-soft"><?= e(t("Tornem en un parell de minuts. Pots recarregar la pàgina d'aquí a una estona.")) ?></p>
  </main>
</body>
</html>
