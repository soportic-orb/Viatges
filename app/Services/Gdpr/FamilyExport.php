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
            $files["dades/{$table}.json"] = self::readable($table, $rows);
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

    /**
     * Dades de viatge desxifrades (són de la família) i sense els secrets de pagament de les reserves.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private static function readable(string $table, array $rows): array
    {
        return array_map(static function (array $r) use ($table): array {
            if ($table === 'travelers' && array_key_exists('travel_doc', $r)) {
                $r['travel_doc'] = \App\Services\Booking\TravelDocuments::open($r['travel_doc']) ?: null;
            }
            if ($table === 'bookings') {
                unset($r['payment_secret']);
                $details = is_string($r['details'] ?? null) ? json_decode($r['details'], true) : ($r['details'] ?? null);
                if (is_array($details)) {
                    unset($details['holder_sealed']);
                    $r['details'] = $details;
                }
            }
            return $r;
        }, $rows);
    }
}
