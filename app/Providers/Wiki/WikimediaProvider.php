<?php

declare(strict_types=1);

namespace App\Providers\Wiki;

use App\Providers\Provider;

/**
 * Coneixement obert de Wikimedia per a les activitats (0.11.0): entitats de Wikidata, resums de la
 * Viquipèdia i informació d'atribució de les imatges de Wikimedia Commons.
 */
interface WikimediaProvider extends Provider
{
    /**
     * Entitats de Wikidata (com a màxim 50).
     *
     * @param list<string> $ids Identificadors Q
     * @param list<string> $langs
     * @return array{entities: array<string, array{labels: array<string, string>, descriptions: array<string, string>,
     *     image: ?string, municipality: ?string, sitelinks: array<string, string>}>}
     * @throws \App\Providers\ProviderException
     */
    public function entities(array $ids, array $langs): array;

    /**
     * Introducció en text pla dels articles de la Viquipèdia o la Wikipedia d'un idioma (com a màxim 20).
     *
     * @param list<string> $titles
     * @return array{pages: array<string, array{title: string, extract: string, url: string}>, license: string, license_url: string}
     * @throws \App\Providers\ProviderException
     */
    public function extracts(array $titles, string $lang): array;

    /**
     * Miniatura i atribució de fitxers de Wikimedia Commons (com a màxim 50, sense el prefix «File:»).
     *
     * @param list<string> $files
     * @return array{files: array<string, array{url: string, page_url: string, title: string, author: ?string,
     *     license: string, license_url: ?string}>}
     * @throws \App\Providers\ProviderException
     */
    public function files(array $files): array;
}
