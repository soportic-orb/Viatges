<?php
/** @var \App\Core\View $view */
/** @var \App\Core\FamilyContext $family */
$view->extends('layouts.app', ['title' => 'Inici']);
$user = \App\Core\Auth::user();
?>
<p class="kicker">Família <?= e($family->familyName) ?></p>
<h1 class="mt-2 text-4xl">Hola, <em><?= e($user['name'] ?? '') ?></em></h1>
<p class="mt-3 max-w-2xl text-ink-soft">Aviat aquí trobareu les propostes de viatges i escapades per a les vostres dates. De moment, el sistema ja gestiona els comptes i les famílies.</p>
<div class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
  <a href="/familia" class="card block p-5 text-ink no-underline hover:bg-surface-alt">
    <span class="text-accent-ink"><?= icon('users', 'size-6') ?></span>
    <h2 class="mt-3 text-xl">La família</h2>
    <p class="mt-1 text-sm text-ink-soft">Membres i rols.</p>
  </a>
  <a href="/guia-estil" class="card block p-5 text-ink no-underline hover:bg-surface-alt">
    <span class="text-accent-ink"><?= icon('photo', 'size-6') ?></span>
    <h2 class="mt-3 text-xl">Guia d'estil</h2>
    <p class="mt-1 text-sm text-ink-soft">Components de la interfície.</p>
  </a>
</div>
