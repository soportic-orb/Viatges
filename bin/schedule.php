<?php

declare(strict_types=1);

/**
 * Encua manualment una tasca periòdica (normalment ho fa el worker tot sol).
 *
 * Ús: php bin/schedule.php <tasca>     (tasques: cache-cleanup, fuel-prices)
 *     php bin/schedule.php --list
 */

use App\Services\Schedule\Scheduler;

require __DIR__ . '/bootstrap.php';

$task = $argv[1] ?? '--list';
if ($task === '--list' || !isset(Scheduler::TASKS[$task])) {
    foreach (Scheduler::TASKS as $name => [$type, $hour, $minute]) {
        printf("%-15s %-15s cada dia a les %02d:%02d\n", $name, $type, $hour, $minute);
    }
    exit($task === '--list' ? 0 : 1);
}
$id = (new Scheduler())->run($task);
echo "Encuada la feina {$id} ({$task}). L'executarà el worker.\n";
