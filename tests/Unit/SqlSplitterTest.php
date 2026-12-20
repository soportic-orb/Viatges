<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\SqlSplitter;
use PHPUnit\Framework\TestCase;

final class SqlSplitterTest extends TestCase
{
    public function testSeparaRespectantCometesIComentaris(): void
    {
        $sql = <<<SQL
        -- comentari; amb punt i coma
        CREATE TABLE a (x VARCHAR(10) DEFAULT 'a;b');
        /* bloc; */ INSERT INTO a VALUES ('l''aigua; freda');
        # altre comentari;
        INSERT INTO a VALUES ("doble;cometa")
        SQL;
        $parts = SqlSplitter::split($sql);
        self::assertCount(3, $parts);
        self::assertStringContainsString("'a;b'", $parts[0]);
        self::assertStringContainsString("'l''aigua; freda'", $parts[1]);
        self::assertStringContainsString('"doble;cometa"', $parts[2]);
    }

    public function testFitxerBuitNoDonaSentencies(): void
    {
        self::assertSame([], SqlSplitter::split("  -- només comentari\n"));
    }
}
