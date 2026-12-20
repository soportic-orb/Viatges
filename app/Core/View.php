<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Motor de plantilles PHP: layouts, seccions i parcials.
 * Tota la sortida dinàmica s'ha d'escapar amb e().
 */
final class View
{
    /** @var array<string, string> */
    private array $sections = [];
    private ?string $layout = null;
    /** @var array<string, mixed> */
    private array $layoutData = [];
    /** @var list<string> */
    private array $sectionStack = [];

    public function __construct(private readonly string $viewsPath)
    {
    }

    public static function make(): self
    {
        return new self(Config::basePath('resources/views'));
    }

    /** @param array<string, mixed> $data */
    public static function page(string $name, array $data = [], int $status = 200): Response
    {
        return new Response(self::make()->render($name, $data), $status);
    }

    /** @param array<string, mixed> $data */
    public function render(string $name, array $data = []): string
    {
        $content = $this->renderFile($name, $data);
        while ($this->layout !== null) {
            $layout = $this->layout;
            $this->layout = null;
            // Layouts niats: la sortida de cada nivell és el contingut del següent.
            if (trim($content) !== '' || !isset($this->sections['content'])) {
                $this->sections['content'] = $content;
            }
            $content = $this->renderFile($layout, array_merge($data, $this->layoutData));
        }
        return $content;
    }

    /** @param array<string, mixed> $data */
    public function partial(string $name, array $data = []): string
    {
        return (new self($this->viewsPath))->renderFile($name, $data);
    }

    /** @param array<string, mixed> $data */
    public function extends(string $layout, array $data = []): void
    {
        $this->layout = $layout;
        $this->layoutData = $data;
    }

    public function start(string $section): void
    {
        $this->sectionStack[] = $section;
        ob_start();
    }

    public function end(): void
    {
        $section = array_pop($this->sectionStack);
        if ($section === null) {
            throw new \LogicException('end() sense start()');
        }
        $this->sections[$section] = (string) ob_get_clean();
    }

    public function section(string $name, string $default = ''): string
    {
        return $this->sections[$name] ?? $default;
    }

    /**
     * Les variables internes porten el prefix "__" perquè no xoquin amb les dades
     * de la vista (extract amb EXTR_SKIP no sobreescriu variables existents).
     *
     * @param array<string, mixed> $__data
     */
    private function renderFile(string $__name, array $__data): string
    {
        $__file = $this->viewsPath . '/' . str_replace('.', '/', $__name) . '.php';
        if (!is_file($__file)) {
            throw new \RuntimeException("Vista no trobada: {$__name}");
        }
        unset($__data['__file'], $__data['__name'], $__data['__data'], $__data['this']);
        $view = $this;
        extract($__data, EXTR_SKIP);
        ob_start();
        try {
            include $__file;
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        return (string) ob_get_clean();
    }
}
