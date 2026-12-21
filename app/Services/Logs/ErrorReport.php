<?php

declare(strict_types=1);

namespace App\Services\Logs;

use App\Core\Config;
use App\Core\Db;

/**
 * Registre d'errors del sistema per al panell d'administració: avisos i errors dels fitxers de
 * storage/logs, feines de la cua fallides i crides als proveïdors amb error. L'exportació és un
 * text pla per adjuntar-lo a una consulta de suport, sense correus, IP ni claus.
 */
final class ErrorReport
{
    public const DAYS = [1, 3, 7, 14];
    private const LEVELS = ['WARNING', 'ERROR', 'CRITICAL', 'ALERT', 'EMERGENCY'];
    private const MAX_ENTRIES = 1000;

    public function __construct(private readonly ?string $logDir = null)
    {
    }

    /**
     * Avisos i errors dels fitxers de registre dels últims $days dies, del més recent al més antic.
     *
     * @return list<array{time: string, channel: string, level: string, message: string}>
     */
    public function logEntries(int $days): array
    {
        $dir = $this->logDir ?? Config::basePath('storage/logs');
        $since = (new \DateTimeImmutable('today'))->modify('-' . max(0, $days - 1) . ' days')->format('Y-m-d');
        $out = [];
        foreach (glob($dir . '/*-[0-9][0-9][0-9][0-9]-[0-9][0-9]-[0-9][0-9].log') ?: [] as $file) {
            if (preg_match('/^([a-z_]+)-(\d{4}-\d{2}-\d{2})\.log$/', basename($file), $m) !== 1 || $m[2] < $since) {
                continue;
            }
            $handle = @fopen($file, 'rb');
            if ($handle === false) {
                continue;
            }
            while (($line = fgets($handle)) !== false) {
                if (preg_match('/^\[(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\] ([A-Z]+): (.*)$/s', rtrim($line, "\r\n"), $p) === 1
                    && in_array($p[2], self::LEVELS, true)) {
                    $out[] = ['time' => $p[1], 'channel' => $m[1], 'level' => $p[2], 'message' => self::redact($p[3])];
                }
            }
            fclose($handle);
        }
        usort($out, static fn (array $a, array $b): int => strcmp($b['time'], $a['time']));
        return array_slice($out, 0, self::MAX_ENTRIES);
    }

    /** @return list<array{time: string, type: string, attempts: int, error: string}> */
    public function failedJobs(int $days): array
    {
        $rows = Db::all(
            "SELECT updated_at, type, attempts, error FROM jobs
             WHERE error IS NOT NULL AND error <> '' AND updated_at >= UTC_TIMESTAMP() - INTERVAL ? DAY
             ORDER BY updated_at DESC LIMIT 200",
            [$days]
        );
        $out = [];
        foreach ($rows as $r) {
            $out[] = ['time' => (string) $r['updated_at'], 'type' => (string) $r['type'], 'attempts' => (int) $r['attempts'],
                'error' => self::redact((string) $r['error'])];
        }
        return $out;
    }

    /** @return list<array{time: string, provider: string, endpoint: string, model: ?string, status: string, error: string}> */
    public function providerErrors(int $days): array
    {
        $rows = Db::all(
            "SELECT created_at, provider, endpoint, model, status, error FROM api_usage
             WHERE status IN ('error', 'quota') AND created_at >= UTC_TIMESTAMP() - INTERVAL ? DAY
             ORDER BY id DESC LIMIT 200",
            [$days]
        );
        return array_map(static fn (array $r): array => [
            'time' => (string) $r['created_at'], 'provider' => (string) $r['provider'], 'endpoint' => (string) $r['endpoint'],
            'model' => $r['model'] !== null ? (string) $r['model'] : null, 'status' => (string) $r['status'],
            'error' => self::redact((string) ($r['error'] ?? '')),
        ], $rows);
    }

    /**
     * Informe en text pla per descarregar.
     *
     * @return array{filename: string, content: string}
     */
    public function export(int $days): array
    {
        $lines = [
            'Viatges · registre d\'errors',
            'Versió: ' . trim((string) @file_get_contents(Config::basePath('VERSION'))),
            'PHP: ' . PHP_VERSION,
            'Generat: ' . date('Y-m-d H:i:s T'),
            'Període: últims ' . $days . ' dies',
            'Hores: registre en hora local; feines i proveïdors en UTC.',
            '',
            '== Registre (avisos i errors) ==',
        ];
        foreach ($this->logEntries($days) as $e) {
            $lines[] = "[{$e['time']}] {$e['channel']}.{$e['level']}: {$e['message']}";
        }
        $lines[] = '';
        $lines[] = '== Feines de la cua amb error ==';
        foreach ($this->failedJobs($days) as $j) {
            $lines[] = "[{$j['time']}] {$j['type']} (intents: {$j['attempts']}): {$j['error']}";
        }
        $lines[] = '';
        $lines[] = '== Crides als proveïdors amb error o sense quota ==';
        foreach ($this->providerErrors($days) as $p) {
            $lines[] = "[{$p['time']}] {$p['provider']}/{$p['endpoint']}" . ($p['model'] !== null ? " ({$p['model']})" : '') . " {$p['status']}: {$p['error']}";
        }
        return ['filename' => 'viatges-errors-' . date('Ymd-His') . '.txt', 'content' => implode("\n", $lines) . "\n"];
    }

    /** Treu correus, IP, claus i testimonis que es poguessin haver escrit al registre. */
    public static function redact(string $text): string
    {
        $text = preg_replace('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', '[correu]', $text) ?? $text;
        $text = preg_replace('/\b(?:\d{1,3}\.){3}\d{1,3}\b/', '[ip]', $text) ?? $text;
        $text = preg_replace('/\b(sk-ant-[A-Za-z0-9_\-]+|[A-Za-z0-9_\-]{32,})\b/', '[clau]', $text) ?? $text;
        return $text;
    }
}
