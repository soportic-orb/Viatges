<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Config;
use App\Core\View;
use PHPUnit\Framework\TestCase;

/**
 * Crèdit de les fotos (0.16.1): amagat per defecte (plataforma privada) i visible amb APP_PHOTO_CREDITS.
 */
final class PhotoCreditTest extends TestCase
{
    private const PHOTO = ['id' => 1, 'provider' => 'unsplash', 'url' => 'https://images.example/p.jpg', 'alt' => 'Platja',
        'author' => 'Anna Fotògrafa', 'author_url' => 'https://unsplash.com/@anna'];
    private const ACTIVITY_PHOTO = ['url' => 'https://upload.example/a.jpg', 'page_url' => 'https://commons.wikimedia.org/wiki/File:A.jpg',
        'author' => 'Joan Autor', 'license' => 'CC BY-SA 4.0', 'license_url' => null, 'title' => 'A'];

    protected function tearDown(): void
    {
        Config::set('app.photo_credits', false);
    }

    private function render(): string
    {
        $view = new View(dirname(__DIR__, 2) . '/resources/views');
        return $view->partial('components.photo', ['photo' => self::PHOTO, 'name' => 'Platja'])
            . $view->partial('activities._photo-credit', ['photo' => self::ACTIVITY_PHOTO]);
    }

    public function testElCreditEstaAmagatPerDefecte(): void
    {
        Config::set('app.photo_credits', false);
        $html = $this->render();
        $this->assertStringContainsString('https://images.example/p.jpg', $html, 'la foto es continua mostrant');
        $this->assertStringNotContainsString('Anna Fotògrafa', $html);
        $this->assertStringNotContainsString('Joan Autor', $html);
        $this->assertStringNotContainsString('photo-credit', $html);
    }

    public function testElCreditEsPotActivar(): void
    {
        Config::set('app.photo_credits', true);
        $html = $this->render();
        $this->assertStringContainsString('Anna Fotògrafa', $html);
        $this->assertStringContainsString('Joan Autor', $html);
    }
}
