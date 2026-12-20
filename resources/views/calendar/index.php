<?php
/** @var \App\Core\View $view */
/** @var bool $past */
/** @var list<array<string, mixed>> $windows */
/** @var array<string, string> $holidays */
/** @var list<array<string, mixed>> $localHolidays */
/** @var array<string, string> $kinds */
/** @var array<string, string> $tripTypes */
/** @var array<string, string> $modes */
/** @var string $today */
/** @var string $weekendTo */
/** @var array<int, array<string, mixed>> $runs Última execució del motor per finestra */
$view->extends('layouts.app', ['title' => 'Calendari']);
$monthNames = ['gener', 'febrer', 'març', 'abril', 'maig', 'juny', 'juliol', 'agost', 'setembre', 'octubre', 'novembre', 'desembre'];
$byMonth = [];
foreach ($windows as $w) {
    $byMonth[substr((string) $w['starts_on'], 0, 7)][] = $w;
}
$days = static fn (array $w): int => (new DateTimeImmutable((string) $w['starts_on']))->diff(new DateTimeImmutable((string) $w['ends_on']))->days + 1;
?>
<p class="kicker">Calendari</p>
<h1 class="mt-2 text-4xl">Quan podeu <em>marxar</em></h1>
<p class="mt-2 max-w-2xl text-ink-soft">Marqueu les dates en què podeu viatjar. A partir d'aquestes finestres es generaran les propostes de viatges i d'escapades.</p>

<div class="mt-8 grid gap-10 lg:grid-cols-[minmax(0,1fr)_22rem]">
  <section aria-labelledby="finestres">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <h2 id="finestres" class="section-title"><?= $past ? 'Finestres passades' : 'Properes finestres' ?></h2>
      <a href="<?= $past ? '/calendari' : '/calendari?passades=1' ?>" class="btn-ghost text-sm"><?= $past ? 'Mostra les properes' : 'Mostra les passades' ?></a>
    </div>
    <?php if ($windows === []): ?>
      <p class="mt-4 text-ink-soft"><?= $past ? 'No hi ha finestres passades.' : 'Encara no heu marcat cap data. Afegiu una finestra o marqueu de cop els caps de setmana lliures.' ?></p>
    <?php endif; ?>
    <?php foreach ($byMonth as $ym => $items): [$y, $m] = array_map('intval', explode('-', $ym)); ?>
      <h3 class="mt-6 text-lg capitalize"><?= e($monthNames[$m - 1] . ' ' . $y) ?></h3>
      <ul class="mt-2 grid gap-2">
        <?php foreach ($items as $w): ?>
          <li class="panel flex items-center justify-between gap-3 py-3">
            <div class="flex items-start gap-3">
              <span class="mt-0.5 <?= $w['kind'] === 'trip' ? 'text-accent-ink' : 'text-ink-soft' ?>"><?= icon($w['kind'] === 'trip' ? 'plane' : 'map-pin') ?></span>
              <div>
                <p class="font-semibold">
                  <?= e(format_date((string) $w['starts_on'])) ?><?php if ($w['starts_on'] !== $w['ends_on']): ?> – <?= e(format_date((string) $w['ends_on'])) ?><?php endif; ?>
                </p>
                <p class="text-sm text-ink-soft">
                  <?= e($kinds[$w['kind']] ?? $w['kind']) ?> · <?= $days($w) ?> <?= $days($w) === 1 ? 'dia' : 'dies' ?><?php if ($w['trip_type']): ?> · <?= e($tripTypes[$w['trip_type']] ?? $w['trip_type']) ?><?php endif; ?><?php if ($w['note']): ?> · <?= e($w['note']) ?><?php endif; ?>
                </p>
              </div>
            </div>
            <?php if (!$past): ?>
              <?php $run = $runs[(int) $w['id']] ?? null; $when = format_date((string) $w['starts_on'], false); ?>
              <div class="flex shrink-0 flex-wrap items-center justify-end gap-1">
                <?php if ($run !== null && in_array($run['status'], ['pending', 'running'], true)): ?>
                  <a href="/propostes/execucions/<?= e($run['id']) ?>" class="btn-ghost text-sm"><?= icon('clock', 'size-4') ?>Preparant…</a>
                <?php elseif ($run !== null && $run['status'] === 'done'): ?>
                  <a href="/propostes/execucions/<?= e($run['id']) ?>" class="btn-ghost text-sm" aria-label="Veure les propostes del <?= e($when) ?>"><?= icon('map-2', 'size-4') ?>Propostes</a>
                <?php else: ?>
                  <form method="post" action="/calendari/<?= e($w['id']) ?>/propostes">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn-ghost text-sm" aria-label="Genera propostes per al <?= e($when) ?>"><?= icon('search', 'size-4') ?>Genera propostes</button>
                  </form>
                <?php endif; ?>
                <a href="/calendari/<?= e($w['id']) ?>/edita" class="btn-ghost w-11 shrink-0 px-0" aria-label="Edita la finestra del <?= e($when) ?>"><?= icon('pencil', 'size-4') ?></a>
              </div>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endforeach; ?>

    <form method="post" action="/calendari" id="nova-finestra" class="panel mt-10 grid gap-5" novalidate>
      <?= csrf_field() ?>
      <h2 class="text-xl">Afegeix una finestra</h2>
      <?= $view->partial('calendar.window-fields', ['window' => null, 'kinds' => $kinds, 'tripTypes' => $tripTypes, 'modes' => $modes]) ?>
      <div><button type="submit" class="btn-primary"><?= icon('calendar-plus', 'size-4') ?>Afegeix</button></div>
    </form>
  </section>

  <aside class="grid content-start gap-8">
    <form method="post" action="/calendari/caps-de-setmana" id="caps-de-setmana" class="panel grid gap-4" novalidate>
      <?= csrf_field() ?>
      <h2 class="text-xl">Caps de setmana lliures</h2>
      <p class="text-sm text-ink-soft">Marca com a escapada cada cap de setmana del període que no tingui cap altra finestra. Si hi ha un festiu enganxat, el cap de setmana s'allarga.</p>
      <?= $view->partial('components.field', ['name' => 'from', 'label' => 'Des de', 'type' => 'date', 'required' => true, 'value' => old('from', $today)]) ?>
      <?= $view->partial('components.field', ['name' => 'to', 'label' => 'Fins a', 'type' => 'date', 'required' => true, 'value' => old('to', $weekendTo)]) ?>
      <div><button type="submit" class="btn-dark">Marca els caps de setmana</button></div>
    </form>

    <section id="festius" class="panel" aria-labelledby="festius-titol">
      <h2 id="festius-titol" class="text-xl">Festius dels propers 12 mesos</h2>
      <?php if ($holidays === []): ?>
        <p class="mt-3 text-sm text-ink-soft">No hi ha festius carregats per a aquest període.</p>
      <?php else: ?>
        <ul class="mt-3 grid gap-1 text-sm">
          <?php foreach ($holidays as $date => $name): ?>
            <li class="flex justify-between gap-3"><span><?= e($name) ?></span><span class="shrink-0 text-ink-soft"><?= e(format_date($date)) ?></span></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>

      <h3 class="mt-6 text-lg">Festius locals</h3>
      <p class="mt-1 text-sm text-ink-soft">Afegiu la festa major o els festius del vostre municipi.</p>
      <?php if ($localHolidays !== []): ?>
        <ul class="mt-3 grid gap-2 text-sm">
          <?php foreach ($localHolidays as $h): ?>
            <li class="flex items-center justify-between gap-3">
              <span><?= e($h['name']) ?> <span class="text-ink-soft">· <?= e(format_date((string) $h['date'])) ?></span></span>
              <form method="post" action="/calendari/festius/<?= e($h['id']) ?>/esborra">
                <?= csrf_field() ?>
                <button type="submit" class="btn-ghost w-11 px-0" aria-label="Esborra <?= e($h['name']) ?>"><?= icon('trash', 'size-4') ?></button>
              </form>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
      <form method="post" action="/calendari/festius" class="mt-4 grid gap-3" novalidate>
        <?= csrf_field() ?>
        <?= $view->partial('components.field', ['name' => 'date', 'label' => 'Data', 'type' => 'date', 'required' => true]) ?>
        <?= $view->partial('components.field', ['name' => 'name', 'label' => 'Nom del festiu', 'required' => true]) ?>
        <div><button type="submit" class="btn-ghost"><?= icon('plus', 'size-4') ?>Afegeix el festiu</button></div>
      </form>
    </section>
  </aside>
</div>
