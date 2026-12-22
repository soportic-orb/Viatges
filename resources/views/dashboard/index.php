<?php
/** @var \App\Core\View $view */
/** @var \App\Core\FamilyContext $family */
/** @var array<string, mixed>|null $user */
/** @var array<string, mixed>|null $next */
/** @var list<array<string, mixed>> $running */
/** @var list<array<string, mixed>> $saved */
/** @var list<array<string, mixed>> $trips */
/** @var list<array<string, mixed>> $getaways */
/** @var array<string, mixed> $grid */
/** @var array<string, mixed>|null $selected */
/** @var string $today */
$view->extends('layouts.app', ['title' => t('Inici')]);
$daysTo = $next !== null ? (int) (new DateTimeImmutable('today'))->diff(new DateTimeImmutable((string) $next['window']['starts_on']))->days : null;
?>
<aside x-data="iosInstallHint" x-show="show" x-cloak class="panel mb-4 flex items-start gap-3" aria-labelledby="instal-la-iphone">
  <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-surface-alt text-accent-ink"><?= icon('device-mobile-down', 'size-5') ?></span>
  <div class="min-w-0 flex-1">
    <h2 id="instal-la-iphone" class="font-semibold"><?= e(t('Instal·la Viatges al teu iPhone o iPad')) ?></h2>
    <ol class="mt-1 grid gap-1 text-sm text-ink-soft">
      <li class="flex items-center gap-2"><?= icon('share-2', 'size-4 shrink-0 text-accent-ink') ?><?= e(t('A Safari, toca el botó Compartir.')) ?></li>
      <li class="flex items-center gap-2"><?= icon('square-plus', 'size-4 shrink-0 text-accent-ink') ?><?= e(t('Tria «Afegeix a la pantalla d\'inici».')) ?></li>
    </ol>
  </div>
  <button type="button" class="btn-ghost w-11 shrink-0 px-0" x-on:click="close" aria-label="<?= e(t('Tanca l\'avís d\'instal·lació')) ?>"><?= icon('x') ?></button>
</aside>
<section class="on-dark -mx-4 rounded-none bg-dark px-4 py-8 text-on-dark sm:mx-0 sm:rounded-card sm:px-8" aria-labelledby="salutacio">
  <p class="kicker"><?= e($family->familyName) ?></p>
  <h1 id="salutacio" class="mt-2 text-4xl text-on-dark"><?= th('Hola, :name', ['name' => '<em>' . e($user['name'] ?? '') . '</em>']) ?></h1>
  <?php if ($next !== null): ?>
    <p class="mt-3 max-w-2xl text-on-dark-soft">
      <?php
        $nextParams = ['kind' => t($next['window']['kind'] === 'trip' ? 'viatge' : 'escapada'), 'date' => format_date((string) $next['window']['starts_on'], false)];
        echo e(match ($daysTo) {
            0 => t('La propera sortida és avui: :kind del :date.', $nextParams),
            1 => t('La propera sortida és demà: :kind del :date.', $nextParams),
            default => tn('La propera sortida és d\'aquí a :n dia: :kind del :date.', 'La propera sortida és d\'aquí a :n dies: :kind del :date.', (int) $daysTo, $nextParams),
        });
      ?>
    </p>
    <div class="mt-5 flex flex-wrap gap-3">
      <a href="#finestra-<?= e($next['window']['id']) ?>" class="btn-primary"><?= e(t('Veure les propostes')) ?></a>
      <a href="/calendari" class="btn-on-dark"><?= icon('calendar-plus', 'size-4') ?><?= e(t('Afegeix dates')) ?></a>
      <a href="/mapa" class="btn-on-dark"><?= icon('map-pin', 'size-4') ?><?= e(t('Veure en mapa')) ?></a>
    </div>
  <?php else: ?>
    <p class="mt-3 max-w-2xl text-on-dark-soft"><?= e(t('Marqueu al calendari quan podeu marxar i us proposarem viatges i escapades a la vostra mida.')) ?></p>
    <div class="mt-5 flex flex-wrap gap-3">
      <a href="/calendari" class="btn-primary"><?= icon('calendar-plus', 'size-4') ?><?= e(t('Obre el calendari')) ?></a>
      <a href="/mapa" class="btn-on-dark"><?= icon('map-pin', 'size-4') ?><?= e(t('Veure en mapa')) ?></a>
    </div>
  <?php endif; ?>
</section>

<?php if ($running !== []): ?>
  <section class="mt-8" aria-labelledby="en-marxa">
    <h2 id="en-marxa" class="section-title"><?= e(t('En preparació')) ?></h2>
    <ul class="mt-3 grid gap-2">
      <?php foreach ($running as $g): ?>
        <li><a href="/propostes/execucions/<?= e($g['run']['id']) ?>" class="panel flex min-h-11 items-center gap-3 py-3 text-ink no-underline hover:bg-surface-alt">
          <span class="text-accent-ink"><?= icon('clock') ?></span>
          <span><?= e(t('Propostes per al :date: :progress%', ['date' => format_date((string) $g['window']['starts_on'], false), 'progress' => (int) $g['run']['progress']])) ?></span>
        </a></li>
      <?php endforeach; ?>
    </ul>
  </section>
<?php endif; ?>

<?= $view->partial('dashboard._calendar', ['grid' => $grid, 'selected' => $selected, 'today' => $today, 'agenda' => $agenda]) ?>

<?php if ($saved !== []): ?>
  <section class="mt-10" aria-labelledby="guardades">
    <div class="flex flex-wrap items-baseline justify-between gap-3">
      <h2 id="guardades" class="section-title"><?= th('Les vostres :em', ['em' => '<em>' . e(t('guardades')) . '</em>']) ?></h2>
      <a href="/guardats" class="inline-flex min-h-11 items-center gap-1 text-sm font-semibold"><?= e(t('Veure-les totes')) ?><?= icon('chevron-right', 'size-4') ?></a>
    </div>
    <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
      <?php foreach ($saved as $card): ?>
        <?= $view->partial('components.proposal-summary', ['p' => $card]) ?>
      <?php endforeach; ?>
    </div>
  </section>
<?php endif; ?>

<section class="mt-10" aria-labelledby="viatges">
  <h2 id="viatges" class="section-title"><?= th('Propostes de :em', ['em' => '<em>' . e(t('viatge')) . '</em>']) ?></h2>
  <?php if ($trips === []): ?>
    <p class="mt-3 text-ink-soft"><?= th('No teniu cap finestra de viatge al calendari. :link per rebre propostes.', ['link' => '<a href="/calendari#nova-finestra">' . e(t('Afegiu-ne una')) . '</a>']) ?></p>
  <?php endif; ?>
  <?php foreach ($trips as $g): ?>
    <?= $view->partial('dashboard._window', ['g' => $g, 'back' => '/', 'compact' => true]) ?>
  <?php endforeach; ?>
</section>

<section class="mt-12" aria-labelledby="escapades">
  <div class="flex flex-wrap items-end justify-between gap-3">
    <h2 id="escapades" class="section-title"><?= th('Escapades :em', ['em' => '<em>low cost</em>']) ?></h2>
    <a href="/escapades" class="btn-ghost text-sm"><?= e(t('Totes les escapades')) ?><?= icon('chevron-right', 'size-4') ?></a>
  </div>
  <?php if ($getaways === []): ?>
    <p class="mt-3 text-ink-soft"><?= th('No teniu caps de setmana marcats. Al :link els podeu marcar tots de cop.', ['link' => '<a href="/calendari#caps-de-setmana">' . e(t('calendari')) . '</a>']) ?></p>
  <?php endif; ?>
  <?php foreach ($getaways as $g): ?>
    <?= $view->partial('dashboard._window', ['g' => $g, 'back' => '/', 'compact' => true, 'limit' => 2]) ?>
  <?php endforeach; ?>
</section>
