<?php

declare(strict_types=1);

namespace App\Http\Controllers\Family;

use App\Core\FamilyContext;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Http\Controllers\Controller;
use App\Repositories\Family\TravelerRepository;
use App\Repositories\FamilyRepository;
use App\Services\AuditLog;
use App\Services\Booking\TravelDocuments;
use App\Services\Family\Age;
use DateTimeImmutable;

/**
 * Viatgers de la família (només family_admin). Dels infants només es desa el mes i l'any de naixement.
 */
final class TravelersController extends Controller
{
    public const MAX_CHILD_AGE = 17;

    public function __construct(private readonly TravelerRepository $travelers = new TravelerRepository())
    {
    }

    public function create(Request $request): Response
    {
        return $this->form(null);
    }

    public function store(Request $request): Response
    {
        [$data, $errors] = $this->validate($request, null);
        if ($errors !== []) {
            return $this->invalid('/familia/viatgers/nou', $errors, self::safeOld($request));
        }
        $id = $this->travelers->insert($data);
        AuditLog::record('traveler.created', 'traveler', $id, ['kind' => $data['kind']]);
        return $this->redirect('/familia', t('S\'ha afegit el viatger.'));
    }

    public function edit(Request $request): Response
    {
        return $this->form($this->findOr404($request));
    }

    public function update(Request $request): Response
    {
        $traveler = $this->findOr404($request);
        $id = (int) $traveler['id'];
        [$data, $errors] = $this->validate($request, $id);
        if ($errors !== []) {
            return $this->invalid("/familia/viatgers/{$id}/edita", $errors, self::safeOld($request));
        }
        $this->travelers->update($id, $data);
        if (($data['travel_doc'] ?? null) !== $traveler['travel_doc']) {
            AuditLog::record('traveler.travel_doc_saved', 'traveler', $id, []);
        }
        return $this->redirect('/familia', t('S\'han desat els canvis.'));
    }

    public function destroy(Request $request): Response
    {
        $traveler = $this->findOr404($request);
        $this->travelers->delete((int) $traveler['id']);
        AuditLog::record('traveler.deleted', 'traveler', (int) $traveler['id'], ['kind' => $traveler['kind']]);
        return $this->redirect('/familia', t('S\'ha esborrat el viatger.'));
    }

    /** @return array<string, mixed> */
    private function findOr404(Request $request): array
    {
        return $this->travelers->find($this->intParam($request->param('id'))) ?? $this->notFound();
    }

    /** @param array<string, mixed>|null $traveler */
    private function form(?array $traveler): Response
    {
        $year = (int) date('Y');
        return $this->view('family.traveler-form', [
            'title' => $traveler ? t('Edita el viatger') : t('Nou viatger'),
            'traveler' => $traveler,
            'doc' => TravelDocuments::open($traveler['travel_doc'] ?? null),
            'members' => $this->linkableMembers($traveler ? (int) $traveler['id'] : null),
            'years' => array_combine(range($year, $year - self::MAX_CHILD_AGE), range($year, $year - self::MAX_CHILD_AGE)),
        ]);
    }

    /**
     * Membres amb compte que encara no estan vinculats a cap altre viatger.
     *
     * @return array<int, string>
     */
    private function linkableMembers(?int $exceptTravelerId): array
    {
        $ctx = FamilyContext::require();
        $linked = [];
        foreach ($this->travelers->findBy(['kind' => 'adult']) as $t) {
            if ($t['user_id'] !== null && (int) $t['id'] !== $exceptTravelerId) {
                $linked[] = (int) $t['user_id'];
            }
        }
        $options = [];
        foreach ((new FamilyRepository())->members($ctx->familyId) as $m) {
            if (!in_array((int) $m['id'], $linked, true)) {
                $options[(int) $m['id']] = (string) $m['name'];
            }
        }
        return $options;
    }

    /**
     * @return array{0: array<string, mixed>, 1: array<string, string>}
     */
    private function validate(Request $request, ?int $travelerId): array
    {
        $isChild = $request->input('kind') === 'child';
        $rules = ['kind' => 'required|in:adult,child', 'display_name' => 'required|max:60'];
        if ($isChild) {
            $rules += ['birth_month' => 'required|int|min_value:1|max_value:12', 'birth_year' => 'required|int|min_value:1900'];
        } else {
            $rules += ['user_id' => 'int'];
        }
        $v = Validator::make($request->all(), $rules, [
            'kind' => t('Tipus'), 'display_name' => t('Nom o àlies'), 'birth_month' => t('Mes de naixement'),
            'birth_year' => t('Any de naixement'), 'user_id' => t('Compte vinculat'),
        ]);
        $errors = $v->errors();
        $clean = $v->validated();
        if ($errors !== []) {
            return [[], $errors];
        }

        $data = ['kind' => $clean['kind'], 'display_name' => $clean['display_name'], 'user_id' => null, 'birth_month' => null, 'birth_year' => null];
        if ($isChild) {
            $month = (int) $clean['birth_month'];
            $year = (int) $clean['birth_year'];
            $today = new DateTimeImmutable('today');
            if (!Age::isBorn($month, $year, $today)) {
                $errors['birth_year'] = t('La data de naixement no pot ser futura.');
            } elseif (Age::at($month, $year, $today) > self::MAX_CHILD_AGE) {
                $errors['birth_year'] = t('Té 18 anys o més: afegeix-lo com a adult.');
            }
            $data['birth_month'] = $month;
            $data['birth_year'] = $year;
        } elseif ($clean['user_id'] !== null) {
            $userId = (int) $clean['user_id'];
            if (!array_key_exists($userId, $this->linkableMembers($travelerId))) {
                $errors['user_id'] = t('Aquest compte no es pot vincular.');
            }
            $data['user_id'] = $userId;
        }
        // Dades de viatge opcionals (0.18.0): només per reservar vols; es desen xifrades.
        [$doc, $docErrors] = TravelDocuments::clean((array) $request->input('doc', []), $data);
        foreach ($docErrors as $field => $message) {
            $errors['doc.' . $field] = $message;
        }
        $data['travel_doc'] = array_filter($doc, static fn (string $v): bool => $v !== '') !== [] ? TravelDocuments::seal($doc) : null;
        if ($travelerId !== null && $data['travel_doc'] !== null) {
            // Si les dades no han canviat, es manté el xifrat desat (evita auditar un canvi inexistent).
            $current = $this->travelers->find($travelerId);
            if ($current !== null && TravelDocuments::open($current['travel_doc'] ?? null) == array_filter($doc, static fn (string $v): bool => $v !== '')) {
                $data['travel_doc'] = $current['travel_doc'];
            }
        }
        return [$data, $errors];
    }

    /** @return array<string, mixed> Entrada per tornar al formulari, sense el número de document */
    private static function safeOld(Request $request): array
    {
        $old = $request->all();
        unset($old['doc']['doc_number']);
        return $old;
    }
}
