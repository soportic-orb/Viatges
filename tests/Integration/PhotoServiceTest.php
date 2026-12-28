<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Config;
use App\Core\Db;
use App\Providers\Ai\MockAiClient;
use App\Providers\Http\HttpClient;
use App\Providers\Photos\PhotoCandidate;
use App\Providers\Photos\PhotoProvider;
use App\Services\Photos\PhotoService;
use App\Services\Providers\CallContext;
use App\Services\Providers\Providers;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Tests\DatabaseTestCase;

final class PhotoServiceTest extends DatabaseTestCase
{
    /** @var list<array<string, mixed>> */
    private array $history = [];

    protected function setUp(): void
    {
        parent::setUp();
        Providers::reset();
        MockAiClient::reset();
    }

    protected function tearDown(): void
    {
        Providers::reset();
        MockAiClient::reset();
        HttpClient::fake(null);
        parent::tearDown();
    }

    /** @param list<PhotoCandidate> $candidates */
    private function provider(string $name, array $candidates): PhotoProvider
    {
        return new class ($name, $candidates) implements PhotoProvider {
            public int $calls = 0;

            /** @param list<PhotoCandidate> $candidates */
            public function __construct(private string $name, private array $candidates)
            {
            }

            public function source(): string
            {
                return $this->name;
            }

            public function quotaProvider(): string
            {
                return $this->name;
            }

            public function search(string $query, int $limit): array
            {
                $this->calls++;
                return $this->candidates;
            }
        };
    }

    private static function candidate(string $provider, string $id, int $w, int $h, array $tags = [], string $title = 'Girona'): PhotoCandidate
    {
        return new PhotoCandidate($provider, $id, "https://img.example/{$id}.jpg", $w, $h, $title, '', $tags,
            'Autor', null, 'CC BY 4.0', 'https://creativecommons.org/licenses/by/4.0/', "https://source.example/{$id}");
    }

    public function testFilterDropsSmallPortraitAndPeople(): void
    {
        $list = PhotoService::filter([
            self::candidate('x', 'small', 800, 500),
            self::candidate('x', 'tall', 2000, 2000),
            self::candidate('x', 'people', 3000, 2000, ['Person']),
            self::candidate('x', 'other', 3000, 2000, [], 'Mountains'),
            self::candidate('x', 'good', 3000, 2000, [], 'Girona old town'),
        ], 'Girona');
        $this->assertSame(['good', 'other'], array_map(fn (PhotoCandidate $c): string => $c->id, $list), 'Les que esmenten la destinació, primer');
    }

    public function testFallsBackToNextProviderAndStoresLocalWebp(): void
    {
        $empty = $this->provider('unsplash', [self::candidate('unsplash', 'tiny', 600, 400)]);
        $open = $this->provider('openverse', [self::candidate('openverse', 'ov-1', 2400, 1600), self::candidate('openverse', 'ov-2', 2400, 1600, [], 'Girona catedral')]);
        Providers::fake('photos', [$empty, $open]);
        MockAiClient::handle('photo_pick', fn (): array => ['index' => 1, 'alt' => 'Catedral de Girona des de la plaça']);

        $image = imagecreatetruecolor(1600, 1000);
        ob_start();
        imagejpeg($image);
        $jpeg = (string) ob_get_clean();
        $stack = HandlerStack::create(new MockHandler([new Response(200, ['Content-Type' => 'image/jpeg'], $jpeg)]));
        $stack->push(Middleware::history($this->history));
        HttpClient::fake(new Client(['handler' => $stack]));

        $photo = (new PhotoService())->forDestination('girona-es', 'Girona', 'catedral', new CallContext(null, CallContext::PURPOSE_PHOTO));

        $this->assertNotNull($photo);
        $this->assertSame('openverse', $photo['provider']);
        $this->assertSame('ov-2', $photo['provider_photo_id'], 'La que ha triat Haiku');
        $this->assertSame('Catedral de Girona des de la plaça', $photo['alt']);
        $this->assertNull($photo['url']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}\.webp$/', (string) $photo['local_path']);
        $file = Config::basePath('storage/photos/' . $photo['local_path']);
        $this->assertFileExists($file);
        $this->assertSame([1280, 800], array_slice((array) getimagesize($file), 0, 2), 'Reescalada a 1280 px');
        $this->assertSame('/media/fotos/' . $photo['id'], PhotoService::displayUrl($photo));

        // Segona vegada: ja hi és, cap crida.
        $again = (new PhotoService())->forDestination('girona-es', 'Girona', 'catedral', new CallContext());
        $this->assertSame($photo['id'], $again['id']);
        $this->assertSame(1, $open->calls);
        @unlink($file);
    }

    public function testUnsplashIsHotlinkedAndTracksDownload(): void
    {
        $c = new PhotoCandidate('unsplash', 'u1', 'https://images.unsplash.com/photo-1?w=1600', 4000, 2600, 'Girona river', '', [],
            'Anna', 'https://unsplash.com/@anna?utm_source=viatges_soportic&utm_medium=referral', 'Unsplash License', null,
            'https://unsplash.com/photos/u1', 'https://api.unsplash.com/photos/u1/download');
        Config::set('providers.unsplash.key', 'k');
        $unsplash = new class ($c) implements PhotoProvider, \App\Providers\Photos\TracksDownloads {
            public array $tracked = [];

            public function __construct(private PhotoCandidate $c)
            {
            }

            public function source(): string
            {
                return 'unsplash';
            }

            public function quotaProvider(): string
            {
                return 'unsplash';
            }

            public function search(string $query, int $limit): array
            {
                return [$this->c];
            }

            public function trackDownload(string $downloadLocation): void
            {
                $this->tracked[] = $downloadLocation;
            }
        };
        Providers::fake('photos', [$unsplash]);
        $photo = (new PhotoService())->forDestination('girona-es', 'Girona', null, new CallContext());

        $this->assertSame('https://images.unsplash.com/photo-1?w=1600', $photo['url']);
        $this->assertNull($photo['local_path']);
        $this->assertSame(['https://api.unsplash.com/photos/u1/download'], $unsplash->tracked);
        $this->assertSame(1, (int) Db::first("SELECT COUNT(*) AS n FROM api_usage WHERE endpoint = 'download_location'")['n']);

        $view = new \App\Core\View(Config::basePath('resources/views'));
        // Per defecte el crèdit està amagat (plataforma privada); amb APP_PHOTO_CREDITS es mostra amb l'UTM d'Unsplash.
        $this->assertStringNotContainsString('Anna', $view->render('components.photo', ['photo' => $photo, 'name' => 'Girona']));
        Config::set('app.photo_credits', true);
        $html = $view->render('components.photo', ['photo' => $photo, 'name' => 'Girona']);
        Config::set('app.photo_credits', false);
        $this->assertStringContainsString('Anna', $html);
        $this->assertStringContainsString('Unsplash', $html);
        $this->assertStringContainsString('utm_medium=referral', $html);
    }

    public function testNoPhotoMeansFallbackBlock(): void
    {
        Providers::fake('photos', [$this->provider('commons', [])]);
        $this->assertNull((new PhotoService())->forDestination('poble-es', 'Poble', null, new CallContext()));
        $html = (new \App\Core\View(Config::basePath('resources/views')))->render('components.photo', ['photo' => null, 'name' => 'Poble']);
        $this->assertStringContainsString('photo-fallback', $html);
    }
}
