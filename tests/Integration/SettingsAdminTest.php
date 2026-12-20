<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Config;
use App\Core\Db;
use App\Core\Mailer;
use App\Services\Settings\KeyChecker;
use App\Services\Settings\SettingsStore;
use Tests\HttpTestCase;

/**
 * Configuració de claus i SMTP des del panell: només superadmin, amb contrasenya, secrets xifrats
 * que mai tornen a la pàgina, i el .env com a valor per defecte.
 */
final class SettingsAdminTest extends HttpTestCase
{
    private string $appKey = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->appKey = (string) Config::get('app.key');
        Config::set('app.key', 'base64:' . base64_encode(str_repeat('k', 32)));
        SettingsStore::reset();
        $this->createUser('root@example.com', 'Root', true);
    }

    protected function tearDown(): void
    {
        SettingsStore::reset();
        KeyChecker::fake(null);
        Config::set('app.key', $this->appKey);
        parent::tearDown();
    }

    /** @param array<string, string> $extra */
    private function form(array $extra = []): array
    {
        return $extra + ['password' => self::PASSWORD, 'ai_mode' => 'mock', 'mail_encryption' => 'tls'];
    }

    public function testOnlySuperadminCanSeeOrChangeSettings(): void
    {
        $f = $this->createFamily('Soler');
        $this->addMember($f, $this->createUser('anna@example.com', 'Anna'), 'family_admin');
        $this->loginAs('anna@example.com');
        self::assertSame(403, $this->get('/admin/configuracio')->status);
        self::assertSame(403, $this->post('/admin/configuracio', $this->form(['ai_key' => 'sk-ant-robada']))->status);
        self::assertSame(403, $this->post('/admin/configuracio/prova/claude')->status);
        self::assertSame(403, $this->post('/admin/configuracio/prova-correu')->status);
        self::assertNull(Db::first("SELECT `key` FROM settings WHERE `key` LIKE 'config.%'"));
    }

    public function testSavingRequiresThePassword(): void
    {
        $this->loginAs('root@example.com');
        $this->assertRedirect($this->post('/admin/configuracio', $this->form(['password' => 'incorrecta', 'ai_key' => 'sk-ant-nova'])), '/admin/configuracio');
        self::assertNull(Db::first("SELECT `key` FROM settings WHERE `key` = 'config.ai_key'"));
        self::assertStringContainsString('La contrasenya no és correcta.', $this->get('/admin/configuracio')->body);
    }

    public function testSecretsAreEncryptedAppliedAndNeverShown(): void
    {
        $this->loginAs('root@example.com');
        $secret = 'sk-ant-api03-SECRETVALUE123';
        $this->assertRedirect($this->post('/admin/configuracio', $this->form([
            'ai_key' => $secret, 'ai_mode' => 'real', 'mail_host' => 'smtp.example.com', 'mail_port' => '465',
            'mail_encryption' => 'ssl', 'mail_password' => 'secret-smtp-pass', 'mail_from_address' => 'viatges@example.com',
        ])), '/admin/configuracio');

        $raw = Db::first("SELECT value, is_encrypted FROM settings WHERE `key` = 'config.ai_key'");
        self::assertSame(1, (int) $raw['is_encrypted']);
        self::assertStringNotContainsString($secret, (string) $raw['value']);
        self::assertSame('"real"', (string) Db::first("SELECT value FROM settings WHERE `key` = 'config.ai_mode'")['value']);

        // Els valors desats s'apliquen a Config.
        SettingsStore::apply();
        self::assertSame($secret, Config::get('providers.ai.key'));
        self::assertSame('real', Config::get('providers.drivers.ai'));
        self::assertSame('smtp.example.com', Config::get('mail.host'));
        self::assertSame(465, Config::get('mail.port'));

        // La pàgina diu d'on surt cada clau, però mai en mostra el valor.
        $page = $this->get('/admin/configuracio');
        self::assertSame(200, $page->status);
        self::assertStringContainsString("S'ha desat la configuració.", html_entity_decode($page->body, ENT_QUOTES | ENT_HTML5));
        self::assertStringContainsString('Desada al panell', $page->body);
        self::assertStringNotContainsString($secret, $page->body);
        self::assertStringNotContainsString('secret-smtp-pass', $page->body);
        self::assertStringContainsString('smtp.example.com', $page->body);

        // El registre d'auditoria només porta els noms dels camps.
        $audit = Db::first("SELECT meta FROM audit_log WHERE action = 'settings.updated' ORDER BY id DESC LIMIT 1");
        self::assertStringContainsString('ai_key', (string) $audit['meta']);
        self::assertStringNotContainsString($secret, (string) $audit['meta']);

        // Un camp de secret buit manté el valor; la casella l'esborra i torna al .env.
        $this->post('/admin/configuracio', $this->form(['ai_mode' => 'real', 'ai_key' => '']));
        self::assertNotNull(Db::first("SELECT `key` FROM settings WHERE `key` = 'config.ai_key'"));
        $this->post('/admin/configuracio', $this->form(['ai_mode' => 'real', 'clear_ai_key' => '1']));
        self::assertNull(Db::first("SELECT `key` FROM settings WHERE `key` = 'config.ai_key'"));
        SettingsStore::apply();
        self::assertSame(SettingsStore::defaultValue('ai_key'), Config::get('providers.ai.key'));
    }

    public function testUnreadableSecretFallsBackToEnv(): void
    {
        $this->loginAs('root@example.com');
        $this->post('/admin/configuracio', $this->form(['serpapi_key' => 'serp-secret-1']));
        // Si canvia APP_KEY, la clau desada ja no es pot desxifrar: es fa servir el .env i s'avisa.
        Config::set('app.key', 'base64:' . base64_encode(str_repeat('z', 32)));
        SettingsStore::apply();
        self::assertSame('unreadable', SettingsStore::source('serpapi_key'));
        self::assertSame(SettingsStore::defaultValue('serpapi_key'), Config::get('providers.serpapi.key'));
        self::assertStringContainsString('Il·legible: torna-la a introduir', $this->get('/admin/configuracio')->body);
    }

    public function testValidationRejectsBadValues(): void
    {
        $this->loginAs('root@example.com');
        $this->post('/admin/configuracio', $this->form([
            'ai_mode' => 'qualsevol', 'mail_port' => '99999', 'mail_encryption' => 'starttls',
            'mail_from_address' => 'no-es-correu', 'ai_key' => 'clau amb espais',
        ]));
        self::assertNull(Db::first("SELECT `key` FROM settings WHERE `key` LIKE 'config.%'"));
        $body = html_entity_decode($this->get('/admin/configuracio')->body, ENT_QUOTES | ENT_HTML5);
        foreach (['Tria simulat o real.', 'Ha de ser un port entre 1 i 65535.', 'Tria un tipus de xifratge.',
            'Ha de ser una adreça de correu.', 'La clau no pot tenir espais ni més de 500 caràcters.'] as $error) {
            self::assertStringContainsString($error, $body);
        }
    }

    public function testChangingOpenverseCredentialsDropsTheCachedToken(): void
    {
        $this->loginAs('root@example.com');
        Db::query("INSERT INTO settings (`key`, value, is_encrypted) VALUES ('openverse_token', '\"vell\"', 0)");
        $this->post('/admin/configuracio', $this->form(['openverse_client_id' => 'client-nou', 'openverse_client_secret' => 'secret-nou']));
        self::assertNull(Db::first("SELECT `key` FROM settings WHERE `key` = 'openverse_token'"));
    }

    public function testMailAndKeyChecks(): void
    {
        $this->loginAs('root@example.com');
        $this->assertRedirect($this->post('/admin/configuracio/prova-correu'), '/admin/configuracio#correu');
        $sent = Mailer::sent();
        self::assertCount(1, $sent);
        self::assertSame('root@example.com', $sent[0]['to']);
        self::assertSame('Correu de prova de Viatges', $sent[0]['subject']);

        // Sense clau, no es fa cap crida.
        $called = [];
        KeyChecker::fake(static function (string $service) use (&$called): ?string {
            $called[] = $service;
            return $service === 'serpapi' ? 'HTTP 401 de serpapi.com' : null;
        });
        Config::set('providers.ai.key', '');
        $this->assertRedirect($this->post('/admin/configuracio/prova/claude'), '/admin/configuracio#servei-claude');
        self::assertSame([], $called);
        self::assertStringContainsString('No hi ha cap clau configurada', $this->get('/admin/configuracio')->body);

        $this->post('/admin/configuracio', $this->form(['ai_key' => 'sk-ant-bona', 'serpapi_key' => 'serp-dolenta']));
        $this->post('/admin/configuracio/prova/claude');
        self::assertStringContainsString('La clau funciona.', $this->get('/admin/configuracio')->body);
        $this->post('/admin/configuracio/prova/serpapi');
        self::assertStringContainsString('La clau no funciona: HTTP 401 de serpapi.com', $this->get('/admin/configuracio')->body);
        self::assertSame(['claude', 'serpapi'], $called);
        self::assertSame(2, (int) Db::first("SELECT COUNT(*) AS n FROM api_usage WHERE endpoint = 'key_check'")['n']);

        // Clau bona però model inexistent: el missatge ho diu i no culpa la clau.
        KeyChecker::fake(static function (string $service): ?string {
            throw new \App\Services\Settings\ModelUnavailable('claude-inexistent-1', 'CLAUDE_MODEL_FAST');
        });
        $this->post('/admin/configuracio/prova/claude');
        self::assertStringContainsString('La clau és vàlida, però el model claude-inexistent-1 no existeix',
            html_entity_decode($this->get('/admin/configuracio')->body, ENT_QUOTES | ENT_HTML5));

        self::assertSame(404, $this->post('/admin/configuracio/prova/inexistent')->status);
    }
}
