<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Db;

/**
 * Fotos de destinació (compartides entre famílies, sense dades privades).
 */
final class DestinationPhotoRepository
{
    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        return Db::first('SELECT * FROM destination_photos WHERE id = ?', [$id]);
    }

    /**
     * @param list<int> $ids
     * @return array<int, array<string, mixed>> id => foto
     */
    public function findMany(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []) {
            return [];
        }
        $out = [];
        foreach (Db::all('SELECT * FROM destination_photos WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids) as $row) {
            $out[(int) $row['id']] = $row;
        }
        return $out;
    }

    /** Foto vigent per defecte: la fixada pel superadmin o, si no, la més recent no caducada. */
    public function current(string $destinationKey): ?array
    {
        return Db::first(
            'SELECT * FROM destination_photos WHERE destination_key = ? AND (is_pinned = 1 OR expires_at > UTC_TIMESTAMP())
             ORDER BY is_pinned DESC, fetched_at DESC, id DESC LIMIT 1',
            [$destinationKey]
        );
    }

    /**
     * Foto vigent de diverses destinacions amb una consulta.
     * @param list<string> $keys
     * @return array<string, array<string, mixed>> destination_key => foto
     */
    public function currentMany(array $keys): array
    {
        $keys = array_values(array_unique(array_filter(array_map('strval', $keys), static fn (string $k): bool => $k !== '')));
        if ($keys === []) {
            return [];
        }
        $out = [];
        $rows = Db::all(
            'SELECT * FROM destination_photos WHERE destination_key IN (' . implode(',', array_fill(0, count($keys), '?')) . ')
               AND (is_pinned = 1 OR expires_at > UTC_TIMESTAMP())
             ORDER BY is_pinned DESC, fetched_at DESC, id DESC',
            $keys
        );
        foreach ($rows as $row) {
            $out[(string) $row['destination_key']] ??= $row;
        }
        return $out;
    }

    /**
     * Fotos per mostrar diverses propostes: la desada a cada proposta i, per a les que no en tenen
     * (la cerca va fallar quan es van crear), la vigent de la destinació, que el reintent pot haver trobat després.
     * @param list<array<string, mixed>> $rows Files amb photo_id i destination_key
     * @return array{byId: array<int, array<string, mixed>>, byKey: array<string, array<string, mixed>>}
     */
    public function forRows(array $rows): array
    {
        $ids = [];
        $keys = [];
        foreach ($rows as $r) {
            if (($r['photo_id'] ?? null) !== null) {
                $ids[] = (int) $r['photo_id'];
            } elseif (($r['destination_key'] ?? '') !== '') {
                $keys[] = (string) $r['destination_key'];
            }
        }
        return ['byId' => $this->findMany($ids), 'byKey' => $this->currentMany($keys)];
    }

    /**
     * Foto d'una proposta (vegeu forRows). Sense $loaded, es consulta.
     * @param array<string, mixed> $row
     * @param array{byId: array<int, array<string, mixed>>, byKey: array<string, array<string, mixed>>}|null $loaded
     * @return array<string, mixed>|null
     */
    public function forRow(array $row, ?array $loaded = null): ?array
    {
        $loaded ??= $this->forRows([$row]);
        if (($row['photo_id'] ?? null) !== null) {
            return $loaded['byId'][(int) $row['photo_id']] ?? null;
        }
        return $loaded['byKey'][(string) ($row['destination_key'] ?? '')] ?? null;
    }

    /** @param array<string, mixed> $data */
    public function save(array $data, int $ttlSeconds): int
    {
        Db::query(
            'INSERT INTO destination_photos (destination_key, provider, provider_photo_id, url, local_path, width, height, author,
                author_url, license, license_url, source_url, download_location, alt, fetched_at, expires_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP() + INTERVAL ? SECOND)
             ON DUPLICATE KEY UPDATE url = VALUES(url), local_path = COALESCE(VALUES(local_path), local_path), alt = VALUES(alt),
                fetched_at = VALUES(fetched_at), expires_at = VALUES(expires_at)',
            [
                $data['destination_key'], $data['provider'], $data['provider_photo_id'], $data['url'], $data['local_path'],
                $data['width'], $data['height'], $data['author'], $data['author_url'], $data['license'], $data['license_url'],
                $data['source_url'], $data['download_location'], $data['alt'], $ttlSeconds,
            ]
        );
        $row = Db::first('SELECT id FROM destination_photos WHERE destination_key = ? AND provider = ? AND provider_photo_id = ?',
            [$data['destination_key'], $data['provider'], $data['provider_photo_id']]);
        return (int) ($row['id'] ?? 0);
    }

    /** Fixació global (superadmin): una sola foto fixada per destinació. */
    public function pinGlobal(int $id): void
    {
        $photo = $this->find($id);
        if ($photo === null) {
            return;
        }
        Db::query('UPDATE destination_photos SET is_pinned = (id = ?) WHERE destination_key = ?', [$id, $photo['destination_key']]);
    }
}
