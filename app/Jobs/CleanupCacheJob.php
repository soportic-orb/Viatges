<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Core\Config;
use App\Core\Db;
use App\Services\Cache\SharedCache;

/**
 * Neteja diària: memòria cau compartida de més de 180 dies, feines acabades de més de 30 dies i teseles
 * del mapa que fa més de 30 dies que no es renoven (ningú no les ha mirat). També programa la cerca de foto de
 * les destinacions que encara no en tenen (DestinationPhotoJob::scheduleMissing).
 */
final class CleanupCacheJob implements Job
{
    public function handle(int $jobId, array $payload): ?array
    {
        $cache = (new SharedCache())->purgeOlderThan((int) Config::get('providers.cache_retention_days', 180));
        $jobs = Db::query("DELETE FROM jobs WHERE status IN ('done', 'failed') AND updated_at < UTC_TIMESTAMP() - INTERVAL 30 DAY")->rowCount();
        return ['cache_rows' => $cache, 'jobs' => $jobs, 'tiles' => self::purgeTiles(30),
            'photo_retries' => DestinationPhotoJob::scheduleMissing()];
    }

    private static function purgeTiles(int $days): int
    {
        $dir = Config::basePath('storage/cache/tiles');
        if (!is_dir($dir)) {
            return 0;
        }
        $removed = 0;
        $limit = time() - $days * 86400;
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file->isFile() && $file->getMTime() < $limit && @unlink($file->getPathname())) {
                $removed++;
            }
        }
        return $removed;
    }

    public function stopsWorker(): bool
    {
        return false;
    }
}
