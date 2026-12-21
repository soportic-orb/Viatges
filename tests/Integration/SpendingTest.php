<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Db;
use App\Services\Providers\CallContext;
use App\Services\Quota\QuotaService;
use App\Services\Quota\SpendingService;
use Tests\HttpTestCase;

/**
 * Control de despesa: càlcul per servei i per família, pressupost amb avís al 80 % i aturada al 100 %,
 * i pàgina del panell només per al superadmin.
 */
final class SpendingTest extends HttpTestCase
{
    private int $family;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createUser('root@example.com', 'Root', true);
        $this->family = $this->createFamily('Família Soler');
        $this->addMember($this->family, $this->createUser('pau@example.com', 'Pau'), 'family_admin');
    }

    /** Afegeix crides reals (o de memòria cau) a api_usage aquest mes. */
    private function calls(string $provider, int $n, ?int $familyId = null, int $cacheHit = 0, int $costMicroUsd = 0): void
    {
        for ($i = 0; $i < $n; $i++) {
            Db::query("INSERT INTO api_usage (provider, endpoint, family_id, cache_hit, cost_micro_usd, status, created_at)
                       VALUES (?, 'prova', ?, ?, ?, 'ok', UTC_TIMESTAMP())", [$provider, $familyId, $cacheHit, $costMicroUsd]);
        }
    }

    public function testNomesElSuperadminHiTeAcces(): void
    {
        $this->loginAs('pau@example.com');
        self::assertSame(403, $this->get('/admin/despesa')->status);
        self::assertSame(403, $this->post('/admin/despesa/serpapi', ['budget' => '1'])->status);
        self::assertSame(403, $this->post('/admin/despesa/canvi', ['rate' => '1'])->status);
    }

    public function testCalculaLaDespesaPerServeiIFamilia(): void
    {
        $spending = new SpendingService();
        $spending->update('serpapi', 50_000_000, 10_000, null); // 50 € al mes + 0,01 € per crida
        $spending->setRate(0.5);
        $this->calls('serpapi', 3, $this->family);
        $this->calls('serpapi', 5, $this->family, 1);              // memòria cau: no compten
        $this->calls('claude', 1, $this->family, 0, 2_000_000);     // 2 $ → 1 €

        self::assertSame(50_030_000, $spending->spent('serpapi'));
        self::assertSame(1_000_000, $spending->spent('claude'));
        $family = $spending->byFamily();
        self::assertSame(1_030_000, $family[0]['spent']);
        self::assertSame('Família Soler', $family[0]['name']);
        $history = $spending->history();
        self::assertCount(6, $history);
        self::assertSame(51_030_000, $history[5]['spent']);

        $this->loginAs('root@example.com');
        $page = $this->get('/admin/despesa');
        self::assertSame(200, $page->status);
        self::assertStringContainsString('51,03', $page->body);
        self::assertStringContainsString('SerpApi (vols i hotels)', $page->body);
        self::assertStringContainsString('Família Soler', $page->body);
    }

    public function testDesaElsCostosAmbComaDecimalIValidaElsImports(): void
    {
        $this->loginAs('root@example.com');
        $this->assertRedirect($this->post('/admin/despesa/serpapi', [
            'monthly_fee' => '75', 'price_per_call' => '0,015', 'budget' => '100,50',
        ]), '/admin/despesa');
        $row = Db::first("SELECT * FROM spend_budgets WHERE provider = 'serpapi'");
        self::assertSame([75_000_000, 15_000, 100_500_000], [(int) $row['monthly_fee_micro'], (int) $row['price_per_call_micro'], (int) $row['budget_micro']]);
        self::assertSame('spend.updated', Db::first('SELECT action FROM audit_log ORDER BY id DESC LIMIT 1')['action']);

        // Pressupost buit: sense límit. Claude no té preu per crida.
        $this->post('/admin/despesa/claude', ['monthly_fee' => '', 'price_per_call' => '5', 'budget' => '']);
        $claude = Db::first("SELECT * FROM spend_budgets WHERE provider = 'claude'");
        self::assertSame([0, null], [(int) $claude['price_per_call_micro'], $claude['budget_micro']]);

        // Imports no vàlids: no es desa res.
        $this->post('/admin/despesa/serpapi', ['monthly_fee' => '-1', 'budget' => 'molt']);
        self::assertSame(75_000_000, (int) Db::first("SELECT monthly_fee_micro FROM spend_budgets WHERE provider = 'serpapi'")['monthly_fee_micro']);
        self::assertSame(404, $this->post('/admin/despesa/inexistent', ['budget' => '1'])->status);

        $this->assertRedirect($this->post('/admin/despesa/canvi', ['rate' => '0,9']), '/admin/despesa');
        self::assertSame(0.9, (new SpendingService())->rate());
        $this->post('/admin/despesa/canvi', ['rate' => '0']);
        self::assertSame(0.9, (new SpendingService())->rate());
    }

    public function testAvisaAl80IAturaAl100PerCent(): void
    {
        $spending = new SpendingService();
        $spending->update('serpapi', 0, 1_000_000, 10_000_000); // 1 € per crida, pressupost de 10 €
        $quotas = new QuotaService();
        $ctx = CallContext::system();
        $mails = static fn (): int => (int) Db::first("SELECT COUNT(*) AS n FROM jobs WHERE type = 'mail.send'")['n'];

        $this->calls('serpapi', 7);
        self::assertNull($quotas->denialReason('serpapi', $ctx));
        self::assertSame(0, $mails());

        $this->calls('serpapi', 1); // 8 € = 80 %
        self::assertNull($quotas->denialReason('serpapi', $ctx));
        self::assertNull($quotas->denialReason('serpapi', $ctx));
        self::assertSame(1, $mails(), 'L\'avís del 80 % s\'envia un sol cop.');
        $payload = json_decode((string) Db::first("SELECT payload FROM jobs WHERE type = 'mail.send'")['payload'], true);
        self::assertSame('root@example.com', $payload['to']);
        self::assertSame('spend-alert', $payload['template']);
        self::assertSame(80, $payload['data']['level']);
        // El correu es genera en l'idioma de l'administrador.
        $payload['locale'] = 'es';
        (new \App\Jobs\SendMailJob())->handle(1, $payload);
        $mail = \App\Core\Mailer::sent()[0];
        self::assertStringContainsString('ha gastado el 80 % del presupuesto', $mail['subject']);
        self::assertStringContainsString('8,00', $mail['html']);
        self::assertStringContainsString('/admin/despesa', $mail['html']);

        $this->calls('serpapi', 2); // 10 € = 100 %
        self::assertSame('budget', $quotas->denialReason('serpapi', $ctx));
        self::assertSame('budget', $quotas->denialReason('serpapi', $ctx));
        self::assertSame(2, $mails(), 'L\'avís del 100 % també s\'envia un sol cop.');

        // Les altres crides passen a preus estimats, com amb una quota esgotada.
        $gateway = new \App\Services\Providers\ProviderGateway();
        $result = $gateway->call('serpapi', 'prova', static fn (): string => 'real', $ctx);
        self::assertNull($result);
        self::assertSame('budget', Db::first("SELECT error FROM api_usage WHERE status = 'quota' ORDER BY id DESC LIMIT 1")['error']);

        $this->loginAs('root@example.com');
        self::assertStringContainsString('Aturat: pressupost esgotat', $this->get('/admin/despesa')->body);

        // Ampliar el pressupost torna a permetre les crides i reactiva els avisos.
        $spending->update('serpapi', 0, 1_000_000, 20_000_000);
        self::assertNull($quotas->denialReason('serpapi', $ctx));
        self::assertSame(0, (int) Db::first("SELECT alerted_level FROM spend_budgets WHERE provider = 'serpapi'")['alerted_level']);
        self::assertStringContainsString('Dins del pressupost', $this->get('/admin/despesa')->body);
    }
}
