<?php
/** @var \App\Core\View $view */
/** @var list<array<string, mixed>> $quotas */
/** @var list<array<string, mixed>> $ai */
/** @var list<array<string, mixed>> $fuel */
/** @var list<array<string, mixed>> $tolls */
$view->extends('admin.layout', ['title' => t('Consum i quotes')]);
$names = [
    'serpapi' => t('SerpApi (vols i hotels)'), 'liteapi' => t('LiteAPI (disponibilitat)'), 'ors' => t('OpenRouteService (rutes)'),
    'ors_geocode' => t('OpenRouteService (geocodificació)'), 'overpass' => t('Overpass (llocs)'), 'wikivoyage' => 'Wikivoyage',
    'claude' => 'Claude', 'unsplash' => 'Unsplash', 'openverse' => 'Openverse', 'commons' => 'Wikimedia Commons', 'fuel' => t('Preus de carburant'),
];
$fuelNames = ['gasoline_95' => t('Gasolina 95'), 'gasoline_98' => t('Gasolina 98'), 'diesel' => t('Gasoil'), 'lpg' => t('GLP')];
$limit = fn (mixed $v): string => $v === null ? '—' : number_format((int) $v, 0, ',', '.');
$usd = fn (int $micro): string => number_format($micro / 1_000_000, 4, ',', '.') . ' $';
?>
<h1 class="text-4xl"><?= th('Consum i :em', ['em' => '<em>' . e(t('quotes')) . '</em>']) ?></h1>
<p class="mt-2 max-w-2xl text-ink-soft"><?= e(t('Crides reals als proveïdors del període en curs (UTC). Les respostes servides des de la memòria cau compartida no gasten quota. Un límit buit vol dir «sense límit».')) ?></p>

<h2 class="section-title mt-8"><?= e(t('Quotes dels proveïdors')) ?></h2>
<div class="table-wrap mt-3">
  <table class="table">
    <caption class="sr-only"><?= e(t('Quotes i ús per proveïdor')) ?></caption>
    <thead>
      <tr>
        <th scope="col"><?= e(t('Proveïdor')) ?></th><th scope="col"><?= e(t('Hora')) ?></th><th scope="col"><?= e(t('Dia')) ?></th><th scope="col"><?= e(t('Mes')) ?></th>
        <th scope="col"><?= e(t('Reserva alertes')) ?></th><th scope="col"><?= e(t('Per família')) ?></th><th scope="col"><?= e(t('Memòria cau (mes)')) ?></th><th scope="col"><?= e(t('Estimats (mes)')) ?></th>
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
  <summary class="cursor-pointer font-semibold"><?= e(t('Edita una quota')) ?></summary>
  <div class="mt-4 grid gap-6">
    <?php foreach ($quotas as $q): ?>
      <form method="post" action="/admin/consum/<?= e($q['provider']) ?>" class="grid gap-3 border-t border-line pt-4 sm:grid-cols-3 lg:grid-cols-6" novalidate>
        <?= csrf_field() ?>
        <p class="font-semibold sm:col-span-3 lg:col-span-6"><?= e($names[$q['provider']] ?? $q['provider']) ?></p>
        <?php foreach (['hourly_limit' => t('Per hora'), 'daily_limit' => t('Per dia'), 'monthly_limit' => t('Per mes'),
            'alert_reserve' => t('Reserva alertes'), 'default_family_limit' => t('Per família i mes')] as $field => $label): ?>
          <div>
            <label class="field-label" for="q-<?= e($q['provider'] . '-' . $field) ?>"><?= e($label) ?></label>
            <input class="field-input" type="number" min="0" inputmode="numeric" id="q-<?= e($q['provider'] . '-' . $field) ?>"
              name="<?= e($field) ?>" value="<?= e($q[$field] ?? '') ?>">
          </div>
        <?php endforeach; ?>
        <div class="flex items-end"><button type="submit" class="btn-primary"><?= e(t('Desa')) ?></button></div>
      </form>
    <?php endforeach; ?>
  </div>
</details>

<h2 class="section-title mt-10"><?= e(t('Claude aquest mes')) ?></h2>
<div class="table-wrap mt-3">
  <table class="table">
    <caption class="sr-only"><?= e(t('Consum de Claude per model')) ?></caption>
    <thead><tr><th scope="col"><?= e(t('Model')) ?></th><th scope="col"><?= e(t('Crides')) ?></th><th scope="col"><?= e(t('Tokens d\'entrada')) ?></th><th scope="col"><?= e(t('Tokens de sortida')) ?></th><th scope="col"><?= e(t('Lectura de memòria cau')) ?></th><th scope="col"><?= e(t('Errors')) ?></th><th scope="col"><?= e(t('Cost estimat')) ?></th></tr></thead>
    <tbody>
      <?php if ($ai === []): ?>
        <tr><td colspan="7" class="text-ink-soft"><?= e(t('Encara no hi ha consum aquest mes.')) ?></td></tr>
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

<div class="mt-10 grid grid-cols-[minmax(0,1fr)] gap-8 2xl:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]">
  <section aria-labelledby="per-familia" class="min-w-0">
    <h2 id="per-familia" class="section-title"><?= e(t('Claude per família aquest mes')) ?></h2>
    <div class="table-wrap mt-3">
      <table class="table">
        <thead><tr><th scope="col"><?= e(t('Família')) ?></th><th scope="col"><?= e(t('Crides')) ?></th><th scope="col"><?= e(t('Cost estimat')) ?></th></tr></thead>
        <tbody>
          <?php foreach ($byFamily as $row): ?>
            <tr>
              <th scope="row" class="font-semibold"><?= e($row['family_id'] === null ? t('Sistema o famílies esborrades') : ($row['name'] ?? '—')) ?></th>
              <td><?= e($row['calls']) ?></td>
              <td class="whitespace-nowrap"><?= e($usd((int) $row['cost_micro_usd'])) ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if ($byFamily === []): ?><tr><td colspan="3" class="text-ink-soft"><?= e(t('Encara no hi ha consum aquest mes.')) ?></td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>

  <section aria-labelledby="memoria-cau" class="min-w-0">
    <h2 id="memoria-cau" class="section-title"><?= e(t('Proveïdors aquest mes')) ?></h2>
    <div class="table-wrap mt-3">
      <table class="table">
        <thead><tr><th scope="col"><?= e(t('Proveïdor')) ?></th><th scope="col"><?= e(t('Peticions')) ?></th><th scope="col"><?= e(t('De la memòria cau')) ?></th><th scope="col"><?= e(t('Estimats')) ?></th><th scope="col"><?= e(t('Errors')) ?></th></tr></thead>
        <tbody>
          <?php foreach ($providers as $row): $calls = max(1, (int) $row['calls']); ?>
            <tr>
              <th scope="row" class="font-semibold"><?= e($row['provider']) ?></th>
              <td><?= e($row['calls']) ?></td>
              <td class="whitespace-nowrap"><?= e(t(':n (:pct %)', ['n' => (int) $row['cache_hits'], 'pct' => (int) round(100 * (int) $row['cache_hits'] / $calls)])) ?></td>
              <td><?= e((int) $row['estimates'] + (int) $row['quota_hits']) ?></td>
              <td><?= e($row['errors']) ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if ($providers === []): ?><tr><td colspan="5" class="text-ink-soft"><?= e(t('Encara no hi ha consum aquest mes.')) ?></td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>
</div>

<section aria-labelledby="evolucio" class="mt-10">
  <h2 id="evolucio" class="section-title"><?= e(t('Últims 6 mesos')) ?></h2>
  <?php $max = max(1, ...array_map(static fn (array $m): int => (int) $m['cost_micro_usd'], $months ?: [['cost_micro_usd' => 1]])); ?>
  <div class="table-wrap mt-3">
    <table class="table">
      <thead><tr><th scope="col"><?= e(t('Mes')) ?></th><th scope="col"><?= e(t('Cost de Claude')) ?></th><th scope="col"><?= e(t('Crides externes')) ?></th><th scope="col"><?= e(t('Respostes de la memòria cau')) ?></th></tr></thead>
      <tbody>
        <?php foreach ($months as $m): ?>
          <tr>
            <th scope="row" class="whitespace-nowrap font-semibold"><?= e($m['ym']) ?></th>
            <td>
              <div class="flex items-center gap-3">
                <span class="w-24 shrink-0 whitespace-nowrap"><?= e($usd((int) $m['cost_micro_usd'])) ?></span>
                <progress class="progress-bar hidden h-2 flex-1 sm:block" max="100" value="<?= e((string) round(100 * (int) $m['cost_micro_usd'] / $max)) ?>" aria-hidden="true"></progress>
              </div>
            </td>
            <td><?= e($m['external_calls']) ?></td>
            <td><?= e($m['cache_hits']) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if ($months === []): ?><tr><td colspan="4" class="text-ink-soft"><?= e(t('Encara no hi ha consum.')) ?></td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<div class="mt-10 grid grid-cols-[minmax(0,1fr)] gap-8 xl:grid-cols-2">
  <section aria-labelledby="carburant" class="min-w-0">
    <h2 id="carburant" class="section-title"><?= e(t('Preu del carburant')) ?></h2>
    <div class="table-wrap mt-3">
      <table class="table">
        <caption class="sr-only"><?= e(t('Últim preu conegut per país i carburant')) ?></caption>
        <thead><tr><th scope="col"><?= e(t('País')) ?></th><th scope="col"><?= e(t('Carburant')) ?></th><th scope="col">€/l</th><th scope="col"><?= e(t('Data')) ?></th><th scope="col"><?= e(t('Font')) ?></th></tr></thead>
        <tbody>
          <?php foreach ($fuel as $f): ?>
            <tr>
              <td><?= e($f['country']) ?></td>
              <td><?= e($fuelNames[$f['fuel_type']] ?? $f['fuel_type']) ?></td>
              <td><?= e(number_format((int) $f['price_milli'] / 1000, 3, ',', '.')) ?></td>
              <td class="whitespace-nowrap"><?= e(format_date((string) $f['date'])) ?></td>
              <td><?= e($f['source'] === 'reference' ? t('Referència') : $f['source']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>

  <section aria-labelledby="peatges" class="min-w-0">
    <h2 id="peatges" class="section-title"><?= e(t('Peatges estimats')) ?></h2>
    <p class="mt-1 text-sm text-ink-soft"><?= e(t('Cèntims per km de trajecte. S\'apliquen si el perfil de transport no evita els peatges; sempre es mostren com a estimats.')) ?></p>
    <div class="table-wrap mt-3">
      <table class="table">
        <caption class="sr-only"><?= e(t('Peatges per país i vehicle')) ?></caption>
        <thead><tr><th scope="col"><?= e(t('País')) ?></th><th scope="col"><?= e(t('Vehicle')) ?></th><th scope="col"><?= e(t('c/km')) ?></th></tr></thead>
        <tbody>
          <?php foreach ($tolls as $t): ?>
            <tr>
              <td><?= e($t['country']) ?></td>
              <td><?= e($t['vehicle_class'] === 'campervan' ? t('Autocaravana') : t('Cotxe')) ?></td>
              <td><?= e(number_format((float) $t['cents_per_km'], 2, ',', '.')) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <form method="post" action="/admin/consum/peatges" class="panel mt-4 grid gap-4 sm:grid-cols-4" novalidate>
      <?= csrf_field() ?>
      <?= $view->partial('components.field', ['name' => 'country', 'label' => t('País (ISO)'), 'required' => true]) ?>
      <?= $view->partial('components.select', ['name' => 'vehicle_class', 'label' => t('Vehicle'), 'options' => ['car' => t('Cotxe'), 'campervan' => t('Autocaravana')], 'required' => true]) ?>
      <?= $view->partial('components.field', ['name' => 'cents_per_km', 'label' => t('Cèntims per km'), 'required' => true]) ?>
      <div class="flex items-end"><button type="submit" class="btn-primary"><?= e(t('Desa')) ?></button></div>
    </form>
  </section>
</div>
