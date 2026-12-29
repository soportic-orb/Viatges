<?php

declare(strict_types=1);

namespace App\Services\Engine;

use App\Core\Config;
use App\Core\Logger;
use App\Core\Db;
use App\Core\FamilyContext;
use App\Providers\Flights\FlightQuery;
use App\Providers\Hotels\HotelQuery;
use App\Providers\Routes\RouteQuery;
use App\Repositories\DestinationRepository;
use App\Repositories\Family\AvailabilityWindowRepository;
use App\Repositories\Family\PreferencesRepository;
use App\Repositories\Family\ProposalItemRepository;
use App\Repositories\Family\ProposalRepository;
use App\Repositories\Family\ProposalRunRepository;
use App\Services\Ai\AiService;
use App\Services\Family\OriginLocator;
use App\Services\Photos\PhotoService;
use App\Services\Pricing\DrivingCost;
use App\Services\Providers\CallContext;
use App\Services\Queue\Queue;
use App\Services\Travel\TravelData;

/**
 * Motor de propostes. Cada execució (`proposal_runs`) avança per fases encadenades com a feines
 * de la cua (`engine.phase`): descoberta → pre-filtre → preus → puntuació → fotos. Les dades
 * intermèdies es desen a `proposal_runs.state`. La composició del pla (`engine.compose`) es fa
 * a part, només quan s'obre el detall d'una proposta (ComposeService).
 *
 * Tot s'executa amb la família de l'execució com a família activa (FamilyContext).
 */
final class Engine
{
    /** fase => [percentatge en començar-la, etiqueta per a la interfície (text font català; es tradueix en mostrar-la)] */
    public const PHASES = [
        'discover' => [5, 'Buscant destinacions per a les vostres dates'],
        'clone' => [5, 'Preparant la vostra versió de la proposta'],
        'prefilter' => [25, 'Comprovant els trajectes'],
        'price' => [45, 'Consultant preus de transport i allotjament'],
        'score' => [70, 'Buscant activitats i puntuant'],
        'photos' => [88, 'Triant les fotos'],
    ];

    private const DEFAULT_ORIGIN = [41.3874, 2.1686]; // Barcelona, si la família no té població de sortida

    public function __construct(
        private readonly ProposalRunRepository $runs = new ProposalRunRepository(),
        private readonly ProposalRepository $proposals = new ProposalRepository(),
        private readonly ProposalItemRepository $items = new ProposalItemRepository(),
        private readonly AiService $ai = new AiService(),
        private readonly TravelData $travel = new TravelData(),
        private readonly DrivingCost $driving = new DrivingCost(),
        private readonly ActivityCatalog $activities = new ActivityCatalog(),
        private readonly PhotoService $photos = new PhotoService(),
        private readonly DestinationRepository $destinations = new DestinationRepository(),
    ) {
    }

    /**
     * Crea una execució per a una finestra de la família activa i n'encua la primera fase.
     * Si ja n'hi ha una en marxa per a la mateixa finestra, la reutilitza.
     * Amb $notify (p. ex. 'weekly_getaway'), en acabar s'envia el resum corresponent per correu.
     */
    public function start(int $windowId, ?int $userId, ?string $notify = null): ?int
    {
        if ((new AvailabilityWindowRepository())->find($windowId) === null) {
            return null;
        }
        $active = $this->runs->activeForWindow($windowId);
        if ($active !== null) {
            return (int) $active['id'];
        }
        $runId = $this->runs->insert([
            'availability_window_id' => $windowId,
            'status' => 'pending',
            'phase' => 'discover',
            'progress' => 0,
            'requested_by' => $userId,
            'state' => $notify !== null ? json_encode(['notify' => $notify]) : null,
        ]);
        $this->queue($runId, 'discover');
        return $runId;
    }

    /**
     * Una destinació no es repeteix entre períodes (0.10.0): mai si la família ja la farà o ja l'ha feta;
     * si ja està proposada en un altre període, només amb un tema diferencial nou (la proposta general no
     * es repeteix mai).
     *
     * @param array<string, mixed> $trip Perfil del motor (EngineProfile::build()['trip'])
     */
    public static function isRepeat(string $key, string $theme, array $trip): bool
    {
        if (in_array($key, (array) ($trip['committed_keys'] ?? []), true)) {
            return true;
        }
        $themes = $trip['elsewhere'][$key] ?? null;
        if ($themes === null) {
            return false;
        }
        if ($theme === '') {
            return true;
        }
        $normalized = static fn (string $t): string => mb_strtolower(trim($t));
        return in_array($normalized($theme), array_map($normalized, (array) $themes), true);
    }

    /**
     * Execució per recalcular una proposta compartida (clonar): un sol candidat conegut, sense
     * descoberta amb Claude. El resultat es desa com a proposta guardada, amb referència a l'original.
     *
     * @param array<string, mixed> $candidate Mateix format que els candidats de la descoberta
     * @param array{share_id: int, source_proposal_id: int, origin_family_id: int} $source
     */
    public function startClone(int $windowId, ?int $userId, array $candidate, array $source): ?int
    {
        if ((new AvailabilityWindowRepository())->find($windowId) === null) {
            return null;
        }
        $runId = $this->runs->insert([
            'availability_window_id' => $windowId,
            'status' => 'pending',
            'phase' => 'clone',
            'progress' => 0,
            'requested_by' => $userId,
            'state' => json_encode(['clone' => $source, 'candidates' => [$candidate]], JSON_UNESCAPED_UNICODE),
        ]);
        $this->queue($runId, 'clone');
        return $runId;
    }

    /**
     * Mou una proposta a un altre període de disponibilitat (0.10.0): una execució amb un sol candidat (la
     * mateixa destinació i tema) que torna a consultar el trajecte, l'allotjament i les activitats per a les
     * noves dates. En acabar s'actualitza la mateixa proposta (conserva l'id, l'estat, els vots i les
     * comparticions) i el pla dia a dia es torna a redactar.
     */
    public function startMove(int $proposalId, int $windowId, ?int $userId): ?int
    {
        $p = $this->proposals->find($proposalId);
        if ($p === null || (new AvailabilityWindowRepository())->find($windowId) === null) {
            return null;
        }
        $d = $this->destinations->find((string) $p['destination_key']);
        $candidate = [
            'key' => (string) $p['destination_key'],
            'name' => (string) $p['destination_name'],
            'country' => (string) $p['country'],
            'lat' => (float) ($d['lat'] ?? $p['lat']),
            'lon' => (float) ($d['lon'] ?? $p['lon']),
            'airport_iata' => $d['airport_iata'] ?? null,
            'station' => $d['station'] ?? null,
            'landmark' => (string) ($d['landmark_query'] ?? ''),
            'trip_types' => [],
            'reason' => (string) ($p['reason'] ?? ''),
            'reason_es' => (string) ($p['reason_es'] ?? ''),
            'theme' => (string) ($p['theme'] ?? ''),
            'theme_es' => (string) ($p['theme_es'] ?? ''),
        ];
        $runId = $this->runs->insert([
            'availability_window_id' => $windowId,
            'status' => 'pending',
            'phase' => 'clone',
            'progress' => 0,
            'requested_by' => $userId,
            'state' => json_encode(['clone' => ['move_proposal_id' => $proposalId], 'candidates' => [$candidate]], JSON_UNESCAPED_UNICODE),
        ]);
        $this->queue($runId, 'clone');
        return $runId;
    }

    private function queue(int $runId, string $phase): void
    {
        $familyId = FamilyContext::require()->familyId;
        // Una sola temptativa: els proveïdors mai llancen excepcions; un error inesperat marca l'execució com a fallida.
        $jobId = Queue::push('engine.phase', ['run_id' => $runId, 'family_id' => $familyId, 'phase' => $phase], $familyId, 1, 0, 5);
        $this->runs->update($runId, ['job_id' => $jobId, 'phase' => $phase, 'progress' => self::PHASES[$phase][0]]);
    }

    /**
     * Executa una fase i encua la següent. Retorna la fase següent o null si l'execució ha acabat.
     */
    public function runPhase(int $runId, string $phase): ?string
    {
        $run = $this->runs->find($runId);
        if ($run === null || in_array($run['status'], ['done', 'failed'], true) || !isset(self::PHASES[$phase])) {
            return null;
        }
        $this->runs->update($runId, ['status' => 'running', 'started_at' => $run['started_at'] ?? gmdate('Y-m-d H:i:s')]);
        $state = ProposalRunRepository::state($run);
        $ctx = new CallContext(FamilyContext::require()->familyId, CallContext::PURPOSE_PROPOSAL);

        try {
            [$state, $next, $notice] = match ($phase) {
                'discover' => $this->discover($run, $state, $ctx),
                'clone' => $this->cloneProfile($run, $state),
                'prefilter' => $this->prefilter($state, $ctx),
                'price' => $this->price($state, $ctx),
                'score' => $this->score($state, $ctx),
                'photos' => $this->photosAndFinish($runId, $run, $state, $ctx),
            };
        } catch (\Throwable $e) {
            $this->fail($runId, 'Error intern del motor.');
            throw $e;
        }

        // Els avisos de les fases s'acumulen (p. ex. «sense població de sortida» + «límit de consultes»).
        // Es desen en català (text font), un per línia, i es tradueixen en mostrar-los (ProposalPresenter::runText).
        $notices = array_values(array_unique(array_filter(array_merge(
            explode("\n", (string) ($run['notice'] ?? '')),
            [$next === 'failed' ? null : $notice]
        ))));
        $this->runs->update($runId, ['state' => json_encode($state, JSON_UNESCAPED_UNICODE), 'notice' => $notices !== [] ? mb_substr(implode("\n", $notices), 0, 255) : null]);
        if ($next === 'failed') {
            $this->fail($runId, $notice ?? 'No s\'ha pogut completar.');
            return null;
        }
        if ($next === null) {
            $this->runs->update($runId, ['status' => 'done', 'progress' => 100, 'finished_at' => gmdate('Y-m-d H:i:s')]);
            if (($state['notify'] ?? null) === 'weekly_getaway') {
                try {
                    (new \App\Services\Follow\WeeklyGetaways())->sendDigest($runId);
                } catch (\Throwable $e) {
                    // Un correu que no surt no pot fer fallar una execució ja acabada.
                    \App\Core\Logger::error('Resum d\'escapades no enviat', ['run_id' => $runId, 'error' => $e->getMessage()]);
                }
            }
            return null;
        }
        $this->queue($runId, $next);
        return $next;
    }

    private function fail(int $runId, string $message): void
    {
        $this->runs->update($runId, ['status' => 'failed', 'error' => mb_substr($message, 0, 500), 'finished_at' => gmdate('Y-m-d H:i:s')]);
    }

    // ---------------------------------------------------------------- 1. Descoberta (Haiku)

    /** @return array{0: array<string, mixed>, 1: ?string, 2: ?string} */
    private function discover(array $run, array $state, CallContext $ctx): array
    {
        [$profile, $notice, $error] = $this->profileFor($run);
        if ($profile === null) {
            return [$state, 'failed', $error];
        }

        $input = $profile['ai'] + ['candidates_wanted' => (int) Config::get('engine.discover_count', 12)];
        $result = $this->ai->run('discover_destinations', $input, $ctx);
        if (!$result->ok) {
            return [$state, 'failed', 'Ara mateix no es poden generar propostes. Torneu-ho a provar d\'aquí a una estona.'];
        }

        $candidates = [];
        foreach ((array) $result->data['candidates'] as $c) {
            $country = strtoupper((string) $c['country']);
            $key = DestinationRepository::key((string) $c['name'], $country);
            if (isset($candidates[$key]) || in_array($key, $profile['trip']['discarded_keys'], true)) {
                continue;
            }
            $theme = mb_substr(trim((string) ($c['theme'] ?? '')), 0, 80);
            if (self::isRepeat($key, $theme, $profile['trip'])) {
                continue;
            }
            $airport = is_string($c['airport_iata']) && preg_match('/^[A-Za-z]{3}$/', $c['airport_iata']) ? strtoupper($c['airport_iata']) : null;
            $candidate = [
                'key' => $key,
                'name' => mb_substr(trim((string) $c['name']), 0, 120),
                'country' => $country,
                'lat' => (float) $c['lat'],
                'lon' => (float) $c['lon'],
                'airport_iata' => $airport,
                'station' => is_string($c['station']) && trim($c['station']) !== '' ? mb_substr(trim($c['station']), 0, 120) : null,
                'landmark' => mb_substr(trim((string) $c['landmark']), 0, 120),
                'trip_types' => array_values(array_unique((array) $c['trip_types'])),
                'reason' => mb_substr(trim((string) $c['reason']), 0, 300),
                'reason_es' => mb_substr(trim((string) ($c['reason_es'] ?? '')), 0, 300),
                'why_now' => mb_substr(trim((string) ($c['why_now'] ?? '')), 0, 300),
                'why_now_es' => mb_substr(trim((string) ($c['why_now_es'] ?? '')), 0, 300),
                'theme' => $theme,
                'theme_es' => $theme !== '' ? mb_substr(trim((string) ($c['theme_es'] ?? '')), 0, 80) : '',
            ];
            $this->destinations->upsert($key, $candidate);
            $candidates[$key] = $candidate;
        }
        $state['profile'] = $profile;
        $state['candidates'] = array_values($candidates);
        return [$state, $candidates === [] ? 'failed' : 'prefilter', $candidates === [] ? 'No s\'ha trobat cap destinació nova per a aquestes dates.' : $notice];
    }

    /**
     * Perfil de la família per a la finestra de l'execució.
     *
     * @return array{0: ?array<string, mixed>, 1: ?string, 2: ?string} [perfil, avís, error]
     */
    private function profileFor(array $run): array
    {
        $window = (new AvailabilityWindowRepository())->find((int) $run['availability_window_id']);
        if ($window === null) {
            return [null, null, 'La finestra del calendari ja no existeix.'];
        }
        $place = $this->locateOrigin(FamilyContext::require()->familyId);
        $profile = EngineProfile::build($window);
        $notice = null;
        if ($profile['trip']['origin_lat'] === null) {
            [$profile['trip']['origin_lat'], $profile['trip']['origin_lon']] = self::DEFAULT_ORIGIN;
            $profile['ai']['origin']['approx_lat'] = round(self::DEFAULT_ORIGIN[0], 1);
            $profile['ai']['origin']['approx_lon'] = round(self::DEFAULT_ORIGIN[1], 1);
            $notice = $place === null
                ? 'No teniu població de sortida a les preferències: els trajectes es calculen des de Barcelona.'
                : 'No s\'ha pogut localitzar la població de sortida: els trajectes es calculen des de Barcelona. Reviseu-ne el nom a les preferències.';
        }
        if ($profile['ai']['transport_modes'] === []) {
            return [null, null, 'No hi ha cap transport permès per a aquestes dates (reviseu els transports i els vehicles).'];
        }
        return [$profile, $notice, null];
    }

    /**
     * Si la família té població de sortida però no coordenades (p. ex. es va desar quan el
     * geocodificador no estava configurat o no responia), la localitza ara i la desa.
     *
     * @return ?string La població de sortida, o null si no n'hi ha.
     */
    private function locateOrigin(int $familyId): ?string
    {
        $repo = new PreferencesRepository();
        $prefs = $repo->current();
        $place = trim((string) ($prefs['origin_place'] ?? ''));
        if ($place === '') {
            return null;
        }
        if (($prefs['origin_lat'] ?? null) === null || ($prefs['origin_lon'] ?? null) === null) {
            $found = (new OriginLocator($this->travel))->locate($place, new CallContext($familyId, CallContext::PURPOSE_PROPOSAL));
            if ($found['lat'] !== null && empty($prefs['is_default'])) {
                $repo->save(['origin_lat' => $found['lat'], 'origin_lon' => $found['lon'], 'origin_label' => $found['label']]
                    + (($prefs['origin_region'] ?? null) === null ? ['origin_region' => $found['region']] : []));
            }
        }
        return $place;
    }

    /** Clonar: el candidat ja és conegut; només cal el perfil de la família que clona. */
    private function cloneProfile(array $run, array $state): array
    {
        [$profile, $notice, $error] = $this->profileFor($run);
        if ($profile === null) {
            return [$state, 'failed', $error];
        }
        $state['profile'] = $profile;
        return [$state, 'prefilter', $notice];
    }

    // ---------------------------------------------------------------- 2. Pre-filtre (ORS / estimació)

    /** @return array{0: array<string, mixed>, 1: ?string, 2: ?string} */
    private function prefilter(array $state, CallContext $ctx): array
    {
        $ai = $state['profile']['ai'];
        $trip = $state['profile']['trip'];
        $max = (int) $ai['max_travel_minutes'];
        $kept = [];
        foreach ($state['candidates'] as $c) {
            $straight = TravelEstimator::haversineM($trip['origin_lat'], $trip['origin_lon'], $c['lat'], $c['lon']);
            $modes = [];
            foreach ($ai['transport_modes'] as $mode) {
                $option = $this->modeOption($mode, $c, $straight, $max, $ai, $trip, $ctx);
                if ($option !== null) {
                    $modes[$mode] = $option;
                }
            }
            if ($modes === []) {
                continue;
            }
            // El mode principal és el més econòmic (a igualtat, el més ràpid).
            uasort($modes, static fn (array $a, array $b): int => [$a['est_cents'], $a['minutes']] <=> [$b['est_cents'], $b['minutes']]);
            $c['straight_m'] = (int) round($straight);
            $c['modes'] = $modes;
            $c['mode'] = (string) array_key_first($modes);
            $c['prescore'] = self::fitValue($c['trip_types'], $ai['trip_types']) * 0.6 + max(0, 1 - $modes[$c['mode']]['minutes'] / max(1, $max)) * 0.4;
            $kept[] = $c;
        }
        usort($kept, static fn (array $a, array $b): int => $b['prescore'] <=> $a['prescore']);
        $state['candidates'] = self::pickPriced($kept, max(1, (int) Config::get('engine.priced_candidates', 5)), !empty($ai['europe']['wanted']));
        if ($kept === []) {
            // Només xifres al registre (cap dada de la família): permeten veure si falla la distància o el transport.
            Logger::log('warning', 'Pre-filtre sense cap destinació', ['candidates' => count($state['candidates']),
                'modes' => $ai['transport_modes'], 'max_minutes' => $max, 'kind' => $ai['kind']], 'engine');
            return [$state, 'failed', isset($state['clone'])
                ? 'Aquesta destinació no encaixa amb el vostre temps màxim de trajecte ni amb els transports que teniu permesos per a aquestes dates.'
                : 'Cap destinació no encaixa amb el temps màxim de trajecte i els transports permesos.' . "\n"
                    . 'Comproveu a les preferències on s\'ha localitzat la població de sortida i el temps màxim de trajecte.'];
        }
        return [$state, 'price', null];
    }

    /** Fora d'Espanya i d'Andorra: compta com a destinació europea. */
    public static function isAbroad(array $c): bool
    {
        return !in_array(strtoupper((string) ($c['country'] ?? 'ES')), ['ES', 'AD'], true);
    }

    /**
     * Tria les candidates que es valoraran amb preus: les millors del pre-filtre, però, si la família vol
     * Europa, reserva una part de les places a destinacions de fora (els trajectes curts sempre guanyarien).
     *
     * @param list<array<string, mixed>> $kept Ordenades de més a menys pre-puntuació
     * @return list<array<string, mixed>>
     */
    public static function pickPriced(array $kept, int $limit, bool $europe): array
    {
        $top = array_slice($kept, 0, $limit);
        if (!$europe) {
            return $top;
        }
        $abroad = array_values(array_filter($kept, [self::class, 'isAbroad']));
        $want = min(count($abroad), max(1, (int) round($limit * (float) Config::get('engine.europe.reserved_share', 0.4))));
        $have = count(array_filter($top, [self::class, 'isAbroad']));
        if ($have >= $want) {
            return $top;
        }
        // Substitueix les últimes de casa per les millors de fora que no hi són, mantenint l'ordre.
        $inTop = array_column($top, 'key');
        $extra = array_slice(array_values(array_filter($abroad, static fn (array $c): bool => !in_array($c['key'], $inTop, true))), 0, $want - $have);
        for ($i = count($top) - 1; $i >= 0 && $extra !== []; $i--) {
            if (!self::isAbroad($top[$i])) {
                $top[$i] = array_shift($extra);
            }
        }
        usort($top, static fn (array $a, array $b): int => $b['prescore'] <=> $a['prescore']);
        return $top;
    }

    /** @return array{minutes: int, distance_m: int, est_cents: int, source: string, stages?: int}|null */
    private function modeOption(string $mode, array $c, float $straight, int $max, array $ai, array $trip, CallContext $ctx): ?array
    {
        $adults = (int) $ai['travellers']['adults'];
        $ages = (array) $ai['travellers']['children_ages'];
        $e = (array) Config::get('engine.estimates');

        if ($mode === 'car' || $mode === 'campervan') {
            $vehicle = $trip['vehicles'][$mode] ?? null;
            if ($vehicle === null || TravelEstimator::minutes($mode, $straight) > $max * 1.5) {
                return null; // ni val la pena gastar una consulta de ruta
            }
            $route = $this->travel->route(new RouteQuery(
                [[$trip['origin_lat'], $trip['origin_lon']], [$c['lat'], $c['lon']]],
                $mode, (bool) $vehicle['avoid_tolls'], $mode === 'campervan' ? $vehicle['height_m'] : null
            ), $ctx);
            $distance = (int) ($route->data['distance_m'] ?? TravelEstimator::roadM($straight));
            $minutes = isset($route->data['duration_s']) ? (int) round($route->data['duration_s'] / 60) : TravelEstimator::minutes($mode, $straight);
            $stages = 1;
            if (!empty($vehicle['max_km_day']) && $distance / 1000 > $vehicle['max_km_day']) {
                // Més km que el màxim diari: només en viatges (etapes), mai en escapades.
                if ($ai['kind'] === 'getaway') {
                    return null;
                }
                $stages = (int) ceil($distance / 1000 / $vehicle['max_km_day']);
            } elseif ($minutes > $max) {
                return null;
            }
            $cost = $this->driving->estimate($distance * 2, $vehicle, $trip['origin_country']);
            return ['minutes' => $minutes, 'distance_m' => $distance, 'est_cents' => $cost['total_cents'],
                'source' => $route->hasData() && !$route->isEstimate ? 'route' : 'estimate', 'stages' => $stages];
        }
        if ($mode === 'plane') {
            if ($c['airport_iata'] === null || $trip['origin_airports'] === [] || $straight < $e['plane_min_km'] * 1000
                || in_array($c['airport_iata'], $trip['origin_airports'], true)) {
                return null;
            }
        } elseif ($mode === 'train') {
            if ($c['station'] === null) {
                return null;
            }
        } elseif ($mode !== 'bus') {
            return null; // vaixell: no s'estima automàticament
        }
        $minutes = TravelEstimator::minutes($mode, $straight);
        $flightMax = $ai['europe']['flight_max_minutes'] ?? null;
        if ($mode === 'plane' && $ai['kind'] === 'getaway' && $flightMax !== null && self::isAbroad($c)) {
            // Escapada europea amb vol directe: compta només el temps de vol (decisió de l'usuari, 0.15.0).
            $minutes = TravelEstimator::flightMinutes($straight);
            $max = (int) $flightMax;
        }
        if ($minutes > $max) {
            return null;
        }
        return ['minutes' => $minutes, 'distance_m' => TravelEstimator::roadM($straight),
            'est_cents' => TravelEstimator::ticketCents($mode, $straight, $adults, $ages), 'source' => 'estimate'];
    }

    /** @param list<string> $types @param list<string> $wanted */
    private static function fitValue(array $types, array $wanted): float
    {
        return $wanted === [] ? 0.7 : (array_intersect($types, $wanted) === [] ? 0.2 : 1.0);
    }

    // ---------------------------------------------------------------- 3. Preus (SerpApi, carburant, peatges)

    /** @return array{0: array<string, mixed>, 1: ?string, 2: ?string} */
    private function price(array $state, CallContext $ctx): array
    {
        $ai = $state['profile']['ai'];
        $trip = $state['profile']['trip'];
        $adults = (int) $ai['travellers']['adults'];
        $ages = (array) $ai['travellers']['children_ages'];
        $nights = (int) $ai['nights'];
        $budgetNight = $ai['budget_per_night_cents'];
        $quotaHit = false;

        foreach ($state['candidates'] as $i => $c) {
            // Allotjament: fins a 10 opcions familiars (una sola cerca).
            $rentals = array_intersect((array) $ai['lodging_types'], ['apartment', 'rural_house']) !== [];
            $hotels = $this->travel->hotels(new HotelQuery($c['name'], $ai['starts_on'], $ai['ends_on'], $adults, $ages, $rentals, 'EUR', $c['lat'], $c['lon']), $ctx);
            $quotaHit = $quotaHit || str_starts_with((string) $hotels->reason, 'quota');
            $lodging = self::lodgingOptions($hotels->data['hotels'] ?? [], $budgetNight, $nights);
            $consultedAt = $hotels->fetchedAt?->format('Y-m-d H:i:s');
            if ($lodging === []) {
                // Els textos es desen en català (per a files antigues i comparticions) i també com a clau
                // (title_key, method_key) perquè la interfície els mostri en l'idioma de qui mira.
                $method = $budgetNight !== null ? 'pressupost per nit de la família' : 'preu mitjà per nit';
                $lodging = [[
                    'name' => 'Allotjament familiar (estimació)',
                    'title_key' => 'Allotjament familiar (estimació)',
                    'title_params' => [],
                    'total_cents' => TravelEstimator::lodgingCents($nights, $budgetNight),
                    'price_kind' => 'estimated',
                    'method' => $method,
                    'method_key' => $method,
                    'method_params' => [],
                    'link' => $hotels->data['search_url'] ?? (new HotelQuery($c['name'], $ai['starts_on'], $ai['ends_on'], $adults, $ages))->searchUrl(),
                ]];
            } else {
                foreach ($lodging as &$l) {
                    $l['price_kind'] = $hotels->isEstimate ? 'estimated' : 'consulted';
                    $l['consulted_at'] = $hotels->isEstimate ? null : $consultedAt;
                    $l['method'] = $hotels->isEstimate ? 'última consulta coneguda' : null;
                    if ($hotels->isEstimate) {
                        $l['method_key'] = 'última consulta coneguda';
                        $l['method_params'] = [];
                    }
                }
                unset($l);
            }

            // Transport del mode principal.
            $transport = $this->transportItem($c, $ai, $trip, $ctx, $quotaHit);
            $total = $transport['price_cents'] + (int) $lodging[0]['total_cents'];
            $state['candidates'][$i]['lodging'] = $lodging;
            $state['candidates'][$i]['transport'] = $transport;
            $state['candidates'][$i]['total_cents'] = $total;
            $state['candidates'][$i]['is_estimate'] = $transport['price_kind'] === 'estimated' || $lodging[0]['price_kind'] === 'estimated';
        }
        return [$state, 'score', $quotaHit ? 'S\'ha arribat al límit de consultes: alguns preus són estimats.' : null];
    }

    /**
     * Ordena les ofertes: dins del pressupost (si n'hi ha) i amb bona valoració, i en tria fins a 10 (0.17.0; abans 3).
     *
     * @param list<array<string, mixed>> $hotels
     * @return list<array<string, mixed>>
     */
    private static function lodgingOptions(array $hotels, ?int $budgetNight, int $nights): array
    {
        $hotels = array_values(array_filter($hotels, static fn (array $h): bool => isset($h['total_cents']) && (int) $h['total_cents'] > 0));
        if ($budgetNight !== null) {
            $within = array_values(array_filter($hotels, static fn (array $h): bool => (int) $h['total_cents'] <= $budgetNight * $nights * 1.15));
            if ($within !== []) {
                $hotels = $within;
            }
        }
        usort($hotels, static fn (array $a, array $b): int => [-(float) ($a['rating'] ?? 0), (int) $a['total_cents']] <=> [-(float) ($b['rating'] ?? 0), (int) $b['total_cents']]);
        $top = array_slice($hotels, 0, (int) Config::get('engine.lodging_options', 10));
        // La primera opció (la que suma al total) és la més econòmica de les triades.
        usort($top, static fn (array $a, array $b): int => (int) $a['total_cents'] <=> (int) $b['total_cents']);
        return array_map(static fn (array $h): array => [
            'name' => (string) $h['name'],
            // 0.18.0: identificador de Nuitee (o del simulador) per poder reservar l'hotel des de la proposta.
            'hotel_id' => isset($h['hotel_id']) ? (string) $h['hotel_id'] : null,
            'kind' => $h['kind'] ?? null,
            'rating' => $h['rating'] ?? null,
            'reviews' => $h['reviews'] ?? null,
            'stars' => $h['stars'] ?? null,
            'price_per_night_cents' => $h['price_per_night_cents'] ?? null,
            'total_cents' => (int) $h['total_cents'],
            'free_cancellation' => $h['free_cancellation'] ?? null,
            'lat' => $h['lat'] ?? null,
            'lon' => $h['lon'] ?? null,
            'link' => $h['link'] ?? null,
            'offer_source' => $h['offer_source'] ?? null,
        ], $top);
    }

    /**
     * Llista de vols que es desa a la proposta (columna `flights`): fins a 10 ofertes, ordenades per preu.
     *
     * @return array<string, mixed>
     */
    public static function flightList(\App\Services\Providers\ProviderResult $flights, FlightQuery $query): array
    {
        return [
            'offers' => array_slice(array_values((array) ($flights->data['offers'] ?? [])), 0, 10),
            'search_url' => $flights->data['search_url'] ?? $query->searchUrl(),
            'origins' => $query->origins,
            'airport' => $query->destinations[0] ?? null,
            'consulted_at' => $flights->isEstimate ? null : $flights->fetchedAt?->format('Y-m-d H:i:s'),
            'is_estimate' => $flights->isEstimate,
        ];
    }

    /** @return array<string, mixed> Línia de transport */
    private function transportItem(array $c, array $ai, array $trip, CallContext $ctx, bool &$quotaHit): array
    {
        $mode = $c['mode'];
        $opt = $c['modes'][$mode];
        $adults = (int) $ai['travellers']['adults'];
        $ages = (array) $ai['travellers']['children_ages'];
        $labels = catalog('transport_modes');
        $base = ['mode' => $mode, 'minutes' => $opt['minutes'], 'distance_m' => $opt['distance_m'], 'stages' => $opt['stages'] ?? 1];

        // Els títols i els mètodes es desen en català i també com a clau + paràmetres (title_key, method_key):
        // la interfície els tradueix en mostrar-los i hi posa el nom del mode (paràmetre «mode») en l'idioma actiu.
        if ($mode === 'car' || $mode === 'campervan') {
            $cost = $this->driving->estimate($opt['distance_m'] * 2, $trip['vehicles'][$mode], $trip['origin_country']);
            $km = number_format($opt['distance_m'] * 2 / 1000, 0, ',', '.');
            $methodKey = $cost['fuel_is_estimate']
                ? ':km km × consum del vehicle × preu del carburant (de referència) + peatges estimats'
                : ':km km × consum del vehicle × preu del carburant (:date) + peatges estimats';
            $methodParams = $cost['fuel_is_estimate'] ? ['km' => $km] : ['km' => $km, 'date' => (string) $cost['fuel_date']];
            return $base + [
                'title' => ($labels[$mode] ?? $mode) . ' (anada i tornada)',
                'title_key' => ':mode (anada i tornada)',
                'title_params' => ['mode' => $mode],
                'price_cents' => $cost['total_cents'],
                'price_kind' => 'estimated',
                'method' => \App\Core\Lang::get($methodKey, $methodParams, 'ca'),
                'method_key' => $methodKey,
                'method_params' => $methodParams,
                'detail' => $cost,
                'link' => null,
            ];
        }
        if ($mode === 'plane') {
            $query = new FlightQuery($trip['origin_airports'], [$c['airport_iata']], $ai['starts_on'], $ai['ends_on'], $adults, $ages);
            $flights = $this->travel->flights($query, $ctx);
            $quotaHit = $quotaHit || str_starts_with((string) $flights->reason, 'quota');
            $offer = $flights->data['offers'][0] ?? null;
            if ($offer !== null) {
                return $base + [
                    'title' => 'Vols ' . implode('/', $trip['origin_airports']) . ' – ' . $c['airport_iata'],
                    'title_key' => 'Vols :origins – :airport',
                    'title_params' => ['origins' => implode('/', $trip['origin_airports']), 'airport' => (string) $c['airport_iata']],
                    'price_cents' => (int) $offer['price_cents'],
                    'price_kind' => $flights->isEstimate ? 'estimated' : 'consulted',
                    'consulted_at' => $flights->isEstimate ? null : $flights->fetchedAt?->format('Y-m-d H:i:s'),
                    'method' => $flights->isEstimate ? 'última consulta coneguda' : null,
                    'method_key' => $flights->isEstimate ? 'última consulta coneguda' : null,
                    'method_params' => [],
                    'detail' => ['airline' => $offer['airline'] ?? null, 'stops' => $offer['stops'] ?? null, 'duration_min' => $offer['duration_min'] ?? null,
                        'legs' => $offer['legs'] ?? []],
                    'link' => $flights->data['search_url'] ?? $query->searchUrl(),
                    // Llista sencera de vols per a la pàgina de la proposta (la mateixa cerca, sense cost extra).
                    'flight_list' => self::flightList($flights, $query),
                ];
            }
            return $base + ['title' => 'Vols fins a ' . $c['airport_iata'],
                'title_key' => 'Vols fins a :airport', 'title_params' => ['airport' => (string) $c['airport_iata']],
                'price_cents' => $opt['est_cents'], 'price_kind' => 'estimated',
                'method' => 'estimació per distància', 'method_key' => 'estimació per distància', 'method_params' => [],
                'link' => $query->searchUrl()];
        }
        $toStation = $c['station'] && $mode === 'train';
        return $base + [
            'title' => ($labels[$mode] ?? $mode) . ($toStation ? ' fins a ' . $c['station'] : '') . ' (anada i tornada)',
            'title_key' => $toStation ? ':mode fins a :station (anada i tornada)' : ':mode (anada i tornada)',
            'title_params' => $toStation ? ['mode' => $mode, 'station' => (string) $c['station']] : ['mode' => $mode],
            'price_cents' => $opt['est_cents'],
            'price_kind' => 'estimated',
            'method' => 'estimació per distància i edats',
            'method_key' => 'estimació per distància i edats',
            'method_params' => [],
            'link' => null,
        ];
    }

    // ---------------------------------------------------------------- 4. Activitats i puntuació (PHP)

    /** @return array{0: array<string, mixed>, 1: ?string, 2: ?string} */
    private function score(array $state, CallContext $ctx): array
    {
        $ai = $state['profile']['ai'];
        $trip = $state['profile']['trip'];
        $perProposal = (int) Config::get('engine.activities_per_proposal', 8);
        $budget = $ai['kind'] === 'getaway'
            ? $ai['getaway_max_cents']
            : ($ai['budget_per_night_cents'] !== null ? (int) round($ai['budget_per_night_cents'] * $ai['nights'] * 1.5) : null);

        // Les activitats amagades per la família no compten; les preferides passen al davant.
        $flags = (new \App\Repositories\Family\ActivityCustomRepository())->flags();
        foreach ($state['candidates'] as $i => $c) {
            $acts = $this->activities->around($c['lat'], $c['lon'], (array) $ai['travellers']['children_ages'],
                $ai['child_effort_level'], (array) $ai['child_interests'], $ctx, $flags);
            $scored = Scorer::score([
                'total_cents' => (int) $c['total_cents'],
                'budget_cents' => $budget,
                'trip_types' => $c['trip_types'],
                'wanted_types' => $ai['trip_types'],
                'activities' => $acts['suitable'],
                'interest_matches' => $acts['interest_matches'],
                'travel_minutes' => (int) $c['modes'][$c['mode']]['minutes'],
                'max_minutes' => (int) $ai['max_travel_minutes'],
                'seen' => in_array($c['key'], $trip['saved_keys'], true),
            ], (array) $trip['score_weights']);
            $state['candidates'][$i]['activity_ids'] = array_map(static fn (array $a): int => (int) $a['id'], array_slice($acts['items'], 0, $perProposal));
            $state['candidates'][$i]['activities_count'] = $acts['suitable'];
            $state['candidates'][$i]['score'] = $scored['score'];
            $state['candidates'][$i]['score_breakdown'] = $scored['breakdown'];
        }
        usort($state['candidates'], static fn (array $a, array $b): int => $b['score'] <=> $a['score']);
        return [$state, 'photos', null];
    }

    // ---------------------------------------------------------------- 5. Fotos i desament

    /** @return array{0: array<string, mixed>, 1: ?string, 2: ?string} */
    private function photosAndFinish(int $runId, array $run, array $state, CallContext $ctx): array
    {
        $photoCtx = new CallContext($ctx->familyId, CallContext::PURPOSE_PHOTO);
        foreach ($state['candidates'] as $i => $c) {
            $photo = $this->photos->forDestination($c['key'], $c['name'], $c['landmark'] ?: null, $photoCtx);
            $state['candidates'][$i]['photo_id'] = $photo !== null ? (int) $photo['id'] : null;
            if ($photo === null) {
                // Sense foto ara: es torna a provar més tard i la targeta la mostrarà quan es trobi.
                \App\Jobs\DestinationPhotoJob::schedule($c['key'], $c['name'], $c['landmark'] ?: null);
            }
        }

        $ai = $state['profile']['ai'];
        $activityRepo = new \App\Repositories\ActivityRepository();
        Db::transaction(function () use ($runId, $run, $state, $ai, $activityRepo): void {
            $clone = $state['clone'] ?? null;
            // Les propostes noves (no guardades) d'execucions anteriors de la mateixa finestra se substitueixen
            // (un clon no toca les propostes que ja hi havia).
            if ($clone === null) {
                $this->proposals->deleteUnsavedForWindow((int) $run['availability_window_id'], $runId);
            }
            $kept = $clone === null ? $this->proposals->keysForDates($ai['starts_on'], $ai['ends_on']) : [];
            foreach ($state['candidates'] as $c) {
                if (in_array($c['key'], $kept, true)) {
                    continue; // ja hi ha una proposta guardada d'aquesta destinació per a les mateixes dates
                }
                $fields = [
                    'proposal_run_id' => $runId,
                    'kind' => $ai['kind'],
                    'destination_key' => $c['key'],
                    'destination_name' => $c['name'],
                    'theme' => ($c['theme'] ?? '') !== '' ? $c['theme'] : null,
                    'theme_es' => ($c['theme_es'] ?? '') !== '' ? $c['theme_es'] : null,
                    'country' => $c['country'],
                    'lat' => $c['lat'],
                    'lon' => $c['lon'],
                    'starts_on' => $ai['starts_on'],
                    'ends_on' => $ai['ends_on'],
                    'transport_mode' => $c['mode'],
                    'travel_minutes' => min(65535, (int) $c['transport']['minutes']),
                    'reason' => $c['reason'],
                    'reason_es' => ($c['reason_es'] ?? '') !== '' ? $c['reason_es'] : null,
                    'why_now' => ($c['why_now'] ?? '') !== '' ? $c['why_now'] : null,
                    'why_now_es' => ($c['why_now_es'] ?? '') !== '' ? $c['why_now_es'] : null,
                    'score' => $c['score'],
                    'score_breakdown' => $c['score_breakdown'],
                    'total_cents' => $c['total_cents'],
                    'total_is_estimate' => $c['is_estimate'],
                    'flights' => $c['transport']['flight_list'] ?? null,
                    'photo_id' => $c['photo_id'],
                    // Un clon es desa guardat: és una proposta que la família ha triat expressament.
                    'status' => $clone !== null ? 'saved' : 'new',
                    'source_proposal_id' => $clone['source_proposal_id'] ?? null,
                    'origin_family_id' => $clone['origin_family_id'] ?? null,
                ];
                $moveId = isset($clone['move_proposal_id']) ? (int) $clone['move_proposal_id'] : null;
                if ($moveId !== null && $this->proposals->find($moveId) !== null) {
                    // Moure: la mateixa proposta, amb les noves dates, preus i línies; el pla es torna a redactar.
                    $proposalId = $moveId;
                    $this->proposals->update($proposalId, array_diff_key($fields, array_flip(['status', 'source_proposal_id', 'origin_family_id']))
                        + ['price_delta_cents' => 0, 'composition' => null, 'composed_at' => null, 'compose_status' => 'none']);
                    foreach (['transport', 'lodging', 'activity', 'day'] as $kind) {
                        $this->items->deleteKind($proposalId, $kind);
                    }
                    // La vigilància de preu continua, però des del preu de les noves dates.
                    (new \App\Repositories\Family\PriceWatchRepository())->rebase($proposalId, (int) $c['total_cents']);
                    $this->proposals->deleteUnsavedSame($c['key'], $ai['starts_on'], $ai['ends_on'], $proposalId);
                } else {
                    $proposalId = $this->proposals->insert($fields);
                }
                $t = $c['transport'];
                $this->items->insert([
                    'proposal_id' => $proposalId, 'kind' => 'transport', 'position' => 0, 'title' => mb_substr($t['title'], 0, 190),
                    'data' => array_diff_key($t, array_flip(['title', 'price_cents', 'price_kind', 'consulted_at', 'link', 'flight_list'])),
                    'price_cents' => $t['price_cents'], 'price_kind' => $t['price_kind'], 'consulted_at' => $t['consulted_at'] ?? null,
                    'booking_url' => $t['link'] ?? null,
                ]);
                foreach ($c['lodging'] as $pos => $l) {
                    $this->items->insert([
                        'proposal_id' => $proposalId, 'kind' => 'lodging', 'position' => $pos, 'title' => mb_substr($l['name'], 0, 190),
                        'data' => array_diff_key($l, array_flip(['name', 'total_cents', 'price_kind', 'consulted_at', 'link'])) + ['included_in_total' => $pos === 0],
                        'price_cents' => $l['total_cents'], 'price_kind' => $l['price_kind'], 'consulted_at' => $l['consulted_at'] ?? null,
                        'booking_url' => $l['link'] ?? null,
                    ]);
                }
                foreach ($c['activity_ids'] as $pos => $activityId) {
                    $a = $activityRepo->find($activityId);
                    if ($a === null) {
                        continue;
                    }
                    $this->items->insert([
                        'proposal_id' => $proposalId, 'kind' => 'activity', 'position' => $pos, 'title' => mb_substr((string) $a['name'], 0, 190),
                        'data' => ['activity_id' => (int) $a['id'], 'subtype' => $a['subtype'], 'kind' => $a['kind'], 'is_free' => (bool) $a['is_free'],
                            'duration_min' => $a['duration_min'] !== null ? (int) $a['duration_min'] : null, 'effort' => $a['effort'],
                            'lat' => (float) $a['lat'], 'lon' => (float) $a['lon'], 'attribution' => $a['attribution'], 'opening_hours' => $a['opening_hours']],
                        'price_cents' => $a['price_cents'] !== null ? (int) $a['price_cents'] : null, 'price_kind' => 'estimated',
                        'booking_url' => $a['url'],
                    ]);
                }
            }
        });
        return [$state, null, null];
    }
}
