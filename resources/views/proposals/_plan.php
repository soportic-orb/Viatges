<?php
/**
 * Pla dia a dia detallat (0.8.0): franges del dia amb parades, on dinar i sopar, mapa de cada dia i
 * passeig pel nucli antic. Tots els llocs vénen de les dades d'OSM desades en compondre el pla.
 *
 * @var \App\Core\View $view
 * @var list<array<string, mixed>> $days Línies de tipus «day»
 * @var array<string, mixed> $composition
 * @var array{lat: float, lon: float}|null $center Centre de la destinació
 */
use App\Services\Engine\MealPicker;
use App\Services\Engine\ProposalPresenter;

$center ??= null;
$searching = ($composition['meals_requested_on'] ?? null) !== null;

$parts = [
    'morning' => [t('Matí'), 'sun-high'],
    'afternoon' => [t('Tarda'), 'sunset-2'],
    'evening' => [t('Vespre'), 'moon-stars'],
];
$paces = ['calm' => t('Ritme tranquil'), 'balanced' => t('Ritme equilibrat'), 'active' => t('Ritme actiu')];
$types = catalog('activity_subtypes') + [
    'restaurant' => t('Restaurant'), 'cafe' => t('Cafeteria'), 'ice_cream' => t('Gelateria'),
    'monument' => t('Monument'), 'archaeological_site' => t('Jaciment arqueològic'), 'ruins' => t('Restes històriques'),
    'city_gate' => t('Portal'), 'cathedral' => t('Catedral'), 'square' => t('Plaça'),
];
$link = static function (array $place): ?array {
    if (!empty($place['url'])) {
        return [(string) $place['url'], t('Web')];
    }
    if (!empty($place['osm_ref'])) {
        return ['https://www.openstreetmap.org/' . $place['osm_ref'], t('Al mapa d\'OSM')];
    }
    return null;
};
$placeLine = static function (array $place) use ($types, $link): string {
    $kind = $types[$place['type']] ?? '';
    $cuisine = !empty($place['cuisine']) ? ' · ' . str_replace(['_', ';'], [' ', ', '], (string) $place['cuisine']) : '';
    $out = e($place['name']) . ' <span class="text-ink-soft">· ' . e($kind . $cuisine) . '</span>';
    $l = $link($place);
    if ($l !== null) {
        $out .= ' <a href="' . e($l[0]) . '" rel="noopener noreferrer" target="_blank" class="text-sm">' . e($l[1])
            . '<span class="sr-only"> ' . e(t('de :name (s\'obre en una pestanya nova)', ['name' => $place['name']])) . '</span></a>';
    }
    return $out;
};
$point = static fn (array $place, string $type, ?int $number, array $lines = []): array => [
    'type' => $type, 'lat' => (float) $place['lat'], 'lon' => (float) $place['lon'], 'title' => (string) $place['name'],
    'number' => $number, 'lines' => array_values(array_filter($lines)),
    'links' => ($l = $link($place)) !== null ? [['href' => $l[0], 'label' => $l[1]]] : [],
];
?>
<ol class="mt-3 grid gap-4">
  <?php foreach ($days as $day): ?>
    <?php
      $d = (array) ($day['data'] ?? []);
      $mapPoints = [];
      $route = [];
      $n = 0;
    ?>
    <li class="panel">
      <p class="kicker"><?= e(t('Dia :n', ['n' => (int) $day['day_number']])) ?><?php if (isset($paces[$d['pace'] ?? ''])): ?> · <?= e($paces[$d['pace']]) ?><?php endif; ?></p>
      <h4 class="mt-1 text-lg font-semibold"><?= e((string) (localized($d, 'title') ?: $day['title'])) ?></h4>
      <p class="mt-1 text-ink-soft"><?= e((string) localized($d, 'summary')) ?></p>

      <?php foreach ((array) ($d['slots'] ?? []) as $slot): ?>
        <?php [$partLabel, $partIcon] = $parts[$slot['part']] ?? [t('Durant el dia'), 'clock']; ?>
        <section class="mt-5">
          <h5 class="flex items-center gap-2 font-semibold"><?= icon($partIcon, 'size-5 text-accent-ink') ?><?= e($partLabel) ?></h5>
          <ol class="mt-2 grid gap-3 border-l-2 border-line pl-4">
            <?php foreach ((array) $slot['stops'] as $stop): ?>
              <?php
                $n++;
                $place = (array) $stop['place'];
                $mapPoints[] = $point($place, 'stop', $n, [($types[$place['type']] ?? ''),
                    trim(($stop['time'] ?? '') . ' · ' . ProposalPresenter::minutes((int) $stop['duration_min']), ' ·')]);
                $route[] = [(float) $place['lat'], (float) $place['lon']];
              ?>
              <li class="relative">
                <span class="map-pin map-pin--stop absolute -left-[1.85rem] top-0 size-6 text-[11px]" aria-hidden="true"><?= e($n) ?></span>
                <p class="font-semibold"><?= $placeLine($place) ?></p>
                <p class="text-sm text-ink-soft">
                  <?php if (!empty($stop['time'])): ?><?= e(t('Cap a les :time', ['time' => $stop['time']])) ?> · <?php endif; ?>
                  <?= e(t('Uns :duration', ['duration' => ProposalPresenter::minutes((int) $stop['duration_min'])])) ?>
                </p>
                <p class="mt-1 text-sm"><?= e((string) localized($stop, 'why')) ?></p>
              </li>
            <?php endforeach; ?>
          </ol>
        </section>
      <?php endforeach; ?>

      <div class="mt-5 grid gap-4 sm:grid-cols-2">
        <?php foreach (['lunch' => [t('On dinar'), t('Dinar')], 'dinner' => [t('On sopar'), t('Sopar')]] as $meal => [$mealTitle, $mealLabel]): ?>
          <section>
            <h5 class="flex items-center gap-2 font-semibold"><?= icon('tools-kitchen-2', 'size-5 text-accent-ink') ?><?= e($mealTitle) ?></h5>
            <?php $options = (array) ($d[$meal] ?? []); ?>
            <?php if ($options === []): ?>
              <?php
                // Sense restaurants: si encara s'estan buscant, es diu; si no n'hi ha, enllaç al mapa d'OSM a la zona del dia.
                $anchor = $d['meal_anchors'][$meal] ?? ($center !== null ? MealPicker::anchors($d, $center)[$meal] : null);
              ?>
              <p class="mt-1 text-sm text-ink-soft"><?= e(!isset($d['meals_checked_on']) && $searching
                  ? t('Estem buscant on menjar a prop de les parades d\'aquest dia. Torneu-hi d\'aquí a una estona.')
                  : t('No hem trobat restaurants a prop d\'aquestes parades a OpenStreetMap.')) ?></p>
              <?php if (is_array($anchor) && isset($anchor['lat'], $anchor['lon'])): ?>
                <?php $mapUrl = sprintf('https://www.openstreetmap.org/?mlat=%1$.5F&mlon=%2$.5F#map=18/%1$.5F/%2$.5F', (float) $anchor['lat'], (float) $anchor['lon']); ?>
                <a href="<?= e($mapUrl) ?>" rel="noopener noreferrer" target="_blank" class="btn-ghost mt-2 inline-flex text-sm">
                  <?= icon('search', 'size-4') ?><?= e(t('Busca restaurants a prop')) ?><span class="sr-only"> <?= e(t('(s\'obre en una pestanya nova)')) ?></span>
                </a>
              <?php endif; ?>
            <?php else: ?>
              <ul class="mt-1 grid gap-1 text-sm">
                <?php foreach ($options as $place): ?>
                  <?php $mapPoints[] = $point($place, 'meal', null, [$mealLabel, $types[$place['type']] ?? '', (string) ($place['opening_hours'] ?? '')]); ?>
                  <li><?= $placeLine($place) ?><?php if (!empty($place['opening_hours'])): ?><br><span class="text-xs text-ink-soft"><?= e(t('Horari a OSM: :hours', ['hours' => $place['opening_hours']])) ?></span><?php endif; ?></li>
                <?php endforeach; ?>
              </ul>
            <?php endif; ?>
          </section>
        <?php endforeach; ?>
      </div>

      <?php if ($mapPoints !== []): ?>
        <details class="mt-5">
          <summary class="btn-ghost inline-flex cursor-pointer text-sm"><?= icon('map-pin', 'size-4') ?><?= e(t('Mapa del dia')) ?></summary>
          <div class="mt-3">
            <?= $view->partial('components.map', ['id' => 'mapa-dia-' . (int) $day['day_number'], 'class' => 'map-sm',
                'label' => t('Mapa del dia :n', ['n' => (int) $day['day_number']]), 'data' => ['points' => $mapPoints, 'route' => $route]]) ?>
          </div>
        </details>
      <?php endif; ?>
    </li>
  <?php endforeach; ?>
</ol>

<?php $walk = $composition['walk'] ?? null; ?>
<?php if (is_array($walk) && !empty($walk['points'])): ?>
  <section class="panel mt-6" aria-labelledby="passeig">
    <p class="kicker"><?= e(t('Passeig a peu')) ?> · <?= e(t(':km km aprox.', ['km' => number_format(max(0.1, (int) $walk['distance_m'] / 1000), 1, ',', '.')])) ?></p>
    <h4 id="passeig" class="mt-1 text-lg font-semibold"><?= e((string) localized($walk, 'title')) ?></h4>
    <p class="mt-1 text-ink-soft"><?= e((string) localized($walk, 'intro')) ?></p>
    <ol class="mt-3 grid gap-2">
      <?php $walkPoints = []; $walkRoute = []; ?>
      <?php foreach ($walk['points'] as $i => $place): ?>
        <?php
          $walkPoints[] = $point($place, 'stop', $i + 1, [$types[$place['type']] ?? '']);
          $walkRoute[] = [(float) $place['lat'], (float) $place['lon']];
        ?>
        <li class="flex items-start gap-3">
          <span class="map-pin map-pin--stop size-6 shrink-0 text-[11px]" aria-hidden="true"><?= e($i + 1) ?></span>
          <span><?= $placeLine($place) ?></span>
        </li>
      <?php endforeach; ?>
    </ol>
    <div class="mt-4">
      <?= $view->partial('components.map', ['id' => 'mapa-passeig', 'class' => 'map-sm', 'label' => t('Mapa del passeig'),
          'data' => ['points' => $walkPoints, 'route' => $walkRoute]]) ?>
    </div>
    <p class="mt-2 text-xs text-ink-soft"><?= e(t('Distància en línia recta entre punts: a peu serà una mica més llarga.')) ?></p>
  </section>
<?php endif; ?>
