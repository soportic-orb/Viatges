<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Gestor d'errors de l'aplicació: els avisos converteixen en excepció, però una funció obsoleta
 * (p. ex. imagedestroy() a PHP 8.5) no ha d'aturar cap feina.
 */
final class ErrorHandlerTest extends TestCase
{
    public function testUnaFuncioObsoletaNoAturaLExecucio(): void
    {
        $this->assertTrue(trigger_error('Funció de prova obsoleta', E_USER_DEPRECATED));
    }

    public function testUnAvisContinuaSentUnaExcepcio(): void
    {
        $this->expectException(\ErrorException::class);
        trigger_error('Avís de prova', E_USER_WARNING);
    }
}
