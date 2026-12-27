<?php
/** @var \App\Core\View $view */
/** @var array<string, mixed> $prefs */
/** @var array<string, array<string, string>> $catalog */
/** @var string $region */
$view->extends('layouts.app', ['title' => t('Preferències')]);
$hours = static fn ($minutes): string => str_replace('.', ',', (string) round(((int) $minutes) / 60, 1));
$list = static fn (string $key): array => (array) old($key, $prefs[$key]);
$weekly = (string) old('getaway_weekly_email', $prefs['getaway_weekly_email'] ? '1' : '0') === '1';
?>
<a href="/familia" class="inline-flex min-h-11 items-center text-sm">&larr; <?= e(t('Torna a la família')) ?></a>
<p class="kicker mt-2"><?= e(t('Família')) ?></p>
<h1 class="mt-1 text-4xl"><?= th('Preferències de :em', ['em' => '<em>' . e(t('viatge')) . '</em>']) ?></h1>
<p class="mt-2 max-w-2xl text-ink-soft"><?= e(t('Les propostes i les escapades es filtren i s\'ordenen amb aquests criteris. Podeu canviar-los quan vulgueu.')) ?></p>

<form method="post" action="/familia/preferencies" class="mt-8 grid max-w-3xl gap-6" novalidate>
  <?= csrf_field() ?>

  <section class="panel grid gap-5" aria-labelledby="pref-origen">
    <h2 id="pref-origen" class="text-xl"><?= e(t('D\'on sortiu')) ?></h2>
    <?= $view->partial('components.checks', ['name' => 'origin_airports', 'legend' => t('Aeroports'), 'options' => $catalog['airports'], 'selected' => $list('origin_airports')]) ?>
    <div class="grid gap-4 sm:grid-cols-2">
      <?= $view->partial('components.field', ['name' => 'origin_station', 'label' => t('Estació de tren'), 'value' => old('origin_station', (string) $prefs['origin_station'])]) ?>
      <?= $view->partial('components.field', ['name' => 'origin_place', 'label' => t('Població de sortida (en cotxe)'), 'value' => old('origin_place', (string) $prefs['origin_place']), 'help' => t('Només la població o el barri; no cal l\'adreça exacta.')]) ?>
    </div>
    <?php if (($prefs['origin_lat'] ?? null) !== null && trim((string) ($prefs['origin_label'] ?? '')) !== ''): ?>
      <p class="flex gap-2 text-sm text-ink-soft" role="status"><?= icon('map-pin', 'size-4 shrink-0') ?><?= e(t('Els trajectes es calculen des de: :place. Si no és el lloc correcte, afegiu-hi la comarca o la província (p. ex. «La Granada, Barcelona») i deseu.', ['place' => (string) $prefs['origin_label']])) ?></p>
    <?php endif; ?>
    <div class="sm:max-w-sm">
      <?= $view->partial('components.select', ['name' => 'origin_region', 'label' => t('Comunitat autònoma'), 'options' => $catalog['regions'], 'value' => old('origin_region', $region), 'help' => t('Es dedueix de la població de sortida. Determina els festius del calendari i les zones de la pàgina d\'activitats.')]) ?>
    </div>
    <?php if (trim((string) $prefs['origin_place']) !== '' && ($prefs['origin_lat'] ?? null) === null): ?>
      <p class="field-error" role="status"><?= e(t('Encara no s\'ha pogut localitzar la població de sortida. Reviseu-ne el nom i deseu les preferències; mentrestant, els trajectes es calculen des de Barcelona.')) ?></p>
    <?php endif; ?>
  </section>

  <section class="panel grid gap-5" aria-labelledby="pref-pressupost">
    <h2 id="pref-pressupost" class="text-xl"><?= e(t('Pressupost i distància')) ?></h2>
    <div class="grid gap-4 sm:grid-cols-2">
      <?= $view->partial('components.field', ['name' => 'budget_per_night', 'label' => t('Allotjament per nit (€)'), 'type' => 'number', 'required' => true, 'value' => old('budget_per_night', (string) intdiv((int) $prefs['budget_per_night_cents'], 100))]) ?>
      <?= $view->partial('components.field', ['name' => 'getaway_max', 'label' => t('Màxim per escapada (€)'), 'type' => 'number', 'required' => true, 'value' => old('getaway_max', (string) intdiv((int) $prefs['getaway_max_cents'], 100)), 'help' => t('Total per a tota la família.')]) ?>
      <?= $view->partial('components.field', ['name' => 'trip_max_travel_hours', 'label' => t('Trajecte màxim en viatges (hores)'), 'required' => true, 'value' => old('trip_max_travel_hours', $hours($prefs['trip_max_travel_minutes']))]) ?>
      <?= $view->partial('components.field', ['name' => 'getaway_max_travel_hours', 'label' => t('Trajecte màxim en escapades (hores)'), 'required' => true, 'value' => old('getaway_max_travel_hours', $hours($prefs['getaway_max_travel_minutes']))]) ?>
    </div>
  </section>

  <section class="panel grid gap-5" aria-labelledby="pref-tipus">
    <h2 id="pref-tipus" class="text-xl"><?= e(t('Com us agrada viatjar')) ?></h2>
    <?= $view->partial('components.checks', ['name' => 'trip_types', 'legend' => t('Tipus de viatge'), 'options' => $catalog['trip_types'], 'selected' => $list('trip_types'), 'help' => t('Si no en marqueu cap, es tenen en compte tots.')]) ?>
    <?= $view->partial('components.checks', ['name' => 'lodging_types', 'legend' => t('Allotjament'), 'options' => $catalog['lodging_types'], 'selected' => $list('lodging_types'), 'help' => t('Si no en marqueu cap, es tenen en compte tots.')]) ?>
    <?= $view->partial('components.checks', ['name' => 'transport_modes', 'legend' => t('Mitjans de transport'), 'options' => $catalog['transport_modes'], 'selected' => $list('transport_modes')]) ?>
  </section>

  <section class="panel grid gap-5" aria-labelledby="pref-infants">
    <h2 id="pref-infants" class="text-xl"><?= e(t('Infants i activitats')) ?></h2>
    <div class="grid gap-4 sm:grid-cols-2">
      <?= $view->partial('components.select', ['name' => 'child_effort_level', 'label' => t('Esforç màxim'), 'options' => $catalog['effort_levels'], 'value' => old('child_effort_level', (string) $prefs['child_effort_level'])]) ?>
      <?= $view->partial('components.field', ['name' => 'child_effort_max_minutes', 'label' => t('Durada màxima d\'una activitat (minuts)'), 'type' => 'number', 'required' => true, 'value' => old('child_effort_max_minutes', (string) $prefs['child_effort_max_minutes'])]) ?>
    </div>
    <?= $view->partial('components.checks', ['name' => 'child_interests', 'legend' => t('Interessos'), 'options' => $catalog['child_interests'], 'selected' => $list('child_interests')]) ?>
  </section>

  <section class="panel grid gap-5" aria-labelledby="pref-escapades">
    <h2 id="pref-escapades" class="text-xl"><?= e(t('Escapades de cap de setmana')) ?></h2>
    <?= $view->partial('components.checks', ['name' => 'getaway_scope', 'legend' => t('On busquem escapades'), 'options' => $catalog['getaway_scope'], 'selected' => $list('getaway_scope'),
        'help' => t('Amb «Europa amb vol directe» es proposen ciutats europees amb vol directe des dels vostres aeroports: es compta només el temps de vol (com a molt :minutes min), no el trajecte porta a porta.', ['minutes' => (int) \App\Core\Config::get('engine.europe.getaway_flight_max_minutes', 150)])]) ?>
    <div class="check">
      <input type="hidden" name="getaway_weekly_email" value="0">
      <input type="checkbox" id="getaway_weekly_email" name="getaway_weekly_email" value="1"<?= $weekly ? ' checked' : '' ?>>
      <label for="getaway_weekly_email"><?= e(t('Envieu-nos propostes d\'escapada cada divendres per correu')) ?></label>
    </div>
  </section>

  <div class="flex flex-wrap gap-3">
    <button type="submit" class="btn-primary"><?= e(t('Desa les preferències')) ?></button>
    <a href="/familia" class="btn-ghost"><?= e(t('Cancel·la')) ?></a>
  </div>
</form>
