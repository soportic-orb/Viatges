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
use App\Core\Lang;
use App\Jobs\ActivityEnrichJob;
use App\Repositories\ActivityDetailRepository;
use App\Repositories\ActivityRepository;
use App\Repositories\Family\ActivityCustomRepository;
use App\Repositories\Family\ActivityPlanRepository;
use App\Repositories\Family\PreferencesRepository;
use App\Repositories\Family\ProposalRepository;
use App\Services\Activities\ActivityGuide;
use App\Services\Activities\OpeningHours;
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

    /** Activitats del catàleg que, sense descripció ni foto, van al final («Mostra'n més»). */
    private const GENERIC = ['attraction'];

    /** GET /activitats?zona=catalunya&edat=4&tipus=cultural&poblacio=Olot&preferides=1&amagades=1&totes=1&pagina=2 */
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
            'place' => mb_substr(trim((string) $request->query('poblacio', '')), 0, 120) ?: null,
            'all' => $request->query('totes') === '1',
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
        // Prop de casa i dels destins: si no hi ha res o les dades tenen més de 30 dies (o són d'abans de 0.11.0,
        // sense Wikidata ni població), es torna a consultar (una crida, amb memòria cau compartida).
        $stale = $nearby !== [] && max(array_map(static fn (array $a): string => (string) $a['fetched_at'], $nearby))
            < gmdate('Y-m-d H:i:s', time() - 30 * 86400);
        if ($zone['bbox'] === null && ($nearby === [] || $stale)) {
            // Primera consulta d'aquesta zona: s'alimenta el catàleg global (memòria cau compartida).
            $ok = (new ActivityCatalog())->ingest($zone['lat'], $zone['lon'], new CallContext(FamilyContext::require()->familyId));
            $nearby = $this->activities->near($zone['lat'], $zone['lon'], $radius, 200);
            if (!$ok && $nearby === []) {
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
            $own['has_info'] = true;
            $own['place_name'] = $own['zone_label'] ?? null;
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
        // Poblacions de la zona (per al filtre), abans de filtrar-ne cap.
        $places = [];
        foreach ($items as $a) {
            $name = trim((string) ($a['place_name'] ?? ''));
            if ($name !== '') {
                $places[$name] = ($places[$name] ?? 0) + 1;
            }
        }
        ksort($places, SORT_LOCALE_STRING);
        if ($filters['place'] !== null) {
            $items = array_values(array_filter($items, static fn (array $a): bool => mb_strtolower(trim((string) ($a['place_name'] ?? ''))) === mb_strtolower($filters['place'])));
        }

        // Primer les preferides i les pròpies; després les que tenen descripció o foto; i, dins de cada grup, per distància.
        usort($items, static fn (array $x, array $y): int => [$y['own'] || $y['is_favorite'], (bool) ($y['has_info'] ?? false), (float) $x['distance_m']]
            <=> [$x['own'] || $x['is_favorite'], (bool) ($x['has_info'] ?? false), (float) $y['distance_m']]);
        // Els llocs d'interès sense cap dada (només un nom) queden darrere de «Mostra'n més».
        $isBare = static fn (array $a): bool => !$a['own'] && !$a['is_favorite'] && empty($a['has_info']) && in_array($a['subtype'], self::GENERIC, true);
        $bare = count(array_filter($items, $isBare));
        if (!$filters['all']) {
            $items = array_values(array_filter($items, static fn (array $a): bool => !$isBare($a)));
        }

        $total = count($items);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $pageParam = (string) $request->query('pagina', '1');
        $page = min($pages, ctype_digit($pageParam) ? max(1, (int) $pageParam) : 1);
        $items = array_slice($items, ($page - 1) * self::PER_PAGE, self::PER_PAGE);

        // Dades enriquides de la pàgina (descripció, foto) i agenda; el que falta es completa en segon pla.
        $catalogIds = array_map(static fn (array $a): int => (int) $a['id'], array_filter($items, static fn (array $a): bool => !$a['own']));
        $details = (new ActivityDetailRepository())->many($catalogIds);
        $enriching = ActivityEnrichJob::schedule($catalogIds) !== null;
        $plans = new ActivityPlanRepository();
        $upcoming = $plans->upcomingByActivity(self::today());
        foreach ($items as &$a) {
            $a['summary'] = $a['own'] ? (string) ($a['note'] ?? '') : self::summary($a, $details[(int) $a['id']] ?? null);
            $a['planned_on'] = $a['own'] ? (($plans->forCustom((int) $a['id'], self::today())[0]['planned_on'] ?? null)) : ($upcoming[(int) $a['id']] ?? null);
            $a['photo'] = $a['own'] ? null : self::photo($details[(int) $a['id']] ?? null);
        }
        unset($a);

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
            'enriching' => $enriching,
            'bare' => $filters['all'] ? 0 : $bare,
            'places' => $places,
            'today' => self::today(),
            'ages' => $this->childAges(),
            'subtypes' => $this->catalog('activity_subtypes'),
            'kinds' => $this->catalog('activity_kinds'),
            'query' => array_filter([
                'zona' => $zoneKey,
                'edat' => $filters['age'],
                'tipus' => $filters['kind'],
                'poblacio' => $filters['place'],
                'preferides' => $filters['favorites'] ? '1' : null,
                'amagades' => $filters['hidden'] ? '1' : null,
                'totes' => $filters['all'] ? '1' : null,
            ], static fn ($v): bool => $v !== null),
        ]);
    }

    /** GET /activitats/{id}: fitxa d'una activitat del catàleg */
    public function detail(Request $request): Response
    {
        $activity = $this->catalogActivity($request);
        $id = (int) $activity['id'];
        $familyId = FamilyContext::require()->familyId;
        $detailsRepo = new ActivityDetailRepository();
        if ($detailsRepo->pendingWiki([$id], 1) !== [] || $detailsRepo->pendingLocality([$id], 1) !== [] || $detailsRepo->pendingPhoto([$id], 1) !== []) {
            ActivityEnrichJob::schedule([$id]);
        }
        $details = $detailsRepo->find($id);
        $guideState = (new ActivityGuide())->ensure($activity, $details, $familyId);
        $guide = ActivityGuide::decode($details);
        $lang = Lang::locale() === 'es' ? 'es' : 'ca';
        $other = $lang === 'es' ? 'ca' : 'es';

        $flags = $this->custom->flags();
        $flag = $flags[$id] ?? ['is_hidden' => false, 'is_favorite' => false];
        $home = $this->home();
        $distance = $home !== null ? self::distance($home[0], $home[1], (float) $activity['lat'], (float) $activity['lon']) : null;
        $nearby = [];
        foreach ($this->activities->near((float) $activity['lat'], (float) $activity['lon'], 6000, 12) as $n) {
            // Sense la mateixa activitat repetida amb un altre id (OSM en té de duplicades) ni les amagades.
            $same = mb_strtolower((string) $n['name']) === mb_strtolower((string) $activity['name']) && (float) $n['distance_m'] < 300;
            if ((int) $n['id'] !== $id && !$same && count($nearby) < 6 && !($flags[(int) $n['id']]['is_hidden'] ?? false)) {
                $nearby[] = $n;
            }
        }
        $place = $activity['locality'] ?? $details['municipality'] ?? null;
        $mapPoints = [['type' => 'activity', 'lat' => (float) $activity['lat'], 'lon' => (float) $activity['lon'],
            'title' => (string) $activity['name'], 'lines' => array_values(array_filter([$place])), 'links' => []]];
        foreach ($nearby as $i => $n) {
            $mapPoints[] = ['type' => 'stop', 'number' => $i + 1, 'lat' => (float) $n['lat'], 'lon' => (float) $n['lon'], 'title' => (string) $n['name'],
                'lines' => [], 'links' => [['href' => '/activitats/' . (int) $n['id'], 'label' => t('Veure la fitxa')]]];
        }

        return $this->view('activities.show', [
            'title' => (string) $activity['name'],
            'a' => $activity,
            'details' => $details,
            'place' => $place,
            'summary' => $details["summary_{$lang}"] ?? $details["summary_{$other}"] ?? null,
            'summaryUrl' => isset($details["summary_{$lang}"]) ? ($details["summary_url_{$lang}"] ?? null) : ($details["summary_url_{$other}"] ?? null),
            'description' => $details["description_{$lang}"] ?? $details["description_{$other}"] ?? $activity['osm_description'] ?? null,
            'guide' => $guide[$lang] ?? null,
            'guideState' => $guideState,
            'photo' => self::photo($details),
            'hours' => OpeningHours::lines($activity['opening_hours'] ?? null),
            'flag' => $flag,
            'distance' => $distance,
            'nearby' => $nearby,
            'plans' => (new ActivityPlanRepository())->forActivity($id, self::today()),
            'today' => self::today(),
            'subtypes' => $this->catalog('activity_subtypes'),
            'kinds' => $this->catalog('activity_kinds'),
            'map' => ['points' => $mapPoints],
            'back' => $this->back($request, '/activitats/' . $id),
        ]);
    }

    /** POST /activitats/{id}/agenda */
    public function plan(Request $request): Response
    {
        $activity = $this->catalogActivity($request);
        return $this->storePlan($request, ['activity_id' => (int) $activity['id'], 'custom_id' => null], (string) $activity['name']);
    }

    /** POST /activitats/propies/{id}/agenda */
    public function planOwn(Request $request): Response
    {
        $own = $this->custom->findOwn($this->intParam($request->param('id'))) ?? $this->notFound();
        return $this->storePlan($request, ['activity_id' => null, 'custom_id' => (int) $own['id']], (string) $own['name']);
    }

    /** POST /activitats/agenda/{id}/esborra */
    public function unplan(Request $request): Response
    {
        $plans = new ActivityPlanRepository();
        $plan = $plans->find($this->intParam($request->param('id'))) ?? $this->notFound();
        $plans->delete((int) $plan['id']);
        return $this->redirect($this->back($request), t('S\'ha tret l\'activitat de l\'agenda.'));
    }

    /** @param array{activity_id: int|null, custom_id: int|null} $target */
    private function storePlan(Request $request, array $target, string $name): Response
    {
        $back = $this->back($request);
        $v = Validator::make($request->all(), [
            'planned_on' => 'required|date',
            'starts_at' => 'max:5',
            'note' => 'max:255',
        ], ['planned_on' => t('Dia'), 'starts_at' => t('Hora'), 'note' => t('Nota')]);
        $errors = $v->errors();
        $data = $v->validated();
        $today = self::today();
        $limit = (new \DateTimeImmutable($today))->modify('+2 years')->format('Y-m-d');
        if (!isset($errors['planned_on']) && ((string) $data['planned_on'] < $today || (string) $data['planned_on'] > $limit)) {
            $errors['planned_on'] = t('Trieu un dia d\'avui als dos anys vinents.');
        }
        $time = trim((string) ($data['starts_at'] ?? ''));
        if (!isset($errors['starts_at']) && $time !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
            $errors['starts_at'] = t('L\'hora ha de tenir el format HH:MM.');
        }
        if ($errors !== []) {
            return $this->invalid($back, $errors, $request->all());
        }
        (new ActivityPlanRepository())->insert($target + [
            'planned_on' => (string) $data['planned_on'],
            'starts_at' => $time !== '' ? $time . ':00' : null,
            'note' => ($data['note'] ?? null) !== null && trim((string) $data['note']) !== '' ? trim((string) $data['note']) : null,
            'created_by' => Auth::id(),
        ]);
        return $this->redirect($back, t('S\'ha agendat «:name» per al :date. Surt al calendari.', ['name' => $name, 'date' => format_date((string) $data['planned_on'])]));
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

    /** Torna a la pàgina d'origen només si és un camí local de /activitats, de l'inici o del calendari. */
    private function back(Request $request, string $default = '/activitats'): string
    {
        $back = (string) ($request->input('back', '') ?: $request->query('back', ''));
        return preg_match('#^/(activitats(/\d+)?|calendari)?(\?[A-Za-z0-9_\-=&%.+]*)?$#', $back) ? $back : $default;
    }

    private static function today(): string
    {
        return (new \DateTimeImmutable('today'))->format('Y-m-d');
    }

    /** @return array{0: float, 1: float}|null Punt de sortida de la família */
    private function home(): ?array
    {
        $prefs = (new PreferencesRepository())->current();
        return ($prefs['origin_lat'] ?? null) !== null && ($prefs['origin_lon'] ?? null) !== null
            ? [(float) $prefs['origin_lat'], (float) $prefs['origin_lon']] : null;
    }

    private static function distance(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $h = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;
        return 6371000 * 2 * asin(min(1.0, sqrt($h)));
    }

    /**
     * Text curt per a la targeta: la fitxa per a famílies, la descripció o el començament del resum.
     *
     * @param array<string, mixed> $activity
     * @param array<string, mixed>|null $details
     */
    private static function summary(array $activity, ?array $details): string
    {
        $lang = Lang::locale() === 'es' ? 'es' : 'ca';
        $other = $lang === 'es' ? 'ca' : 'es';
        $guide = ActivityGuide::decode($details);
        $candidates = [
            $guide[$lang]['what'] ?? null,
            $details["summary_{$lang}"] ?? null,
            $details["summary_{$other}"] ?? null,
            $details["description_{$lang}"] ?? null,
            $details["description_{$other}"] ?? null,
            $activity['osm_description'] ?? null,
        ];
        foreach ($candidates as $text) {
            $text = trim((string) $text);
            if ($text !== '') {
                return mb_strlen($text) > 220 ? rtrim(mb_substr($text, 0, 217)) . '…' : $text;
            }
        }
        return '';
    }

    /**
     * @param array<string, mixed>|null $details
     * @return array{url: string, page_url: ?string, author: ?string, license: ?string, license_url: ?string, title: ?string}|null
     */
    private static function photo(?array $details): ?array
    {
        $url = (string) ($details['photo_url'] ?? '');
        if (!str_starts_with($url, 'https://upload.wikimedia.org/')) {
            return null;
        }
        return [
            'url' => $url,
            'page_url' => $details['photo_page_url'] ?? null,
            'author' => $details['photo_author'] ?? null,
            'license' => $details['photo_license'] ?? null,
            'license_url' => $details['photo_license_url'] ?? null,
            'title' => $details['photo_title'] ?? null,
        ];
    }
}
