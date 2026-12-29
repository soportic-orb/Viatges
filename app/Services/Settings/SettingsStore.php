<?php

declare(strict_types=1);

namespace App\Services\Settings;

use App\Core\Config;
use App\Core\Db;

/**
 * Configuració editable des del panell (claus d'API, modes dels proveïdors i servidor SMTP).
 * Es desa a la taula `settings` (clau `config.<camp>`); els secrets, xifrats amb SecretBox.
 * apply() la posa per sobre dels valors del .env; si un camp no està desat al panell, o no es pot
 * desxifrar (APP_KEY ha canviat), es fa servir el valor del .env.
 */
final class SettingsStore
{
    public const PREFIX = 'config.';

    /**
     * Camps editables. type: mode (mock|real), secret (xifrat, mai es mostra), text, email, port, encryption.
     *
     * @var array<string, array{path: string, type: string}>
     */
    public const FIELDS = [
        'ai_mode' => ['path' => 'providers.drivers.ai', 'type' => 'mode'],
        'ai_key' => ['path' => 'providers.ai.key', 'type' => 'secret'],
        'flights_mode' => ['path' => 'providers.drivers.flights', 'type' => 'mode'],
        'hotels_mode' => ['path' => 'providers.drivers.hotels', 'type' => 'mode'],
        'serpapi_key' => ['path' => 'providers.serpapi.key', 'type' => 'secret'],
        'availability_mode' => ['path' => 'providers.drivers.availability', 'type' => 'mode'],
        'liteapi_key' => ['path' => 'providers.liteapi.key', 'type' => 'secret'],
        'booking_mode' => ['path' => 'providers.drivers.booking', 'type' => 'mode'],
        'routes_mode' => ['path' => 'providers.drivers.routes', 'type' => 'mode'],
        'ors_key' => ['path' => 'providers.ors.key', 'type' => 'secret'],
        'fuel_mode' => ['path' => 'providers.drivers.fuel', 'type' => 'mode'],
        'places_mode' => ['path' => 'providers.drivers.places', 'type' => 'mode'],
        'wiki_mode' => ['path' => 'providers.drivers.wiki', 'type' => 'mode'],
        'wikimedia_mode' => ['path' => 'providers.drivers.wikimedia', 'type' => 'mode'],
        'geocoder_mode' => ['path' => 'providers.drivers.geocoder', 'type' => 'mode'],
        'photos_mode' => ['path' => 'providers.drivers.photos', 'type' => 'mode'],
        'unsplash_key' => ['path' => 'providers.unsplash.key', 'type' => 'secret'],
        'unsplash_app_name' => ['path' => 'providers.unsplash.app_name', 'type' => 'text'],
        'openverse_client_id' => ['path' => 'providers.openverse.client_id', 'type' => 'text'],
        'openverse_client_secret' => ['path' => 'providers.openverse.client_secret', 'type' => 'secret'],
        'mail_host' => ['path' => 'mail.host', 'type' => 'text'],
        'mail_port' => ['path' => 'mail.port', 'type' => 'port'],
        'mail_username' => ['path' => 'mail.username', 'type' => 'text'],
        'mail_password' => ['path' => 'mail.password', 'type' => 'secret'],
        'mail_encryption' => ['path' => 'mail.encryption', 'type' => 'encryption'],
        'mail_from_address' => ['path' => 'mail.from_address', 'type' => 'email'],
        'mail_from_name' => ['path' => 'mail.from_name', 'type' => 'text'],
    ];

    /** @var array<string, mixed> Valors del .env (abans d'aplicar el panell), per camp */
    private static array $defaults = [];
    /** @var array<string, true> Camps desats al panell i aplicats */
    private static array $stored = [];
    /** @var array<string, true> Camps desats que no es poden desxifrar */
    private static array $unreadable = [];

    /**
     * Aplica la configuració desada sobre Config. Es pot cridar més d'un cop (torna a partir dels
     * valors del .env). Si la BD o la taula no hi són (instal·lació, migracions), no fa res.
     */
    public static function apply(): void
    {
        foreach (self::$defaults as $field => $value) {
            Config::set(self::FIELDS[$field]['path'], $value);
        }
        self::$stored = [];
        self::$unreadable = [];
        try {
            $rows = Db::all("SELECT `key`, value, is_encrypted FROM settings WHERE `key` LIKE 'config.%'");
        } catch (\Throwable) {
            return;
        }
        foreach ($rows as $row) {
            $field = substr((string) $row['key'], strlen(self::PREFIX));
            if (!isset(self::FIELDS[$field])) {
                continue;
            }
            self::$defaults[$field] ??= Config::get(self::FIELDS[$field]['path']);
            $value = json_decode((string) $row['value'], true);
            if (!is_string($value)) {
                continue;
            }
            if ((int) $row['is_encrypted'] === 1) {
                $value = SecretBox::open($value);
                if ($value === null) {
                    self::$unreadable[$field] = true;
                    continue;
                }
            }
            Config::set(self::FIELDS[$field]['path'], self::FIELDS[$field]['type'] === 'port' ? (int) $value : $value);
            self::$stored[$field] = true;
        }
    }

    /** Per als tests: torna Config als valors del .env i oblida l'estat del panell. */
    public static function reset(): void
    {
        foreach (self::$defaults as $field => $value) {
            Config::set(self::FIELDS[$field]['path'], $value);
        }
        self::$defaults = [];
        self::$stored = [];
        self::$unreadable = [];
    }

    /** Valor del .env (o del codi) d'un camp, sense el panell. */
    public static function defaultValue(string $field): mixed
    {
        return array_key_exists($field, self::$defaults) ? self::$defaults[$field] : Config::get(self::FIELDS[$field]['path']);
    }

    /** Valor efectiu (el que fa servir l'aplicació). No s'ha de mostrar mai per als secrets. */
    public static function value(string $field): mixed
    {
        return Config::get(self::FIELDS[$field]['path']);
    }

    /** @return 'panel'|'env'|'none'|'unreadable' D'on surt el valor efectiu */
    public static function source(string $field): string
    {
        if (isset(self::$unreadable[$field])) {
            return 'unreadable';
        }
        if (isset(self::$stored[$field])) {
            return 'panel';
        }
        return (string) self::defaultValue($field) !== '' ? 'env' : 'none';
    }

    /**
     * Desa els valors del formulari (ja validats). Mode i camps de text: si coincideixen amb el
     * .env o són buits, es treu el valor del panell. Secrets: buit = no es toca; $clear = es treu.
     *
     * @param array<string, string> $values Camp => valor
     * @param list<string> $clear Secrets que cal treure del panell
     * @return list<string> Camps que han canviat (sense valors, per al registre)
     */
    public function save(array $values, array $clear = []): array
    {
        $before = $this->rawStored();
        foreach (self::FIELDS as $field => $def) {
            $key = self::PREFIX . $field;
            if ($def['type'] === 'secret') {
                if (in_array($field, $clear, true)) {
                    Db::query('DELETE FROM settings WHERE `key` = ?', [$key]);
                } elseif (($values[$field] ?? '') !== '') {
                    $this->put($key, SecretBox::seal($values[$field]), true);
                }
                continue;
            }
            if (!array_key_exists($field, $values)) {
                continue;
            }
            $value = trim($values[$field]);
            if ($value === '' || $value === (string) self::defaultValue($field)) {
                Db::query('DELETE FROM settings WHERE `key` = ?', [$key]);
            } else {
                $this->put($key, $value, false);
            }
        }
        $after = $this->rawStored();
        self::apply();
        $changed = [];
        foreach (array_keys(self::FIELDS) as $field) {
            if (($before[$field] ?? null) !== ($after[$field] ?? null)) {
                $changed[] = $field;
            }
        }
        return $changed;
    }

    private function put(string $key, string $value, bool $encrypted): void
    {
        Db::query(
            'INSERT INTO settings (`key`, value, is_encrypted) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE value = VALUES(value), is_encrypted = VALUES(is_encrypted)',
            [$key, json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $encrypted ? 1 : 0]
        );
    }

    /** @return array<string, string> Camp => valor desat (xifrat tal com és a la BD) */
    private function rawStored(): array
    {
        $out = [];
        foreach (Db::all("SELECT `key`, value FROM settings WHERE `key` LIKE 'config.%'") as $row) {
            $out[substr((string) $row['key'], strlen(self::PREFIX))] = (string) $row['value'];
        }
        return $out;
    }
}
