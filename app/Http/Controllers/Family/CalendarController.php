<?php

declare(strict_types=1);

namespace App\Http\Controllers\Family;

use App\Core\Auth;
use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Http\Controllers\Controller;
use App\Repositories\Family\AvailabilityWindowRepository;
use App\Repositories\Family\FamilyHolidayRepository;
use App\Repositories\HolidayRepository;
use App\Services\Calendar\WeekendPlanner;
use DateTimeImmutable;

/**
 * Calendari de disponibilitat (qualsevol adult membre de la família, decisió Q9):
 * finestres de viatge o escapada, «marca tots els caps de setmana lliures» i festius locals.
 */
final class CalendarController extends Controller
{
    public const MAX_WINDOW_DAYS = 60;
    public const MAX_WEEKEND_RANGE_DAYS = 366;
    /** Mesos visibles a la graella i fins on es pot avançar (des del mes actual). */
    public const GRID_MONTHS = 3;
    public const GRID_MAX_MONTHS = 24;

    public function __construct(
        private readonly AvailabilityWindowRepository $windows = new AvailabilityWindowRepository(),
        private readonly FamilyHolidayRepository $localHolidays = new FamilyHolidayRepository(),
    ) {
    }

    /** GET /calendari */
    public function index(Request $request): Response
    {
        $today = new DateTimeImmutable('today');
        $from = $today->format('Y-m-d');
        $to = $today->modify('+12 months')->format('Y-m-d');
        $past = $request->query('passades') === '1';
        $windows = $past
            ? $this->windows->between($today->modify('-2 years')->format('Y-m-d'), $today->modify('-1 day')->format('Y-m-d'))
            : $this->windows->between($from, '9999-12-31');
        // Graella de 3 mesos navegable (?mes=AAAA-MM), des del mes actual fins a 2 anys endavant.
        $firstMonth = $today->modify('first day of this month');
        $lastStart = $firstMonth->modify('+' . (self::GRID_MAX_MONTHS - self::GRID_MONTHS) . ' months');
        $gridStart = $this->monthParam($request->query('mes')) ?? $firstMonth;
        $gridStart = $gridStart < $firstMonth ? $firstMonth : ($gridStart > $lastStart ? $lastStart : $gridStart);
        $gridEnd = $gridStart->modify('+' . self::GRID_MONTHS . ' months -1 day');
        $gridWindows = $this->windows->between($gridStart->format('Y-m-d'), $gridEnd->format('Y-m-d'));
        return $this->view('calendar.index', [
            'title' => t('Calendari'),
            'grid' => [
                'start' => $gridStart,
                'months' => self::GRID_MONTHS,
                'prev' => $gridStart > $firstMonth ? $gridStart->modify('-' . self::GRID_MONTHS . ' months') : null,
                'next' => $gridStart < $lastStart ? $gridStart->modify('+' . self::GRID_MONTHS . ' months') : null,
                'windows' => $this->windowsByDate($gridWindows, $gridStart, $gridEnd),
                'holidays' => $this->holidayMap($gridStart->format('Y-m-d'), $gridEnd->format('Y-m-d')),
            ],
            'past' => $past,
            'windows' => $windows,
            'holidays' => $this->holidayMap($from, $to),
            'localHolidays' => $this->localHolidays->all(),
            'kinds' => $this->catalog('window_kinds'),
            'tripTypes' => $this->catalog('trip_types'),
            'modes' => $this->catalog('transport_modes'),
            'today' => $from,
            'weekendTo' => $today->modify('+3 months')->format('Y-m-d'),
            'runs' => (new \App\Repositories\Family\ProposalRunRepository())->latestByWindow(),
        ]);
    }

    /** POST /calendari */
    public function store(Request $request): Response
    {
        [$data, $errors] = $this->validateWindow($request, null);
        if ($errors !== []) {
            return $this->invalid('/calendari#nova-finestra', $errors, $request->all());
        }
        $data['created_by'] = Auth::id();
        $this->windows->insert($data);
        // Des de la graella, es torna als mateixos mesos.
        $month = $this->monthParam($request->input('mes'));
        $back = $month !== null ? '/calendari?mes=' . $month->format('Y-m') . '#graella' : '/calendari';
        return $this->redirect($back, t('S\'ha afegit la finestra al calendari.'));
    }

    /** GET /calendari/{id}/edita */
    public function edit(Request $request): Response
    {
        return $this->view('calendar.edit', [
            'title' => t('Edita la finestra'),
            'window' => $this->findOr404($request),
            'kinds' => $this->catalog('window_kinds'),
            'tripTypes' => $this->catalog('trip_types'),
            'modes' => $this->catalog('transport_modes'),
        ]);
    }

    /** POST /calendari/{id} */
    public function update(Request $request): Response
    {
        $window = $this->findOr404($request);
        $id = (int) $window['id'];
        [$data, $errors] = $this->validateWindow($request, $id);
        if ($errors !== []) {
            return $this->invalid("/calendari/{$id}/edita", $errors, $request->all());
        }
        $this->windows->update($id, $data);
        return $this->redirect('/calendari', t('S\'han desat els canvis.'));
    }

    /** POST /calendari/{id}/esborra */
    public function destroy(Request $request): Response
    {
        $window = $this->findOr404($request);
        $this->windows->delete((int) $window['id']);
        return $this->redirect('/calendari', t('S\'ha esborrat la finestra.'));
    }

    /** POST /calendari/caps-de-setmana: crea una finestra d'escapada per a cada cap de setmana lliure del període. */
    public function weekends(Request $request): Response
    {
        $v = Validator::make($request->all(), ['from' => 'required|date', 'to' => 'required|date'], ['from' => t('Des de'), 'to' => t('Fins a')]);
        $errors = $v->errors();
        if ($errors === []) {
            $from = new DateTimeImmutable((string) $v->validated()['from']);
            $to = new DateTimeImmutable((string) $v->validated()['to']);
            $today = new DateTimeImmutable('today');
            if ($from < $today) {
                $errors['from'] = t('El període ha de començar avui o més endavant.');
            } elseif ($to < $from) {
                $errors['to'] = t('La data final ha de ser posterior a la inicial.');
            } elseif ($from->diff($to)->days > self::MAX_WEEKEND_RANGE_DAYS) {
                $errors['to'] = t('El període pot ser com a màxim d\'un any.');
            }
        }
        if ($errors !== []) {
            return $this->invalid('/calendari#caps-de-setmana', $errors, $request->all());
        }
        // Es consideren els festius fins a 4 dies abans i després per allargar els caps de setmana dels extrems.
        $holidays = $this->holidayMap($from->modify('-4 days')->format('Y-m-d'), $to->modify('+4 days')->format('Y-m-d'));
        $existing = $this->windows->between($from->modify('-4 days')->format('Y-m-d'), $to->modify('+4 days')->format('Y-m-d'));
        $weekends = WeekendPlanner::freeWeekends($from, $to, $holidays, $existing);
        $userId = Auth::id();
        Db::transaction(function () use ($weekends, $userId): void {
            foreach ($weekends as $w) {
                $this->windows->insert([
                    'starts_on' => $w['starts_on'],
                    'ends_on' => $w['ends_on'],
                    'kind' => 'getaway',
                    'note' => $w['holidays'] === [] ? t('Cap de setmana') : t('Cap de setmana llarg (:holidays)', ['holidays' => implode(', ', $w['holidays'])]),
                    'created_by' => $userId,
                ]);
            }
        });
        $n = count($weekends);
        return $this->redirect('/calendari', match ($n) {
            0 => t('No hi havia cap cap de setmana lliure en aquest període.'),
            default => tn('S\'ha marcat :n cap de setmana lliure.', 'S\'han marcat :n caps de setmana lliures.', $n),
        });
    }

    /** POST /calendari/festius: festiu local de la família. */
    public function storeHoliday(Request $request): Response
    {
        $v = Validator::make($request->all(), ['date' => 'required|date', 'name' => 'required|max:120'], ['date' => t('Data'), 'name' => t('Nom del festiu')]);
        $errors = $v->errors();
        if ($errors === [] && $this->localHolidays->findBy(['date' => $v->validated()['date']]) !== []) {
            $errors['date'] = t('Ja hi ha un festiu local en aquesta data.');
        }
        if ($errors !== []) {
            return $this->invalid('/calendari#festius', $errors, $request->all());
        }
        $this->localHolidays->insert($v->validated());
        return $this->redirect('/calendari#festius', t('S\'ha afegit el festiu local.'));
    }

    /** POST /calendari/festius/{id}/esborra */
    public function destroyHoliday(Request $request): Response
    {
        $holiday = $this->localHolidays->find($this->intParam($request->param('id'))) ?? $this->notFound();
        $this->localHolidays->delete((int) $holiday['id']);
        return $this->redirect('/calendari#festius', t('S\'ha esborrat el festiu local.'));
    }

    /** Primer dia del mes indicat com a AAAA-MM, o null si no és vàlid. */
    private function monthParam(mixed $value): ?DateTimeImmutable
    {
        if (!is_string($value) || preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $value) !== 1) {
            return null;
        }
        return new DateTimeImmutable($value . '-01');
    }

    /**
     * Finestra que ocupa cada dia de la graella, amb la posició dins la finestra (per arrodonir-ne els extrems).
     *
     * @param list<array<string, mixed>> $windows
     * @return array<string, array{id: int, kind: string, first: bool, last: bool}>
     */
    private function windowsByDate(array $windows, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $map = [];
        foreach ($windows as $w) {
            $start = new DateTimeImmutable((string) $w['starts_on']);
            $end = new DateTimeImmutable((string) $w['ends_on']);
            for ($d = max($start, $from); $d <= min($end, $to); $d = $d->modify('+1 day')) {
                $key = $d->format('Y-m-d');
                $map[$key] = ['id' => (int) $w['id'], 'kind' => (string) $w['kind'], 'first' => $d == $start, 'last' => $d == $end];
            }
        }
        return $map;
    }

    /** @return array<string, mixed> */
    private function findOr404(Request $request): array
    {
        return $this->windows->find($this->intParam($request->param('id'))) ?? $this->notFound();
    }

    /**
     * Festius generals i locals de la família, per data.
     *
     * @return array<string, string>
     */
    private function holidayMap(string $from, string $to): array
    {
        $map = [];
        foreach ((new HolidayRepository())->between($from, $to) as $h) {
            $map[(string) $h['date']] = (string) $h['name'];
        }
        foreach ($this->localHolidays->between($from, $to) as $h) {
            $map[(string) $h['date']] = (string) $h['name'];
        }
        ksort($map);
        return $map;
    }

    /** @return array{0: array<string, mixed>, 1: array<string, string>} */
    private function validateWindow(Request $request, ?int $id): array
    {
        $v = Validator::make($request->all(), [
            'starts_on' => 'required|date',
            'ends_on' => 'required|date',
            'kind' => 'required|in:' . implode(',', array_keys($this->catalog('window_kinds'))),
            'trip_type' => 'in:' . implode(',', array_keys($this->catalog('trip_types'))),
            'note' => 'max:255',
        ], ['starts_on' => t('Primer dia'), 'ends_on' => t('Últim dia'), 'kind' => t('Tipus'), 'trip_type' => t('Tipus de viatge'), 'note' => t('Nota')]);
        $errors = $v->errors();
        $c = $v->validated();
        if (!isset($errors['starts_on']) && !isset($errors['ends_on'])) {
            $start = new DateTimeImmutable((string) $c['starts_on']);
            $end = new DateTimeImmutable((string) $c['ends_on']);
            if ($end < $start) {
                $errors['ends_on'] = t('L\'últim dia no pot ser anterior al primer.');
            } elseif ($end < new DateTimeImmutable('today')) {
                $errors['ends_on'] = t('La finestra no pot ser del tot en el passat.');
            } elseif ($start->diff($end)->days + 1 > self::MAX_WINDOW_DAYS) {
                $errors['ends_on'] = t('Una finestra pot durar com a màxim :n dies.', ['n' => self::MAX_WINDOW_DAYS]);
            } elseif ($this->windows->overlaps((string) $c['starts_on'], (string) $c['ends_on'], $id)) {
                $errors['starts_on'] = t('Aquestes dates se solapen amb una altra finestra del calendari.');
            }
        }
        return [[
            'starts_on' => $c['starts_on'] ?? null,
            'ends_on' => $c['ends_on'] ?? null,
            'kind' => $c['kind'] ?? null,
            'trip_type' => $c['trip_type'] ?? null,
            'transport_modes' => $this->pickList($request->input('transport_modes'), $this->catalog('transport_modes')),
            'note' => $c['note'] ?? null,
        ], $errors];
    }
}
