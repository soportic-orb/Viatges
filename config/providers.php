<?php

declare(strict_types=1);

use App\Core\Config;

/**
 * Proveïdors externs. Cada àmbit es tria per .env (mock|real). Totes les claus
 * tenen valor per defecte perquè una actualització OTA no trenqui un .env antic.
 */
$version = is_file(__DIR__ . '/../VERSION') ? trim((string) file_get_contents(__DIR__ . '/../VERSION')) : '0.0.0';
$appUrl = rtrim((string) Config::env('APP_URL', 'http://localhost:8000'), '/');

return [
    'drivers' => [
        'flights' => (string) Config::env('PROVIDER_FLIGHTS', 'mock'),
        'hotels' => (string) Config::env('PROVIDER_HOTELS', 'mock'),
        'availability' => (string) Config::env('PROVIDER_AVAILABILITY', 'mock'),
        'routes' => (string) Config::env('PROVIDER_ROUTES', 'mock'),
        'fuel' => (string) Config::env('PROVIDER_FUEL', 'mock'),
        'places' => (string) Config::env('PROVIDER_PLACES', 'mock'),
        'wiki' => (string) Config::env('PROVIDER_WIKI', (string) Config::env('PROVIDER_PLACES', 'mock')),
        'photos' => (string) Config::env('PROVIDER_PHOTOS', 'mock'),
        // 0.11.0: dades de les activitats (Wikidata, Viquipèdia, Commons) i població (Nominatim). Buit: segueixen
        // el mode dels llocs (també el desat al panell), de manera que una instal·lació que ja fa servir
        // Overpass real les activa sense tocar res.
        'wikimedia' => (string) Config::env('PROVIDER_WIKIMEDIA', ''),
        'geocoder' => (string) Config::env('PROVIDER_GEOCODER', ''),
        'ai' => (string) Config::env('PROVIDER_AI', 'mock'),
        // 0.18.0: reserves d'hotels i vols amb Nuitee (LiteAPI). mock: flux complet amb pagament simulat.
        'booking' => (string) Config::env('PROVIDER_BOOKING', 'mock'),
    ],

    'http' => [
        // Wikimedia i Overpass demanen un User-Agent identificatiu amb una via de contacte.
        'user_agent' => (string) Config::env('HTTP_USER_AGENT', "Viatges/{$version} (+{$appUrl})"),
        'timeout' => (float) Config::env('HTTP_TIMEOUT', 10),
        'connect_timeout' => (float) Config::env('HTTP_CONNECT_TIMEOUT', 4),
    ],

    // Durada de la memòria cau compartida (segons).
    'ttl' => [
        'flights' => 24 * 3600,
        'hotels' => 24 * 3600,
        'availability' => 6 * 3600,
        // Fitxa de l'hotel de Nuitee (fotos, serveis, habitacions): canvia poc (0.19.0).
        'hotel_details' => 30 * 86400,
        'routes' => 30 * 86400,
        'geocode' => 180 * 86400,
        'places' => 30 * 86400,
        'wiki' => 30 * 86400,
        'wikimedia' => 90 * 86400,
        'reverse' => 365 * 86400,
        'photos' => 90 * 86400,
    ],
    // Les entrades de més d'aquests dies s'esborren a la neteja diària.
    'cache_retention_days' => 180,

    'currency' => 'EUR',

    'serpapi' => [
        'key' => (string) Config::env('SERPAPI_KEY', ''),
        'base_url' => 'https://serpapi.com/search',
        'hl' => 'es',
        'gl' => 'es',
    ],
    'liteapi' => [
        'key' => (string) Config::env('LITEAPI_KEY', ''),
        'base_url' => 'https://api.liteapi.travel/v3.0',
        // Prebook, reserva i cancel·lació d'hotels (0.18.0).
        'book_url' => 'https://book.liteapi.travel/v3.0',
        // Formulari de pagament de Nuitee (carrega Stripe des de js.stripe.com).
        'payment_sdk_url' => 'https://payment-wrapper.liteapi.travel/dist/liteAPIPayment.js?v=a1',
        'guest_nationality' => 'ES',
        // Servidors de les imatges de Nuitee que el navegador pot carregar directament (0.19.0): logotips de
        // companyies aèries i fotos d'hotels. Només es mostren imatges https d'aquests servidors (i van a la CSP).
        'image_hosts' => (string) Config::env('LITEAPI_IMAGE_HOSTS', 'static.cupid.travel *.nuitee.flights nuitee.flights *.liteapi.travel'),
    ],
    // ORS va migrar a api.heigit.org el 24-11-2026 (l'antic api.openrouteservice.org retorna 410).
    'ors' => [
        'key' => (string) Config::env('ORS_API_KEY', ''),
        'directions_url' => (string) Config::env('ORS_DIRECTIONS_URL', 'https://api.heigit.org/openrouteservice/v2/directions'),
        'geocode_url' => (string) Config::env('ORS_GEOCODE_URL', 'https://api.heigit.org/pelias/v1'),
    ],
    'fuel' => [
        'es_url' => 'https://sedeaplicaciones.minetur.gob.es/ServiciosRESTCarburantes/PreciosCarburantes/EstacionesTerrestres/',
        'fr_url' => 'https://data.economie.gouv.fr/api/explore/v2.1/catalog/datasets/prix-des-carburants-en-france-flux-instantane-v2/records',
        // País sense dades pròpies → país de referència.
        'fallback_country' => 'ES',
    ],
    // Mapes (vista /mapa i mapes del pla dia a dia): rasters d'OpenStreetMap (Leaflet).
    // Política: https://operations.osmfoundation.org/policies/tiles/ (consultada el 21-12-2026).
    // Per defecte el servidor fa d'intermediari amb memòria cau (`proxy`): s'identifica amb el User-Agent
    // de l'aplicació i no depèn que el navegador enviï el Referer (si no l'envia, OSM respon «Access
    // blocked»); a més, l'IP de les famílies no arriba a OSM. L'URL es pot canviar sense actualitzar el
    // programari, tal com recomana la política.
    'map' => [
        'proxy' => filter_var(Config::env('MAP_TILE_PROXY', 'true'), FILTER_VALIDATE_BOOL),
        'cache_days' => (int) Config::env('MAP_TILE_CACHE_DAYS', 7),
        'tile_url' => (string) Config::env('MAP_TILE_URL', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png'),
        'attribution' => (string) Config::env('MAP_ATTRIBUTION', '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'),
        'max_zoom' => (int) Config::env('MAP_MAX_ZOOM', 19),
    ],
    'overpass' => [
        // overpass-api.de (FOSSGIS) és per a la comunitat d'OSM i des de l'abril del 2026 rebutja amb 406
        // gran part del trànsit d'aplicacions. Per defecte, la instància pública de Private.coffee (sense
        // límits, ús en aplicacions permès); si falla, es proven les alternatives (separades per comes).
        'url' => (string) Config::env('OVERPASS_URL', 'https://overpass.private.coffee/api/interpreter'),
        // dresel.systems: instància europea lliure per a aplicacions (màx. 4 consultes simultànies per IP,
        // amb User-Agent identificatiu). Consultat el 21-12-2026 a https://wiki.openstreetmap.org/wiki/Overpass_API.
        'fallback_urls' => (string) Config::env('OVERPASS_FALLBACK_URLS', 'https://ovp.dresel.systems/api/interpreter'),
    ],
    'wikivoyage' => [
        // ca.wikivoyage.org no existeix: es consulta l'edició en castellà i, si no hi ha l'article, l'anglesa.
        'languages' => ['es', 'en'],
    ],
    'nominatim' => [
        'reverse_url' => (string) Config::env('NOMINATIM_REVERSE_URL', 'https://nominatim.openstreetmap.org/reverse'),
    ],
    'unsplash' => [
        'key' => (string) Config::env('UNSPLASH_ACCESS_KEY', ''),
        'base_url' => 'https://api.unsplash.com',
        'app_name' => (string) Config::env('UNSPLASH_APP_NAME', 'viatges_soportic'),
    ],
    'openverse' => [
        'client_id' => (string) Config::env('OPENVERSE_CLIENT_ID', ''),
        'client_secret' => (string) Config::env('OPENVERSE_CLIENT_SECRET', ''),
        'base_url' => 'https://api.openverse.org/v1',
        'licenses' => 'cc0,pdm,by,by-sa',
    ],
    'commons' => [
        'base_url' => 'https://commons.wikimedia.org/w/api.php',
    ],
    'photos' => [
        'order' => ['unsplash', 'openverse', 'commons'],
        'min_width' => 1200,
        'min_ratio' => 1.3,
        'local_width' => 1280,
        'excluded_tags' => ['portrait', 'person', 'people', 'woman', 'man', 'girl', 'boy', 'selfie', 'face', 'retrato', 'persona'],
    ],

    'ai' => [
        'key' => (string) Config::env('ANTHROPIC_API_KEY', ''),
        'models' => [
            'fast' => (string) Config::env('CLAUDE_MODEL_FAST', 'claude-haiku-5-5'),
            'main' => (string) Config::env('CLAUDE_MODEL_MAIN', 'claude-sonnet-5-5'),
            'deep' => (string) Config::env('CLAUDE_MODEL_DEEP', 'claude-opus-5-5'),
        ],
        'timeout' => (float) Config::env('CLAUDE_TIMEOUT', 420),
        // Fallback del servidor quan el model rebutja la petició (no disponible per a Haiku).
        'server_fallbacks' => (bool) Config::env('CLAUDE_SERVER_FALLBACKS', true),
        // USD per milió de tokens: entrada, sortida i lectura de memòria cau. L'escriptura a la
        // memòria cau (5 min) costa 1,25 vegades l'entrada. Preus de la guia de l'API del 20-12-2026;
        // la lectura de Haiku és una estimació (10 % de l'entrada). Model desconegut → preus de Opus.
        'prices' => [
            'claude-haiku-5-5' => ['input' => 0.10, 'output' => 0.50, 'cache_read' => 0.01],
            'claude-sonnet-5-5' => ['input' => 2.00, 'output' => 10.00, 'cache_read' => 0.10],
            'claude-opus-5-5' => ['input' => 4.00, 'output' => 20.00, 'cache_read' => 0.20],
        ],
        'cache_write_factor' => 1.25,
    ],
];
