<?php /** @var \App\Core\View $view */ $view->extends('layouts.guest', ['title' => 'Sense família']); ?>
<h1 class="text-3xl">Encara no tens cap <em>família</em></h1>
<p class="mt-3 text-ink-soft">El teu compte està actiu, però no pertany a cap família. Demana a l'administrador de la teva família que t'hi afegeixi.</p>
<form method="post" action="/sortir" class="mt-6"><?= csrf_field() ?><button class="btn-ghost w-full" type="submit">Tanca la sessió</button></form>
