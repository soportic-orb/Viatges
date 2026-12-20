<?php

declare(strict_types=1);

namespace Tests\Isolation;

use App\Core\Db;
use App\Core\FamilyContext;
use App\Repositories\FamilyScopedRepository;
use Tests\DatabaseTestCase;

/** Repositori de prova sobre una taula temporal amb la mateixa forma que les taules de família. */
final class ScopedItemsRepository extends FamilyScopedRepository
{
    protected string $table = 'test_scoped_items';
    protected array $columns = ['title', 'note'];
}

final class FamilyScopedRepositoryTest extends DatabaseTestCase
{
    private ScopedItemsRepository $repo;
    private int $familyA;
    private int $familyB;

    protected function setUp(): void
    {
        parent::setUp();
        Db::query('CREATE TABLE test_scoped_items (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            family_id BIGINT UNSIGNED NOT NULL,
            title VARCHAR(100) NOT NULL,
            note VARCHAR(100) NULL,
            INDEX (family_id)
        ) ENGINE=InnoDB');
        Db::query("INSERT INTO families (name, is_active) VALUES ('A', 1), ('B', 1)");
        $this->familyA = (int) Db::first("SELECT id FROM families WHERE name = 'A'")['id'];
        $this->familyB = (int) Db::first("SELECT id FROM families WHERE name = 'B'")['id'];
        $this->repo = new ScopedItemsRepository();
    }

    protected function tearDown(): void
    {
        FamilyContext::set(null);
        Db::query('DROP TABLE IF EXISTS test_scoped_items');
        parent::tearDown();
    }

    private function actAs(int $familyId): void
    {
        FamilyContext::set(new FamilyContext($familyId, 'F', 1, 'family_admin'));
    }

    public function testInsercioForcaLaFamiliaActiva(): void
    {
        $this->actAs($this->familyA);
        $id = $this->repo->insert(['title' => 'x', 'family_id' => $this->familyB]);
        self::assertSame($this->familyA, (int) Db::first('SELECT family_id FROM test_scoped_items WHERE id = ?', [$id])['family_id']);
    }

    public function testUnaFamiliaNoPotLlegirModificarNiEsborrarLesDadesDUnaAltra(): void
    {
        $this->actAs($this->familyB);
        $foreign = $this->repo->insert(['title' => 'de B']);

        $this->actAs($this->familyA);
        $own = $this->repo->insert(['title' => 'de A']);

        self::assertNull($this->repo->find($foreign));
        self::assertSame(['de A'], array_column($this->repo->all(), 'title'));
        self::assertSame(1, $this->repo->count());
        self::assertSame([], $this->repo->findBy(['title' => 'de B']));
        self::assertFalse($this->repo->update($foreign, ['title' => 'pirata']));
        self::assertFalse($this->repo->delete($foreign));
        // Intent de moure un registre propi a una altra família: la columna no és escrivible.
        self::assertTrue($this->repo->update($own, ['title' => 'nou', 'family_id' => $this->familyB]));

        $rows = Db::all('SELECT title, family_id FROM test_scoped_items ORDER BY id');
        self::assertSame('de B', $rows[0]['title']);
        self::assertSame($this->familyB, (int) $rows[0]['family_id']);
        self::assertSame('nou', $rows[1]['title']);
        self::assertSame($this->familyA, (int) $rows[1]['family_id']);
    }

    public function testColumnaNoDeclaradaEsRebutja(): void
    {
        $this->actAs($this->familyA);
        $this->expectException(\InvalidArgumentException::class);
        $this->repo->findBy(['family_id' => $this->familyB]);
    }

    public function testSenseFamiliaActivaNoEsConsultaRes(): void
    {
        FamilyContext::set(null);
        $this->expectException(\LogicException::class);
        $this->repo->all();
    }
}
