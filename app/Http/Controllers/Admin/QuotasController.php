<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Http\Controllers\Controller;
use App\Services\AuditLog;
use App\Services\Pricing\TollEstimator;
use App\Services\Quota\QuotaService;

/**
 * Quotes dels proveïdors, consum del mes, preus de carburant i taula de peatges.
 * Només xifres agregades: cap dada privada de les famílies. (El tauler de consum complet arriba a F8.)
 */
final class QuotasController extends Controller
{
    public function __construct(
        private readonly QuotaService $quotas = new QuotaService(),
        private readonly TollEstimator $tolls = new TollEstimator(),
    ) {
    }

    public function index(Request $request): Response
    {
        $since = gmdate('Y-m-01 00:00:00');
        return $this->view('admin.quotas', [
            'title' => t('Consum i quotes'),
            'quotas' => $this->quotas->overview(),
            'ai' => Db::all(
                "SELECT model, COUNT(*) AS calls, SUM(input_tokens) AS input_tokens, SUM(output_tokens) AS output_tokens,
                    SUM(cache_read_tokens) AS cache_read_tokens, SUM(cost_micro_usd) AS cost_micro_usd,
                    SUM(status <> 'ok') AS failures
                 FROM api_usage WHERE provider = 'claude' AND created_at >= ? GROUP BY model ORDER BY model",
                [$since]
            ),
            // Cost de Claude per família aquest mes (les crides sense família són del sistema o de famílies esborrades).
            'byFamily' => Db::all(
                "SELECT a.family_id, f.name, COUNT(*) AS calls, SUM(a.cost_micro_usd) AS cost_micro_usd
                 FROM api_usage a LEFT JOIN families f ON f.id = a.family_id
                 WHERE a.provider = 'claude' AND a.created_at >= ? GROUP BY a.family_id, f.name ORDER BY cost_micro_usd DESC LIMIT 20",
                [$since]
            ),
            // Proveïdors aquest mes: crides reals, respostes de la memòria cau, estimacions i quota esgotada.
            'providers' => Db::all(
                "SELECT provider, COUNT(*) AS calls, SUM(cache_hit) AS cache_hits, SUM(status = 'estimate') AS estimates,
                    SUM(status = 'quota') AS quota_hits, SUM(status = 'error') AS errors
                 FROM api_usage WHERE created_at >= ? GROUP BY provider ORDER BY provider",
                [$since]
            ),
            // Evolució dels últims 6 mesos.
            'months' => Db::all(
                "SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, SUM(CASE WHEN provider = 'claude' THEN cost_micro_usd ELSE 0 END) AS cost_micro_usd,
                    SUM(provider <> 'claude' AND cache_hit = 0 AND status = 'ok') AS external_calls, SUM(cache_hit) AS cache_hits
                 FROM api_usage WHERE created_at >= ? GROUP BY ym ORDER BY ym",
                [gmdate('Y-m-01 00:00:00', strtotime('first day of -5 months'))]
            ),
            'fuel' => Db::all(
                'SELECT f.country, f.fuel_type, f.price_milli, f.date, f.source FROM fuel_prices f
                 JOIN (SELECT country, fuel_type, MAX(date) AS d FROM fuel_prices GROUP BY country, fuel_type) l
                   ON l.country = f.country AND l.fuel_type = f.fuel_type AND l.d = f.date
                 ORDER BY f.country, f.fuel_type'
            ),
            'tolls' => $this->tolls->all(),
        ]);
    }

    public function update(Request $request): Response
    {
        $provider = (string) $request->param('provider');
        $before = $this->quotas->quota($provider) ?? $this->notFound();
        $labels = ['monthly_limit' => t('Límit mensual'), 'daily_limit' => t('Límit diari'), 'hourly_limit' => t('Límit per hora'),
            'alert_reserve' => t('Reserva per alertes'), 'default_family_limit' => t('Límit per família')];
        $rules = array_fill_keys(array_keys($labels), 'int|min_value:0');
        $v = Validator::make($request->all(), $rules, $labels);
        $c = $v->validated();
        $errors = $v->errors();
        if ($errors === [] && $c['monthly_limit'] !== null && (int) ($c['alert_reserve'] ?? 0) > (int) $c['monthly_limit']) {
            $errors['alert_reserve'] = t('La reserva no pot superar el límit mensual.');
        }
        if ($errors !== []) {
            return $this->invalid('/admin/consum', $errors, $request->all());
        }
        $toInt = fn (mixed $x): ?int => $x === null ? null : (int) $x;
        $this->quotas->updateQuota($provider, $toInt($c['monthly_limit']), $toInt($c['daily_limit']), $toInt($c['hourly_limit']),
            (int) ($c['alert_reserve'] ?? 0), $toInt($c['default_family_limit']));
        AuditLog::record('quota.updated', 'api_quota', null, ['provider' => $provider, 'before' => array_intersect_key($before, $labels),
            'after' => array_map($toInt, $c)]);
        return $this->redirect('/admin/consum', t('S\'ha desat la quota de :provider.', ['provider' => $provider]));
    }

    public function updateToll(Request $request): Response
    {
        $v = Validator::make($request->all(), [
            'country' => 'required|max:2',
            'vehicle_class' => 'required|in:car,campervan',
            'cents_per_km' => 'required|numeric|min_value:0|max_value:100',
        ], ['country' => t('País'), 'vehicle_class' => t('Vehicle'), 'cents_per_km' => t('Cèntims per km')]);
        $c = $v->validated();
        $errors = $v->errors();
        if ($errors === [] && !preg_match('/^[A-Za-z]{2}$/', (string) $c['country'])) {
            $errors['country'] = t('Codi de país de dues lletres (p. ex. FR).');
        }
        if ($errors !== []) {
            return $this->invalid('/admin/consum', $errors, $request->all());
        }
        $this->tolls->set((string) $c['country'], (string) $c['vehicle_class'], (float) $c['cents_per_km']);
        AuditLog::record('toll.updated', 'toll_rate', null, $c);
        return $this->redirect('/admin/consum', t('S\'ha desat el peatge.'));
    }
}
