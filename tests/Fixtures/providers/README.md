# Fixtures dels proveïdors

Respostes desades per als tests de contracte (normalització). Origen de cada fitxer (20-12-2026):

| Fitxer | Origen |
|---|---|
| `fuel_fr.json` | **Resposta real** de data.economie.gouv.fr (API Explore v2.1, agregació nacional). |
| `serpapi_flights.json`, `serpapi_hotels.json` | Estructura de la documentació de SerpApi (Google Flights / Google Hotels), amb valors d'exemple. Sense clau al moment de desar-les. |
| `liteapi_hotels.json`, `liteapi_rates.json` | Estructura de la documentació de LiteAPI v3.0. Sense clau. |
| `ors_directions.json`, `ors_geocode.json` | Estructura de la documentació d'openrouteservice (Directions v2 i Pelias). Sense clau. |
| `fuel_es.json` | Estructura del servei REST del Geoportal de carburants (el servei retornava 503 aquell dia). |
| `overpass.json` | Estructura de la sortida JSON d'Overpass (la instància principal no era accessible des de l'entorn de desenvolupament). |
| `wikivoyage_*.json`, `commons_search.json` | Estructura de l'API d'Action de MediaWiki (`formatversion=2`); l'entorn rebia 429. |
| `unsplash_search.json` | Estructura de la documentació d'Unsplash (`/search/photos`). Sense clau. |
| `openverse_search.json` | Camps d'una resposta real d'Openverse obtinguda durant la consulta de la documentació. |

Quan hi hagi claus reals, cal substituir-les per respostes reals (sense dades personals) i tornar a passar els tests.
