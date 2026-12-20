<?php
/** @var \App\Core\View $view */
/** @var list<array<string, mixed>> $quotas */
/** @var list<array<string, mixed>> $ai */
/** @var list<array<string, mixed>> $fuel */
/** @var list<array<string, mixed>> $tolls */
$view->extends('admin.layout', ['title' => 'Consum i quotes']);
$names = [
    'serpapi' => 'SerpApi (vols i hotels)', 'liteapi' => 'LiteAPI (disponibilitat)', 'ors' => 'OpenRouteService (rutes)',
    'ors_geocode' => 'OpenRouteService (geocodificació)', 'overpass' => 'Overpass (llocs)', 'wikivoyage' => 'Wikivoyage',
    'unsplash' => 'Unsplash', 'openverse' => 'Openverse', 'commons' => 'Wikimedia Commons', 'fuel' => 'Preus de carburant',
];
$fuelNames = ['gasoline_95' => 'Gasolina 95', 'gasoline_98' => 'Gasolina 98', 'diesel' => 'Gasoil', 'lpg' => 'GLP'];
$limit = fn (mixed $v): string => $v === null ? '—' : number_format((int) $v, 0, ',', '.');
$usd = fn (int $micro): string => number_format($micro / 1_000_000, 4, ',', '.') . ' $';
?>
<h1 class="text-4xl">Consum i <em>quotes</em></h1>
<p class="mt-2 max-w-2xl text-ink-soft">Crides reals als proveïdors del període en curs (UTC). Les respostes servides des de la memòria cau compartida no gasten quota. Un límit buit vol dir «sense límit».</p>

<h2 class="section-title mt-8">Quotes dels proveïdors</h2>
<div class="table-wrap mt-3">
  <table class="table">
    <caption class="sr-only">Quotes i ús per proveïdor</caption>
    <thead>
      <tr>
        <th scope="col">Proveïdor</th><th scope="col">Hora</th><th scope="col">Dia</th><th scope="col">Mes</th>
        <th scope="col">Reserva alertes</th><th scope="col">Per família</th><th scope="col">Memòria cau (mes)</th><th scope="col">Estimats (mes)</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($quotas as $q): ?>
        <tr>
          <th scope="row" class="font-semibold"><?= e($names[$q['provider']] ?? $q['provider']) ?></th>
          <td class="whitespace-nowrap"><?= e($q['used_hour']) ?> / <?= e($limit($q['hourly_limit'])) ?></td>
          <td class="whitespace-nowrap"><?= e($q['used_day']) ?> / <?= e($limit($q['daily_limit'])) ?></td>
          <td class="whitespace-nowrap"><?= e($q['used_month']) ?> / <?= e($limit($q['monthly_limit'])) ?></td>
          <td><?= e($limit($q['alert_reserve'])) ?></td>
          <td><?= e($limit($q['default_family_limit'])) ?></td>
          <td><?= e($q['cache_hits_month']) ?></td>
          <td><?= e($q['estimates_month']) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<details class="panel mt-4">
  <summary class="cursor-pointer font-semibold">Edita una quota</summary>
  <div class="mt-4 grid gap-6">
    <?php foreach ($quotas as $q): ?>
      <form method="post" action="/admin/consum/<?= e($q['provider']) ?>" class="grid gap-3 border-t border-line pt-4 sm:grid-cols-3 lg:grid-cols-6" novalidate>
        <?= csrf_field() ?>
        <p class="font-semibold sm:col-span-3 lg:col-span-6"><?= e($names[$q['provider']] ?? $q['provider']) ?></p>
        <?php foreach (['hourly_limit' => 'Per hora', 'daily_limit' => 'Per dia', 'monthly_limit' => 'Per mes',
            'alert_reserve' => 'Reserva alertes', 'default_family_limit' => 'Per família i mes'] as $field => $label): ?>
          <div>
            <label class="field-label" for="q-<?= e($q['provider'] . '-' . $field) ?>"><?= e($label) ?></label>
            <input class="field-input" type="number" min="0" inputmode="numeric" id="q-<?= e($q['provider'] . '-' . $field) ?>"
              name="<?= e($field) ?>" value="<?= e($q[$field] ?? '') ?>">
          </div>
        <?php endforeach; ?>
        <div class="flex items-end"><button type="submit" class="btn-primary">Desa</button></div>
      </form>
    <?php endforeach; ?>
  </div>
</details>

<h2 class="section-title mt-10">Claude aquest mes</h2>
<div class="table-wrap mt-3">
  <table class="table">
    <caption class="sr-only">Consum de Claude per model</caption>
    <thead><tr><th scope="col">Model</th><th scope="col">Crides</th><th scope="col">Tokens d'entrada</th><th scope="col">Tokens de sortida</th><th scope="col">Lectura de memòria cau</th><th scope="col">Errors</th><th scope="col">Cost estimat</th></tr></thead>
    <tbody>
      <?php if ($ai === []): ?>
        <tr><td colspan="7" class="text-ink-soft">Encara no hi ha consum aquest mes.</td></tr>
      <?php endif; ?>
      <?php foreach ($ai as $row): ?>
        <tr>
          <th scope="row" class="font-semibold"><?= e($row['model'] ?? '—') ?></th>
          <td><?= e($row['calls']) ?></td>
          <td><?= e(number_format((int) $row['input_tokens'], 0, ',', '.')) ?></td>
          <td><?= e(number_format((int) $row['output_tokens'], 0, ',', '.')) ?></td>
          <td><?= e(number_format((int) $row['cache_read_tokens'], 0, ',', '.')) ?></td>
          <td><?= e($row['failures']) ?></td>
          <td class="whitespace-nowrap"><?= e($usd((int) $row['cost_micro_usd'])) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<div class="mt-10 grid grid-cols-[minmax(0,1fr)] gap-8 xl:grid-cols-2">
  <section aria-labelledby="carburant" class="min-w-0">
    <h2 id="carburant" class="section-title">Preu del carburant</h2>
    <div class="table-wrap mt-3">
      <table class="table">
        <caption class="sr-only">Últim preu conegut per país i carburant</caption>
        <thead><tr><th scope="col">País</th><th scope="col">Carburant</th><th scope="col">€/l</th><th scope="col">Data</th><th scope="col">Font</th></tr></thead>
        <tbody>
          <?php foreach ($fuel as $f): ?>
            <tr>
              <td><?= e($f['country']) ?></td>
              <td><?= e($fuelNames[$f['fuel_type']] ?? $f['fuel_type']) ?></td>
              <td><?= e(number_format((int) $f['price_milli'] / 1000, 3, ',', '.')) ?></td>
              <td class="whitespace-nowrap"><?= e(format_date((string) $f['date'])) ?></td>
              <td><?= e($f['source'] === 'reference' ? 'Referència' : $f['source']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>

  <section aria-labelledby="peatges" class="min-w-0">
    <h2 id="peatges" class="section-title">Peatges estimats</h2>
    <p class="mt-1 text-sm text-ink-soft">Cèntims per km de trajecte. S'apliquen si el perfil de transport no evita els peatges; sempre es mostren com a estimats.</p>
    <div class="table-wrap mt-3">
      <table class="table">
        <caption class="sr-only">Peatges per país i vehicle</caption>
        <thead><tr><th scope="col">País</th><th scope="col">Vehicle</th><th scope="col">c/km</th></tr></thead>
        <tbody>
          <?php foreach ($tolls as $t): ?>
            <tr>
              <td><?= e($t['country']) ?></td>
              <td><?= e($t['vehicle_class'] === 'campervan' ? 'Autocaravana' : 'Cotxe') ?></td>
              <td><?= e(number_format((float) $t['cents_per_km'], 2, ',', '.')) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <form method="post" action="/admin/consum/peatges" class="panel mt-4 grid gap-4 sm:grid-cols-4" novalidate>
      <?= csrf_field() ?>
      <?= $view->partial('components.field', ['name' => 'country', 'label' => 'País (ISO)', 'required' => true]) ?>
      <?= $view->partial('components.select', ['name' => 'vehicle_class', 'label' => 'Vehicle', 'options' => ['car' => 'Cotxe', 'campervan' => 'Autocaravana'], 'required' => true]) ?>
      <?= $view->partial('components.field', ['name' => 'cents_per_km', 'label' => 'Cèntims per km', 'required' => true]) ?>
      <div class="flex items-end"><button type="submit" class="btn-primary">Desa</button></div>
    </form>
  </section>
</div>
