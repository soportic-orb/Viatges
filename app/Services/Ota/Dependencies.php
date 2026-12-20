<?php

declare(strict_types=1);

namespace App\Services\Ota;

/**
 * Compara els paquets de producció de composer.lock amb els instal·lats a vendor/.
 * La fan servir la comprovació de salut (avisa) i l'OTA (executa composer install si en falta cap),
 * de manera que un vendor/ incomplet es repara sol a la propera actualització.
 * No depèn de l'aplicació: només llegeix fitxers JSON.
 */
final class Dependencies
{
    /** @return list<string> Paquets que falten o que tenen una versió diferent ("nom versió"). */
    public static function missing(string $basePath): array
    {
        $lock = self::readJson($basePath . '/composer.lock');
        if ($lock === null) {
            return [];
        }
        $installed = self::installedVersions($basePath);
        $missing = [];
        foreach ((array) ($lock['packages'] ?? []) as $package) {
            $name = (string) ($package['name'] ?? '');
            $version = (string) ($package['version'] ?? '');
            if ($name === '') {
                continue;
            }
            if (($installed[$name] ?? null) !== $version || !is_dir($basePath . '/vendor/' . $name)) {
                $missing[] = trim($name . ' ' . $version);
            }
        }
        return $missing;
    }

    /** @return array<string, string> Nom => versió segons vendor/composer/installed.json */
    private static function installedVersions(string $basePath): array
    {
        $data = self::readJson($basePath . '/vendor/composer/installed.json');
        if ($data === null) {
            return [];
        }
        // Composer 2: {"packages": [...]}; Composer 1: [...]
        $packages = isset($data['packages']) ? (array) $data['packages'] : $data;
        $out = [];
        foreach ($packages as $package) {
            if (is_array($package) && isset($package['name'], $package['version'])) {
                $out[(string) $package['name']] = (string) $package['version'];
            }
        }
        return $out;
    }

    /** @return array<mixed>|null */
    private static function readJson(string $file): ?array
    {
        if (!is_file($file)) {
            return null;
        }
        $data = json_decode((string) file_get_contents($file), true);
        return is_array($data) ? $data : null;
    }
}
