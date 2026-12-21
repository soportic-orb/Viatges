<?php

declare(strict_types=1);

namespace App\Services\Activities;

use App\Providers\Photos\PhotoCandidate;
use App\Repositories\ActivityDetailRepository;
use App\Services\Providers\CallContext;
use App\Services\Providers\ProviderGateway;
use App\Services\Providers\Providers;
use App\Services\Travel\TravelData;

/**
 * Fa útils les activitats del catàleg global (0.11.0), sempre amb fonts obertes i gratuïtes:
 * 1. Wikidata: descripció curta, municipi, imatge de Commons i article de la Viquipèdia (ca i es).
 * 2. Viquipèdia / Wikipedia: introducció de l'article, en català i en castellà.
 * 3. Nominatim: població de les que no en tenen ni a OSM ni a Wikidata (només les que una família mira).
 * 4. Commons: una foto alternativa quan Wikidata no en té, només si el títol esmenta l'activitat.
 * Tot es desa a activity_details i no es torna a consultar; si un proveïdor falla, es reintenta més endavant.
 */
final class ActivityEnricher
{
    private const LANGS = ['ca', 'es'];
    private const MAX_SUMMARY = 1500;

    public function __construct(
        private readonly TravelData $travel = new TravelData(),
        private readonly ActivityDetailRepository $details = new ActivityDetailRepository(),
        private readonly ProviderGateway $gateway = new ProviderGateway(),
    ) {
    }

    /**
     * Wikidata i Viquipèdia per a les activitats indicades (o les pendents de tot el catàleg si és null).
     *
     * @param list<int>|null $ids
     * @return int Activitats consultades
     */
    public function wiki(?array $ids, CallContext $ctx, int $limit = 50): int
    {
        $rows = $this->details->pendingWiki($ids, $limit);
        $done = 0;
        foreach (array_chunk($rows, 50) as $chunk) {
            $done += $this->wikiChunk($chunk, $ctx);
        }
        return $done;
    }

    /** @param list<array<string, mixed>> $rows */
    private function wikiChunk(array $rows, CallContext $ctx): int
    {
        $result = $this->travel->wikidataEntities(array_values(array_map(static fn (array $r): string => (string) $r['wikidata'], $rows)), self::LANGS, $ctx);
        if (!$result->hasData()) {
            return 0; // es reintentarà
        }
        $entities = (array) ($result->data['entities'] ?? []);

        // Noms dels municipis (P131) de les activitats que no tenen població a OSM.
        $municipalityIds = [];
        foreach ($rows as $r) {
            $m = $entities[$r['wikidata']]['municipality'] ?? null;
            if ($m !== null && ($r['locality'] ?? null) === null) {
                $municipalityIds[] = (string) $m;
            }
        }
        $municipalities = [];
        if ($municipalityIds !== []) {
            $m = $this->travel->wikidataEntities(array_values(array_unique($municipalityIds)), self::LANGS, $ctx);
            $municipalities = (array) ($m->data['entities'] ?? []);
        }

        // Articles de la Viquipèdia en cada idioma (de 20 en 20).
        $summaries = [];
        foreach (self::LANGS as $lang) {
            $titles = array_values(array_unique(array_filter(array_map(
                static fn (array $e): ?string => $e['sitelinks'][$lang] ?? null, $entities
            ))));
            foreach (array_chunk($titles, 20) as $chunk) {
                $pages = $this->travel->wikipediaExtracts($chunk, $lang, $ctx);
                $summaries[$lang] = ($summaries[$lang] ?? []) + (array) ($pages->data['pages'] ?? []);
            }
        }

        // Imatges de Commons (P18) amb l'atribució.
        $images = array_values(array_unique(array_filter(array_map(static fn (array $e): ?string => $e['image'] ?? null, $entities))));
        $files = [];
        foreach (array_chunk($images, 50) as $chunk) {
            $files += (array) ($this->travel->commonsFiles($chunk, $ctx)->data['files'] ?? []);
        }

        $now = gmdate('Y-m-d H:i:s');
        foreach ($rows as $r) {
            $e = $entities[$r['wikidata']] ?? null;
            $fields = ['wiki_checked_at' => $now];
            if ($e !== null) {
                foreach (self::LANGS as $lang) {
                    $desc = trim((string) ($e['descriptions'][$lang] ?? ''));
                    $fields["description_{$lang}"] = $desc !== '' ? mb_substr(self::sentence($desc), 0, 300) : null;
                    $page = isset($e['sitelinks'][$lang]) ? ($summaries[$lang][$e['sitelinks'][$lang]] ?? null) : null;
                    $fields["summary_{$lang}"] = $page !== null ? self::trimText((string) $page['extract']) : null;
                    $fields["summary_url_{$lang}"] = $page !== null && str_starts_with((string) $page['url'], 'https://') ? (string) $page['url'] : null;
                }
                $m = $e['municipality'] ?? null;
                $label = $m !== null ? ($municipalities[$m]['labels']['ca'] ?? $municipalities[$m]['labels']['es'] ?? null) : null;
                if ($label !== null && ($r['locality'] ?? null) === null) {
                    $fields['municipality'] = mb_substr((string) $label, 0, 120);
                    $fields['municipality_source'] = 'wikidata';
                }
                $file = isset($e['image']) ? ($files[$e['image']] ?? null) : null;
                if ($file !== null) {
                    $fields += [
                        'photo_url' => (string) $file['url'],
                        'photo_page_url' => (string) $file['page_url'],
                        'photo_title' => mb_substr((string) $file['title'], 0, 255),
                        'photo_author' => isset($file['author']) ? mb_substr((string) $file['author'], 0, 255) : null,
                        'photo_license' => mb_substr((string) $file['license'], 0, 80),
                        'photo_license_url' => isset($file['license_url']) ? mb_substr((string) $file['license_url'], 0, 255) : null,
                        'photo_source' => 'commons',
                        'photo_checked_at' => $now,
                    ];
                }
            }
            $this->details->save((int) $r['id'], $fields);
        }
        return count($rows);
    }

    /**
     * Població amb Nominatim (com a molt $limit, espaiades més d'un segon pel connector).
     *
     * @param list<int> $ids
     */
    public function localities(array $ids, CallContext $ctx, int $limit = 30): int
    {
        $done = 0;
        foreach ($this->details->pendingLocality($ids, $limit) as $r) {
            $result = $this->travel->locality((float) $r['lat'], (float) $r['lon'], 'ca', $ctx);
            if (!$result->hasData()) {
                break; // quota o error: es reintentarà més endavant
            }
            $name = $result->data['locality'] ?? null;
            $this->details->save((int) $r['id'], ['locality_checked_at' => gmdate('Y-m-d H:i:s')]
                + (is_string($name) && $name !== '' ? ['municipality' => mb_substr($name, 0, 120), 'municipality_source' => 'nominatim'] : []));
            $done++;
        }
        return $done;
    }

    /**
     * Foto alternativa de Wikimedia Commons (Unsplash no: ha de ser del lloc concret i es mostra directament).
     *
     * @param list<int> $ids
     */
    public function photos(array $ids, CallContext $ctx, int $limit = 12): int
    {
        $providers = array_values(array_filter(Providers::photos(), static fn ($p): bool => in_array($p->source(), ['commons', 'mock'], true)));
        $done = 0;
        foreach ($this->details->pendingPhoto($ids, $limit) as $r) {
            $name = (string) $r['name'];
            $query = trim($name . ' ' . (string) ($r['place_name'] ?? ''));
            $found = null;
            $answered = false;
            foreach ($providers as $provider) {
                $candidates = $this->gateway->call($provider->quotaProvider(), $provider->source(),
                    fn (): array => $provider->search($query, 10), $ctx);
                if ($candidates === null) {
                    continue;
                }
                $answered = true;
                $found = self::pick($candidates, $name);
                if ($found !== null) {
                    break;
                }
            }
            if (!$answered) {
                break; // cap proveïdor disponible: es reintentarà
            }
            $fields = ['photo_checked_at' => gmdate('Y-m-d H:i:s')];
            if ($found !== null) {
                $fields += [
                    'photo_url' => $found->imageUrl,
                    'photo_page_url' => $found->sourceUrl,
                    'photo_title' => mb_substr($found->title, 0, 255),
                    'photo_author' => $found->author !== null ? mb_substr($found->author, 0, 255) : null,
                    'photo_license' => $found->license !== null ? mb_substr($found->license, 0, 80) : null,
                    'photo_license_url' => $found->licenseUrl,
                    'photo_source' => $found->provider,
                ];
            }
            $this->details->save((int) $r['id'], $fields);
            $done++;
        }
        return $done;
    }

    /**
     * Primera candidata prou gran que esmenta el nom de l'activitat (sense accents ni majúscules) i que es pot
     * mostrar directament (Commons) o copiar. Millor cap foto que una d'un altre lloc.
     *
     * @param list<PhotoCandidate> $candidates
     */
    public static function pick(array $candidates, string $name): ?PhotoCandidate
    {
        $needle = self::fold($name);
        if (mb_strlen($needle) < 4) {
            return null;
        }
        foreach ($candidates as $c) {
            if (!$c instanceof PhotoCandidate || $c->width < 640 || $c->ratio() < 1.0) {
                continue;
            }
            if (!str_starts_with($c->imageUrl, 'https://upload.wikimedia.org/')) {
                continue; // es mostra directament: només el host de Commons, permès per la CSP
            }
            $text = self::fold($c->title . ' ' . $c->description);
            if (str_contains($text, $needle)) {
                return $c;
            }
        }
        return null;
    }

    private static function fold(string $text): string
    {
        $text = mb_strtolower(trim($text));
        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
        $text = is_string($ascii) ? $ascii : $text;
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $text));
    }

    /** Primera lletra en majúscula (les descripcions de Wikidata són en minúscula). */
    private static function sentence(string $text): string
    {
        return mb_strtoupper(mb_substr($text, 0, 1)) . mb_substr($text, 1);
    }

    /** Talla en el darrer punt abans del límit. */
    private static function trimText(string $text): string
    {
        $text = trim((string) preg_replace("/\n{2,}/", "\n", $text));
        if (mb_strlen($text) <= self::MAX_SUMMARY) {
            return $text;
        }
        $cut = mb_substr($text, 0, self::MAX_SUMMARY);
        $dot = mb_strrpos($cut, '. ');
        return $dot !== false && $dot > 200 ? mb_substr($cut, 0, $dot + 1) : rtrim($cut) . '…';
    }
}
