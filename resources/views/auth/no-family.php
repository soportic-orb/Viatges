<?php /** @var \App\Core\View $view */ $view->extends('layouts.guest', ['title' => t('Sense família')]); ?>
<h1 class="text-3xl"><?= th('Encara no tens cap :em', ['em' => '<em>' . e(t('família')) . '</em>']) ?></h1>
<p class="mt-3 text-ink-soft"><?= e(t("El teu compte està actiu, però no pertany a cap família. Demana a l'administrador de la teva família que t'hi afegeixi.")) ?></p>
<form method="post" action="/sortir" class="mt-6"><?= csrf_field() ?><button class="btn-ghost w-full" type="submit"><?= e(t('Tanca la sessió')) ?></button></form>
