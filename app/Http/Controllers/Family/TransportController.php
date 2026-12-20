<?php

declare(strict_types=1);

namespace App\Http\Controllers\Family;

use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Http\Controllers\Controller;
use App\Repositories\Family\TransportProfileRepository;
use App\Services\AuditLog;

/**
 * Perfils de vehicle propi (només family_admin): cotxe o autocaravana.
 */
final class TransportController extends Controller
{
    public function __construct(private readonly TransportProfileRepository $profiles = new TransportProfileRepository())
    {
    }

    public function create(Request $request): Response
    {
        return $this->form(null);
    }

    public function store(Request $request): Response
    {
        [$data, $errors] = $this->validate($request);
        if ($errors !== []) {
            return $this->invalid('/familia/transport/nou', $errors, $request->all());
        }
        $this->profiles->insert($data);
        return $this->redirect('/familia', t('S\'ha afegit el vehicle.'));
    }

    public function edit(Request $request): Response
    {
        return $this->form($this->findOr404($request));
    }

    public function update(Request $request): Response
    {
        $profile = $this->findOr404($request);
        [$data, $errors] = $this->validate($request);
        if ($errors !== []) {
            return $this->invalid('/familia/transport/' . $profile['id'] . '/edita', $errors, $request->all());
        }
        $this->profiles->update((int) $profile['id'], $data);
        return $this->redirect('/familia', t('S\'han desat els canvis.'));
    }

    public function destroy(Request $request): Response
    {
        $profile = $this->findOr404($request);
        $this->profiles->delete((int) $profile['id']);
        AuditLog::record('transport_profile.deleted', 'transport_profile', (int) $profile['id']);
        return $this->redirect('/familia', t('S\'ha esborrat el vehicle.'));
    }

    /** @return array<string, mixed> */
    private function findOr404(Request $request): array
    {
        return $this->profiles->find($this->intParam($request->param('id'))) ?? $this->notFound();
    }

    /** @param array<string, mixed>|null $profile */
    private function form(?array $profile): Response
    {
        return $this->view('family.transport-form', [
            'title' => $profile ? t('Edita el vehicle') : t('Nou vehicle'),
            'profile' => $profile,
            'kinds' => $this->catalog('transport_kinds'),
            'fuels' => $this->catalog('fuel_types'),
        ]);
    }

    /** @return array{0: array<string, mixed>, 1: array<string, string>} */
    private function validate(Request $request): array
    {
        $campervan = $request->input('kind') === 'campervan';
        $rules = [
            'kind' => 'required|in:' . implode(',', array_keys($this->catalog('transport_kinds'))),
            'name' => 'required|max:80',
            'consumption_l_100km' => 'required|numeric|min_value:1|max_value:40',
            'fuel_type' => 'required|in:' . implode(',', array_keys($this->catalog('fuel_types'))),
            'avoid_tolls' => 'bool',
        ];
        if ($campervan) {
            $rules['max_km_day'] = 'int|min_value:50|max_value:1500';
            $rules['height_m'] = 'numeric|min_value:1.5|max_value:4.5';
        }
        $v = Validator::make($request->all(), $rules, [
            'kind' => t('Tipus'), 'name' => t('Nom'), 'consumption_l_100km' => t('Consum'), 'fuel_type' => t('Combustible'),
            'max_km_day' => t('Quilòmetres màxims per dia'), 'height_m' => t('Alçada'),
        ]);
        $c = $v->validated();
        return [[
            'kind' => $c['kind'] ?? null,
            'name' => $c['name'] ?? null,
            'consumption_l_100km' => isset($c['consumption_l_100km']) ? round((float) $c['consumption_l_100km'], 1) : null,
            'fuel_type' => $c['fuel_type'] ?? null,
            'max_km_day' => $campervan && ($c['max_km_day'] ?? null) !== null ? (int) $c['max_km_day'] : null,
            'height_m' => $campervan && ($c['height_m'] ?? null) !== null ? round((float) $c['height_m'], 2) : null,
            'avoid_tolls' => (bool) ($c['avoid_tolls'] ?? false),
        ], $v->errors()];
    }
}
