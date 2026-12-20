<?php

declare(strict_types=1);

namespace App\Services\Settings;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use App\Core\Config;
use App\Providers\Http\HttpClient;
use App\Providers\ProviderException;
use App\Services\Providers\CallContext;
use App\Services\Quota\QuotaService;
use App\Services\Quota\UsageRecorder;

/**
 * Prova des del panell que la clau desada d'un servei funciona, amb la crida més barata possible
 * (documentació consultada el 20-12-2026, vegeu PLAN.md):
 *  - Claude: consulta del model ràpid configurat (Models API, sense tokens).
 *  - SerpApi: Account API (account.json), que no compta com a cerca.
 *  - LiteAPI: llista de països (/data/countries).
 *  - OpenRouteService: una geocodificació (compta 1 de la quota diària).
 *  - Unsplash: una cerca d'1 resultat (compta 1 de les 50 per hora).
 *  - Openverse: obtenir un token amb les credencials de client.
 * Cada prova respecta les quotes i queda registrada a api_usage (purpose system). Els missatges
 * d'error mai contenen la clau: només el servei i el codi HTTP.
 */
final class KeyChecker
{
    /** Servei => proveïdor de quotes i camps necessaris. */
    public const SERVICES = [
        'claude' => ['quota' => 'claude', 'fields' => ['ai_key']],
        'serpapi' => ['quota' => 'serpapi', 'fields' => ['serpapi_key']],
        'liteapi' => ['quota' => 'liteapi', 'fields' => ['liteapi_key']],
        'ors' => ['quota' => 'ors_geocode', 'fields' => ['ors_key']],
        'unsplash' => ['quota' => 'unsplash', 'fields' => ['unsplash_key']],
        'openverse' => ['quota' => 'openverse', 'fields' => ['openverse_client_id', 'openverse_client_secret']],
    ];

    private static ?\Closure $fake = null;

    public function __construct(private readonly HttpClient $http = new HttpClient())
    {
    }

    /** Per als tests: substitueix la crida real (rep el servei, torna null si va bé o el motiu). */
    public static function fake(?\Closure $check): void
    {
        self::$fake = $check;
    }

    /** @return array{ok: bool, message: string} */
    public function check(string $service): array
    {
        if (!isset(self::SERVICES[$service])) {
            throw new \InvalidArgumentException("Servei desconegut: {$service}");
        }
        foreach (self::SERVICES[$service]['fields'] as $field) {
            if ((string) SettingsStore::value($field) === '') {
                return ['ok' => false, 'message' => t('No hi ha cap clau configurada per a aquest servei.')];
            }
        }
        $quota = self::SERVICES[$service]['quota'];
        if ((new QuotaService())->denialReason($quota, CallContext::system()) !== null) {
            return ['ok' => false, 'message' => t('La quota d\'aquest servei està esgotada: torna-ho a provar més tard.')];
        }
        $started = hrtime(true);
        try {
            $error = self::$fake !== null ? (self::$fake)($service) : $this->call($service);
        } catch (ProviderException $e) {
            $error = $e->getMessage();
        } catch (APIStatusException $e) {
            $error = sprintf('HTTP %s de api.anthropic.com', $e->status ?? '?');
        } catch (APIConnectionException) {
            $error = 'Sense connexió amb api.anthropic.com';
        } catch (\Throwable $e) {
            $error = (new \ReflectionClass($e))->getShortName();
        }
        $ms = (int) ((hrtime(true) - $started) / 1_000_000);
        UsageRecorder::record($quota, 'key_check', null, CallContext::PURPOSE_SYSTEM, false, $error === null ? 'ok' : 'error', $ms, $error);
        return $error === null
            ? ['ok' => true, 'message' => t('La clau funciona.')]
            : ['ok' => false, 'message' => t('La clau no funciona: :error', ['error' => $error])];
    }

    /** @return string|null null si va bé, o el motiu */
    private function call(string $service): ?string
    {
        switch ($service) {
            case 'claude':
                $client = new Client(apiKey: (string) SettingsStore::value('ai_key'), requestOptions: ['timeout' => 15.0, 'maxRetries' => 0]);
                $client->models->retrieve((string) Config::get('providers.ai.models.fast'));
                return null;
            case 'serpapi':
                $data = $this->http->getJson('https://serpapi.com/account.json', ['api_key' => (string) SettingsStore::value('serpapi_key')], [], 10.0);
                return isset($data['error']) ? t('SerpApi ha rebutjat la clau') : null;
            case 'liteapi':
                $this->http->getJson(rtrim((string) Config::get('providers.liteapi.base_url'), '/') . '/data/countries', [],
                    ['X-API-Key' => (string) SettingsStore::value('liteapi_key')], 10.0);
                return null;
            case 'ors':
                $this->http->getJson(rtrim((string) Config::get('providers.ors.geocode_url'), '/') . '/search', ['text' => 'Girona', 'size' => 1],
                    ['Authorization' => (string) SettingsStore::value('ors_key')], 10.0);
                return null;
            case 'unsplash':
                $this->http->getJson(rtrim((string) Config::get('providers.unsplash.base_url'), '/') . '/search/photos', ['query' => 'girona', 'per_page' => 1],
                    ['Authorization' => 'Client-ID ' . SettingsStore::value('unsplash_key'), 'Accept-Version' => 'v1'], 10.0);
                return null;
            case 'openverse':
                $data = $this->http->postForm(rtrim((string) Config::get('providers.openverse.base_url'), '/') . '/auth_tokens/token/', [
                    'client_id' => (string) SettingsStore::value('openverse_client_id'),
                    'client_secret' => (string) SettingsStore::value('openverse_client_secret'),
                    'grant_type' => 'client_credentials',
                ], [], 10.0);
                return isset($data['access_token']) ? null : t('Openverse no ha tornat cap token');
        }
        return null;
    }
}
