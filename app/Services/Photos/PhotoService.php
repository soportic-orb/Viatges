<?php

declare(strict_types=1);

namespace App\Services\Photos;

use App\Core\Config;
use App\Core\Logger;
use App\Providers\Http\HttpClient;
use App\Providers\Photos\PhotoCandidate;
use App\Providers\Photos\PhotoProvider;
use App\Providers\Photos\TracksDownloads;
use App\Providers\ProviderException;
use App\Repositories\DestinationPhotoRepository;
use App\Services\Ai\AiService;
use App\Services\Providers\CallContext;
use App\Services\Providers\ProviderGateway;
use App\Services\Providers\Providers;
use App\Services\Quota\UsageRecorder;

/**
 * Foto real de cada destinació (PLAN §5 bis): Unsplash → Openverse → Commons, filtre de mida i
 * proporció, tria amb Haiku a partir de les metadades i desat a destination_photos.
 * Unsplash: hotlinking + download_location. Openverse i Commons: còpia local WebP.
 * Si no es troba cap foto, retorna null (la interfície mostra el bloc de color de reserva).
 */
final class PhotoService
{
    public function __construct(
        private readonly DestinationPhotoRepository $photos = new DestinationPhotoRepository(),
        private readonly ProviderGateway $gateway = new ProviderGateway(),
        private readonly AiService $ai = new AiService(),
        private readonly HttpClient $http = new HttpClient(),
    ) {
    }

    /** @return array<string, mixed>|null Fila de destination_photos */
    public function forDestination(string $destinationKey, string $name, ?string $landmark, CallContext $ctx): ?array
    {
        $current = $this->photos->current($destinationKey);
        if ($current !== null) {
            return $current;
        }
        // Primer amb el punt d'interès; si cap proveïdor hi troba res, només amb el nom
        // (p. ex. «Parc Natural del Montseny» sol, sense el cim que proposa el motor).
        foreach (self::queries($name, $landmark) as $query) {
            foreach (Providers::photos() as $provider) {
                $found = $this->gateway->call($provider->quotaProvider(), $provider->source(),
                    fn (): array => $provider->search($query, 15), $ctx);
                $candidates = self::filter($found ?? [], $name);
                if ($candidates === []) {
                    continue;
                }
                [$index, $alt] = $this->pick($candidates, $name, $landmark, $ctx);
                if ($index < 0) {
                    continue;
                }
                // Si la triada no es pot desar (p. ex. descàrrega fallida), es prova la següent.
                $order = array_unique(array_merge([$index], array_keys($candidates)));
                foreach ($order as $i) {
                    $saved = $this->store($destinationKey, $candidates[$i], $i === $index ? $alt : self::defaultAlt($name), $provider, $ctx);
                    if ($saved !== null) {
                        return $saved;
                    }
                }
            }
        }
        return null;
    }

    /**
     * Cerques que es proven en ordre: nom i punt d'interès, i després el nom sol.
     * @return list<string>
     */
    public static function queries(string $name, ?string $landmark): array
    {
        $name = trim($name);
        $full = trim($name . ' ' . trim((string) $landmark));
        return array_values(array_unique(array_filter([$full, $name], static fn (string $q): bool => $q !== '')));
    }

    /**
     * Mida mínima, proporció apaïsada i sense retrats; les que esmenten la destinació, primer.
     * @param list<PhotoCandidate> $candidates
     * @return list<PhotoCandidate>
     */
    public static function filter(array $candidates, string $name): array
    {
        $minWidth = (int) Config::get('providers.photos.min_width', 1200);
        $minRatio = (float) Config::get('providers.photos.min_ratio', 1.3);
        $excluded = array_map('mb_strtolower', (array) Config::get('providers.photos.excluded_tags', []));
        $needle = mb_strtolower(trim($name));
        $ok = [];
        foreach ($candidates as $c) {
            if ($c->width < $minWidth || $c->ratio() < $minRatio) {
                continue;
            }
            $words = array_map('mb_strtolower', $c->tags);
            if (array_intersect($words, $excluded) !== []) {
                continue;
            }
            $text = mb_strtolower($c->title . ' ' . $c->description . ' ' . implode(' ', $c->tags));
            $ok[] = ['c' => $c, 'match' => $needle !== '' && str_contains($text, $needle)];
        }
        usort($ok, fn (array $a, array $b): int => $b['match'] <=> $a['match']);
        return array_slice(array_map(fn (array $x): PhotoCandidate => $x['c'], $ok), 0, 5);
    }

    /**
     * Haiku tria la candidata (només metadades, sense la imatge). Si falla, la primera.
     * @param list<PhotoCandidate> $candidates
     * @return array{0: int, 1: string}
     */
    private function pick(array $candidates, string $name, ?string $landmark, CallContext $ctx): array
    {
        if (count($candidates) === 1) {
            return [0, self::defaultAlt($name)];
        }
        $input = [
            'destination' => $name,
            'landmark' => $landmark,
            'candidates' => array_map(fn (PhotoCandidate $c, int $i): array => [
                'index' => $i,
                'title' => mb_substr($c->title, 0, 140),
                'tags' => array_slice($c->tags, 0, 10),
                'description' => mb_substr($c->description, 0, 200),
                'source' => $c->provider,
            ], $candidates, array_keys($candidates)),
        ];
        $result = $this->ai->run('photo_pick', $input, new CallContext($ctx->familyId, CallContext::PURPOSE_PHOTO));
        if (!$result->ok || (!isset($candidates[$result->data['index']]) && $result->data['index'] !== -1)) {
            return [0, self::defaultAlt($name)];
        }
        $alt = trim((string) $result->data['alt']);
        return [(int) $result->data['index'], $alt !== '' ? $alt : self::defaultAlt($name)];
    }

    /** @return array<string, mixed>|null */
    private function store(string $destinationKey, PhotoCandidate $c, string $alt, PhotoProvider $provider, CallContext $ctx): ?array
    {
        $localPath = null;
        $url = null;
        if ($c->isHotlinked()) {
            $url = $c->imageUrl;
            if ($c->downloadLocation !== null && $provider instanceof TracksDownloads) {
                try {
                    $provider->trackDownload($c->downloadLocation);
                    UsageRecorder::record($provider->quotaProvider(), 'download_location', $ctx->familyId, CallContext::PURPOSE_PHOTO, false, 'ok');
                } catch (ProviderException $e) {
                    Logger::log('warning', 'Unsplash download_location: ' . $e->getMessage(), [], 'providers');
                }
            }
        } elseif ($c->imageUrl !== '') {
            $localPath = $this->localCopy($c);
            if ($localPath === null) {
                return null;
            }
        }
        $id = $this->photos->save([
            'destination_key' => $destinationKey,
            'provider' => $c->provider,
            'provider_photo_id' => $c->id,
            'url' => $url,
            'local_path' => $localPath,
            'width' => $c->width,
            'height' => $c->height,
            'author' => $c->author !== null ? mb_substr($c->author, 0, 190) : null,
            'author_url' => $c->authorUrl,
            'license' => $c->license,
            'license_url' => $c->licenseUrl,
            'source_url' => $c->sourceUrl,
            'download_location' => $c->downloadLocation,
            'alt' => mb_substr($alt, 0, 255),
        ], (int) Config::get('providers.ttl.photos', 90 * 86400));
        return $this->photos->find($id);
    }

    /** Descarrega i converteix a WebP de 1280 px d'amplada. Retorna el camí relatiu a storage/photos. */
    private function localCopy(PhotoCandidate $c): ?string
    {
        if (!function_exists('imagewebp')) {
            Logger::log('error', 'GD sense suport WebP: no es poden copiar fotos', [], 'providers');
            return null;
        }
        try {
            $bytes = $this->http->download($c->imageUrl, 20.0);
        } catch (ProviderException $e) {
            Logger::log('warning', 'Descàrrega de foto fallida: ' . $e->getMessage(), [], 'providers');
            return null;
        }
        if (strlen($bytes) > 25 * 1024 * 1024) {
            return null;
        }
        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            return null;
        }
        $width = (int) Config::get('providers.photos.local_width', 1280);
        if (imagesx($image) > $width) {
            $scaled = imagescale($image, $width);
            unset($image); // imagedestroy() no fa res des de PHP 8.0 i és obsoleta a PHP 8.5.
            if ($scaled === false) {
                return null;
            }
            $image = $scaled;
        }
        $name = hash('sha256', $c->provider . '|' . $c->id) . '.webp';
        $dir = Config::basePath('storage/photos');
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return null;
        }
        $ok = imagewebp($image, $dir . '/' . $name, 80);
        return $ok ? $name : null;
    }

    private static function defaultAlt(string $name): string
    {
        return 'Vista de ' . $name;
    }

    /**
     * URL per mostrar la foto (hotlink o còpia local).
     * @param array<string, mixed> $photo
     */
    public static function displayUrl(array $photo): ?string
    {
        if (!empty($photo['url'])) {
            return (string) $photo['url'];
        }
        if (!empty($photo['local_path'])) {
            return '/media/fotos/' . (int) $photo['id'];
        }
        return null;
    }
}
