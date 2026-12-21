<?php

declare(strict_types=1);

namespace App\Services\Quota;

use App\Core\Db;
use App\Services\Providers\CallContext;

/**
 * Quotes per proveïdor (taula api_quotas). Ordre de comprovació (PLAN §5.1):
 *  1. límits globals per hora, dia i mes; les crides que no són d'alerta no poden
 *     consumir la reserva d'alertes del mes;
 *  2. límit mensual de la família (excepció a api_quota_overrides o el valor per defecte);
 *  3. pressupost mensual de despesa del servei (SpendingService), si n'hi ha.
 * Compten les crides reals (cache_hit = 0) amb estat ok o error.
 */
final class QuotaService
{
    /** @return array<string, mixed>|null */
    public function quota(string $provider): ?array
    {
        return Db::first('SELECT * FROM api_quotas WHERE provider = ?', [$provider]);
    }

    /** Retorna null si es pot fer la crida, o el motiu pel qual no. */
    public function denialReason(string $provider, CallContext $ctx): ?string
    {
        $quota = $this->quota($provider);
        if ($quota === null) {
            return (new SpendingService())->denialReason($provider);
        }
        foreach (['hourly_limit' => 'hour', 'daily_limit' => 'day'] as $column => $period) {
            if ($quota[$column] !== null && $this->used($provider, $period) >= (int) $quota[$column]) {
                return "quota_{$period}";
            }
        }
        if ($quota['monthly_limit'] !== null) {
            $limit = (int) $quota['monthly_limit'];
            if (!$ctx->isAlert()) {
                $limit -= (int) $quota['alert_reserve'];
            }
            if ($this->used($provider, 'month') >= $limit) {
                return $ctx->isAlert() ? 'quota_month' : 'quota_month_reserved';
            }
        }
        if ($ctx->familyId !== null) {
            $familyLimit = $this->familyLimit($provider, $ctx->familyId, $quota);
            if ($familyLimit !== null && $this->used($provider, 'month', $ctx->familyId) >= $familyLimit) {
                return 'quota_family';
            }
        }
        return (new SpendingService())->denialReason($provider);
    }

    /** @param array<string, mixed> $quota */
    public function familyLimit(string $provider, int $familyId, ?array $quota = null): ?int
    {
        $override = Db::first('SELECT monthly_limit FROM api_quota_overrides WHERE provider = ? AND family_id = ?', [$provider, $familyId]);
        if ($override !== null) {
            return (int) $override['monthly_limit'];
        }
        $quota ??= $this->quota($provider);
        return isset($quota['default_family_limit']) ? (int) $quota['default_family_limit'] : null;
    }

    /** Crides reals al període en curs (hora, dia o mes naturals, en UTC). */
    public function used(string $provider, string $period, ?int $familyId = null): int
    {
        $since = match ($period) {
            'hour' => gmdate('Y-m-d H:00:00'),
            'day' => gmdate('Y-m-d 00:00:00'),
            'month' => gmdate('Y-m-01 00:00:00'),
            default => throw new \InvalidArgumentException("Període desconegut: {$period}"),
        };
        $sql = "SELECT COUNT(*) AS n FROM api_usage WHERE provider = ? AND cache_hit = 0
                AND status IN ('ok', 'error') AND created_at >= ?";
        $params = [$provider, $since];
        if ($familyId !== null) {
            $sql .= ' AND family_id = ?';
            $params[] = $familyId;
        }
        return (int) (Db::first($sql, $params)['n'] ?? 0);
    }

    /**
     * Resum per al panell: quotes, ús del període i crides des de la memòria cau del mes.
     * @return list<array<string, mixed>>
     */
    public function overview(): array
    {
        $rows = [];
        foreach (Db::all('SELECT * FROM api_quotas ORDER BY provider') as $quota) {
            $provider = (string) $quota['provider'];
            $quota['used_hour'] = $this->used($provider, 'hour');
            $quota['used_day'] = $this->used($provider, 'day');
            $quota['used_month'] = $this->used($provider, 'month');
            $quota['cache_hits_month'] = (int) (Db::first(
                'SELECT COUNT(*) AS n FROM api_usage WHERE provider = ? AND cache_hit = 1 AND created_at >= ?',
                [$provider, gmdate('Y-m-01 00:00:00')]
            )['n'] ?? 0);
            $quota['estimates_month'] = (int) (Db::first(
                "SELECT COUNT(*) AS n FROM api_usage WHERE provider = ? AND status IN ('quota', 'estimate') AND created_at >= ?",
                [$provider, gmdate('Y-m-01 00:00:00')]
            )['n'] ?? 0);
            $rows[] = $quota;
        }
        return $rows;
    }

    public function updateQuota(string $provider, ?int $monthly, ?int $daily, ?int $hourly, int $reserve, ?int $familyDefault): bool
    {
        return Db::query(
            'UPDATE api_quotas SET monthly_limit = ?, daily_limit = ?, hourly_limit = ?, alert_reserve = ?, default_family_limit = ?
             WHERE provider = ?',
            [$monthly, $daily, $hourly, $reserve, $familyDefault, $provider]
        )->rowCount() > 0 || $this->quota($provider) !== null;
    }
}
