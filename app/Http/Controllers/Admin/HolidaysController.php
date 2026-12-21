<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Http\Controllers\Controller;
use App\Repositories\HolidayRepository;
use App\Services\AuditLog;
use App\Services\Geo\SpainRegions;

/**
 * Festius generals de cada comunitat autònoma (dades de referència). Els de cada any nou els afegeix
 * el superadmin quan el BOE publica la relació de festes laborals (cap a l'octubre) o la comunitat el
 * seu calendari oficial.
 */
final class HolidaysController extends Controller
{
    public function __construct(private readonly HolidayRepository $holidays = new HolidayRepository())
    {
    }

    public function index(Request $request): Response
    {
        $region = $this->region((string) $request->query('comunitat', ''));
        $years = $this->holidays->years($region);
        $raw = (string) $request->query('any', '');
        $year = ctype_digit($raw) ? (int) $raw : (int) date('Y');
        return $this->view('admin.holidays', [
            'title' => t('Festius'),
            'year' => $year,
            'years' => array_values(array_unique(array_merge($years, [(int) date('Y'), (int) date('Y') + 1]))),
            'region' => $region,
            'regions' => SpainRegions::options(),
            'holidays' => $this->holidays->between("{$year}-01-01", "{$year}-12-31", $region),
        ]);
    }

    public function store(Request $request): Response
    {
        $region = $this->region((string) $request->input('region', ''));
        $v = Validator::make($request->all(), ['date' => 'required|date', 'name' => 'required|max:120'], ['date' => t('Data'), 'name' => t('Nom')]);
        $errors = $v->errors();
        $c = $v->validated();
        if ($errors === [] && $this->holidays->exists((string) $c['date'], $region)) {
            $errors['date'] = t('Ja hi ha un festiu en aquesta data.');
        }
        $year = substr((string) ($c['date'] ?? date('Y')), 0, 4);
        $back = '/admin/festius?' . http_build_query(['comunitat' => $region, 'any' => $year]);
        if ($errors !== []) {
            return $this->invalid($back, $errors, $request->all());
        }
        $id = $this->holidays->create((string) $c['date'], (string) $c['name'], $region);
        AuditLog::record('holiday.created', 'holiday', $id, ['region' => $region, 'date' => $c['date'], 'name' => $c['name']]);
        return $this->redirect($back, t('S\'ha afegit el festiu.'));
    }

    public function destroy(Request $request): Response
    {
        $holiday = $this->holidays->find($this->intParam($request->param('id'))) ?? $this->notFound();
        $this->holidays->delete((int) $holiday['id']);
        AuditLog::record('holiday.deleted', 'holiday', (int) $holiday['id'], ['region' => $holiday['region'], 'date' => $holiday['date'], 'name' => $holiday['name']]);
        return $this->redirect('/admin/festius?' . http_build_query([
            'comunitat' => (string) $holiday['region'], 'any' => substr((string) $holiday['date'], 0, 4),
        ]), t('S\'ha esborrat el festiu.'));
    }

    private function region(string $code): string
    {
        return SpainRegions::isCode($code) ? $code : SpainRegions::defaultCode();
    }
}
