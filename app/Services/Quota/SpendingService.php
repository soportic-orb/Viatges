<?php

declare(strict_types=1);

namespace App\Services\Quota;

use App\Core\Config;
use App\Core\Db;
use App\Core\Lang;
use App\Core\Logger;
use App\Services\Queue\Queue;

/**
 * Despesa dels serveis externs (taula spend_budgets).
 *
 * - Claude: cost real dels tokens (api_usage.cost_micro_usd), passat a euros amb el tipus de canvi desat.
 * - La resta: crides reals facturables (cache_hit = 0, estat ok o error) × preu per crida.
 * - Tots: + la quota fixa mensual del pla.
 *
 * Els mesos són naturals en UTC, com les quotes. Els imports van en microeuros (1 € = 1.000.000).
 * Si un servei arriba al pressupost, denialReason() torna 'budget' i el sistema continua amb preus
 * estimats, com quan s'esgota una quota. Als superadmins se'ls avisa per correu al 80 % i al 100 %.
 */
final class SpendingService
{
    public const RATE_KEY = 'spend.usd_eur_rate';
    public const DEFAULT_RATE = 0.92;
    public const WARN_PCT = 80;

    /** @return array<string, mixed>|null */
    public function budget(string $provider): ?array
    {
        try {
            return Db::first('SELECT * FROM spend_budgets WHERE provider = ?', [$provider]);
        } catch (\Throwable) {
            // Taula encara no creada (abans de la migració 012): sense control de despesa.
            return null;
        }
    }

    /** Tipus de canvi dòlar → euro per al cost de Claude. */
    public function rate(): float
    {
        try {
            $row = Db::first('SELECT value FROM settings WHERE `key` = ?', [self::RATE_KEY]);
        } catch (\Throwable) {
            return self::DEFAULT_RATE;
        }
        $rate = $row !== null ? (float) json_decode((string) $row['value'], true) : 0.0;
        return $rate > 0 ? $rate : self::DEFAULT_RATE;
    }

    public function setRate(float $rate): void
    {
        Db::query(
            'INSERT INTO settings (`key`, value, is_encrypted) VALUES (?, ?, 0) ON DUPLICATE KEY UPDATE value = VALUES(value)',
            [self::RATE_KEY, json_encode($rate)]
        );
    }

    /** Si canvia el pressupost, els avisos del mes es tornen a enviar quan calgui. */
    public function update(string $provider, int $feeMicro, int $priceMicro, ?int $budgetMicro): void
    {
        Db::query(
            'INSERT INTO spend_budgets (provider, monthly_fee_micro, price_per_call_micro, budget_micro) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE monthly_fee_micro = VALUES(monthly_fee_micro), price_per_call_micro = VALUES(price_per_call_micro),
                alerted_level = IF(budget_micro <=> VALUES(budget_micro), alerted_level, 0),
                budget_micro = VALUES(budget_micro)',
            [$provider, $feeMicro, $priceMicro, $budgetMicro]
        );
    }

    /**
     * Despesa del mes en curs d'un servei (quota fixa inclosa), en microeuros.
     */
    public function spent(string $provider, ?array $budget = null): int
    {
        $budget ??= $this->budget($provider);
        return (int) ($budget['monthly_fee_micro'] ?? 0) + $this->variable($provider, self::monthStart(), null, $budget);
    }

    /**
     * Part variable (crides o tokens) entre dues dates, en microeuros.
     * @param array<string, mixed>|null $budget
     */
    private function variable(string $provider, string $from, ?string $to, ?array $budget): int
    {
        $range = 'created_at >= ?' . ($to !== null ? ' AND created_at < ?' : '');
        $params = $to !== null ? [$provider, $from, $to] : [$provider, $from];
        if ($provider === 'claude') {
            $usd = (int) (Db::first("SELECT COALESCE(SUM(cost_micro_usd), 0) AS c FROM api_usage WHERE provider = ? AND {$range}", $params)['c'] ?? 0);
            return (int) round($usd * $this->rate());
        }
        $price = (int) ($budget['price_per_call_micro'] ?? 0);
        if ($price === 0) {
            return 0;
        }
        $calls = (int) (Db::first(
            "SELECT COUNT(*) AS n FROM api_usage WHERE provider = ? AND cache_hit = 0 AND status IN ('ok', 'error') AND {$range}",
            $params
        )['n'] ?? 0);
        return $calls * $price;
    }

    /**
     * Retorna 'budget' si el servei ha arribat al pressupost del mes. De passada, envia l'avís del
     * 80 % o del 100 % als superadmins (un sol cop per nivell i mes).
     */
    public function denialReason(string $provider): ?string
    {
        $budget = $this->budget($provider);
        if ($budget === null || $budget['budget_micro'] === null) {
            return null;
        }
        $limit = (int) $budget['budget_micro'];
        $spent = $this->spent($provider, $budget);
        $pct = $limit > 0 ? (int) floor($spent * 100 / $limit) : 100;
        if ($pct >= self::WARN_PCT) {
            $this->alert($provider, $pct >= 100 ? 100 : self::WARN_PCT, $spent, $limit);
        }
        return $spent >= $limit ? 'budget' : null;
    }

    /** Avisa els superadmins si encara no s'ha avisat d'aquest nivell aquest mes. */
    private function alert(string $provider, int $level, int $spent, int $limit): void
    {
        $month = gmdate('Y-m');
        // Actualització condicional: només un procés guanya i envia l'avís.
        $won = Db::query(
            'UPDATE spend_budgets SET alerted_month = ?, alerted_level = ?
             WHERE provider = ? AND (alerted_month IS NULL OR alerted_month <> ? OR alerted_level < ?)',
            [$month, $level, $provider, $month, $level]
        )->rowCount() > 0;
        if (!$won) {
            return;
        }
        Logger::log('warning', "Despesa de {$provider} al {$level} % del pressupost", ['spent_micro' => $spent, 'budget_micro' => $limit], 'providers');
        $admins = Db::all('SELECT email, name, locale FROM users WHERE is_superadmin = 1 AND is_active = 1');
        foreach ($admins as $admin) {
            $locale = (string) ($admin['locale'] ?? 'ca');
            $service = Lang::with($locale, static fn (): string => self::label($provider));
            Queue::push('mail.send', [
                'to' => (string) $admin['email'],
                'subject' => $level >= 100 ? 'S\'ha aturat :service: pressupost del mes esgotat' : ':service ha gastat el :pct % del pressupost del mes',
                'subject_params' => ['service' => $service, 'pct' => $level],
                'locale' => $locale,
                'template' => 'spend-alert',
                'data' => ['name' => (string) $admin['name'], 'service' => $service, 'level' => $level,
                    'spent' => self::eur($spent), 'budget' => self::eur($limit),
                    'url' => rtrim((string) Config::get('app.url'), '/') . '/admin/despesa'],
            ], null, 3);
        }
    }

    /**
     * Resum per al panell: per servei, despesa, previsió i estat del pressupost.
     * @return list<array<string, mixed>>
     */
    public function overview(): array
    {
        $rows = [];
        $since = self::monthStart();
        foreach (Db::all('SELECT * FROM spend_budgets ORDER BY provider') as $b) {
            $provider = (string) $b['provider'];
            $fee = (int) $b['monthly_fee_micro'];
            $variable = $this->variable($provider, $since, null, $b);
            $b['calls'] = (int) (Db::first(
                "SELECT COUNT(*) AS n FROM api_usage WHERE provider = ? AND cache_hit = 0 AND status IN ('ok', 'error') AND created_at >= ?",
                [$provider, $since]
            )['n'] ?? 0);
            $b['spent'] = $fee + $variable;
            $b['forecast'] = $fee + (int) round($variable / self::elapsedFraction());
            $limit = $b['budget_micro'] !== null ? (int) $b['budget_micro'] : null;
            $b['pct'] = $limit === null ? null : ($limit > 0 ? (int) floor($b['spent'] * 100 / $limit) : 100);
            $b['state'] = $b['pct'] === null ? 'none' : ($b['pct'] >= 100 ? 'stopped' : ($b['pct'] >= self::WARN_PCT ? 'warning' : 'ok'));
            $rows[] = $b;
        }
        usort($rows, static fn (array $a, array $b): int => strcasecmp(self::label((string) $a['provider']), self::label((string) $b['provider'])));
        return $rows;
    }

    /**
     * Despesa variable del mes per família (sense quotes fixes, que són de tota la plataforma).
     * @return list<array{family_id: int|null, name: string|null, spent: int}>
     */
    public function byFamily(int $limit = 20): array
    {
        $rows = Db::all(
            "SELECT a.family_id, f.name,
                SUM(CASE WHEN a.provider = 'claude' THEN a.cost_micro_usd ELSE 0 END) AS claude_usd,
                SUM(CASE WHEN a.provider <> 'claude' AND a.cache_hit = 0 AND a.status IN ('ok', 'error')
                    THEN COALESCE(b.price_per_call_micro, 0) ELSE 0 END) AS calls_micro
             FROM api_usage a
             LEFT JOIN spend_budgets b ON b.provider = a.provider
             LEFT JOIN families f ON f.id = a.family_id
             WHERE a.created_at >= ?
             GROUP BY a.family_id, f.name",
            [self::monthStart()]
        );
        $rate = $this->rate();
        $out = [];
        foreach ($rows as $r) {
            $spent = (int) round((int) $r['claude_usd'] * $rate) + (int) $r['calls_micro'];
            if ($spent > 0) {
                $out[] = ['family_id' => $r['family_id'] !== null ? (int) $r['family_id'] : null, 'name' => $r['name'], 'spent' => $spent];
            }
        }
        usort($out, static fn (array $a, array $b): int => $b['spent'] <=> $a['spent']);
        return array_slice($out, 0, $limit);
    }

    /**
     * Despesa dels últims mesos, amb els preus actuals. La quota fixa d'un servei només compta
     * els mesos en què es va fer servir (abans d'instal·lar-lo o de contractar-lo no tocava).
     * @return list<array{month: string, spent: int}>
     */
    public function history(int $months = 6): array
    {
        $budgets = Db::all('SELECT * FROM spend_budgets');
        $out = [];
        $first = new \DateTimeImmutable('first day of this month 00:00', new \DateTimeZone('UTC'));
        for ($i = $months - 1; $i >= 0; $i--) {
            $start = $first->modify("-{$i} month");
            $from = $start->format('Y-m-d H:i:s');
            $to = $start->modify('+1 month')->format('Y-m-d H:i:s');
            $used = array_column(Db::all('SELECT DISTINCT provider FROM api_usage WHERE created_at >= ? AND created_at < ?', [$from, $to]), 'provider');
            $spent = 0;
            foreach ($budgets as $b) {
                $provider = (string) $b['provider'];
                $spent += $this->variable($provider, $from, $to, $b);
                if (in_array($provider, $used, true) || $i === 0) {
                    $spent += (int) $b['monthly_fee_micro'];
                }
            }
            $out[] = ['month' => $start->format('Y-m'), 'spent' => $spent];
        }
        return $out;
    }

    /** Fracció del mes en curs que ja ha passat (mínim un dia, perquè la previsió no es dispari el dia 1). */
    public static function elapsedFraction(): float
    {
        $now = time();
        $start = strtotime(self::monthStart() . ' UTC');
        $days = (int) gmdate('t', $now);
        return min(1.0, max(86400, $now - $start) / ($days * 86400));
    }

    public static function monthStart(): string
    {
        return gmdate('Y-m-01 00:00:00');
    }

    /** Import en microeuros com a text («12,34 €»). Per sota d'un cèntim, amb més decimals. */
    public static function eur(int $micro): string
    {
        $decimals = $micro !== 0 && abs($micro) < 10_000 ? 4 : 2;
        return number_format($micro / 1_000_000, $decimals, ',', '.') . "\u{00A0}€";
    }

    /** Preu unitari amb fins a quatre decimals («0,015 €»). */
    public static function unitPrice(int $micro): string
    {
        // Quatre decimals, sense zeros sobrers però amb un mínim de dos (0,015 €, 0,00 €).
        return preg_replace('/(,\d\d\d*?)0+$/', '$1', number_format($micro / 1_000_000, 4, ',', '.')) . "\u{00A0}€";
    }

    /** Nom del servei per mostrar. */
    public static function label(string $provider): string
    {
        return match ($provider) {
            'serpapi' => t('SerpApi (vols i hotels)'),
            'liteapi' => t('LiteAPI (disponibilitat)'),
            'ors' => t('OpenRouteService (rutes)'),
            'ors_geocode' => t('OpenRouteService (geocodificació)'),
            'overpass' => t('Overpass (llocs)'),
            'fuel' => t('Preus de carburant'),
            'wikivoyage' => 'Wikivoyage',
            'wikimedia' => t('Wikimedia (Wikidata i Viquipèdia)'),
            'nominatim' => t('Nominatim (poblacions)'),
            'claude' => 'Claude',
            'unsplash' => 'Unsplash',
            'openverse' => 'Openverse',
            'commons' => 'Wikimedia Commons',
            default => $provider,
        };
    }
}
