<?php
/**
 * Mapa de Leaflet. La pàgina ha d'incloure els recursos a la secció `head` (partials.map-assets).
 *
 * @var string $id Identificador únic del mapa
 * @var string $label Nom accessible del mapa
 * @var array<string, mixed> $data Punts (type, lat, lon, title, lines, links, number) i opcionalment route i center
 * @var string|null $class Classes extra (p. ex. map-sm)
 */
$map = (array) \App\Core\Config::get('providers.map', []);
$tiles = !empty($map['proxy']) ? '/mapa/teseles/{z}/{x}/{y}' : (string) ($map['tile_url'] ?? '');
$json = json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
?>
<div id="<?= e($id) ?>" class="map <?= e($class ?? '') ?>" role="region" aria-label="<?= e($label) ?>" data-map data-map-data="<?= e($id) ?>-dades"
  data-tiles="<?= e($tiles) ?>" data-attribution="<?= e($map['attribution'] ?? '') ?>" data-max-zoom="<?= e($map['max_zoom'] ?? 19) ?>" data-sprite="<?= e(asset('assets/icons/sprite.svg')) ?>"></div>
<script type="application/json" id="<?= e($id) ?>-dades"><?= $json ?></script>
<p class="mt-2 text-xs text-ink-soft"><?= th('Mapa: © :osm. :fix', [
    'osm' => '<a href="https://www.openstreetmap.org/copyright" rel="noopener noreferrer">' . e(t('col·laboradors d\'OpenStreetMap')) . '</a>',
    'fix' => '<a href="https://www.openstreetmap.org/fixthemap" rel="noopener noreferrer">' . e(t('Informeu d\'un error al mapa')) . '</a>',
]) ?></p>
