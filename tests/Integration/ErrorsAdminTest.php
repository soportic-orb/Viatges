<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Db;
use App\Core\Logger;
use App\Services\Logs\ErrorReport;
use Tests\HttpTestCase;

/**
 * Registre d'errors del panell: només el superadmin el veu i l'exportació no porta dades personals.
 */
final class ErrorsAdminTest extends HttpTestCase
{
    private string $marker;

    protected function setUp(): void
    {
        parent::setUp();
        $this->marker = 'prova-' . bin2hex(random_bytes(4));
        $this->createUser('root@example.com', 'Root', true);
        $family = $this->createFamily('Soler');
        $this->addMember($family, $this->createUser('pau@example.com', 'Pau'), 'family_admin');
    }

    public function testNomesElSuperadminHiTeAcces(): void
    {
        $this->loginAs('pau@example.com');
        self::assertSame(403, $this->get('/admin/errors')->status);
        self::assertSame(403, $this->post('/admin/errors/exporta', ['dies' => '7'])->status);
    }

    public function testMostraIExportaElRegistreSenseDadesPersonals(): void
    {
        Logger::log('warning', "Sortida de Claude no vàlida {$this->marker}", ['user' => 'anna@example.com', 'ip' => '192.168.1.20'], 'providers');
        Logger::info("Informació {$this->marker}-info");
        Db::query("INSERT INTO jobs (type, payload, status, attempts, error) VALUES ('engine.compose', '{}', 'failed', 3, 'Error de prova {$this->marker}')");
        Db::query("INSERT INTO api_usage (provider, endpoint, model, status, error) VALUES ('claude', 'compose_plan', 'claude-sonnet-5-5', 'error', 'stop_reason max_tokens {$this->marker}')");

        $this->loginAs('root@example.com');
        $page = $this->get('/admin/errors', ['dies' => '1']);
        self::assertSame(200, $page->status);
        self::assertStringContainsString('Sortida de Claude no vàlida ' . $this->marker, $page->body);
        self::assertStringNotContainsString($this->marker . '-info', $page->body, 'la informació no és un avís');
        self::assertStringContainsString('Error de prova ' . $this->marker, $page->body);
        self::assertStringContainsString('stop_reason max_tokens ' . $this->marker, $page->body);
        self::assertStringNotContainsString('anna@example.com', $page->body);

        $res = $this->post('/admin/errors/exporta', ['dies' => '1']);
        self::assertSame(200, $res->status);
        self::assertStringContainsString('attachment; filename="viatges-errors-', (string) $res->headers['Content-Disposition']);
        self::assertStringContainsString('Sortida de Claude no vàlida ' . $this->marker, $res->body);
        self::assertStringContainsString('engine.compose (intents: 3): Error de prova ' . $this->marker, $res->body);
        self::assertStringContainsString('claude/compose_plan (claude-sonnet-5-5) error', $res->body);
        self::assertStringNotContainsString('anna@example.com', $res->body);
        self::assertStringNotContainsString('192.168.1.20', $res->body);
        self::assertNotNull(Db::first("SELECT id FROM audit_log WHERE action = 'errors.exported'"));
    }

    public function testRedaccio(): void
    {
        self::assertSame('[correu] des de [ip] amb [clau]', ErrorReport::redact('anna.soler+x@example.cat des de 10.0.0.1 amb sk-ant-api03-abcDEF_123'));
        self::assertSame('Class "Anthropic\\Client" not found', ErrorReport::redact('Class "Anthropic\\Client" not found'));
    }
}
