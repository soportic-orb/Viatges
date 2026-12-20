<?php

declare(strict_types=1);

namespace App\Services\Ota;

/**
 * Executa ordres externes sense passar per la shell (arguments en forma de llista).
 */
final class Process
{
    /**
     * @param list<string> $command
     * @param array<string, string> $env Variables addicionals
     * @return array{code: int, output: string}
     */
    public static function run(array $command, string $cwd, array $env = [], ?string $stdoutFile = null, ?string $stdinFile = null, int $timeout = 900): array
    {
        $descriptors = [
            0 => $stdinFile !== null ? ['file', $stdinFile, 'r'] : ['pipe', 'r'],
            1 => $stdoutFile !== null ? ['file', $stdoutFile, 'w'] : ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $fullEnv = array_merge(self::baseEnv(), $env);
        $proc = proc_open($command, $descriptors, $pipes, $cwd, $fullEnv);
        if (!is_resource($proc)) {
            return ['code' => 127, 'output' => 'No s\'ha pogut executar: ' . $command[0]];
        }
        if (isset($pipes[0])) {
            fclose($pipes[0]);
        }
        $output = '';
        $start = time();
        $streams = array_values(array_filter([$pipes[1] ?? null, $pipes[2]]));
        foreach ($streams as $s) {
            stream_set_blocking($s, false);
        }
        while (true) {
            $read = array_values(array_filter($streams, fn ($s) => is_resource($s) && !feof($s)));
            if ($read === []) {
                break;
            }
            $w = $e = null;
            if (@stream_select($read, $w, $e, 1) > 0) {
                foreach ($read as $s) {
                    $output .= (string) fread($s, 8192);
                }
            }
            if (time() - $start > $timeout) {
                proc_terminate($proc);
                $output .= "\n[temps esgotat]";
                break;
            }
        }
        foreach ($streams as $s) {
            if (is_resource($s)) {
                fclose($s);
            }
        }
        $code = proc_close($proc);
        return ['code' => $code, 'output' => trim($output)];
    }

    /** @return array<string, string> */
    private static function baseEnv(): array
    {
        $env = [];
        foreach (['PATH', 'HOME', 'LANG', 'COMPOSER_HOME', 'SSH_AUTH_SOCK', 'GIT_SSH_COMMAND', 'TMPDIR'] as $key) {
            $value = getenv($key);
            if ($value !== false) {
                $env[$key] = $value;
            }
        }
        $env['PATH'] ??= '/usr/local/bin:/usr/bin:/bin';
        $env['GIT_TERMINAL_PROMPT'] = '0';
        $env['COMPOSER_NO_INTERACTION'] = '1';
        return $env;
    }
}
