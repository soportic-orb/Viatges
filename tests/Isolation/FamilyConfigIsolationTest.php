<?php

declare(strict_types=1);

namespace Tests\Isolation;

use App\Core\Db;
use Tests\HttpTestCase;

/**
 * Totes les rutes de configuració de F2 amb ids d'una altra família: 404 i dades intactes.
 */
final class FamilyConfigIsolationTest extends HttpTestCase
{
    private int $soler;
    private int $vidal;
    /** @var array<string, int> */
    private array $foreign = [];
    private string $snapshot = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->soler = $this->createFamily('Soler');
        $this->vidal = $this->createFamily('Vidal');
        $this->addMember($this->soler, $this->createUser('anna@example.com', 'Anna'), 'family_admin');
        $pere = $this->createUser('pere@example.com', 'Pere');
        $marc = $this->createUser('marc@example.com', 'Marcel Vidal');
        $this->addMember($this->vidal, $pere, 'family_admin');
        $this->addMember($this->vidal, $marc, 'member');

        // Dades de la família Vidal, creades amb el seu administrador.
        $this->loginAs('pere@example.com');
        $this->post('/familia/viatgers', ['kind' => 'child', 'display_name' => 'Nena Vidal', 'birth_month' => '5', 'birth_year' => (string) ((int) date('Y') - 5)]);
        $this->post('/familia/transport', ['kind' => 'car', 'name' => 'Cotxe Vidal', 'consumption_l_100km' => '6', 'fuel_type' => 'diesel']);
        $start = (new \DateTimeImmutable('+30 days'))->format('Y-m-d');
        $this->post('/calendari', ['starts_on' => $start, 'ends_on' => $start, 'kind' => 'trip', 'note' => 'Secret Vidal']);
        $this->post('/calendari/festius', ['date' => (new \DateTimeImmutable('+40 days'))->format('Y-m-d'), 'name' => 'Festa Vidal']);
        $this->post('/familia/preferencies', [
            'origin_place' => 'Poble Vidal', 'budget_per_night' => '80', 'getaway_max' => '200', 'trip_max_travel_hours' => '5',
            'getaway_max_travel_hours' => '2', 'transport_modes' => ['car'], 'child_effort_level' => 'low', 'child_effort_max_minutes' => '60',
        ]);
        $this->post('/familia/membres', ['email' => 'convidat-vidal@example.com', 'role' => 'member']);
        $this->logout();

        $this->foreign = [
            'traveler' => (int) Db::first('SELECT id FROM travelers')['id'],
            'vehicle' => (int) Db::first('SELECT id FROM transport_profiles')['id'],
            'window' => (int) Db::first('SELECT id FROM availability_windows')['id'],
            'holiday' => (int) Db::first('SELECT id FROM family_holidays')['id'],
            'invitation' => (int) Db::first('SELECT id FROM invitations')['id'],
            'member' => $marc,
        ];
        $this->snapshot = $this->snapshot();
        $this->loginAs('anna@example.com');
    }

    private function snapshot(): string
    {
        $data = [];
        foreach (['travelers', 'transport_profiles', 'availability_windows', 'family_holidays', 'preferences', 'family_user', 'invitations'] as $t) {
            $data[$t] = Db::all("SELECT * FROM `{$t}` ORDER BY 1, 2");
        }
        return json_encode($data, JSON_THROW_ON_ERROR);
    }

    public function testLesPantallesPropiesNoMostrenDadesAlienes(): void
    {
        foreach (['/familia', '/calendari', '/familia/preferencies', '/familia/viatgers/nou'] as $path) {
            $body = $this->get($path)->body;
            foreach (['Nena Vidal', 'Cotxe Vidal', 'Secret Vidal', 'Festa Vidal', 'Poble Vidal', 'convidat-vidal', 'Marcel Vidal'] as $secret) {
                self::assertStringNotContainsString($secret, $body, "{$path} mostra «{$secret}»");
            }
        }
    }

    public function testRutesAmbIdsAliens(): void
    {
        $f = $this->foreign;
        $gets = ["/familia/viatgers/{$f['traveler']}/edita", "/familia/transport/{$f['vehicle']}/edita", "/calendari/{$f['window']}/edita"];
        foreach ($gets as $path) {
            self::assertSame(404, $this->get($path)->status, $path);
        }
        $start = (new \DateTimeImmutable('+50 days'))->format('Y-m-d');
        $posts = [
            "/familia/viatgers/{$f['traveler']}" => ['kind' => 'adult', 'display_name' => 'Pirata'],
            "/familia/viatgers/{$f['traveler']}/esborra" => [],
            "/familia/transport/{$f['vehicle']}" => ['kind' => 'car', 'name' => 'Pirata', 'consumption_l_100km' => '5', 'fuel_type' => 'diesel'],
            "/familia/transport/{$f['vehicle']}/esborra" => [],
            "/calendari/{$f['window']}" => ['starts_on' => $start, 'ends_on' => $start, 'kind' => 'trip', 'note' => 'Pirata'],
            "/calendari/{$f['window']}/esborra" => [],
            "/calendari/festius/{$f['holiday']}/esborra" => [],
            "/familia/invitacions/{$f['invitation']}/revoca" => [],
            "/familia/membres/{$f['member']}/rol" => ['role' => 'family_admin'],
            "/familia/membres/{$f['member']}/baixa" => [],
        ];
        foreach ($posts as $path => $data) {
            self::assertSame(404, $this->post($path, $data)->status, $path);
        }
        self::assertSame($this->snapshot, $this->snapshot(), 'Les dades de l\'altra família han canviat');
    }

    public function testElFamilyIdDelFormulariSIgnora(): void
    {
        $start = (new \DateTimeImmutable('+60 days'))->format('Y-m-d');
        $this->post('/familia/viatgers', ['kind' => 'adult', 'display_name' => 'Meu', 'family_id' => (string) $this->vidal]);
        $this->post('/calendari', ['starts_on' => $start, 'ends_on' => $start, 'kind' => 'trip', 'family_id' => (string) $this->vidal]);
        $this->post('/familia/transport', ['kind' => 'car', 'name' => 'Meu', 'consumption_l_100km' => '5', 'fuel_type' => 'diesel', 'family_id' => (string) $this->vidal]);
        self::assertSame($this->soler, (int) Db::first("SELECT family_id FROM travelers WHERE display_name = 'Meu'")['family_id']);
        self::assertSame($this->soler, (int) Db::first('SELECT family_id FROM availability_windows WHERE starts_on = ?', [$start])['family_id']);
        self::assertSame($this->soler, (int) Db::first("SELECT family_id FROM transport_profiles WHERE name = 'Meu'")['family_id']);
    }

    public function testNoEsPotVincularUnAdultDUnaAltraFamilia(): void
    {
        $this->post('/familia/viatgers', ['kind' => 'adult', 'display_name' => 'Marcel', 'user_id' => (string) $this->foreign['member']]);
        self::assertNull(Db::first('SELECT id FROM travelers WHERE family_id = ?', [$this->soler]));
    }

    public function testLesFinestresAlienesNoBloquegenNiEsVeuenAlMarcarCapsDeSetmana(): void
    {
        // La finestra de Vidal no ha d'impedir crear-ne una de pròpia a les mateixes dates.
        $row = Db::first('SELECT starts_on FROM availability_windows WHERE family_id = ?', [$this->vidal]);
        $this->post('/calendari', ['starts_on' => $row['starts_on'], 'ends_on' => $row['starts_on'], 'kind' => 'trip']);
        self::assertSame(1, (int) Db::first('SELECT COUNT(*) AS n FROM availability_windows WHERE family_id = ?', [$this->soler])['n']);
    }
}
