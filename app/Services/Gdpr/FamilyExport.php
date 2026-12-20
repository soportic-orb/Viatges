<?php

declare(strict_types=1);

namespace App\Services\Gdpr;

use App\Core\Config;
use App\Core\Db;
use App\Core\FamilyContext;
use App\Repositories\Family\FamilyDataRepository;
use App\Repositories\FamilyRepository;

/**
 * Exportació RGPD (F8): un ZIP amb un JSON per taula amb totes les dades de la família activa,
 * els membres (nom, correu, idioma, rol) i el registre d'accions de la família.
 * Les contrasenyes, els tokens i les sessions no s'hi inclouen.
 */
final class FamilyExport
{
    /** @return array{filename: string, content: string} */
    public function build(): array
    {
        $ctx = FamilyContext::require();
        $family = (new FamilyRepository())->find($ctx->familyId) ?? [];
        $files = [
            'familia.json' => [
                'family' => array_intersect_key($family, array_flip(['id', 'name', 'share_display_name', 'created_at', 'updated_at'])),
                'members' => array_map(
                    static fn (array $m): array => array_intersect_key($m, array_flip(['name', 'email', 'locale', 'role'])),
                    (new FamilyRepository())->members($ctx->familyId)
                ),
                'exported_at' => gmdate('c'),
                'app_version' => \App\Core\Version::current(),
            ],
            'registre.json' => Db::all(
                'SELECT action, target_type, target_id, meta, created_at FROM audit_log WHERE family_id = ? ORDER BY id',
                [$ctx->familyId]
            ),
        ];
        foreach ((new FamilyDataRepository())->dump() as $table => $rows) {
            $files["dades/{$table}.json"] = $rows;
        }

        $tmp = Config::basePath('storage/tmp/export-' . bin2hex(random_bytes(8)) . '.zip');
        $zip = new \ZipArchive();
        if ($zip->open($tmp, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('No es pot crear el fitxer ZIP.');
        }
        try {
            $zip->addFromString('LLEGEIX-ME.txt', implode("\n", [
                t('Dades de la família :name exportades de Viatges el :date.', ['name' => (string) ($family['name'] ?? ''), 'date' => gmdate('Y-m-d H:i') . ' UTC']),
                '',
                t('familia.json: la família i els membres.'),
                t('registre.json: les accions registrades de la família.'),
                t('dades/: un fitxer per taula, en format JSON (els imports són en cèntims).'),
            ]) . "\n");
            foreach ($files as $name => $data) {
                $zip->addFromString($name, (string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            }
            $zip->close();
            $content = (string) file_get_contents($tmp);
        } finally {
            @unlink($tmp);
        }
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower((string) iconv('UTF-8', 'ASCII//TRANSLIT', (string) ($family['name'] ?? 'familia')))), '-');
        return ['filename' => 'viatges-' . ($slug !== '' ? $slug : 'familia') . '-' . gmdate('Ymd') . '.zip', 'content' => $content];
    }
}
