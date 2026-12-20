<?php

declare(strict_types=1);

/**
 * Worker de la cua de feines. El cron de CloudPanel l'executa cada minut; processa
 * feines durant ~55 s i acaba (així mai hi ha dos workers solapats gaire estona).
 *
 * Ús: php bin/worker.php [--once] [--max-seconds=55]
 */

use App\Core\Config;
use App\Core\Logger;
use App\Core\Maintenance;
use App\Jobs\Job;
use App\Services\Queue\Queue;

require __DIR__ . '/bootstrap.php';
$options = cli_options($argv);

if (Maintenance::isActive()) {
    exit(0); // durant una actualització no es processa res
}

$lock = fopen(Config::basePath('storage/worker.lock'), 'c');
if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
    exit(0); // ja n'hi ha un altre en marxa
}

$workerId = gethostname() . ':' . getmypid();
$maxSeconds = (int) ($options['max-seconds'] ?? 55);
$start = time();
$handlers = Config::get('jobs', []);
Queue::releaseStale();

// Tasques periòdiques (carburants, neteja…): les decideix el Scheduler, sense crons addicionals.
try {
    (new \App\Services\Schedule\Scheduler())->tick();
} catch (\Throwable $e) {
    Logger::error('Scheduler: ' . $e->getMessage());
}

while (time() - $start < $maxSeconds) {
    if (Maintenance::isActive()) {
        break;
    }
    $job = Queue::reserve($workerId);
    if ($job === null) {
        if (isset($options['once'])) {
            break;
        }
        sleep(2);
        continue;
    }
    $id = (int) $job['id'];
    $class = $handlers[$job['type']] ?? null;
    $stop = false;
    try {
        if ($class === null || !is_subclass_of($class, Job::class)) {
            throw new \RuntimeException("Tipus de feina desconegut: {$job['type']}");
        }
        /** @var Job $handler */
        $handler = new $class();
        $stop = $handler->stopsWorker();
        $result = $handler->handle($id, $job['payload']);
        Queue::complete($id, $result);
    } catch (\Throwable $e) {
        Logger::error('Feina fallida', ['job' => $id, 'type' => $job['type'], 'error' => $e->getMessage()]);
        try {
            Queue::fail($id, $e->getMessage());
        } catch (\Throwable) {
            // si la BD s'acaba de restaurar, s'intentarà a la propera execució
        }
    }
    if ($stop || isset($options['once'])) {
        break;
    }
}

flock($lock, LOCK_UN);
fclose($lock);
