<?php
/**
 * Pàgina «sense connexió» de la webapp: el service worker la desa en instal·lar-se i la mostra quan una
 * pàgina no es pot carregar. No pot contenir cap dada de la família (és la mateixa per a tothom).
 *
 * @var \App\Core\View $view
 */
$view->extends('layouts.guest', ['title' => t('Sense connexió'), 'offline' => true]);
?>
<section class="text-center" aria-labelledby="sense-connexio">
  <span class="mx-auto flex size-14 items-center justify-center rounded-full bg-surface-alt text-accent-ink"><?= icon('wifi-off', 'size-7') ?></span>
  <h1 id="sense-connexio" class="mt-4 text-2xl"><?= e(t('Ara no tens connexió')) ?></h1>
  <p class="mt-2 text-ink-soft"><?= e(t('Viatges necessita internet per mostrar les propostes. Comprova la connexió i torna-ho a provar.')) ?></p>
  <a href="/" class="btn-primary mt-6 inline-flex"><?= icon('refresh', 'size-4') ?><?= e(t('Torna-ho a provar')) ?></a>
</section>
