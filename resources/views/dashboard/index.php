<?php
/** @var \App\Core\View $view */
/** @var \App\Core\FamilyContext $family */
/** @var array<string, mixed>|null $user */
/** @var array<string, mixed>|null $next */
/** @var list<array<string, mixed>> $running */
/** @var list<array<string, mixed>> $saved */
/** @var list<array<string, mixed>> $trips */
/** @var list<array<string, mixed>> $getaways */
$view->extends('layouts.app', ['title' => 'Inici']);
$daysTo = $next !== null ? (int) (new DateTimeImmutable('today'))->diff(new DateTimeImmutable((string) $next['window']['starts_on']))->days : null;
?>
<section class="on-dark -mx-4 rounded-none bg-dark px-4 py-8 text-on-dark sm:mx-0 sm:rounded-card sm:px-8" aria-labelledby="salutacio">
  <p class="kicker"><?= e($family->familyName) ?></p>
  <h1 id="salutacio" class="mt-2 text-4xl text-on-dark">Hola, <em><?= e($user['name'] ?? '') ?></em></h1>
  <?php if ($next !== null): ?>
    <p class="mt-3 max-w-2xl text-on-dark-soft">
      La propera sortida és <?= $daysTo === 0 ? 'avui' : ($daysTo === 1 ? 'demà' : "d'aquí a {$daysTo} dies") ?>:
      <?= $next['window']['kind'] === 'trip' ? 'viatge' : 'escapada' ?> del <?= e(format_date((string) $next['window']['starts_on'], false)) ?>.
    </p>
    <div class="mt-5 flex flex-wrap gap-3">
      <a href="#finestra-<?= e($next['window']['id']) ?>" class="btn-primary">Veure les propostes</a>
      <a href="/calendari" class="btn-on-dark"><?= icon('calendar-plus', 'size-4') ?>Afegeix dates</a>
    </div>
  <?php else: ?>
    <p class="mt-3 max-w-2xl text-on-dark-soft">Marqueu al calendari quan podeu marxar i us proposarem viatges i escapades a la vostra mida.</p>
    <div class="mt-5"><a href="/calendari" class="btn-primary"><?= icon('calendar-plus', 'size-4') ?>Obre el calendari</a></div>
  <?php endif; ?>
</section>

<?php if ($running !== []): ?>
  <section class="mt-8" aria-labelledby="en-marxa">
    <h2 id="en-marxa" class="section-title">En preparació</h2>
    <ul class="mt-3 grid gap-2">
      <?php foreach ($running as $g): ?>
        <li><a href="/propostes/execucions/<?= e($g['run']['id']) ?>" class="panel flex min-h-11 items-center gap-3 py-3 text-ink no-underline hover:bg-surface-alt">
          <span class="text-accent-ink"><?= icon('clock') ?></span>
          <span>Propostes per al <?= e(format_date((string) $g['window']['starts_on'], false)) ?>: <?= (int) $g['run']['progress'] ?>%</span>
        </a></li>
      <?php endforeach; ?>
    </ul>
  </section>
<?php endif; ?>

<?php if ($saved !== []): ?>
  <section class="mt-10" aria-labelledby="guardades">
    <h2 id="guardades" class="section-title">Les vostres <em>guardades</em></h2>
    <div class="mt-4 grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
      <?php foreach ($saved as $card): ?>
        <?= $view->partial('components.proposal-card', ['p' => $card, 'back' => '/']) ?>
      <?php endforeach; ?>
    </div>
  </section>
<?php endif; ?>

<section class="mt-10" aria-labelledby="viatges">
  <h2 id="viatges" class="section-title">Propostes de <em>viatge</em></h2>
  <?php if ($trips === []): ?>
    <p class="mt-3 text-ink-soft">No teniu cap finestra de viatge al calendari. <a href="/calendari#nova-finestra">Afegiu-ne una</a> per rebre propostes.</p>
  <?php endif; ?>
  <?php foreach ($trips as $g): ?>
    <?= $view->partial('dashboard._window', ['g' => $g, 'back' => '/', 'compact' => false]) ?>
  <?php endforeach; ?>
</section>

<section class="mt-12" aria-labelledby="escapades">
  <div class="flex flex-wrap items-end justify-between gap-3">
    <h2 id="escapades" class="section-title">Escapades <em>low cost</em></h2>
    <a href="/escapades" class="btn-ghost text-sm">Totes les escapades<?= icon('chevron-right', 'size-4') ?></a>
  </div>
  <?php if ($getaways === []): ?>
    <p class="mt-3 text-ink-soft">No teniu caps de setmana marcats. Al <a href="/calendari#caps-de-setmana">calendari</a> els podeu marcar tots de cop.</p>
  <?php endif; ?>
  <?php foreach ($getaways as $g): ?>
    <?= $view->partial('dashboard._window', ['g' => $g, 'back' => '/', 'compact' => true, 'limit' => 2]) ?>
  <?php endforeach; ?>
</section>
