<?php
/** @var \App\Core\View $view */
/** @var array<string, mixed> $prefs */
/** @var array<string, array<string, string>> $catalog */
$view->extends('layouts.app', ['title' => 'Preferències']);
$hours = static fn ($minutes): string => str_replace('.', ',', (string) round(((int) $minutes) / 60, 1));
$list = static fn (string $key): array => (array) old($key, $prefs[$key]);
$weekly = (string) old('getaway_weekly_email', $prefs['getaway_weekly_email'] ? '1' : '0') === '1';
?>
<a href="/familia" class="inline-flex min-h-11 items-center text-sm">&larr; Torna a la família</a>
<p class="kicker mt-2">Família</p>
<h1 class="mt-1 text-4xl">Preferències de <em>viatge</em></h1>
<p class="mt-2 max-w-2xl text-ink-soft">Les propostes i les escapades es filtren i s'ordenen amb aquests criteris. Podeu canviar-los quan vulgueu.</p>

<form method="post" action="/familia/preferencies" class="mt-8 grid max-w-3xl gap-6" novalidate>
  <?= csrf_field() ?>

  <section class="panel grid gap-5" aria-labelledby="pref-origen">
    <h2 id="pref-origen" class="text-xl">D'on sortiu</h2>
    <?= $view->partial('components.checks', ['name' => 'origin_airports', 'legend' => 'Aeroports', 'options' => $catalog['airports'], 'selected' => $list('origin_airports')]) ?>
    <div class="grid gap-4 sm:grid-cols-2">
      <?= $view->partial('components.field', ['name' => 'origin_station', 'label' => 'Estació de tren', 'value' => old('origin_station', (string) $prefs['origin_station'])]) ?>
      <?= $view->partial('components.field', ['name' => 'origin_place', 'label' => 'Població de sortida (en cotxe)', 'value' => old('origin_place', (string) $prefs['origin_place']), 'help' => 'Només la població o el barri; no cal l\'adreça exacta.']) ?>
    </div>
  </section>

  <section class="panel grid gap-5" aria-labelledby="pref-pressupost">
    <h2 id="pref-pressupost" class="text-xl">Pressupost i distància</h2>
    <div class="grid gap-4 sm:grid-cols-2">
      <?= $view->partial('components.field', ['name' => 'budget_per_night', 'label' => 'Allotjament per nit (€)', 'type' => 'number', 'required' => true, 'value' => old('budget_per_night', (string) intdiv((int) $prefs['budget_per_night_cents'], 100))]) ?>
      <?= $view->partial('components.field', ['name' => 'getaway_max', 'label' => 'Màxim per escapada (€)', 'type' => 'number', 'required' => true, 'value' => old('getaway_max', (string) intdiv((int) $prefs['getaway_max_cents'], 100)), 'help' => 'Total per a tota la família.']) ?>
      <?= $view->partial('components.field', ['name' => 'trip_max_travel_hours', 'label' => 'Trajecte màxim en viatges (hores)', 'required' => true, 'value' => old('trip_max_travel_hours', $hours($prefs['trip_max_travel_minutes']))]) ?>
      <?= $view->partial('components.field', ['name' => 'getaway_max_travel_hours', 'label' => 'Trajecte màxim en escapades (hores)', 'required' => true, 'value' => old('getaway_max_travel_hours', $hours($prefs['getaway_max_travel_minutes']))]) ?>
    </div>
  </section>

  <section class="panel grid gap-5" aria-labelledby="pref-tipus">
    <h2 id="pref-tipus" class="text-xl">Com us agrada viatjar</h2>
    <?= $view->partial('components.checks', ['name' => 'trip_types', 'legend' => 'Tipus de viatge', 'options' => $catalog['trip_types'], 'selected' => $list('trip_types'), 'help' => 'Si no en marqueu cap, es tenen en compte tots.']) ?>
    <?= $view->partial('components.checks', ['name' => 'lodging_types', 'legend' => 'Allotjament', 'options' => $catalog['lodging_types'], 'selected' => $list('lodging_types'), 'help' => 'Si no en marqueu cap, es tenen en compte tots.']) ?>
    <?= $view->partial('components.checks', ['name' => 'transport_modes', 'legend' => 'Mitjans de transport', 'options' => $catalog['transport_modes'], 'selected' => $list('transport_modes')]) ?>
  </section>

  <section class="panel grid gap-5" aria-labelledby="pref-infants">
    <h2 id="pref-infants" class="text-xl">Infants i activitats</h2>
    <div class="grid gap-4 sm:grid-cols-2">
      <?= $view->partial('components.select', ['name' => 'child_effort_level', 'label' => 'Esforç màxim', 'options' => $catalog['effort_levels'], 'value' => old('child_effort_level', (string) $prefs['child_effort_level'])]) ?>
      <?= $view->partial('components.field', ['name' => 'child_effort_max_minutes', 'label' => 'Durada màxima d\'una activitat (minuts)', 'type' => 'number', 'required' => true, 'value' => old('child_effort_max_minutes', (string) $prefs['child_effort_max_minutes'])]) ?>
    </div>
    <?= $view->partial('components.checks', ['name' => 'child_interests', 'legend' => 'Interessos', 'options' => $catalog['child_interests'], 'selected' => $list('child_interests')]) ?>
  </section>

  <section class="panel grid gap-5" aria-labelledby="pref-escapades">
    <h2 id="pref-escapades" class="text-xl">Escapades de cap de setmana</h2>
    <?= $view->partial('components.checks', ['name' => 'getaway_scope', 'legend' => 'On busquem escapades', 'options' => $catalog['getaway_scope'], 'selected' => $list('getaway_scope')]) ?>
    <div class="check">
      <input type="hidden" name="getaway_weekly_email" value="0">
      <input type="checkbox" id="getaway_weekly_email" name="getaway_weekly_email" value="1"<?= $weekly ? ' checked' : '' ?>>
      <label for="getaway_weekly_email">Envieu-nos propostes d'escapada cada divendres per correu</label>
    </div>
  </section>

  <div class="flex flex-wrap gap-3">
    <button type="submit" class="btn-primary">Desa les preferències</button>
    <a href="/familia" class="btn-ghost">Cancel·la</a>
  </div>
</form>
