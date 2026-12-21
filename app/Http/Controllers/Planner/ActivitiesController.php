<?php

declare(strict_types=1);

namespace App\Http\Controllers\Planner;

use App\Core\Auth;
use App\Core\Config;
use App\Core\FamilyContext;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Http\Controllers\Controller;
use App\Repositories\ActivityRepository;
use App\Repositories\Family\ActivityCustomRepository;
use App\Repositories\Family\PreferencesRepository;
use App\Repositories\Family\ProposalRepository;
use App\Services\Engine\ActivityCatalog;
use App\Services\Engine\ActivityRegions;
use App\Services\Engine\EngineProfile;
use App\Services\Family\OriginLocator;
use App\Services\Geo\SpainRegions;
use App\Services\Providers\CallContext;

/**
 * Activitats per a infants per zona: tota la comunitat autònoma de la família (per defecte) o una de les
 * seves zones, el voltant de casa i els destins proposats. A les zones de la comunitat la distància es
 * compta des de casa.
 * Cada família pot marcar-ne de preferides, amagar-ne i afegir-ne de pròpies.
 */
final class ActivitiesController extends Controller
{
    /** Coordenades per defecte si la família de Catalunya no ha indicat el punt de sortida (Barcelona). */
    private const DEFAULT_ORIGIN = [41.39, 2.17];
    private const PER_PAGE = 60;

    public function __construct(
        private readonly ActivityCustomRepository $custom = new ActivityCustomRepository(),
        private readonly ActivityRepository $activities = new ActivityRepository(),
    ) {
    }

    /** GET /activitats?zona=catalunya&edat=4&tipus=cultural&preferides=1&amagades=1&pagina=2 */
    public function index(Request $request): Response
    {
        $zones = $this->zones();
        $default = (string) array_key_first($zones);
        $zone = $zones[(string) $request->query('zona', $default)] ?? $zones[$default];
        $zoneKey = $zone['key'];

        $filters = [
            'age' => $this->ageFilter($request->query('edat')),
            'kind' => in_array($request->query('tipus'), ['cultural', 'sport'], true) ? (string) $request->query('tipus') : null,
            'favorites' => $request->query('preferides') === '1',
            'hidden' => $request->query('amagades') === '1',
        ];

        $radius = (int) Config::get('engine.activities_radius_m', 15000);
        $notice = null;
        $loading = false;
        if ($zone['bbox'] !== null) {
            // Zona de la comunitat: el catàleg s'alimenta en segon pla, una consulta per zona.
            $loading = (new ActivityRegions())->ensure($zone['regions']) !== [];
            $nearby = $this->activities->inBox($zone['bbox'], $zone['ref_lat'], $zone['ref_lon'], 3000);
            if ($loading) {
                $notice = $nearby === []
                    ? t('S\'estan carregant les activitats d\'aquesta zona. Torneu-hi d\'aquí a uns minuts.')
                    : t('Encara s\'estan carregant activitats d\'algunes zones: la llista es completarà d\'aquí a uns minuts.');
            } elseif ($nearby === []) {
                $notice = t('Ara mateix no s\'han pogut consultar les activitats d\'aquesta zona. Torna-ho a provar més tard.');
            }
        } else {
            $nearby = $this->activities->near($zone['lat'], $zone['lon'], $radius, 200);
        }
        if ($zone['bbox'] === null && $nearby === []) {
            // Primera consulta d'aquesta zona: s'alimenta el catàleg global (memòria cau compartida).
            $ok = (new ActivityCatalog())->ingest($zone['lat'], $zone['lon'], new CallContext(FamilyContext::require()->familyId));
            $nearby = $this->activities->near($zone['lat'], $zone['lon'], $radius, 200);
            if (!$ok) {
                $notice = t('Ara mateix no s\'han pogut consultar les activitats d\'aquesta zona. Torna-ho a provar més tard.');
            }
        }

        $flags = $this->custom->flags();
        $items = [];
        $hiddenCount = 0;
        foreach ($nearby as $a) {
            $flag = $flags[(int) $a['id']] ?? ['is_hidden' => false, 'is_favorite' => false];
            $a += ['own' => false];
            $a['is_hidden'] = $flag['is_hidden'];
            $a['is_favorite'] = $flag['is_favorite'];
            $hiddenCount += (int) $a['is_hidden'];
            $items[] = $a;
        }
        $ownList = $zone['bbox'] !== null
            ? $this->custom->ownInBox($zone['bbox'], $zone['ref_lat'], $zone['ref_lon'])
            : $this->custom->ownNear($zone['lat'], $zone['lon'], $radius);
        foreach ($ownList as $own) {
            $own['own'] = true;
            $own['subtype'] = null;
            $own['effort'] = null;
            $own['duration_min'] = null;
            $own['is_free'] = null;
            $own['min_age'] ??= 0;
            $own['max_age'] ??= 99;
            $own['is_hidden'] = false;
            $items[] = $own;
        }

        $items = array_values(array_filter($items, static function (array $a) use ($filters): bool {
            if ($a['is_hidden'] && !$filters['hidden']) {
                return false;
            }
            if ($filters['favorites'] && !$a['is_favorite'] && !$a['own']) {
                return false;
            }
            if ($filters['kind'] !== null && $a['kind'] !== $filters['kind']) {
                return false;
            }
            return $filters['age'] === null || ActivityCatalog::suitable(
                ['effort' => $a['effort'] ?? 'low', 'min_age' => $a['min_age'], 'max_age' => $a['max_age']],
                [$filters['age']]
            );
        }));
        usort($items, static fn (array $x, array $y): int => [$y['own'] || $y['is_favorite'], (float) $x['distance_m']]
            <=> [$x['own'] || $x['is_favorite'], (float) $y['distance_m']]);

        $total = count($items);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $pageParam = (string) $request->query('pagina', '1');
        $page = min($pages, ctype_digit($pageParam) ? max(1, (int) $pageParam) : 1);
        $items = array_slice($items, ($page - 1) * self::PER_PAGE, self::PER_PAGE);

        return $this->view('activities.index', [
            'title' => t('Activitats'),
            'zones' => $zones,
            'zone' => $zone,
            'regionName' => SpainRegions::name($this->regionCode()),
            'filters' => $filters,
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
            'loading' => $loading,
            'hiddenCount' => $hiddenCount,
            'notice' => $notice,
            'ages' => $this->childAges(),
            'subtypes' => $this->catalog('activity_subtypes'),
            'kinds' => $this->catalog('activity_kinds'),
            'query' => array_filter([
                'zona' => $zoneKey,
                'edat' => $filters['age'],
                'tipus' => $filters['kind'],
                'preferides' => $filters['favorites'] ? '1' : null,
                'amagades' => $filters['hidden'] ? '1' : null,
            ], static fn ($v): bool => $v !== null),
        ]);
    }

    /** POST /activitats/{id}/preferida (alterna) */
    public function favorite(Request $request): Response
    {
        $activity = $this->catalogActivity($request);
        $current = $this->custom->flags()[(int) $activity['id']]['is_favorite'] ?? false;
        $this->custom->setFlag((int) $activity['id'], 'is_favorite', !$current, Auth::id());
        return $this->redirect($this->back($request), $current ? t('S\'ha tret de preferides.') : t('S\'ha marcat com a preferida.'));
    }

    /** POST /activitats/{id}/amaga */
    public function hide(Request $request): Response
    {
        $activity = $this->catalogActivity($request);
        $this->custom->setFlag((int) $activity['id'], 'is_hidden', true, Auth::id());
        return $this->redirect($this->back($request), t('S\'ha amagat l\'activitat. No sortirà a les propostes.'));
    }

    /** POST /activitats/{id}/mostra */
    public function show(Request $request): Response
    {
        $activity = $this->catalogActivity($request);
        $this->custom->setFlag((int) $activity['id'], 'is_hidden', false, Auth::id());
        return $this->redirect($this->back($request), t('Tornarà a sortir a les propostes.'));
    }

    /** POST /activitats (activitat pròpia lligada a una zona) */
    public function store(Request $request): Response
    {
        $zones = $this->zones();
        $back = $this->back($request);
        $v = Validator::make($request->all(), [
            'zone' => 'required|in:' . implode(',', array_keys($zones)),
            'name' => 'required|max:190',
            'kind' => 'required|in:cultural,sport',
            'min_age' => 'int|min_value:0|max_value:17',
            'max_age' => 'int|min_value:0|max_value:99',
            'url' => 'max:500',
            'note' => 'max:255',
        ], [
            'zone' => t('Zona'), 'name' => t('Nom'), 'kind' => t('Tipus'), 'min_age' => t('Edat mínima'),
            'max_age' => t('Edat màxima'), 'url' => t('Enllaç'), 'note' => t('Nota'),
        ]);
        $errors = $v->errors();
        $data = $v->validated();
        if (!isset($errors['url']) && ($data['url'] ?? null) !== null && !preg_match('#^https?://[^\s]+$#i', (string) $data['url'])) {
            $errors['url'] = t('L\'enllaç ha de començar per http:// o https://.');
        }
        if (!isset($errors['min_age'], $errors['max_age']) && $data['min_age'] !== null && $data['max_age'] !== null
            && (int) $data['min_age'] > (int) $data['max_age']) {
            $errors['max_age'] = t('L\'edat màxima no pot ser inferior a la mínima.');
        }
        if ($errors !== []) {
            return $this->invalid($back . '#nova-activitat', $errors, $request->all());
        }
        $zone = $zones[$data['zone']];
        $this->custom->insert([
            'activity_id' => null,
            'name' => $data['name'],
            'kind' => $data['kind'],
            'min_age' => $data['min_age'] !== null ? (int) $data['min_age'] : null,
            'max_age' => $data['max_age'] !== null ? (int) $data['max_age'] : null,
            'lat' => $zone['lat'],
            'lon' => $zone['lon'],
            'zone_label' => $zone['label'],
            'url' => $data['url'],
            'note' => $data['note'],
            'created_by' => Auth::id(),
        ]);
        return $this->redirect($back, t('S\'ha afegit l\'activitat.'));
    }

    /** POST /activitats/propies/{id}/esborra */
    public function destroy(Request $request): Response
    {
        $own = $this->custom->findOwn($this->intParam($request->param('id'))) ?? $this->notFound();
        $this->custom->delete((int) $own['id']);
        return $this->redirect($this->back($request), t('S\'ha esborrat l\'activitat.'));
    }

    /**
     * Zones disponibles: tota la comunitat autònoma de la família (la primera, per defecte) i les seves
     * zones, la de sortida i les dels destins de les propostes vigents.
     * `lat`/`lon` situen les activitats pròpies; `ref_lat`/`ref_lon` són l'origen de les distàncies.
     *
     * @return array<string, array{key: string, label: string, group: string, lat: float, lon: float, ref_lat: float,
     *     ref_lon: float, bbox: array{0: float, 1: float, 2: float, 3: float}|null, regions: list<string>, from_home: bool}>
     */
    private function zones(): array
    {
        $prefs = (new PreferencesRepository())->current();
        $code = OriginLocator::regionOf($prefs);
        $regionName = SpainRegions::name($code);
        $union = SpainRegions::union($code);
        $hasOrigin = ($prefs['origin_lat'] ?? null) !== null && ($prefs['origin_lon'] ?? null) !== null;
        $place = trim((string) ($prefs['origin_place'] ?? ''));
        // Sense punt de sortida: Barcelona a Catalunya; a la resta, el centre de la comunitat.
        $fallback = $code === 'CT' ? self::DEFAULT_ORIGIN : [round(($union[0] + $union[2]) / 2, 6), round(($union[1] + $union[3]) / 2, 6)];
        $home = $hasOrigin ? [(float) $prefs['origin_lat'], (float) $prefs['origin_lon']] : $fallback;
        $area = static fn (string $key, string $label, array $bbox, array $regions): array => [
            'key' => $key, 'label' => $label, 'group' => 'comunitat',
            'lat' => round(($bbox[0] + $bbox[2]) / 2, 6), 'lon' => round(($bbox[1] + $bbox[3]) / 2, 6),
            'ref_lat' => $home[0], 'ref_lon' => $home[1], 'bbox' => $bbox, 'regions' => $regions, 'from_home' => true,
        ];
        $communityKey = (string) SpainRegions::communities()[$code]['key'];
        $regionZones = SpainRegions::zonesOf($code);
        $zones = [$communityKey => $area($communityKey, $code === 'CT' ? t('Tot Catalunya')
            : t('Tota la comunitat (:region)', ['region' => $regionName]), $union, $regionZones)];
        if (count($regionZones) > 1) {
            $boxes = SpainRegions::zones();
            foreach ($regionZones as $key) {
                $zones[$key] = $area($key, SpainRegions::zoneName($key), $boxes[$key], [$key]);
            }
        }
        $zones['origen'] = [
            'key' => 'origen',
            'label' => $place !== '' ? t('Prop de casa (:place)', ['place' => $place])
                : ($hasOrigin ? t('Prop de casa') : t('Prop de casa (:place)', ['place' => $code === 'CT' ? 'Barcelona' : $regionName])),
            'group' => 'casa',
            'lat' => $home[0], 'lon' => $home[1], 'ref_lat' => $home[0], 'ref_lon' => $home[1],
            'bbox' => null, 'regions' => [], 'from_home' => true,
        ];
        foreach ((new ProposalRepository())->destinations() as $d) {
            $key = (string) $d['destination_key'];
            if (isset($zones[$key])) {
                continue; // una clau de destinació no pot tapar una zona fixa
            }
            $lat = round((float) $d['lat'], 6);
            $lon = round((float) $d['lon'], 6);
            $zones[$key] = [
                'key' => $key, 'label' => (string) $d['destination_name'], 'group' => 'destins',
                'lat' => $lat, 'lon' => $lon, 'ref_lat' => $lat, 'ref_lon' => $lon,
                'bbox' => null, 'regions' => [], 'from_home' => false,
            ];
        }
        return $zones;
    }

    private function regionCode(): string
    {
        return OriginLocator::regionOf((new PreferencesRepository())->current());
    }

    /** @return list<int> Edats actuals dels infants de la família */
    private function childAges(): array
    {
        $ages = EngineProfile::travellers(new \DateTimeImmutable('today'))['children_ages'] ?? [];
        $ages = array_values(array_unique(array_map('intval', (array) $ages)));
        sort($ages);
        return $ages;
    }

    private function ageFilter(mixed $value): ?int
    {
        if (!is_string($value) || !ctype_digit($value)) {
            return null;
        }
        $age = (int) $value;
        return $age <= 17 ? $age : null;
    }

    /** @return array<string, mixed> Activitat del catàleg global (comú a totes les famílies) */
    private function catalogActivity(Request $request): array
    {
        return $this->activities->find($this->intParam($request->param('id'))) ?? $this->notFound();
    }

    /** Torna a la pàgina d'origen només si és un camí local de /activitats. */
    private function back(Request $request): string
    {
        $back = (string) $request->input('back', '');
        return preg_match('#^/activitats(\?[A-Za-z0-9_\-=&%.]*)?$#', $back) ? $back : '/activitats';
    }
}
