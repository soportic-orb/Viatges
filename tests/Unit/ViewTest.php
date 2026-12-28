<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Config;
use App\Core\View;
use PHPUnit\Framework\TestCase;

final class ViewTest extends TestCase
{
    public function testEscapaLaSortida(): void
    {
        self::assertSame('&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt;', e('<script>alert("x")</script>'));
        self::assertSame('l&apos;Escala', e("l'Escala"));
        self::assertSame('', e(null));
    }

    public function testElsParcialsRebenLesDadesSenseXocarAmbVariablesInternes(): void
    {
        $html = View::make()->partial('components.photo', ['photo' => null, 'name' => 'Cardona']);
        self::assertStringContainsString('aria-label="Cardona"', $html);
        self::assertStringNotContainsString('components.photo', $html);
    }

    protected function tearDown(): void
    {
        Config::set('app.photo_credits', false);
    }

    public function testLaFotoMostraElCreditSegonsElProveidor(): void
    {
        // Amb el crèdit activat (APP_PHOTO_CREDITS); per defecte està amagat (PhotoCreditTest).
        Config::set('app.photo_credits', true);
        $html = View::make()->partial('components.photo', ['name' => 'Cardona', 'photo' => [
            'url' => 'https://upload.wikimedia.org/x.jpg', 'alt' => 'Castell de Cardona', 'author' => 'Anna <b>',
            'license' => 'CC BY-SA 4.0', 'license_url' => 'https://creativecommons.org/licenses/by-sa/4.0/',
            'source_url' => 'https://commons.wikimedia.org/wiki/File:x.jpg', 'provider' => 'commons',
        ]]);
        self::assertStringContainsString('alt="Castell de Cardona"', $html);
        self::assertStringContainsString('Anna &lt;b&gt;', $html);
        self::assertStringContainsString('CC BY-SA 4.0', $html);
    }

    public function testLaPaginaDeProvaEsRenderitzaAmbLayout(): void
    {
        $html = (new \App\Http\Controllers\StyleGuideController())->show(new \App\Core\Request('GET', '/'))->body;
        self::assertStringContainsString('<html lang="ca">', $html);
        self::assertStringContainsString('Setmana Santa', $html);
        self::assertStringContainsString('Versió ' . trim((string) file_get_contents(Config::basePath('VERSION'))), $html);
    }

    public function testFormatEuros(): void
    {
        self::assertSame("2.480\u{00A0}€", format_eur(248000));
        self::assertSame("12,50\u{00A0}€", format_eur(1250, true));
    }
}
