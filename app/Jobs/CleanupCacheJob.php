<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Core\Config;
use App\Core\Db;
use App\Services\Cache\SharedCache;

/**
 * Neteja diària: memòria cau compartida de més de 180 dies i feines acabades de més de 30 dies.
 */
final class CleanupCacheJob implements Job
{
    public function handle(int $jobId, array $payload): ?array
    {
        $cache = (new SharedCache())->purgeOlderThan((int) Config::get('providers.cache_retention_days', 180));
        $jobs = Db::query("DELETE FROM jobs WHERE status IN ('done', 'failed') AND updated_at < UTC_TIMESTAMP() - INTERVAL 30 DAY")->rowCount();
        return ['cache_rows' => $cache, 'jobs' => $jobs];
    }

    public function stopsWorker(): bool
    {
        return false;
    }
}
