<?php
/** @var \App\Core\View $view */
/** @var list<array<string, mixed>> $groups */
/** @var int|null $max */
/** @var array<int, string> $prices */
/** @var list<array<string, mixed>>|null $discarded */
$view->extends('layouts.app', ['title' => t('Escapades')]);
$back = '/escapades' . ($max !== null ? '?preu=' . $max : '');
?>
<p class="kicker"><?= e(t('Escapades')) ?></p>
<h1 class="mt-2 text-4xl"><?= th('Escapades :em', ['em' => '<em>low cost</em>']) ?></h1>
<p class="mt-2 max-w-2xl text-ink-soft"><?= e(t('Propostes per als caps de setmana i ponts que teniu lliures, a prop i a preu ajustat.')) ?></p>
<p class="mt-4"><a href="/mapa?tipus=escapades" class="btn-ghost"><?= icon('map-pin', 'size-4') ?><?= e(t('Veure les escapades en un mapa')) ?></a></p>

<nav class="mt-6 flex flex-wrap gap-2" aria-label="<?= e(t('Filtra per preu')) ?>">
  <a href="/escapades" class="chip no-underline" <?= $max === null ? 'aria-current="page"' : '' ?>><?= e(t('Totes')) ?></a>
  <?php foreach ($prices as $cents => $label): ?>
    <a href="/escapades?preu=<?= e($cents) ?>" class="chip no-underline" <?= $max === $cents ? 'aria-current="page"' : '' ?>><?= e($label) ?></a>
  <?php endforeach; ?>
</nav>

<?php if ($groups === []): ?>
  <div class="panel mt-8">
    <p><?= e(t('No teniu caps de setmana ni ponts marcats al calendari.')) ?></p>
    <a href="/calendari#caps-de-setmana" class="btn-primary mt-4"><?= icon('calendar-plus', 'size-4') ?><?= e(t('Marca els caps de setmana lliures')) ?></a>
  </div>
<?php endif; ?>
<?php foreach ($groups as $g): ?>
  <?= $view->partial('dashboard._window', ['g' => $g, 'back' => $back, 'compact' => true]) ?>
<?php endforeach; ?>

<section class="mt-12" aria-labelledby="descartades">
  <h2 id="descartades" class="text-xl"><?= e(t('Descartades')) ?></h2>
  <?php if ($discarded === null): ?>
    <p class="mt-2"><a href="/escapades?descartades=1#descartades"><?= e(t('Mostra les propostes descartades')) ?></a></p>
  <?php elseif ($discarded === []): ?>
    <p class="mt-2 text-ink-soft"><?= e(t('No n\'heu descartat cap.')) ?></p>
  <?php else: ?>
    <ul class="mt-3 grid gap-2">
      <?php foreach ($discarded as $d): ?>
        <li class="panel flex flex-wrap items-center justify-between gap-3 py-3">
          <span><a href="<?= e($d['url']) ?>"><?= e($d['name']) ?></a> <span class="text-sm text-ink-soft">· <?= e($d['dates']) ?></span></span>
          <form method="post" action="/propostes/<?= e($d['id']) ?>/restaura">
            <?= csrf_field() ?>
            <input type="hidden" name="back" value="/escapades?descartades=1">
            <button type="submit" class="btn-ghost text-sm"><?= e(t('Recupera')) ?><span class="sr-only"> <?= e($d['name']) ?></span></button>
          </form>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>
