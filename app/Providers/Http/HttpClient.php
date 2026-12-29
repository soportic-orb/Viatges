<?php

declare(strict_types=1);

namespace App\Providers\Http;

use App\Core\Config;
use App\Providers\ProviderException;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;

/**
 * Client HTTP comú dels connectors: User-Agent identificatiu, timeout curt i un
 * sol reintent (errors de connexió, 429 i 5xx). Retorna JSON descodificat.
 * Els tests hi injecten un client de Guzzle amb respostes desades (fixtures).
 */
final class HttpClient
{
    private static ?ClientInterface $shared = null;

    public function __construct(private readonly ?ClientInterface $client = null)
    {
    }

    /** Substitueix el client per defecte (tests). */
    public static function fake(?ClientInterface $client): void
    {
        self::$shared = $client;
    }

    private function client(): ClientInterface
    {
        return $this->client ?? self::$shared ?? new Client([
            'timeout' => (float) Config::get('providers.http.timeout', 10),
            'connect_timeout' => (float) Config::get('providers.http.connect_timeout', 4),
            'http_errors' => true,
        ]);
    }

    /**
     * @param array<string, scalar> $query
     * @param array<string, string> $headers
     * @return array<mixed>
     */
    public function getJson(string $url, array $query = [], array $headers = [], ?float $timeout = null): array
    {
        return $this->json('GET', $url, ['query' => $query, 'headers' => $headers], $timeout);
    }

    /**
     * @param array<mixed> $body
     * @param array<string, string> $headers
     * @return array<mixed>
     */
    public function postJson(string $url, array $body, array $headers = [], ?float $timeout = null): array
    {
        return $this->json('POST', $url, ['json' => $body, 'headers' => $headers], $timeout);
    }

    /**
     * Petició JSON sense reintents automàtics, per a operacions que no es poden repetir (reserves, cancel·lacions).
     * Torna també el cos de les respostes d'error 4xx (amb el codi HTTP a `_http_status`) perquè el proveïdor
     * pugui interpretar-ne el codi d'error; les 5xx i els errors de xarxa llancen ProviderException.
     *
     * @param array<mixed>|null $body
     * @param array<string, string> $headers
     * @return array<mixed>
     */
    public function sendOnce(string $method, string $url, ?array $body, array $headers = [], ?float $timeout = null): array
    {
        $options = ['headers' => $headers + ['Accept' => 'application/json'], 'http_errors' => false];
        if ($body !== null) {
            $options['json'] = $body;
        }
        $options['headers'] += ['User-Agent' => (string) Config::get('providers.http.user_agent', 'Viatges')];
        if ($timeout !== null) {
            $options['timeout'] = $timeout;
        }
        try {
            $response = $this->client()->request($method, $url, $options);
        } catch (ConnectException $e) {
            throw new ProviderException('Sense connexió amb ' . self::host($url), null, $e);
        } catch (GuzzleException $e) {
            throw new ProviderException('Error HTTP amb ' . self::host($url), null, $e);
        }
        $status = $response->getStatusCode();
        $data = json_decode((string) $response->getBody(), true);
        if ($status >= 500 || ($status >= 400 && !is_array($data))) {
            throw new ProviderException(sprintf('HTTP %d de %s', $status, self::host($url)), $status);
        }
        if (!is_array($data)) {
            throw new ProviderException('Resposta no JSON de ' . self::host($url));
        }
        return $data + ['_http_status' => $status];
    }

    /**
     * @param array<string, scalar> $form
     * @param array<string, string> $headers
     * @return array<mixed>
     */
    public function postForm(string $url, array $form, array $headers = [], ?float $timeout = null): array
    {
        return $this->json('POST', $url, ['form_params' => $form, 'headers' => $headers], $timeout);
    }

    /**
     * Descarrega un fitxer binari (fotos, teseles de mapa).
     *
     * @param array<string, string> $headers
     */
    public function download(string $url, ?float $timeout = null, array $headers = []): string
    {
        return (string) $this->send('GET', $url, ['headers' => $headers], $timeout)->getBody();
    }

    /** Petició sense interès en la resposta (p. ex. download_location d'Unsplash). */
    public function ping(string $url, array $headers = []): void
    {
        $this->send('GET', $url, ['headers' => $headers], 5.0);
    }

    /**
     * @param array<string, mixed> $options
     * @return array<mixed>
     */
    private function json(string $method, string $url, array $options, ?float $timeout): array
    {
        $options['headers'] = ($options['headers'] ?? []) + ['Accept' => 'application/json'];
        $body = (string) $this->send($method, $url, $options, $timeout)->getBody();
        $data = json_decode($body, true);
        if (!is_array($data)) {
            throw new ProviderException('Resposta no JSON de ' . self::host($url));
        }
        return $data;
    }

    /** @param array<string, mixed> $options */
    private function send(string $method, string $url, array $options, ?float $timeout): \Psr\Http\Message\ResponseInterface
    {
        $options['headers'] = ($options['headers'] ?? []) + [
            'User-Agent' => (string) Config::get('providers.http.user_agent', 'Viatges'),
        ];
        if ($timeout !== null) {
            $options['timeout'] = $timeout;
        }
        $attempts = 0;
        while (true) {
            $attempts++;
            try {
                return $this->client()->request($method, $url, $options);
            } catch (ConnectException $e) {
                if ($attempts < 2) {
                    continue;
                }
                throw new ProviderException('Sense connexió amb ' . self::host($url), null, $e);
            } catch (RequestException $e) {
                $status = $e->getResponse()?->getStatusCode();
                if ($attempts < 2 && ($status === 429 || ($status !== null && $status >= 500))) {
                    usleep(300_000);
                    continue;
                }
                throw new ProviderException(sprintf('HTTP %s de %s', $status ?? '?', self::host($url)) . self::errorCode($e), $status, $e);
            } catch (GuzzleException $e) {
                throw new ProviderException('Error HTTP amb ' . self::host($url), null, $e);
            }
        }
    }

    /**
     * Codi d'error numèric del proveïdor, si la resposta el porta (p. ex. ORS: {"error": {"code": 2010}}).
     * Només el número: el missatge pot repetir coordenades o dades de la consulta.
     */
    private static function errorCode(RequestException $e): string
    {
        $body = $e->getResponse()?->getBody();
        if ($body === null) {
            return '';
        }
        $data = json_decode(mb_substr((string) $body, 0, 4000), true);
        $code = is_array($data) ? ($data['error']['code'] ?? $data['code'] ?? null) : null;
        return is_int($code) ? " (codi {$code})" : '';
    }

    /** Només el domini: les URL poden portar claus d'API a la consulta i no s'han de registrar. */
    private static function host(string $url): string
    {
        return (string) (parse_url($url, PHP_URL_HOST) ?: 'proveïdor');
    }
}
