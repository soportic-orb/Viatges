<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Config;
use App\Core\Db;
use App\Services\Ota\Process;
use App\Services\Queue\Queue;
use Tests\DatabaseTestCase;

final class QueueTest extends DatabaseTestCase
{
    public function testReservaICompleta(): void
    {
        $low = Queue::push('prova', ['a' => 1]);
        $high = Queue::push('prova', ['b' => 2], null, 3, 0, 10);
        Queue::push('prova', [], null, 3, 3600); // encara no disponible

        $job = Queue::reserve('w1');
        self::assertSame($high, (int) $job['id']);
        self::assertSame(['b' => 2], $job['payload']);
        self::assertSame('running', Queue::find($high)['status']);

        Queue::complete($high, ['ok' => true]);
        self::assertSame('done', Queue::find($high)['status']);
        self::assertSame($low, (int) Queue::reserve('w1')['id']);
        self::assertNull(Queue::reserve('w1'));
    }

    public function testReintentsAmbEsperaIFallidaFinal(): void
    {
        $id = Queue::push('prova', [], null, 2);
        Queue::reserve('w');
        Queue::fail($id, 'primer error');
        $job = Db::first('SELECT status, available_at > UTC_TIMESTAMP() AS later FROM jobs WHERE id = ?', [$id]);
        self::assertSame('pending', $job['status']);
        self::assertSame(1, (int) $job['later']);

        Db::query('UPDATE jobs SET available_at = UTC_TIMESTAMP() WHERE id = ?', [$id]);
        Queue::reserve('w');
        Queue::fail($id, 'segon error');
        self::assertSame('failed', Queue::find($id)['status']);
    }

    public function testAlliberaFeinesEncallades(): void
    {
        $id = Queue::push('prova');
        Queue::reserve('w');
        Db::query('UPDATE jobs SET reserved_at = UTC_TIMESTAMP() - INTERVAL 30 MINUTE WHERE id = ?', [$id]);
        self::assertSame(1, Queue::releaseStale());
        self::assertSame('pending', Queue::find($id)['status']);
    }

    public function testElWorkerMarcaComAFallidaUnTipusDesconegut(): void
    {
        $id = Queue::push('tipus.inexistent', [], null, 1);
        // El worker llegeix el .env del projecte; la variable d'entorn (que phpdotenv no sobreescriu) el fa apuntar a la BD de tests.
        $res = Process::run([PHP_BINARY, 'bin/worker.php', '--once'], Config::basePath(), ['DB_DATABASE' => (string) Config::get('database.database')]);
        self::assertSame(0, $res['code'], $res['output']);
        $job = Queue::find($id);
        self::assertSame('failed', $job['status']);
        self::assertStringContainsString('Tipus de feina desconegut', (string) $job['error']);
    }
}
