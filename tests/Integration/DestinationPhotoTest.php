<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Db;
use App\Core\FamilyContext;
use App\Jobs\DestinationPhotoJob;
use App\Providers\Photos\MockPhotoProvider;
use App\Providers\Photos\PhotoProvider;
use App\Services\Engine\ProposalPresenter;
use App\Services\Photos\PhotoService;
use App\Services\Providers\Providers;
use Tests\HttpTestCase;

/**
 * Targetes sense foto (0.9.1): segona cerca només amb el nom, reintent diferit quan no se'n troba cap
 * i targetes que mostren la foto vigent de la destinació encara que la proposta no en tingui.
 */
final class DestinationPhotoTest extends HttpTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Providers::reset();
    }

    protected function tearDown(): void
    {
        Providers::reset();
        parent::tearDown();
    }

    private static function emptyProvider(): PhotoProvider
    {
        return new class implements PhotoProvider {
            public int $calls = 0;
            /** @var list<string> */
            public array $queries = [];

            public function source(): string
            {
                return 'buit';
            }

            public function quotaProvider(): string
            {
                return 'unsplash';
            }

            public function search(string $query, int $limit): array
            {
                $this->calls++;
                $this->queries[] = $query;
                return [];
            }
        };
    }

    public function testEsProvaPrimerAmbElPuntDInteresIDespresAmbElNomSol(): void
    {
        $this->assertSame(['Parc Natural del Montseny Turó de l\'Home', 'Parc Natural del Montseny'],
            PhotoService::queries('Parc Natural del Montseny', 'Turó de l\'Home'));
        $this->assertSame(['Girona'], PhotoService::queries('Girona', null));
        $this->assertSame(['Girona'], PhotoService::queries('Girona', '  '));

        $empty = self::emptyProvider();
        Providers::fake('photos', [$empty]);
        $this->assertNull((new PhotoService())->forDestination('montseny', 'Parc Natural del Montseny', 'Turó de l\'Home',
            new \App\Services\Providers\CallContext(null, \App\Services\Providers\CallContext::PURPOSE_PHOTO)));
        $this->assertSame(['Parc Natural del Montseny Turó de l\'Home', 'Parc Natural del Montseny'], $empty->queries);
    }

    public function testSenseFotoEsReintentaMesTardSenseDuplicarIAmbPocsIntents(): void
    {
        Providers::fake('photos', [self::emptyProvider()]);
        $first = DestinationPhotoJob::schedule('port-aventura', 'Port Aventura', null);
        $this->assertNotNull($first);
        $this->assertNull(DestinationPhotoJob::schedule('port-aventura', 'Port Aventura', null), 'Un sol reintent pendent per destinació');

        $job = Db::first('SELECT payload, TIMESTAMPDIFF(MINUTE, UTC_TIMESTAMP(), available_at) AS wait FROM jobs WHERE id = ?', [$first]);
        $this->assertGreaterThanOrEqual(6 * 60 - 1, (int) $job['wait'], 'El primer reintent espera hores, no minuts');

        // Cada intent sense resultat en programa el següent, fins a tres.
        $payload = json_decode((string) $job['payload'], true);
        $handler = new DestinationPhotoJob();
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $this->assertSame($attempt, $payload['attempt']);
            $result = $handler->handle(0, $payload);
            $this->assertFalse($result['found']);
            if ($attempt < 3) {
                $this->assertNotNull($result['next_job']);
                $payload = json_decode((string) Db::first('SELECT payload FROM jobs WHERE id = ?', [$result['next_job']])['payload'], true);
            } else {
                $this->assertNull($result['next_job']);
            }
        }
    }

    public function testElReintentDesaLaFotoILaTargetaLaMostra(): void
    {
        $family = $this->createFamily('Família Roure');
        Db::query(
            "INSERT INTO proposals (family_id, kind, destination_key, destination_name, country, lat, lon, starts_on, ends_on, transport_mode, total_cents)
             VALUES (?, 'getaway', 'montseny', 'Parc Natural del Montseny', 'ES', 41.77, 2.40, CURDATE() + INTERVAL 20 DAY, CURDATE() + INTERVAL 22 DAY, 'car', 25000)",
            [$family]
        );
        $row = Db::first('SELECT * FROM proposals WHERE id = ?', [(int) Db::connection()->lastInsertId()]);
        $this->assertNull($row['photo_id']);
        $cards = static fn (): array => FamilyContext::runAs($family, static fn (): array => ProposalPresenter::cards([$row]));
        $this->assertNull($cards()[0]['photo']);

        Providers::fake('photos', [new MockPhotoProvider()]);
        $result = (new DestinationPhotoJob())->handle(0, ['key' => 'montseny', 'name' => 'Parc Natural del Montseny', 'landmark' => null, 'attempt' => 1]);
        $this->assertTrue($result['found']);

        // La proposta continua sense photo_id, però la targeta mostra la foto vigent de la destinació.
        $this->assertSame($result['photo_id'], (int) $cards()[0]['photo']['id']);
        $this->assertSame($result['photo_id'], (int) ProposalPresenter::card($row, [])['photo']['id']);
    }

    public function testLaNetejaDiariaProgramaLesDestinacionsSenseFotoUnCopAlMes(): void
    {
        Db::query("INSERT INTO destinations (destination_key, name, country, landmark_query) VALUES
            ('port-aventura', 'Port Aventura', 'ES', NULL), ('girona', 'Girona', 'ES', 'Barri Vell')");
        Db::query("INSERT INTO destination_photos (destination_key, provider, provider_photo_id, width, height, alt, fetched_at, expires_at)
            VALUES ('girona', 'mock', 'g1', 2400, 1600, 'Girona', UTC_TIMESTAMP(), UTC_TIMESTAMP() + INTERVAL 1 DAY)");

        $this->assertSame(1, DestinationPhotoJob::scheduleMissing());
        $keys = array_column(Db::all("SELECT JSON_UNQUOTE(JSON_EXTRACT(payload, '$.key')) AS k FROM jobs WHERE type = 'photos.destination'"), 'k');
        $this->assertSame(['port-aventura'], $keys);

        // Ja intentada en els últims 30 dies (encara que la feina hagi acabat): no es torna a programar.
        Db::query("UPDATE jobs SET status = 'done' WHERE type = 'photos.destination'");
        $this->assertSame(0, DestinationPhotoJob::scheduleMissing());
    }
}
