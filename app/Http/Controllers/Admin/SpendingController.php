<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Http\Controllers\Controller;
use App\Services\AuditLog;
use App\Services\Quota\SpendingService;

/**
 * Despesa dels serveis externs: total del mes, previsió, pressupostos, despesa per família i evolució.
 * Només xifres agregades: cap dada privada de les famílies.
 */
final class SpendingController extends Controller
{
    public function __construct(private readonly SpendingService $spending = new SpendingService())
    {
    }

    /** GET /admin/despesa */
    public function index(Request $request): Response
    {
        $services = $this->spending->overview();
        $budgeted = array_filter($services, static fn (array $s): bool => $s['budget_micro'] !== null);
        return $this->view('admin.spending', [
            'title' => t('Despesa'),
            'services' => $services,
            'total' => array_sum(array_column($services, 'spent')),
            'forecast' => array_sum(array_column($services, 'forecast')),
            'budgetTotal' => $budgeted === [] ? null : array_sum(array_column($budgeted, 'budget_micro')),
            'rate' => $this->spending->rate(),
            'families' => $this->spending->byFamily(),
            'history' => $this->spending->history(),
        ]);
    }

    /** POST /admin/despesa/{provider} */
    public function update(Request $request): Response
    {
        $provider = (string) $request->param('provider');
        $before = $this->spending->budget($provider) ?? $this->notFound();
        $labels = ['monthly_fee' => t('Quota fixa mensual'), 'price_per_call' => t('Preu per crida'), 'budget' => t('Pressupost mensual')];
        $input = self::decimals($request->all(), array_keys($labels));
        $v = Validator::make($input, [
            'monthly_fee' => 'numeric|min_value:0|max_value:100000',
            'price_per_call' => 'numeric|min_value:0|max_value:100',
            'budget' => 'numeric|min_value:0|max_value:100000',
        ], $labels);
        $c = $v->validated();
        if ($v->errors() !== []) {
            return $this->invalid('/admin/despesa', $v->errors(), $request->all());
        }
        $micro = static fn (mixed $x): ?int => $x === null || $x === '' ? null : (int) round((float) $x * 1_000_000);
        $after = [
            'monthly_fee_micro' => $micro($c['monthly_fee']) ?? 0,
            'price_per_call_micro' => $provider === 'claude' ? 0 : ($micro($c['price_per_call']) ?? 0),
            'budget_micro' => $micro($c['budget']),
        ];
        $this->spending->update($provider, $after['monthly_fee_micro'], $after['price_per_call_micro'], $after['budget_micro']);
        AuditLog::record('spend.updated', 'spend_budget', null, ['provider' => $provider,
            'before' => array_intersect_key($before, $after), 'after' => $after]);
        return $this->redirect('/admin/despesa', t('S\'ha desat la despesa de :service.', ['service' => SpendingService::label($provider)]));
    }

    /** POST /admin/despesa/canvi */
    public function rate(Request $request): Response
    {
        $input = self::decimals($request->all(), ['rate']);
        $v = Validator::make($input, ['rate' => 'required|numeric|min_value:0.1|max_value:10'], ['rate' => t('Tipus de canvi')]);
        $c = $v->validated();
        if ($v->errors() !== []) {
            return $this->invalid('/admin/despesa', $v->errors(), $request->all());
        }
        $before = $this->spending->rate();
        $this->spending->setRate((float) $c['rate']);
        AuditLog::record('spend.rate_updated', 'setting', null, ['before' => $before, 'after' => (float) $c['rate']]);
        return $this->redirect('/admin/despesa', t('S\'ha desat el tipus de canvi.'));
    }

    /**
     * Accepta la coma decimal («0,005») i treu els espais i el símbol de l'euro.
     * @param array<string, mixed> $input
     * @param list<string> $fields
     * @return array<string, mixed>
     */
    private static function decimals(array $input, array $fields): array
    {
        foreach ($fields as $field) {
            if (isset($input[$field]) && is_string($input[$field])) {
                $input[$field] = str_replace([',', ' ', '€', "\u{00A0}"], ['.', '', '', ''], trim($input[$field]));
            }
        }
        return $input;
    }
}
