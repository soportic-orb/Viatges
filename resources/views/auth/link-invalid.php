<?php /** @var \App\Core\View $view */ $view->extends('layouts.guest', ['title' => t('Enllaç no vàlid')]); ?>
<h1 class="text-3xl"><?= th('Aquest enllaç ja no :em', ['em' => '<em>' . e(t('funciona')) . '</em>']) ?></h1>
<p class="mt-3 text-ink-soft"><?= e(t("Pot ser que hagi caducat o que ja s'hagi fet servir. Demana'n un de nou a qui t'ha convidat, o recupera la contrasenya des de l'inici de sessió.")) ?></p>
<a href="/entrar" class="btn-primary mt-6 w-full"><?= e(t("Anar a l'inici de sessió")) ?></a>
