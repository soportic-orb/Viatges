<?php
/** @var \App\Core\View $view */
/** @var list<array<string, mixed>> $cards */
$view->extends('layouts.app', ['title' => 'Propostes']);
?>
<p class="kicker">Propostes</p>
<h1 class="mt-2 text-4xl">Viatges i <em>escapades</em></h1>
<?php if ($cards === []): ?>
  <p class="mt-4 max-w-2xl text-ink-soft">Encara no hi ha propostes. Aneu al <a href="/calendari">calendari</a> i premeu «Genera propostes» en una finestra de dates.</p>
<?php else: ?>
  <p class="mt-3 max-w-2xl text-ink-soft">Propostes vigents per data de sortida. El tauler complet arriba a la fase següent.</p>
  <div class="mt-6 grid gap-6 sm:grid-cols-2 xl:grid-cols-3">
    <?php foreach ($cards as $card): ?>
      <?= $view->partial('components.proposal-card', ['p' => $card]) ?>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
