<?php

declare(strict_types=1);

namespace App\Http\Controllers\Planner;

use App\Core\Request;
use App\Core\Response;
use App\Http\Controllers\Controller;
use App\Repositories\ActivityRepository;
use App\Repositories\Family\ActivityCustomRepository;
use App\Repositories\Family\PreferencesRepository;
use App\Repositories\Family\ProposalRepository;
use App\Services\Engine\ActivityRegions;
use App\Services\Engine\ProposalPresenter;
use App\Services\Family\OriginLocator;
use App\Services\Geo\SpainRegions;

/**
 * Vista de mapa: viatges (blau fosc), escapades (blau clar) i activitats (verd) de la família activa.
 * Només dades de la família (propostes i activitats pròpies via repositoris amb àmbit) i el catàleg
 * global d'activitats, sense les que la família ha amagat.
 */
final class MapController extends Controller
{
    public const TYPES = ['viatges' => 'trip', 'escapades' => 'getaway', 'activitats' => 'activity'];
    private const DEFAULT_HOME = [41.39, 2.17];
    /** Activitats del catàleg al mapa (les més properes a casa o de la zona triada). */
    private const ACTIVITY_LIMIT = 300;

    /** GET /mapa?tipus=escapades|viatges|activitats&zona=girona */
    public function index(Request $request): Response
    {
        $only = self::TYPES[(string) $request->query('tipus', '')] ?? null;
        $prefs = (new PreferencesRepository())->current();
        // Activitats de la comunitat autònoma de la família (o d'una de les seves zones, ?zona=).
        $code = OriginLocator::regionOf($prefs);
        $union = SpainRegions::union($code);
        $zone = (string) $request->query('zona', '');
        $regions = ActivityRegions::all();
        $inRegion = in_array($zone, SpainRegions::zonesOf($code), true) && count(SpainRegions::zonesOf($code)) > 1;
        $bbox = $inRegion ? $regions[$zone] : $union;
        $zone = $inRegion ? $zone : (string) SpainRegions::communities()[$code]['key'];
        $center = [round(($union[0] + $union[2]) / 2, 4), round(($union[1] + $union[3]) / 2, 4)];

        $hasHome = ($prefs['origin_lat'] ?? null) !== null && ($prefs['origin_lon'] ?? null) !== null;
        $home = $hasHome ? [(float) $prefs['origin_lat'], (float) $prefs['origin_lon']] : ($code === 'CT' ? self::DEFAULT_HOME : $center);

        $points = [];
        if ($hasHome) {
            $points[] = ['type' => 'home', 'lat' => $home[0], 'lon' => $home[1],
                'title' => t('Casa'), 'lines' => array_filter([(string) ($prefs['origin_place'] ?? '')])];
        }
        $counts = ['trip' => 0, 'getaway' => 0, 'activity' => 0];
        foreach ($this->proposalPoints() as $point) {
            $counts[$point['type']] += count($point['links']);
            $points[] = $point;
        }
        // «Mostrar al mapa» d'una activitat (?activitat=ID del catàleg o ?propia=ID de la família).
        $focusId = ctype_digit((string) $request->query('activitat', '')) ? (int) $request->query('activitat') : null;
        $focusOwn = ctype_digit((string) $request->query('propia', '')) ? (int) $request->query('propia') : null;
        if ($focusId !== null || $focusOwn !== null) {
            $only = 'activity';
        }
        foreach ($this->activityPoints($bbox, $home, $zone, $focusId, $focusOwn) as $point) {
            $counts['activity']++;
            $points[] = $point;
        }

        return $this->view('map.index', [
            'title' => t('Mapa'),
            'data' => ['points' => array_values($points), 'center' => $code === 'CT' ? [41.7, 1.8] : $center, 'zoom' => 8],
            'counts' => $counts,
            'visible' => $only === null ? array_values(self::TYPES) : [$only],
            'zone' => $zone,
            'regionKey' => (string) SpainRegions::communities()[$code]['key'],
            'regionName' => SpainRegions::name($code),
        ]);
    }

    /**
     * Una marca per destinació i tipus; a la finestra, cada proposta amb dates, preu i enllaç.
     *
     * @return list<array<string, mixed>>
     */
    private function proposalPoints(): array
    {
        $byPlace = [];
        foreach ((new ProposalRepository())->upcoming(200) as $p) {
            if ($p['lat'] === null || $p['lon'] === null) {
                continue;
            }
            $key = $p['kind'] . '|' . $p['destination_key'];
            $byPlace[$key] ??= [
                'type' => $p['kind'] === 'trip' ? 'trip' : 'getaway',
                'lat' => (float) $p['lat'],
                'lon' => (float) $p['lon'],
                'title' => (string) $p['destination_name'],
                'lines' => [$p['kind'] === 'trip' ? t('Viatge') : t('Escapada')],
                'links' => [],
            ];
            $price = (int) $p['total_cents'] > 0
                ? ((int) $p['total_is_estimate'] === 1 ? t('aprox. :price', ['price' => format_eur((int) $p['total_cents'])]) : format_eur((int) $p['total_cents']))
                : null;
            $byPlace[$key]['links'][] = ['href' => '/propostes/' . (int) $p['id'],
                'label' => ProposalPresenter::dates($p) . ($price !== null ? ' · ' . $price : '')];
        }
        // Una sola proposta: dates com a text i botó; diverses: cada data és l'enllaç a la seva fitxa.
        foreach ($byPlace as &$place) {
            if (count($place['links']) === 1) {
                $place['lines'][] = $place['links'][0]['label'];
                $place['links'] = [['href' => $place['links'][0]['href'], 'label' => t('Veure la proposta'), 'primary' => true]];
            }
        }
        unset($place);
        return array_values($byPlace);
    }

    /**
     * Preferides i pròpies sempre; de la resta, les més properes a casa dins la zona.
     *
     * @param array{0: float, 1: float, 2: float, 3: float} $bbox
     * @param array{0: float, 1: float} $home
     * @return list<array<string, mixed>>
     */
    private function activityPoints(array $bbox, array $home, string $zone, ?int $focusId = null, ?int $focusOwn = null): array
    {
        $custom = new ActivityCustomRepository();
        $flags = $custom->flags();
        $kinds = catalog('activity_subtypes');
        $points = [];
        $shown = 0;
        $favorites = array_keys(array_filter($flags, static fn (array $f): bool => $f['is_favorite'] && !$f['is_hidden']));
        $repo = new ActivityRepository();
        $rows = $repo->inBox($bbox, $home[0], $home[1], 1500);
        $extra = $focusId !== null ? array_merge($favorites, [$focusId]) : $favorites;
        foreach (array_unique($extra) as $id) {
            if (!in_array($id, array_map('intval', array_column($rows, 'id')), true) && ($a = $repo->find((int) $id)) !== null) {
                $rows[] = $a + ['distance_m' => null];
            }
        }
        foreach ($rows as $a) {
            $flag = $flags[(int) $a['id']] ?? ['is_hidden' => false, 'is_favorite' => false];
            $isFocus = (int) $a['id'] === $focusId;
            if (!$isFocus && ($flag['is_hidden'] || (!$flag['is_favorite'] && $shown >= self::ACTIVITY_LIMIT))) {
                continue;
            }
            $shown += (int) (!$flag['is_favorite'] && !$isFocus);
            $links = [];
            if (!empty($a['url'])) {
                $links[] = ['href' => (string) $a['url'], 'label' => t('Web del lloc'), 'primary' => true];
            }
            if ($a['source'] === 'osm' && preg_match('#^(node|way|relation)/\d+$#', (string) $a['source_ref'])) {
                $links[] = ['href' => 'https://www.openstreetmap.org/' . $a['source_ref'], 'label' => t('Veure a OpenStreetMap')];
            }
            $links[] = ['href' => '/activitats/' . (int) $a['id'], 'label' => t('Veure la fitxa')];
            $points[] = [
                'type' => 'activity',
                'lat' => (float) $a['lat'],
                'lon' => (float) $a['lon'],
                'title' => (string) $a['name'],
                'focus' => $isFocus,
                'lines' => array_values(array_filter([
                    ($kinds[$a['subtype']] ?? t('Activitat')) . ($flag['is_favorite'] ? ' · ' . t('Preferida') : ''),
                    $a['place_name'] ?? $a['locality'] ?? null,
                    $a['distance_m'] !== null ? t('A :km km de casa', ['km' => number_format((float) $a['distance_m'] / 1000, 0, ',', '.')]) : null,
                ])),
                'links' => $links,
            ];
        }
        foreach ($custom->ownInBox($bbox, $home[0], $home[1]) as $own) {
            $points[] = [
                'type' => 'activity',
                'lat' => (float) $own['lat'],
                'lon' => (float) $own['lon'],
                'title' => (string) $own['name'],
                'focus' => (int) $own['id'] === $focusOwn,
                'lines' => array_values(array_filter([t('Pròpia'), (string) ($own['zone_label'] ?? ''), (string) ($own['note'] ?? '')])),
                'links' => array_values(array_filter([
                    !empty($own['url']) && preg_match('#^https?://#i', (string) $own['url']) ? ['href' => (string) $own['url'], 'label' => t('Web del lloc'), 'primary' => true] : null,
                    ['href' => '/activitats?' . http_build_query(['zona' => $zone]), 'label' => t('Veure a Activitats')],
                ])),
            ];
        }
        return $points;
    }
}
