<?php

declare(strict_types=1);

namespace App\Services\Providers;

use App\Core\Logger;
use App\Providers\ProviderException;
use App\Services\Cache\SharedCache;
use App\Services\Quota\QuotaService;
use App\Services\Quota\UsageRecorder;

/**
 * Punt únic per on passen totes les crides als proveïdors externs (PLAN §2.4):
 *  1. clau normalitzada (sense family_id);
 *  2. memòria cau compartida vigent → es retorna sense gastar quota;
 *  3. comprovació de quota;
 *  4. crida real (el client HTTP ja fa timeout curt i un reintent);
 *  5. desa a la memòria cau i registra el consum;
 *  6. si 3 o 4 fallen → mode estimat amb l'última dada coneguda, encara que sigui caducada.
 * Mai llança excepcions per culpa del proveïdor.
 */
final class ProviderGateway
{
    public function __construct(
        private readonly SharedCache $cache = new SharedCache(),
        private readonly QuotaService $quotas = new QuotaService(),
    ) {
    }

    /**
     * @param string $scope Àmbit de memòria cau (flights, hotels, routes, places)
     * @param string $source Font concreta (p. ex. «serpapi_flights», «mock_flights»); forma part de la clau
     * @param string $provider Compte de quota (api_quotas.provider)
     * @param array<mixed> $query Consulta normalitzada
     * @param callable(): array<mixed> $fetcher Fa la crida real i retorna dades normalitzades
     * @param (callable(array<mixed>): ?int)|null $minPrice Preu mínim de la resposta, per a l'històric
     * @param (callable(array<mixed>): bool)|null $cacheable Si retorna false, la resposta no es desa a la
     *        memòria cau (p. ex. una geocodificació sense resultats, que s'ha de poder tornar a provar)
     */
    public function fetch(
        string $scope,
        string $source,
        string $provider,
        array $query,
        int $ttl,
        callable $fetcher,
        CallContext $ctx,
        ?callable $minPrice = null,
        ?callable $cacheable = null,
    ): ProviderResult {
        $hash = SharedCache::hash($source, $query);
        $cached = $this->cache->get($scope, $source, $hash);

        // Una resposta desada que ja no es desaria (p. ex. una llista buida d'abans de 0.18.1) no compta com a fresca.
        if ($cached !== null && $cached['fresh'] && $cacheable !== null && !$cacheable($cached['response'])) {
            $cached['fresh'] = false;
        }
        if ($cached !== null && $cached['fresh']) {
            UsageRecorder::record($provider, $source, $ctx->familyId, $ctx->purpose, true, 'ok');
            return new ProviderResult($cached['response'], true, false, self::date($cached['fetched_at']));
        }

        $denied = $this->quotas->denialReason($provider, $ctx);
        if ($denied !== null) {
            UsageRecorder::record($provider, $source, $ctx->familyId, $ctx->purpose, false, 'quota', 0, $denied);
            return $this->estimate($cached, $denied);
        }

        $started = hrtime(true);
        try {
            $data = $fetcher();
        } catch (ProviderException $e) {
            $ms = (int) ((hrtime(true) - $started) / 1_000_000);
            UsageRecorder::record($provider, $source, $ctx->familyId, $ctx->purpose, false, 'error', $ms, $e->getMessage());
            Logger::log('warning', 'Proveïdor no disponible: ' . $e->getMessage(), ['source' => $source], 'providers');
            return $this->estimate($cached, 'provider_error');
        }
        $ms = (int) ((hrtime(true) - $started) / 1_000_000);

        if ($cacheable === null || $cacheable($data)) {
            $this->cache->put($scope, $source, $hash, $query, $data, $ttl, $minPrice !== null ? $minPrice($data) : null);
        }
        UsageRecorder::record($provider, $source, $ctx->familyId, $ctx->purpose, false, 'ok', $ms);
        return new ProviderResult($data, false, false, new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
    }

    /**
     * Crida sense memòria cau a les taules cache_* (carburants, fotos, Claude…): aplica la quota
     * i registra el consum. Retorna null si la quota no ho permet o el proveïdor falla.
     * @template T
     * @param callable(): T $fetcher
     * @return T|null
     */
    public function call(string $provider, string $endpoint, callable $fetcher, CallContext $ctx): mixed
    {
        $denied = $this->quotas->denialReason($provider, $ctx);
        if ($denied !== null) {
            UsageRecorder::record($provider, $endpoint, $ctx->familyId, $ctx->purpose, false, 'quota', 0, $denied);
            return null;
        }
        $started = hrtime(true);
        try {
            $result = $fetcher();
        } catch (ProviderException $e) {
            UsageRecorder::record($provider, $endpoint, $ctx->familyId, $ctx->purpose, false, 'error',
                (int) ((hrtime(true) - $started) / 1_000_000), $e->getMessage());
            Logger::log('warning', 'Proveïdor no disponible: ' . $e->getMessage(), ['endpoint' => $endpoint], 'providers');
            return null;
        }
        UsageRecorder::record($provider, $endpoint, $ctx->familyId, $ctx->purpose, false, 'ok',
            (int) ((hrtime(true) - $started) / 1_000_000));
        return $result;
    }

    /** @param array{response: array<mixed>, fetched_at: string}|null $cached */
    private function estimate(?array $cached, string $reason): ProviderResult
    {
        if ($cached === null) {
            return new ProviderResult(null, false, true, null, $reason);
        }
        return new ProviderResult($cached['response'], true, true, self::date($cached['fetched_at']), $reason);
    }

    private static function date(string $value): \DateTimeImmutable
    {
        return new \DateTimeImmutable($value, new \DateTimeZone('UTC'));
    }
}
