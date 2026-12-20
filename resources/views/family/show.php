<?php
/** @var \App\Core\View $view */
/** @var array<string, mixed> $family */
/** @var list<array<string, mixed>> $members */
$view->extends('layouts.app', ['title' => 'La meva família']);
?>
<p class="kicker">Família</p>
<h1 class="mt-2 text-4xl"><?= e($family['name']) ?></h1>
<section class="mt-8" aria-labelledby="membres">
  <h2 id="membres" class="text-2xl">Membres amb compte</h2>
  <ul class="mt-4 grid gap-3 sm:grid-cols-2">
    <?php foreach ($members as $m): ?>
      <li class="flex items-center justify-between gap-3 rounded-card border border-line bg-surface p-4">
        <div>
          <p class="font-semibold"><?= e($m['name']) ?></p>
          <p class="text-sm text-ink-soft"><?= e($m['email']) ?></p>
        </div>
        <span class="tag"><?= $m['role'] === 'family_admin' ? 'Administrador/a' : 'Membre' ?></span>
      </li>
    <?php endforeach; ?>
  </ul>
  <p class="mt-6 text-sm text-ink-soft">La gestió de viatgers, infants i preferències arriba a la fase següent.</p>
</section>
