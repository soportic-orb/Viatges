<?php

declare(strict_types=1);

namespace Tests\Isolation;

use App\Repositories\FamilyTables;
use PHPUnit\Framework\TestCase;

/**
 * Anàlisi estàtica: cap fitxer d'app/ pot consultar una taula de família fora de
 * FamilyScopedRepository i dels repositoris concrets d'app/Repositories/Family/.
 */
final class FamilySqlScanTest extends TestCase
{
    public function testNomesElsRepositorisDeFamiliaConsultenTaulesDeFamilia(): void
    {
        $root = dirname(__DIR__, 2) . '/app';
        // SharedAccess és l'única via per llegir dades d'una altra família (comparticions, PLAN §2.2).
        $allowed = [$root . '/Repositories/FamilyScopedRepository.php', $root . '/Repositories/FamilyTables.php',
            $root . '/Services/Sharing/SharedAccess.php'];
        $tables = implode('|', array_map('preg_quote', FamilyTables::ALL));
        $pattern = '/\b(FROM|JOIN|INTO|UPDATE|TABLE)\s+`?(' . $tables . ')`?\b/i';

        $violations = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            $path = $file->getPathname();
            if (!str_ends_with($path, '.php') || in_array($path, $allowed, true) || str_starts_with($path, $root . '/Repositories/Family/')) {
                continue;
            }
            if (preg_match_all($pattern, (string) file_get_contents($path), $m)) {
                $violations[] = substr($path, strlen($root) + 1) . ': ' . implode(', ', array_unique($m[0]));
            }
        }
        self::assertSame([], $violations, "Consultes a taules de família fora de la capa d'aïllament");
    }

    public function testLesTaulesDeFamiliaTenenFamilyIdIndexat(): void
    {
        // Les migracions que creïn taules de família han d'incloure family_id NOT NULL i un índex.
        $sql = '';
        foreach (glob(dirname(__DIR__, 2) . '/database/migrations/*.sql') ?: [] as $f) {
            $sql .= file_get_contents($f) . "\n";
        }
        self::assertNotSame('', $sql);
        foreach (FamilyTables::ALL as $table) {
            if (!preg_match('/CREATE TABLE\s+(?:IF NOT EXISTS\s+)?`?' . preg_quote($table) . '`?\s*\((.*?)\)\s*ENGINE/is', $sql, $m)) {
                continue; // La taula encara no existeix (es crea en fases posteriors).
            }
            self::assertMatchesRegularExpression('/\bfamily_id\b[^,]*NOT NULL/i', $m[1], $table);
            self::assertMatchesRegularExpression('/(KEY|INDEX|FOREIGN KEY)[^,]*\(\s*`?family_id/i', $m[1], $table);
        }
    }
}
