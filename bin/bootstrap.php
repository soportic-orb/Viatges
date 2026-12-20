<?php

declare(strict_types=1);

/**
 * Arrencada comuna dels scripts de bin/.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$basePath = dirname(__DIR__);
if (!is_file($basePath . '/vendor/autoload.php')) {
    fwrite(STDERR, "Falta vendor/. Executa primer: composer install --no-dev\n");
    exit(1);
}
require $basePath . '/vendor/autoload.php';

\App\Core\App::boot($basePath);
// Claus i SMTP desats al panell, per sobre del .env (si la taula encara no existeix, no fa res).
\App\Services\Settings\SettingsStore::apply();

/** @return array<string, string|bool> Opcions --clau=valor i --senyal. */
function cli_options(array $argv): array
{
    $options = [];
    foreach (array_slice($argv, 1) as $arg) {
        if (preg_match('/^--([a-z0-9-]+)(?:=(.*))?$/', $arg, $m)) {
            $options[$m[1]] = $m[2] ?? true;
        }
    }
    return $options;
}

return $basePath;
