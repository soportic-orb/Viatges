<?php

declare(strict_types=1);

/**
 * Comprovació de salut detallada. Surt amb codi 1 si alguna comprovació falla.
 * La fa servir l'OTA després d'actualitzar.
 *
 * Ús: php bin/health.php [--json]
 */

use App\Services\HealthCheck;

require __DIR__ . '/bootstrap.php';
$options = cli_options($argv);

$result = (new HealthCheck())->run();
if (isset($options['json'])) {
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;
} else {
    echo 'Viatges ' . $result['version'] . PHP_EOL;
    foreach ($result['checks'] as $name => $check) {
        printf("%s %-12s %s\n", $check['ok'] ? '[ok]   ' : '[ERROR]', $name, $check['detail']);
    }
    foreach ($result['warnings'] as $warning) {
        echo '[avís]  ' . $warning . PHP_EOL;
    }
}
exit($result['ok'] ? 0 : 1);
