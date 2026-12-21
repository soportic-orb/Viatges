<?php

declare(strict_types=1);

namespace App\Services\Schedule;

use App\Core\Db;
use App\Services\Queue\Queue;

/**
 * Tasques periòdiques. El worker (cron cada minut) crida tick() i aquí es decideix què toca
 * encuar; així una actualització que afegeixi tasques no necessita cap cron nou (requisit OTA).
 * Hores en horari local (Europe/Madrid). L'última execució de cada tasca es desa a `settings`.
 */
final class Scheduler
{
    /** nom => [tipus de feina, hora, minut, dia de la setmana ISO o null] */
    public const TASKS = [
        // Refer les propostes, si s'ha demanat des del panell (la feina es torna a encuar fins a les 06:00).
        'proposals-refresh' => ['proposals.refresh', 1, 5, null],
        'db-backup' => ['backup.db', 2, 40, null],
        'cache-cleanup' => ['cache.cleanup', 3, 15, null],
        'fuel-prices' => ['fuel.refresh', 6, 30, null],
        'price-watch' => ['prices.watch', 7, 10, null],
        'weekly-getaways' => ['getaways.weekly', 8, 5, 5],
        'auto-proposals' => ['proposals.auto', 9, 20, null],
    ];

    private const SETTING = 'schedule.last_run';

    /** @return list<string> Tasques encuades */
    public function tick(?\DateTimeImmutable $now = null): array
    {
        $now ??= new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid'));
        $last = $this->lastRuns();
        $queued = [];
        foreach (self::TASKS as $name => [$type, $hour, $minute, $weekday]) {
            if ($weekday !== null && (int) $now->format('N') !== $weekday) {
                continue;
            }
            $due = $now->setTime($hour, $minute);
            if ($now < $due || ($last[$name] ?? '') === $now->format('Y-m-d')) {
                continue;
            }
            $this->run($name, $now);
            $queued[] = $name;
        }
        return $queued;
    }

    /** Encua una tasca ara mateix (també des de bin/schedule.php). */
    public function run(string $name, ?\DateTimeImmutable $now = null): int
    {
        if (!isset(self::TASKS[$name])) {
            throw new \InvalidArgumentException("Tasca periòdica desconeguda: {$name}");
        }
        $now ??= new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid'));
        $last = $this->lastRuns();
        $last[$name] = $now->format('Y-m-d');
        Db::query('INSERT INTO settings (`key`, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)',
            [self::SETTING, json_encode($last)]);
        return Queue::push(self::TASKS[$name][0], [], null, 2);
    }

    /** @return array<string, string> */
    private function lastRuns(): array
    {
        $row = Db::first('SELECT value FROM settings WHERE `key` = ?', [self::SETTING]);
        $data = $row !== null ? json_decode((string) $row['value'], true) : [];
        return is_array($data) ? $data : [];
    }
}
