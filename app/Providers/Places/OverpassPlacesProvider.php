<?php

declare(strict_types=1);

namespace App\Providers\Places;

use App\Core\Config;
use App\Providers\Http\HttpClient;
use App\Providers\ProviderException;

/**
 * Overpass API (dades d'OpenStreetMap, ODbL). Una sola consulta per destinació i memòria cau de 30 dies.
 * La instància es configura amb OVERPASS_URL (vegeu PLAN.md §13 sobre la política d'ús de la principal).
 * Documentació: https://wiki.openstreetmap.org/wiki/Overpass_API i https://dev.overpass-api.de/overpass-doc/
 * (consultades el 20-12-2026).
 */
final class OverpassPlacesProvider implements PlacesProvider
{
    public const ATTRIBUTION = '© OpenStreetMap contributors (ODbL)';

    public function __construct(private readonly HttpClient $http = new HttpClient())
    {
    }

    public function source(): string
    {
        return 'overpass';
    }

    public function quotaProvider(): string
    {
        return 'overpass';
    }

    public function around(PlacesQuery $query): array
    {
        $form = ['data' => self::buildQuery($query)];
        // Una àrea sencera (cerca per zones d'una comunitat) triga més que el voltant d'un punt.
        $timeout = $query->bbox !== null ? 100.0 : 35.0;
        $last = null;
        // Si un servidor rebutja la petició (406, 429, 5xx) o no respon, es prova el següent.
        foreach (self::urls() as $url) {
            try {
                return self::normalize($this->http->postForm($url, $form, [], $timeout), $query->limit);
            } catch (ProviderException $e) {
                $last = $e;
                if ($e->status !== null && $e->status < 500 && !in_array($e->status, [406, 429], true)) {
                    throw $e;
                }
            }
        }
        throw $last ?? new ProviderException('Overpass: cap servidor configurat');
    }

    /** @return list<string> Servidor principal i alternatius, sense repetits. */
    public static function urls(): array
    {
        $urls = [(string) Config::get('providers.overpass.url')];
        foreach (explode(',', (string) Config::get('providers.overpass.fallback_urls', '')) as $url) {
            $urls[] = trim($url);
        }
        return array_values(array_unique(array_filter($urls, static fn (string $u): bool => $u !== '')));
    }

    public static function buildQuery(PlacesQuery $query): string
    {
        $byKey = [];
        foreach ($query->categories() as $category) {
            [$key, $value] = PlacesQuery::all()[$category];
            $byKey[$key][] = $value;
        }
        $filter = $query->bbox !== null
            ? vsprintf('%.4F,%.4F,%.4F,%.4F', $query->bbox)
            : sprintf('around:%d,%.5F,%.5F', $query->radiusM, $query->lat, $query->lon);
        $parts = '';
        foreach ($byKey as $key => $values) {
            $parts .= sprintf('nwr(%s)["%s"~"^(%s)$"]["name"];', $filter, $key, implode('|', $values));
        }
        return sprintf('[out:json][timeout:%d];(%s);out center tags %d;', $query->bbox !== null ? 90 : 25, $parts, $query->limit * 2);
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public static function normalize(array $data, int $limit = 60): array
    {
        if (!isset($data['elements']) || !is_array($data['elements'])) {
            throw new ProviderException('Overpass: resposta sense elements');
        }
        $places = [];
        $seen = [];
        foreach ($data['elements'] as $el) {
            $tags = (array) ($el['tags'] ?? []);
            $name = trim((string) ($tags['name:ca'] ?? $tags['name'] ?? ''));
            $lat = $el['lat'] ?? $el['center']['lat'] ?? null;
            $lon = $el['lon'] ?? $el['center']['lon'] ?? null;
            $category = self::category($tags);
            if ($name === '' || $lat === null || $lon === null || $category === null) {
                continue;
            }
            $dedupe = mb_strtolower($name) . '|' . $category;
            if (isset($seen[$dedupe])) {
                continue;
            }
            $seen[$dedupe] = true;
            $places[] = [
                'osm_id' => ($el['type'] ?? 'node') . '/' . ($el['id'] ?? 0),
                'name' => $name,
                'category' => $category,
                'lat' => round((float) $lat, 6),
                'lon' => round((float) $lon, 6),
                'website' => isset($tags['website']) && preg_match('#^https?://[^\s<>"]+$#i', (string) $tags['website']) ? (string) $tags['website'] : null,
                'opening_hours' => isset($tags['opening_hours']) ? (string) $tags['opening_hours'] : null,
                'wikipedia' => isset($tags['wikipedia']) ? (string) $tags['wikipedia'] : null,
                'fee' => isset($tags['fee']) ? $tags['fee'] === 'yes' : null,
            ] + self::extra($tags) + (isset($tags['cuisine']) ? ['cuisine' => mb_substr((string) $tags['cuisine'], 0, 80)] : []);
            if (count($places) >= $limit) {
                break;
            }
        }
        return ['places' => $places, 'attribution' => self::ATTRIBUTION];
    }

    /**
     * Etiquetes que fan útil una activitat: Wikidata, població, descripció i accessibilitat (0.11.0).
     *
     * @param array<string, mixed> $tags
     * @return array<string, string>
     */
    public static function extra(array $tags): array
    {
        $out = [];
        $wikidata = (string) ($tags['wikidata'] ?? '');
        if (preg_match('/^Q\d{1,12}$/', $wikidata)) {
            $out['wikidata'] = $wikidata;
        }
        foreach (['addr:city', 'addr:municipality', 'is_in:city', 'addr:town', 'addr:village'] as $key) {
            $value = trim((string) ($tags[$key] ?? ''));
            if ($value !== '' && mb_strlen($value) <= 120) {
                $out['locality'] = $value;
                break;
            }
        }
        foreach (['description:ca', 'description:es', 'description'] as $key) {
            $value = trim((string) ($tags[$key] ?? ''));
            if ($value !== '') {
                $out['description'] = mb_substr($value, 0, 500);
                break;
            }
        }
        if (in_array($tags['wheelchair'] ?? null, ['yes', 'no', 'limited'], true)) {
            $out['wheelchair'] = (string) $tags['wheelchair'];
        }
        return $out;
    }

    /** @param array<string, mixed> $tags */
    private static function category(array $tags): ?string
    {
        foreach (PlacesQuery::all() as $category => [$key, $value]) {
            if (($tags[$key] ?? null) === $value) {
                return $category;
            }
        }
        return null;
    }
}
