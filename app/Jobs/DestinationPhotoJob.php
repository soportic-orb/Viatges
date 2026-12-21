<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Core\Db;
use App\Services\Photos\PhotoService;
use App\Services\Providers\CallContext;
use App\Services\Queue\Queue;

/**
 * Reintent de la foto d'una destinació que no se'n va trobar cap quan es va crear la proposta
 * (proveïdor saturat, error temporal o cap candidata). La foto es desa a destination_photos, que és
 * compartida: les targetes que no en tenen la mostren igualment (DestinationPhotoRepository::forRow).
 * Pocs intents i molt espaiats, per no gastar quota en destinacions que no tenen fotos.
 */
final class DestinationPhotoJob implements Job
{
    public const TYPE = 'photos.destination';

    /** Espera abans de cada intent (segons): 6 h, 1 dia i 3 dies. */
    public const DELAYS = [6 * 3600, 86400, 3 * 86400];

    /** Programa el primer reintent, si no n'hi ha cap de pendent per a la mateixa destinació. */
    public static function schedule(string $destinationKey, string $name, ?string $landmark): ?int
    {
        if ($destinationKey === '' || self::pending($destinationKey)) {
            return null;
        }
        return self::queue($destinationKey, $name, $landmark, 1);
    }

    /**
     * Posada al dia diària (des de la neteja): destinacions conegudes sense foto vigent i sense cap reintent
     * en els últims 30 dies (p. ex. propostes creades abans de 0.9.1). Com a molt $limit per dia.
     * Només llegeix la taula compartida de destinacions, mai propostes de les famílies.
     */
    public static function scheduleMissing(int $limit = 20): int
    {
        $rows = Db::all(
            "SELECT d.destination_key, d.name, d.landmark_query FROM destinations d
             WHERE NOT EXISTS (SELECT 1 FROM destination_photos p WHERE p.destination_key = d.destination_key
                                AND (p.is_pinned = 1 OR p.expires_at > UTC_TIMESTAMP()))
               AND NOT EXISTS (SELECT 1 FROM jobs j WHERE j.type = ? AND j.created_at > UTC_TIMESTAMP() - INTERVAL 30 DAY
                                AND JSON_UNQUOTE(JSON_EXTRACT(j.payload, '$.key')) = d.destination_key)
             ORDER BY d.updated_at DESC, d.id DESC LIMIT " . max(1, min(200, $limit)),
            [self::TYPE]
        );
        $count = 0;
        foreach ($rows as $i => $r) {
            // Esglaonades perquè no surtin totes alhora cap als proveïdors.
            Queue::push(self::TYPE, ['key' => (string) $r['destination_key'], 'name' => (string) $r['name'],
                'landmark' => $r['landmark_query'], 'attempt' => 1], null, 1, 300 * $i);
            $count++;
        }
        return $count;
    }

    public function handle(int $jobId, array $payload): ?array
    {
        $key = (string) ($payload['key'] ?? '');
        $name = (string) ($payload['name'] ?? '');
        $landmark = isset($payload['landmark']) && $payload['landmark'] !== '' ? (string) $payload['landmark'] : null;
        $attempt = max(1, (int) ($payload['attempt'] ?? 1));
        if ($key === '' || $name === '') {
            return ['found' => false];
        }
        $photo = (new PhotoService())->forDestination($key, $name, $landmark, new CallContext(null, CallContext::PURPOSE_PHOTO));
        if ($photo !== null) {
            return ['found' => true, 'photo_id' => (int) $photo['id']];
        }
        $next = $attempt < count(self::DELAYS) ? self::queue($key, $name, $landmark, $attempt + 1) : null;
        return ['found' => false, 'next_job' => $next];
    }

    public function stopsWorker(): bool
    {
        return false;
    }

    private static function queue(string $key, string $name, ?string $landmark, int $attempt): int
    {
        return Queue::push(self::TYPE, ['key' => $key, 'name' => $name, 'landmark' => $landmark, 'attempt' => $attempt],
            null, 1, self::DELAYS[$attempt - 1]);
    }

    private static function pending(string $key): bool
    {
        return Db::first(
            "SELECT 1 FROM jobs WHERE type = ? AND status IN ('pending', 'running')
               AND JSON_UNQUOTE(JSON_EXTRACT(payload, '$.key')) = ? LIMIT 1",
            [self::TYPE, $key]
        ) !== null;
    }
}
