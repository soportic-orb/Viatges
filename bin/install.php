<?php

declare(strict_types=1);

/**
 * Primera instal·lació: comprova requisits, crea el .env de manera interactiva,
 * executa les migracions, crea el primer superadmin i fa una comprovació de salut.
 * La contrasenya del superadmin s'escriu al terminal (no es mostra ni es desa enlloc més).
 *
 * Ús: php bin/install.php
 */

use App\Core\App;
use App\Core\Config;
use App\Core\Db;
use App\Core\Migrator;
use App\Services\HealthCheck;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$basePath = dirname(__DIR__);
if (!is_file($basePath . '/vendor/autoload.php')) {
    fwrite(STDERR, "Falta vendor/. Executa primer: composer install --no-dev\n");
    exit(1);
}
require $basePath . '/vendor/autoload.php';

function ask(string $question, string $default = '', bool $secret = false): string
{
    $suffix = $default !== '' && !$secret ? " [{$default}]" : '';
    echo $question . $suffix . ': ';
    if ($secret && DIRECTORY_SEPARATOR === '/' && stream_isatty(STDIN)) {
        shell_exec('stty -echo');
        $answer = fgets(STDIN);
        shell_exec('stty echo');
        echo PHP_EOL;
    } else {
        $answer = fgets(STDIN);
    }
    $answer = trim((string) $answer);
    return $answer === '' ? $default : $answer;
}

echo "== Instal·lació de Viatges ==\n\n";

// 1. Requisits.
$ok = true;
$req = [
    'PHP >= 8.2' => version_compare(PHP_VERSION, '8.2.0', '>='),
];
foreach (['pdo_mysql', 'mbstring', 'intl', 'curl', 'gd', 'zip', 'sodium', 'openssl', 'json'] as $ext) {
    $req["Extensió {$ext}"] = extension_loaded($ext);
}
$req['GD amb WebP'] = function_exists('imagewebp');
$req['storage/ escrivible'] = is_writable($basePath . '/storage');
foreach (['git', 'mysqldump', 'mysql'] as $bin) {
    $req["Ordre {$bin} (per a l'OTA)"] = trim((string) shell_exec('command -v ' . escapeshellarg($bin))) !== '';
}
foreach ($req as $name => $pass) {
    printf("  %s %s\n", $pass ? '[ok]   ' : '[FALTA]', $name);
    $ok = $ok && $pass;
}
if (!$ok) {
    echo "\nCal resoldre els requisits que falten abans de continuar.\n";
    exit(1);
}

// 2. .env
$envFile = $basePath . '/.env';
if (is_file($envFile)) {
    echo "\nJa existeix un .env: el conservo.\n";
} else {
    echo "\nConfiguració (.env)\n";
    $values = [
        'APP_URL' => ask('URL pública', 'https://viatges.soportic.es'),
        'DB_HOST' => ask('Servidor MySQL', '127.0.0.1'),
        'DB_PORT' => ask('Port MySQL', '3306'),
        'DB_DATABASE' => ask('Base de dades', 'viatges'),
        'DB_USERNAME' => ask('Usuari MySQL', 'viatges'),
        'DB_PASSWORD' => ask('Contrasenya MySQL', '', true),
        'MAIL_HOST' => ask('Servidor SMTP (pots deixar-lo buit)', ''),
        'MAIL_USERNAME' => ask('Usuari SMTP', ''),
        'MAIL_PASSWORD' => ask('Contrasenya SMTP', '', true),
        'APP_KEY' => 'base64:' . base64_encode(random_bytes(32)),
    ];
    $template = (string) file_get_contents($basePath . '/.env.example');
    foreach ($values as $key => $value) {
        $quoted = preg_match('/[\s#"\'$\\\\]/', $value) ? '"' . addcslashes($value, "\"\\$") . '"' : $value;
        $template = (string) preg_replace('/^' . preg_quote($key, '/') . '=.*$/m', $key . '=' . str_replace(['\\', '$'], ['\\\\', '\\$'], $quoted), $template);
    }
    file_put_contents($envFile, $template);
    chmod($envFile, 0600);
    echo "  .env creat (permisos 0600).\n";
}

// 3. BD i migracions.
App::boot($basePath);
try {
    Db::query('SELECT 1');
} catch (\Throwable $e) {
    echo "\nNo es pot connectar a MySQL: " . $e->getMessage() . "\nRevisa el .env i torna-ho a provar.\n";
    exit(1);
}
echo "\nMigracions\n";
$migrator = new Migrator(Db::connection(), Config::basePath('database/migrations'));
$done = $migrator->migrate(fn (string $l) => print('  ' . $l . PHP_EOL));
echo '  ' . count($done) . " aplicades.\n";

// 4. Primer superadmin.
$users = new \App\Repositories\UserRepository();
if ($users->countActiveSuperadmins() === 0) {
    echo "\nPrimer superadmin\n";
    do {
        $email = mb_strtolower(ask('Correu'));
    } while (filter_var($email, FILTER_VALIDATE_EMAIL) === false && print("  Correu no vàlid.\n"));
    $name = ask('Nom', 'Administrador');
    while (true) {
        $password = ask('Contrasenya (mínim ' . \App\Services\Auth\PasswordPolicy::MIN . ' caràcters)', '', true);
        $problem = \App\Services\Auth\PasswordPolicy::check($password, $email);
        if ($problem !== null) {
            echo '  ' . $problem . PHP_EOL;
            continue;
        }
        if (ask('Repeteix la contrasenya', '', true) !== $password) {
            echo "  No coincideixen.\n";
            continue;
        }
        break;
    }
    if ($users->findByEmail($email) !== null) {
        echo "  Ja existeix un usuari amb aquest correu: no el modifico.\n";
    } else {
        $id = $users->create($email, $name, $password, true);
        \App\Core\Db::query("INSERT INTO audit_log (user_id, action, target_type, target_id) VALUES (?, 'user.created_by_installer', 'user', ?)", [$id, $id]);
        echo "  Superadmin creat. Entra a " . Config::get('app.url') . "/entrar\n";
    }
} else {
    echo "\nJa hi ha un superadmin actiu.\n";
}

// 5. Salut.
$result = (new HealthCheck())->run();
echo "\nComprovació de salut: " . ($result['ok'] ? 'correcta' : 'amb errors') . "\n";
foreach ($result['checks'] as $name => $check) {
    printf("  %s %s: %s\n", $check['ok'] ? '[ok]   ' : '[ERROR]', $name, $check['detail']);
}
echo "\nFet. Versió " . $result['version'] . ".\n";
exit($result['ok'] ? 0 : 1);
