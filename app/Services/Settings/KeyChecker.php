<?php

declare(strict_types=1);

namespace App\Services\Settings;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use App\Core\Config;
use App\Core\Logger;
use App\Providers\Http\HttpClient;
use App\Providers\ProviderException;
use App\Services\Providers\CallContext;
use App\Services\Quota\QuotaService;
use App\Services\Quota\UsageRecorder;

/**
 * Prova des del panell que la clau desada d'un servei funciona, amb la crida més barata possible
 * (documentació consultada el 20-12-2026, vegeu PLAN.md):
 *  - Claude: llista de models (valida la clau) i consulta de cada model configurat (Models API,
 *    sense tokens), per distingir una clau incorrecta d'un model que no existeix.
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
        $denied = (new QuotaService())->denialReason($quota, CallContext::system());
        if ($denied === 'budget') {
            return ['ok' => false, 'message' => t('Aquest servei ha arribat al pressupost del mes: es pot ampliar a «Despesa».')];
        }
        if ($denied !== null) {
            return ['ok' => false, 'message' => t('La quota d\'aquest servei està esgotada: torna-ho a provar més tard.')];
        }
        $started = hrtime(true);
        $full = null;
        try {
            $error = self::$fake !== null ? (self::$fake)($service) : $this->call($service);
        } catch (ModelUnavailable $e) {
            // La clau és bona: el que falla és el nom d'un model configurat.
            $error = 'HTTP 404 ' . $e->model;
            $full = t('La clau és vàlida, però el model :model no existeix o el compte no hi té accés. Revisa :env al fitxer .env.',
                ['model' => $e->model, 'env' => $e->env]);
        } catch (ProviderException $e) {
            $error = $e->getMessage();
        } catch (APIStatusException $e) {
            $error = self::describeStatus($e->status);
        } catch (APIConnectionException) {
            $error = t('sense connexió amb api.anthropic.com (revisa el tallafoc o el DNS del servidor)');
        } catch (\Throwable $e) {
            // Error inesperat: el detall va al registre (sense la clau) i a la pantalla només la classe.
            $error = (new \ReflectionClass($e))->getShortName();
            Logger::error('Error en provar una clau', ['service' => $service, 'error' => self::redact($e->getMessage(), $service)]);
        }
        $ms = (int) ((hrtime(true) - $started) / 1_000_000);
        UsageRecorder::record($quota, 'key_check', null, CallContext::PURPOSE_SYSTEM, false, $error === null ? 'ok' : 'error', $ms, $error);
        if ($error === null) {
            return ['ok' => true, 'message' => t('La clau funciona.')];
        }
        return ['ok' => false, 'message' => $full ?? t('La clau no funciona: :error', ['error' => $error])];
    }

    /** Motiu llegible d'un codi HTTP d'Anthropic. */
    private static function describeStatus(?int $status): string
    {
        return match (true) {
            $status === 401 => t('HTTP 401, la clau no és vàlida o està revocada'),
            $status === 403 => t('HTTP 403, el compte o l\'espai de treball no té permís'),
            $status === 429 => t('HTTP 429, massa peticions: torna-ho a provar d\'aquí a una estona'),
            $status !== null && $status >= 500 => t('HTTP :status, el servei d\'Anthropic no respon ara mateix', ['status' => $status]),
            default => sprintf('HTTP %s de api.anthropic.com', $status ?? '?'),
        };
    }

    /** Treu les claus configurades d'un text abans de registrar-lo. */
    private static function redact(string $text, string $service): string
    {
        foreach (self::SERVICES[$service]['fields'] as $field) {
            $secret = (string) SettingsStore::value($field);
            if ($secret !== '') {
                $text = str_replace($secret, '***', $text);
            }
        }
        return mb_substr($text, 0, 500);
    }

    /** @return string|null null si va bé, o el motiu */
    private function call(string $service): ?string
    {
        switch ($service) {
            case 'claude':
                $client = new Client(apiKey: (string) SettingsStore::value('ai_key'), requestOptions: ['timeout' => 15.0, 'maxRetries' => 0]);
                // Primer la clau (no depèn de cap model); després, cada model configurat.
                $client->models->list(limit: 1);
                foreach (['fast' => 'CLAUDE_MODEL_FAST', 'main' => 'CLAUDE_MODEL_MAIN', 'deep' => 'CLAUDE_MODEL_DEEP'] as $tier => $env) {
                    $model = (string) Config::get("providers.ai.models.{$tier}");
                    if ($model === '') {
                        continue;
                    }
                    try {
                        $client->models->retrieve($model);
                    } catch (APIStatusException $e) {
                        if ($e->status === 404) {
                            throw new ModelUnavailable($model, $env);
                        }
                        throw $e;
                    }
                }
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
