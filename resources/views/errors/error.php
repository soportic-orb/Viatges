<?php
/** @var \App\Core\View $view */
/** @var int $status */
/** @var string $message */
/** @var string|null $debug */
$view->extends('layouts.app', ['title' => t('Error :status', ['status' => $status])]);
?>
<section class="mx-auto max-w-xl py-16 text-center">
  <p class="kicker"><?= e(t('Error :status', ['status' => $status])) ?></p>
  <h1 class="mt-2 text-4xl"><?= $status === 404 ? th('Aquí no hi ha :em', ['em' => '<em>' . e(t('res')) . '</em>']) : th('Alguna cosa ha :em', ['em' => '<em>' . e(t('fallat')) . '</em>']) ?></h1>
  <p class="mt-4 text-ink-soft"><?= e($message) ?></p>
  <a href="/" class="btn-primary mt-8"><?= icon('home', 'size-4') ?><?= e(t("Torna a l'inici")) ?></a>
  <?php if (!empty($debug)): ?>
    <pre class="mt-8 overflow-auto rounded-xl bg-dark p-4 text-left text-xs text-on-dark"><?= e($debug) ?></pre>
  <?php endif; ?>
</section>
