# PLAN.md — Viatges

Pla d'implementació de la plataforma Viatges (viatges.soportic.es). Complementa `CLAUDE.md` (normes de treball). Estat: **validat (20-12-2026)**. Les decisions són al §13 i el requisit d'OTA al §14.

---

## 1. Abast i principis

- Assessor de viatges per a famílies: viatges, escapades low cost i activitats per a infants. Des de 0.18.0 **reserva hotels i vols a través de Nuitee**, que és qui cobra amb el seu formulari de pagament (la plataforma no toca targetes ni hi posa marge). Ús personal i no comercial; vegeu la secció de 0.18.0.
- **Multifamília** amb aïllament estricte, i compartició explícita de viatges entre famílies.
- **Cost mínim**: memòria cau compartida entre famílies, quotes, crides sota demanda i models de Claude escalonats (Haiku per volum, Sonnet només en obrir un pla, Opus opcional).
- **Mai falla**: si un proveïdor cau o la quota s'esgota, es mostren preus estimats marcats com a tals.
- **Privacitat per disseny**: cap dada personal surt cap a proveïdors externs ni cap a Claude.

---

## 2. Arquitectura

### 2.1 Petició HTTP

```
public/index.php
  → Bootstrap (Config/.env, errors, sessió, zona horària)
  → Middleware global: Maintenance → Session → Csrf (POST) → RateLimit (login)
  → Router (rutes declarades a config/routes.php, amb nom, mètode i middleware)
  → Middleware de ruta: Auth → ActiveFamily → RequireRole(min)
  → Controlador → Servei / Repositori → View (layout + parcials) → Response
```

- **Router** propi: patrons amb paràmetres (`/plans/{id:\d+}`), agrupació per prefix i middleware, noms de ruta per generar URLs.
- **Request/Response** simples; respostes HTML, JSON (per a Alpine: progrés, canvi de foto, votacions) i redireccions amb missatges *flash*.
- **View**: plantilles PHP amb `layout`, `section`, `partial`, helper `e()` per escapar i `icon('nom')` per a les icones Tabler (sprite SVG local).
- **Sessió** emmagatzemada a la BD (taula `sessions`, `SessionHandlerInterface`), cookies `HttpOnly`, `Secure`, `SameSite=Lax`, regeneració d'ID en iniciar sessió i en canviar de família activa.
- **Errors**: pàgines 403/404/500 en l'idioma de l'usuari (català o castellà); detall només en `APP_DEBUG=true`; tot es registra a `storage/logs/app-YYYY-MM-DD.log`.

### 2.2 Capa de dades i aïllament

- `Db`: un únic PDO (`ERRMODE_EXCEPTION`, `EMULATE_PREPARES=false`, `utf8mb4`), helpers de transacció.
- `Repository` base (taules de sistema i de memòria cau compartida).
- `FamilyScopedRepository extends Repository`:
  - rep el `FamilyContext` (família activa i rol de l'usuari) per injecció; si no n'hi ha, llança excepció;
  - tots els mètodes (`find`, `findBy`, `insert`, `update`, `delete`, `paginate`) afegeixen `family_id = :family_id` i **forcen** `family_id` en inserir (s'ignora qualsevol `family_id` que vingui del formulari);
  - `find($id)` d'un registre d'una altra família es comporta com un 404 (no es revela que existeix).
- `SharedAccess` (servei de compartició): única via per llegir recursos d'una altra família; comprova `shares` (destinatari = família activa o `NULL`, no revocat) i retorna una **projecció pública** del recurs sense dades privades.
- Test estàtic addicional: un test que escaneja `app/` i falla si troba SQL contra taules de família fora dels repositoris autoritzats.

### 2.3 Cua de feines i tasques programades

- Taula `jobs`: `type`, `payload` (JSON), `family_id` (nullable), `status` (`pending|running|done|failed`), `priority`, `attempts`, `max_attempts`, `available_at`, `reserved_at`, `reserved_by`, `progress` (0–100), `progress_label`, `error`, `result` (JSON).
- `bin/worker.php` (cron cada minut): agafa feines amb `SELECT … FOR UPDATE SKIP LOCKED`, funciona com a màxim ~55 s per no solapar-se, i fa reintents amb espera exponencial. Les feines encallades (`running` > 10 min) es tornen a posar en cua.
- Tasques periòdiques: les encua `Services/Schedule/Scheduler`, que el mateix worker crida a cada execució (hores locals, última execució desada a `settings`). Així una actualització que afegeixi tasques no demana cap cron nou (requisit OTA, §14). `bin/schedule.php <tasca>` les encua a mà.
- El progrés es mostra a la interfície amb Alpine fent *polling* a `/feines/{id}/estat` cada 2–3 s.

### 2.4 Proveïdors externs

Cada necessitat té una interfície a `app/Providers/<Àmbit>/` i almenys dues implementacions: `Mock…` (dades realistes, deterministes, per a desenvolupament i tests) i la real. Es tria per `.env` (`PROVIDER_FLIGHTS=mock|serpapi`, etc.).

Tota crida passa per `ProviderGateway`, que fa, en ordre:
1. **Clau de memòria cau** normalitzada (hash de la cerca, sense `family_id`).
2. Consulta a la taula de memòria cau corresponent; si és vigent, la retorna.
3. **Comprovació de quota** (global, per família, reserva per alertes).
4. Crida real amb *timeout* curt i reintent únic.
5. Desa el resultat a la memòria cau i l'històric de preus; registra el consum a `api_usage`.
6. Si 3 o 4 fallen: **mode estimat** (últim valor en memòria cau, encara que sigui caducat, + històric), marcat amb `is_estimate = true` i la data de la dada.

### 2.5 Integració amb Claude

- Client: vegeu la pregunta Q2 (§13) sobre SDK oficial o client HTTP propi.
- Cada ús de Claude és una **tasca** amb: plantilla de prompt (`resources/prompts/*.md`), esquema de sortida (`resources/schemas/*.json`), model (`fast|main|deep`) i nivell d'esforç.
- Sortida estructurada amb el paràmetre `output_config.format` (esquema JSON) de l'API de Missatges, i **validació addicional al servidor** amb un validador JSON Schema mínim propi (subconjunt que fem servir: `type`, `properties`, `required`, `enum`, `items`, `minItems`/`maxItems`, `minimum`/`maximum`, `additionalProperties:false`). Si la validació falla, un reintent; si torna a fallar, la feina falla amb error clar.
- **Cap dada inventada**: el prompt de composició rep només dades verificades (ids d'allotjaments, activitats, transports i preus) i l'esquema obliga a referenciar-les per id; el servidor rebutja qualsevol id que no existeixi a les dades d'entrada.
- **Cost**: prompt caching de la part estable (instruccions + esquema), `effort` baix per a Haiku, `max_tokens` ajustat per tasca, registre de `usage` (tokens d'entrada, sortida, lectura i escriptura de memòria cau) i cost estimat a `api_usage` amb una taula de preus configurable a `config/providers.php`.
  - Preus de referència actuals (USD per milió de tokens, entrada/sortida): Haiku 5.5 0,10/0,50 · Sonnet 5.5 2/10 · Opus 5.5 4/20. Es tornaran a comprovar a la documentació d'Anthropic abans d'F4.
- Gestió del motiu d'aturada `refusal` i errors de l'API sense trencar el flux (la proposta es mostra sense text redactat i amb un avís).

---

## 3. Rols, famílies i autenticació

| Rol | On es desa | Abast |
|---|---|---|
| `superadmin` | `users.is_superadmin` | Sistema: famílies, usuaris, quotes, claus, consum, logs, OTA, còpies. No veu dades privades de famílies on no és membre. |
| `family_admin` | `family_user.role` | La seva família: membres, configuració, compartir. |
| `member` | `family_user.role` | Propostes, guardats, vots, comentaris, alertes pròpies. |

- Un usuari pot ser a diverses famílies (`family_user`). Selector de família a la capçalera; la família activa és a la sessió i es valida a cada petició contra `family_user`.
- **Invitacions**: token aleatori de 32 bytes, es desa només el hash (SHA-256), un sol ús, caducitat 72 h. L'usuari tria la contrasenya. El sistema mai genera ni mostra contrasenyes.
- **Recuperació de contrasenya** amb el mateix mecanisme (`password_resets`, caducitat 1 h).
- **Contrasenyes** amb `password_hash(PASSWORD_ARGON2ID)` i `password_needs_rehash`.
- **Límit d'intents**: per IP i per correu (p. ex. 5 intents / 15 min), taula `login_attempts`.
- Infants: perfils de viatger, sense compte.

---

## 4. Configuració de cada família

Correspon a les pantalles de F2. Detall de camps al model de dades (§8).

- **Viatgers**: adults (opcionalment vinculats a un `user_id`) i infants (només `birth_month` i `birth_year`). Edat calculada a la data del viatge.
- **Origen**: aeroports (per defecte BCN, GRO, REU), estació (Barcelona Sants), població o adreça de sortida (geocodificada un cop amb ORS i desada com a lat/lon).
- **Pressupost**: per nit, màxim per escapada (300 € per defecte), trajecte màxim per a viatges i per a escapades.
- **Tipus de viatge**, **allotjament** i **mitjans de transport** preferits.
- **Perfils de transport**: cotxe (consum, combustible) i autocaravana (consum, km màxims/dia, alçada, evitar peatges).
- **Infants i activitats**: franja d'edat, esforç màxim (nivell i durada), interessos.
- **Escapades**: àmbit, pressupost, trajecte màxim, propostes automàtiques el divendres.
- **Calendari de disponibilitat**: finestres amb tipus (viatge/escapada), tipus de viatge, transports, nota; acció «marca tots els caps de setmana lliures» d'un període (amb detecció de festius de Catalunya — vegeu Q8).

---

## 5. Fonts de dades i control de cost

| Necessitat | Proveïdor | Memòria cau | Quota |
|---|---|---|---|
| Vols | SerpApi – Google Flights | `cache_flights`, 24 h | Global SerpApi |
| Hotels | SerpApi – Google Hotels | `cache_hotels`, 24 h | Global SerpApi |
| Disponibilitat real | LiteAPI (Nuitée) | `cache_hotels` (variant `liteapi`), 6 h | Només en guardar o «Verificar disponibilitat» |
| Trens | Sense API | `price_history` | — (preu estimat + enllaços Renfe, Ouigo, Iryo, SNCF, Trainline) |
| Cotxe/autocaravana | OpenRouteService | `cache_routes`, 30 dies | Límit diari del pla gratuït |
| Carburant | Geoportal de carburants (Ministeri) + dades obertes de França | `fuel_prices`, diari | — |
| Peatges | Taula configurable €/km per país i tipus de vehicle | — | — (estimat) |
| Activitats i llocs | Overpass (OSM) + Wikivoyage | `cache_places`, 30 dies | Ritme limitat (cortesia) |
| Composició | Claude | — | Pressupost de tokens per família |
| Fotos | Unsplash → Openverse → Wikimedia Commons | `destination_photos`, 90 dies | Unsplash 50 peticions/h en mode demo |

### 5.1 Quotes (SerpApi i altres)

- `api_quotas`: per proveïdor, límit mensual global, reserva per a alertes de preu, límit mensual per família per defecte, i excepcions per família (`api_quota_overrides`).
- Comptador mensual a partir d'`api_usage` (una fila per crida real; les respostes de memòria cau es compten a part per a estadístiques, però no consumeixen quota).
- Ordre de comprovació: (1) quota global restant > reserva d'alertes, llevat que la crida sigui d'alerta; (2) límit de la família; (3) si no, mode estimat.
- Proposta inicial de repartiment (vegeu Q5): 250 cerques/mes → 50 de reserva per alertes, 200 per a la resta; límit per família per defecte 40/mes.
- Estratègia per estalviar quota: el motor només consulta preus de les 4–6 millors candidates, prioritza la memòria cau, i agrupa les cerques d'hotel per destinació i dates.

### 5.2 Memòria cau compartida

- Clau = hash SHA-256 d'una cerca normalitzada: origen, destinació, dates, composició de passatgers (adults, nombre i edats dels infants arrodonides), classe, moneda. Mai el `family_id`.
- Preus: 24 h. Contingut estàtic (rutes, llocs, descripcions): 30 dies. Fotos: 90 dies.
- Les entrades caducades no s'esborren immediatament: serveixen de base per al mode estimat. La neteja diària elimina les de més de 180 dies.

### 5.3 Consum de Claude

- `api_usage` registra: proveïdor `claude`, model, tasca, família, tokens (entrada, sortida, memòria cau), cost estimat en cèntims i durada.
- Límit mensual de cost per família configurable (opcional) i alerta al superadmin en superar el 80 %.

---

## 5 bis. Fotografies de les destinacions

- **Ordre**: Unsplash → Openverse → Wikimedia Commons. Interfície `PhotoProvider::search(string $query, int $limit): PhotoCandidate[]`.
- **Consulta**: «destinació + element emblemàtic» (l'element el proposa Haiku a la fase de descoberta i es desa a la proposta).
- **Filtre**: ràtio ≥ 1,3, amplada ≥ 1200 px, pertinença per títol i etiquetes; descartar candidates amb etiquetes de retrat/persona.
- **Selecció**: 3–5 candidates → Haiku tria la millor a partir de títol, etiquetes i descripció (sense enviar la imatge).
- **Unsplash**: només metadades i URL (hotlinking); crida a `download_location` quan la foto s'assigna; crèdit «Foto: Autor / Unsplash» amb `utm_source=viatges_soportic&utm_medium=referral` (valor a confirmar amb el nom de l'app registrada).
- **Openverse** (token OAuth de servidor; llicències `cc0`, `pdm`, `by`, `by-sa`; mida gran; apaïsada) i **Commons** (sense clau, `User-Agent` identificatiu, `extmetadata` per a autor i llicència): còpia local WebP 1280 px a `storage/photos/`, servida per `Media/PhotoController` amb capçaleres de memòria cau llargues.
- **Canviar** («Una altra foto»: següent candidata o nova cerca) i **fixar** per a la destinació (`destination_photos.is_pinned`). La fixació és global (la foto és compartida); vegeu Q7.
- **Reserva**: bloc de color de marca amb el nom en Fraunces i feina `RetryPhotoSearch` per a l'endemà.
- **Atribució** a la cantonada inferior dreta: des de 0.16.0 (decisió de l'usuari, 28-12-2026) una icona de càmera (`<details>` natiu, objectiu de 44 px, accessible amb teclat i lector de pantalla) que en tocar-la mostra «Foto: Autor / Font» (fons fosc semitransparent, text blanc d'11 px). Des de 0.16.1 (decisió de l'usuari, 28-12-2026: la plataforma només la fan servir ell i la seva família) el crèdit **no es mostra per defecte**; les dades d'autoria es continuen desant i `APP_PHOTO_CREDITS=true` el torna a mostrar. Cal activar-lo si mai la plataforma s'obre a altres persones (condicions d'Unsplash i llicències CC BY-SA). Capçalera del pla amb degradat `rgba(38,41,44,.92)` → `.35`. `alt` descriptiu sempre.
- Conversió a WebP: extensió GD amb suport WebP (es comprova a `bin/install.php`).

---

## 6. Motor de propostes

Cada execució és un `proposal_run` (per finestra de disponibilitat) amb fases encadenades com a feines:

| Fase | Feina | Model / proveïdor | Gasta quota SerpApi |
|---|---|---|---|
| 1. Descoberta | `DiscoverDestinations` | Haiku (JSON amb esquema) | No |
| 2. Pre-filtre | `PrefilterCandidates` | ORS / estimació d'avió per distància | No |
| 3. Preus | `PriceCandidates` | SerpApi (memòria cau primer), ORS + carburant + peatges | Sí (4–6 candidates) |
| 4. Puntuació | `ScoreCandidates` | PHP (sense IA) | No |
| 5. Fotos | `AssignPhoto` | Proveïdors de fotos + Haiku | No |
| 6. Composició | `ComposePlan` (només en obrir el detall) | Sonnet (Opus per a rutes de diverses etapes, si està activat) | No |
| 7. Escapades | `WeeklyGetaways` (divendres 8:00) | Totes les anteriors, àmbit escapada | Sí, limitat |

- **Descoberta**: entrada anònima (edats a la data, nombre de viatgers, tipus de viatge, època, trajecte màxim, transports, historial resumit: destinacions guardades, descartades i fetes). Sortida: 10–15 candidates amb nom, país, coordenades aproximades, aeroport/estació més propers, element emblemàtic per a la foto, i motiu breu.
- **Pre-filtre**: descarta les candidates fora del trajecte màxim o incompatibles amb els transports permesos (p. ex. alçada de l'autocaravana).
- **Preus**: vols i hotels (2–3 opcions familiars), cost de cotxe/autocaravana = km × consum × preu del carburant + peatges estimats; tren = estimació.
- **Puntuació 0–100**: suma ponderada (pesos configurables per família amb valors per defecte) de preu respecte del pressupost, encaix amb preferències, nombre d'activitats adequades per edat, durada del trajecte i novetat. Es desa el desglossament per mostrar el motiu.
- **Composició**: «Per què us el proposo», pla dia a dia amb ritme per a infants, activitats, recomanacions d'allotjament. Només amb dades d'entrada (validació d'ids).
- **Desglossament de preu**: cada línia (`proposal_items`) té `price_kind` = `consulted` (amb `consulted_at`) o `estimated` (amb el mètode). Àpats exclosos per defecte.

---

## 7. Activitats per a infants

- Catàleg global `activities` (alimentat per OSM, Wikivoyage i Claude) + personalitzacions per família a `activities_custom` (afegir pròpies, ocultar, marcar preferida).
- Camps: tipus (cultural/esportiva), subtipus, edat mínima i màxima, esforç, durada, preu orientatiu per família, lat/lon, font, necessita reserva, enllaç.
- Vinculació a propostes per distància (Haversine en SQL amb índex per caixa de coordenades).
- Vista pròpia filtrable per edat, tipus i zona.

---

## 8. Model de dades

Convencions: `id BIGINT UNSIGNED AUTO_INCREMENT`, `created_at`/`updated_at DATETIME`, claus foranes amb `ON DELETE CASCADE` dins de la família (per facilitar l'esborrat RGPD), imports en **cèntims** (`INT`) amb `currency CHAR(3)`, JSON en columnes `JSON`.

### 8.1 Sistema

| Taula | Camps principals |
|---|---|
| `migrations` | `id`, `filename`, `applied_at`, `checksum` |
| `users` | `email` (únic), `password_hash`, `name`, `is_superadmin`, `is_active`, `last_login_at`, `locale` |
| `families` | `name`, `slug`, `is_active`, `share_display_name` (nom visible en compartir) |
| `family_user` | `family_id`, `user_id`, `role` (`family_admin`/`member`), únic (`family_id`, `user_id`) |
| `invitations` | `email`, `family_id`, `role`, `token_hash`, `invited_by`, `expires_at`, `accepted_at` |
| `password_resets` | `user_id`, `token_hash`, `expires_at`, `used_at` |
| `sessions` | `id` (PK, string), `user_id`, `active_family_id`, `payload`, `ip`, `user_agent`, `last_activity` |
| `login_attempts` | `email`, `ip`, `attempted_at`, `success` |
| `settings` | `key`, `value` (JSON) — configuració global; les claus d'API, xifrades amb `APP_KEY` (vegeu Q6) |
| `api_quotas` | `provider`, `monthly_limit`, `alert_reserve`, `default_family_limit` |
| `api_quota_overrides` | `provider`, `family_id`, `monthly_limit` |
| `api_usage` | `provider`, `endpoint`, `family_id` (nullable), `purpose` (`proposal`/`alert`/`photo`/…), `cache_hit`, `model`, `input_tokens`, `output_tokens`, `cache_read_tokens`, `cache_write_tokens`, `cost_cents`, `duration_ms`, `status`, `created_at` |
| `jobs` | vegeu §2.3 |
| `audit_log` | `user_id`, `family_id`, `action`, `target_type`, `target_id`, `meta` (JSON), `ip`, `created_at` |
| `updates_log` | `from_ref`, `to_ref`, `status`, `steps` (JSON), `backup_file`, `started_by`, `started_at`, `finished_at` |

### 8.2 Per família (`family_id NOT NULL`, indexat)

| Taula | Camps principals |
|---|---|
| `travelers` | `kind` (`adult`/`child`), `display_name`, `user_id` (nullable, adults), `birth_month`, `birth_year` (infants) |
| `preferences` | una fila per família: `origin_airports` (JSON), `origin_station`, `origin_place`, `origin_lat`, `origin_lon`, `budget_per_night_cents`, `getaway_max_cents`, `trip_max_travel_minutes`, `getaway_max_travel_minutes`, `trip_types` (JSON), `lodging_types` (JSON), `transport_modes` (JSON), `child_effort_level`, `child_effort_max_minutes`, `child_interests` (JSON), `getaway_scope` (JSON), `getaway_weekly_email`, `score_weights` (JSON) |
| `transport_profiles` | `kind` (`car`/`campervan`), `consumption_l_100km`, `fuel_type`, `max_km_day`, `height_m`, `avoid_tolls` |
| `availability_windows` | `starts_on`, `ends_on`, `kind` (`trip`/`getaway`), `trip_type`, `transport_modes` (JSON), `note` |
| `proposal_runs` | `availability_window_id`, `status`, `phase`, `job_id`, `started_at`, `finished_at` |
| `proposals` | `proposal_run_id` (nullable), `kind` (`trip`/`getaway`), `destination_key`, `destination_name`, `country`, `lat`, `lon`, `starts_on`, `ends_on`, `score`, `score_breakdown` (JSON), `total_cents`, `total_is_estimate`, `price_delta_cents`, `status` (`new`/`saved`/`discarded`), `composed_at`, `composition` (JSON), `source_proposal_id` (si és un clon), `origin_family_id` (si és clon, per referència) |
| `proposal_items` | `proposal_id`, `kind` (`transport`/`lodging`/`activity`/`day`), `position`, `day_number`, `title`, `data` (JSON), `price_cents`, `price_kind` (`consulted`/`estimated`), `consulted_at`, `booking_url`, `availability_status` (`unchecked`/`available`/`unavailable`), `availability_checked_at` |
| `price_watches` | `proposal_id`, `user_id`, `threshold_pct`, `baseline_cents` (preu de referència en activar-la), `is_active`, `last_checked_at`, `last_alert_cents`, `last_alert_at`, `unavailable_alerted_at` |
| `price_history` | `proposal_id`, `item_id` (NULL = total), `price_cents`, `is_estimate`, `is_available`, `checked_at` |
| `votes` | `proposal_id`, `user_id`, `value` (−1/+1), únic per usuari i proposta |
| `comments` | `proposal_id`, `user_id`, `body`, `share_id` (nullable: comentari fet des d'una compartició) |
| `trips_done` | `destination_key`, `destination_name`, `starts_on`, `ends_on`, `proposal_id` (nullable), `rating`, `note` |
| `activities_custom` | `activity_id` (nullable: personalització d'una del catàleg), dades pròpies si és nova, `is_hidden`, `is_favorite` |

Una proposta **guardada** és `proposals.status = 'saved'` (no cal cap taula `saved_trips`, decisió de F7).

`comments`: el `family_id` és el de l'**autor**. Els comentaris d'una proposta compartida els veuen les dues famílies a través de `SharedAccess` (proposta propietària + `share_id`).

### 8.3 Compartició

| Taula | Camps principals |
|---|---|
| `shares` | `owner_family_id`, `resource_type` (`proposal`/`saved_trip`), `resource_id`, `target_family_id` (NULL = totes), `can_view`, `can_clone`, `can_comment`, `created_by`, `created_at`, `revoked_at` |

- Projecció pública: destinació, dates relatives (durada), pla, activitats, allotjaments, transports i preus marcats «referència de la família X». Mai viatgers, edats, calendari, pressupost ni alertes.
- **Viatge conjunt (futur)**: l'esquema ho preveu amb una taula futura `proposal_families` (`proposal_id`, `family_id`, `role`) i preus per família a `proposal_items.data`; en v1 no es crea.

### 8.4 Memòria cau compartida (sense `family_id`)

| Taula | Camps principals |
|---|---|
| `cache_flights` | `query_hash` (únic), `query` (JSON), `response` (JSON normalitzat), `min_price_cents`, `fetched_at`, `expires_at` |
| `cache_hotels` | ídem + `source` (`serpapi`/`liteapi`) |
| `cache_routes` | `query_hash`, `profile` (`driving-car`/`driving-hgv`), `distance_m`, `duration_s`, `geometry` (opcional), `fetched_at`, `expires_at` |
| `cache_places` | `query_hash`, `source` (`overpass`/`wikivoyage`), `response`, `fetched_at`, `expires_at` |
| `fuel_prices` | `country`, `fuel_type`, `price_milli` (preu per litre en mil·lèsimes d'euro), `date` |
| `toll_rates` | `country`, `vehicle_class`, `cents_per_km` (configurable pel superadmin) |
| `activities` | catàleg global (§7) |
| `destination_photos` | `destination_key`, `provider`, `provider_photo_id`, `url`, `local_path`, `author`, `author_url`, `license`, `license_url`, `source_url`, `width`, `height`, `download_location`, `alt`, `is_pinned`, `fetched_at`, `expires_at` |
| `destinations` | `destination_key` (normalitzada), `name`, `country`, `lat`, `lon`, `airport_iata`, `station`, `landmark_query` |

---

## 9. Interfície

### 9.1 Base

- Tailwind amb tema propi (colors del §9 de requisits com a variables CSS, `fontFamily` Fraunces/Plus Jakarta Sans, `borderRadius` 18 px i píndola) i mode fosc amb `class` (vegeu Q4).
- Fonts woff2 locals (latin i latin-ext) a `public/assets/fonts/`, amb `font-display: swap` i `preload` de les dues principals.
- Alpine.js servit localment (`public/assets/js/alpine.min.js`, versió fixada).
- Icones Tabler: només les que fem servir, en un sprite SVG generat i versionat.
- Components de vista: targeta de proposta, targeta d'escapada, foto amb crèdit, etiqueta, *kicker*, botó, camp de formulari, modal, avisos de «Preu estimat», barra de progrés.

### 9.2 Pantalles i rutes (principals)

| Pantalla | Ruta | Rol |
|---|---|---|
| Inici de sessió, invitació, recuperació | `/entrar`, `/invitacio/{token}`, `/contrasenya/...` | públic |
| Tauler de propostes | `/` | member |
| Escapades low cost | `/escapades` | member |
| Activitats | `/activitats` | member |
| Pla de viatge (detall) | `/propostes/{id}` | member |
| Calendari | `/calendari` | member (edició: family_admin, vegeu Q9) |
| Família i preferències | `/familia` | family_admin |
| Guardats i alertes | `/guardats` | member |
| Compartits amb nosaltres | `/compartits` | member |
| Panell de superadmin | `/admin/...` (famílies, usuaris, invitacions, quotes, consum, claus, logs, actualitzacions, còpies) | superadmin |

Requisits: responsive real (mòbil primer), AA, focus visible, objectius ≥ 44 px, sense emojis, `<label>` a tots els controls.

---

## 10. Seguretat i RGPD

- Argon2id, sessions segures, regeneració d'ID, límit d'intents, CSRF (token per sessió, comparat amb `hash_equals`), PDO preparat, escapament de sortida, capçaleres (`Content-Security-Policy` sense `unsafe-inline` per a scripts — Alpine es fa servir amb la *build* CSP o amb nonce, vegeu §12 F0 —, `X-Frame-Options: DENY`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy`).
- Autorització centralitzada per middleware i tests d'aïllament (lectura, modificació i esborrat amb ids manipulats a URL i formularis, per cada ruta de família).
- Dades enviades a tercers: només dades de cerca (llocs, dates, nombre i edats de viatgers). A Claude: edats a la data, nombre de viatgers i preferències.
- RGPD: exportació (ZIP amb JSON de totes les taules de la família) i esborrat (cascada + `audit_log` anonimitzat) des del panell del family_admin, amb confirmació per contrasenya.
- Fitxers pujats (si n'hi ha) a `storage/uploads/{family_id}/`, servits per controlador amb comprovació de permisos.

---

## 11. Desplegament (CloudPanel)

- Lloc PHP 8.2+ amb document root `/public`, BD MySQL creada des de CloudPanel, SSL Let's Encrypt.
- Requisits PHP: `pdo_mysql`, `mbstring`, `intl`, `curl`, `gd` (amb WebP), `zip`, `sodium`, `json`, `openssl`.
- **Crons** (usuari del lloc):
  - `* * * * * php bin/worker.php` — cua de feines;
  - només aquest: les tasques periòdiques (carburants 6:30, neteja 3:15 i, en fases següents, alertes de preu, escapades del divendres i còpies) les decideix el `Scheduler` dins del worker (§2.3).
- `bin/install.php`: comprova requisits, crea `.env` interactivament (genera `APP_KEY`), executa migracions i crea el primer `superadmin` (amb invitació o contrasenya entrada per terminal, mai mostrada).
- **OTA** (`Services/Ota` + `bin/ota.php`): manteniment ON → còpia de la BD (`mysqldump`) → `git fetch` + checkout del tag/branca (es desa la referència anterior) → `composer install --no-dev` si cal (Q3) → migracions → *health check* (`/salut`: BD, migracions, escriptura a `storage/`) → manteniment OFF. Si falla qualsevol pas: checkout de la referència anterior + restauració de la BD + manteniment OFF. Tot a `updates_log` i `storage/logs/ota-*.log`. Des del panell s'executa en segon pla i es mostra el progrés.
- `README.md` amb passos de desplegament i obtenció de claus (SerpApi, LiteAPI, ORS, Unsplash, Openverse, Anthropic, SMTP).

---

## 12. Fases i lliuraments

Cada fase acaba amb: llista del que s'ha fet, com provar-ho, execució de tests i **validació de l'usuari**.

### F0 — Bastida
- `CLAUDE.md` i `PLAN.md` (aquest lliurament) → **validació**.
- Estructura de carpetes, `composer.json` (phpdotenv, phpmailer, phpunit dev), autoload PSR-4.
- Core mínim: Config, Db, Router, Request/Response, View, Session (BD), Csrf, gestió d'errors, mode manteniment.
- Migrador (`bin/migrate.php`) + migració `001_core.sql` (migrations, settings, sessions, jobs, audit_log).
- Tailwind standalone (`bin/tailwind.sh`) amb el tema de Soportic, fonts locals, Alpine local, sprite d'icones.
- Pàgina de prova amb els components bàsics (tipografia, colors, botons, targeta amb foto i crèdit) i ruta `/salut`.
- `.env.example`, `.gitignore`, `README.md` inicial, PHPUnit configurat amb un test de router i un de migrador.
- `bin/install.php` (requisits, `.env`, migracions), `bin/health.php` i **OTA per línia d'ordres** (`bin/ota.php`) amb còpia i rollback (§14).
- Desplegament de prova a viatges.soportic.es: el fa l'usuari seguint el `README.md` (des d'aquí no tinc accés al servidor).
- **Proves**: `vendor/bin/phpunit` (inclou un test d'OTA real amb un repositori git temporal: actualització correcta i rollback per migració fallida); obrir la pàgina de prova en mòbil i escriptori; comprovar `/salut`.

### F1 — Usuaris i famílies
- Autenticació (entrar, sortir, recuperar), límit d'intents, invitacions per correu (72 h).
- Rols, `family_user`, selector de família, middleware `RequireFamily`, `RequireFamilyAdmin` i `RequireSuperadmin` (el límit d'intents és el servei `Auth/RateLimiter`).
- `FamilyScopedRepository` + `FamilyContext` + test estàtic d'SQL.
- Panell superadmin: famílies (crear, editar, desactivar), usuaris, invitacions, i **actualitzacions OTA** (llistat de tags, llançar l'actualització com a feina, veure el log). `audit_log`.
- Creació del primer superadmin a `bin/install.php`.
- **Tests**: unitaris d'auth i invitacions; **suite d'aïllament** (dues famílies amb dades, accés creuat per totes les rutes → 404/403).

### F2 — Configuració de la família
- Viatgers, preferències, perfils de transport, infants i activitats, escapades, calendari (finestres + «caps de setmana lliures»).
- Membres de la família (convidar adults, afegir infants) des del family_admin.
- **Tests**: validació de formularis, càlcul d'edat a una data, generació de caps de setmana, aïllament de les noves rutes.
- **Notes d'implementació (20-12-2026)**:
  - Festius: taula global `holidays` (Catalunya, editable a `/admin/festius`) + taula de família `family_holidays` per als festius locals. La migració 003 carrega 2026 i 2027 (2027: Ordre EMT/52/2026, DOGC núm. 9637, 1-4-2026; consultat a cido.diba.cat i ara.cat el 20-12-2026). Els anys següents els afegeix el superadmin quan surti el DOGC.
  - «Caps de setmana lliures»: dissabte–diumenge allargat amb els festius consecutius (generals i locals); es descarten els que se solapen amb finestres existents. Les finestres no es poden solapar.
  - Edat dels infants: es considera que fan anys el dia 1 del mes de naixement.
  - `/familia` la veu qualsevol membre (només lectura); l'edició és del family_admin.
  - Invitacions d'un family_admin a un correu que ja té compte: no s'afegeix directament, la persona ha d'acceptar-la amb la seva contrasenya (el superadmin sí que pot afegir directament). La resposta és sempre la mateixa per no revelar si un correu té compte.
  - La geocodificació de la població de sortida (lat/lon) queda per a F3 (connector ORS).

### F3 — Connectors
- Interfícies, mocks, `ProviderGateway`, memòria cau compartida, quotes, `api_usage`, mode estimat.
- Implementacions reals, una a una i consultant documentació: SerpApi (vols, hotels), ORS, carburants (ES, FR), Overpass, Wikivoyage, LiteAPI, fotos (Unsplash, Openverse, Commons) amb atribució.
- Client de Claude amb sortida estructurada, validació i registre de cost.
- **Tests**: mocks deterministes; quota esgotada → mode estimat; memòria cau compartida entre famílies (una sola crida); contractes de normalització amb respostes reals desades com a *fixtures*.
- **Notes d'implementació (20-12-2026)**:
  - Documentació consultada el 20-12-2026:
    - SerpApi: https://serpapi.com/google-flights-api i https://serpapi.com/google-hotels-api (pla gratuït: 250 cerques/mes, 50/h; les cerques idèntiques en 1 h i les que fallen no compten).
    - LiteAPI v3.0: https://docs.liteapi.travel/reference (`GET /data/hotels`, `POST /hotels/rates`, capçalera `X-API-Key`).
    - openrouteservice: https://openrouteservice.org/dev/#/api-docs. **Canvi de domini**: des del 24-11-2026 `api.openrouteservice.org` retorna 410 i el servei és a `api.heigit.org` (`/openrouteservice/v2/directions/{perfil}` i `/pelias/v1/search`); fonts: https://ask.openrouteservice.org/t/deprecating-api-openrouteservice-org-in-favour-of-api-heigit-org/7912 i https://ask.openrouteservice.org/t/url-api-openrouteservice-org-removed/8189. Els URL són configurables (`ORS_DIRECTIONS_URL`, `ORS_GEOCODE_URL`). Els límits del pla gratuït no s'han pogut confirmar; s'han posat 2.000 rutes/dia i 1.000 geocodificacions/dia (editables).
    - Carburants ES: https://sedeaplicaciones.minetur.gob.es/ServiciosRESTCarburantes/PreciosCarburantes/help (el servei retornava 503 aquell dia: el connector és segons l'estructura coneguda i s'ha de confirmar amb una resposta real). FR: https://data.economie.gouv.fr/explore/dataset/prix-des-carburants-en-france-flux-instantane-v2/ (Licence Ouverte 2.0; resposta real desada com a fixture).
    - Overpass: https://wiki.openstreetmap.org/wiki/Overpass_API i https://dev.overpass-api.de/overpass-doc/. Vegeu Q12 sobre la política d'ús de la instància principal.
    - Wikivoyage / MediaWiki: https://www.mediawiki.org/wiki/API:Main_page, https://www.mediawiki.org/wiki/Extension:TextExtracts i la política de User-Agent https://foundation.wikimedia.org/wiki/Policy:User-Agent_policy. **No existeix ca.wikivoyage.org**: es consulta l'edició castellana i, si no hi ha article, l'anglesa (CC BY-SA 4.0, amb enllaç a la font).
    - Unsplash: https://unsplash.com/documentation i les directrius d'API (hotlinking obligatori, `download_location`, atribució amb `utm_source`/`utm_medium=referral`; 50 peticions/h en mode demo, 1.000/h en producció).
    - Openverse: esquema OpenAPI de https://api.openverse.org/v1/ (paràmetres `license`, `aspect_ratio`, `size`; token OAuth amb `client_credentials` a `/v1/auth_tokens/token/`).
    - Wikimedia Commons: https://www.mediawiki.org/wiki/API:Imageinfo i https://commons.wikimedia.org/wiki/Commons:Credit_line.
    - Claude: guia de l'API de Missatges i de l'SDK oficial de PHP (`anthropic-ai/sdk` 1.23): sortida estructurada amb `output_config.format`, memòria cau de prompts i, per a Sonnet i Opus, *fallback* del servidor quan el model rebutja la petició (`fallbacks: "default"`, beta `server-side-fallback-2026-07-01`; es pot desactivar amb `CLAUDE_SERVER_FALLBACKS=false`). Haiku no en té.
  - Desviacions respecte de §8:
    - Les quatre taules `cache_*` tenen el mateix esquema (`source`, `query_hash`, `query`, `response`, `min_price_cents`, `fetched_at`, `expires_at`; únic per `source` + `query_hash`). Les rutes guarden distància i durada dins `response`. La geocodificació i Wikivoyage van a `cache_places`.
    - `api_usage.cost_micro_usd` en lloc de `cost_cents` (les crides a Haiku costen fraccions de cèntim) i columna `error`. `api_quotas` té límits per hora, dia i mes.
    - La taula `activities` es crea a F4 (motor), que és qui l'alimenta. `family_photo_pins` es crea ara; la lògica de fixar fotos arriba a F5 amb la interfície.
  - Fixtures: la de França és una resposta real; la resta segueixen l'estructura de la documentació perquè no hi ha claus o l'entorn rebia 429/503 (detall a `tests/Fixtures/providers/README.md`). Quan hi hagi claus, cal substituir-les per respostes reals.
  - Mode simulat per defecte (`PROVIDER_X=mock`): dades realistes i deterministes; els mocks també passen per memòria cau, quotes i registre.
  - Dependències: s'ha afegit `anthropic-ai/sdk` + `guzzlehttp/guzzle` (decisió Q2). `phpmailer/phpmailer` passa de 6.9 a 7.5 per 8 avisos de seguretat de `composer audit` (enviament SMTP verificat).
  - La geocodificació de la població de sortida es fa en desar les preferències (només el text de la població; memòria cau de 180 dies).

### F4 — Motor
- Cua de feines i worker; fases de descoberta, pre-filtre, preus, puntuació, fotos i composició; progrés a la interfície.
- Prompts versionats i esquemes JSON; rebuig d'ids inexistents.
- **Tests**: execució completa amb mocks; validació d'esquemes; cap dada personal als prompts (test que inspecciona el payload).
- **Notes d'implementació (20-12-2026)**:
  - Cada fase és una feina `engine.phase` (una sola temptativa: els proveïdors mai llancen excepcions; un error inesperat marca l'execució com a fallida amb un missatge). Les dades intermèdies van a `proposal_runs.state`. El worker executa la feina amb la família de l'execució com a família activa (`FamilyContext::runAs`), de manera que els repositoris segueixen aïllats.
  - **Entrada de Claude** (`EngineProfile`): edats a la data d'inici, nombre d'adults, dates, preferències i historial (noms de destinacions guardades i descartades). La població de sortida **no s'envia**: només coordenades arrodonides a un decimal (~10 km) i els aeroports. Si la família no té població de sortida, es calcula des de Barcelona i es mostra un avís.
  - **Descoberta** (Haiku, `discover_destinations`): fins a 12 candidates; les coordenades són les aproximades de Claude (no es geocodifiquen per estalviar quota). Les destinacions es desen al catàleg global `destinations`; les descartades per la família no tornen.
  - **Pre-filtre**: cotxe i autocaravana amb ruta d'ORS (memòria cau de 30 dies; abans es descarten per estimació les que superen 1,5 × el temps màxim); avió, tren i autobús per estimació de distància. Autocaravana amb més km que el màxim diari: es permet en viatges (etapes) i no en escapades. El vaixell no s'estima automàticament. El mode principal és el més econòmic dels possibles. Passen a preus les 5 millors per encaix i trajecte (`ENGINE_PRICED_CANDIDATES`).
  - **Preus**: hotels de SerpApi per candidata (3 opcions; la més econòmica és la que suma al total) i vols només si el mode principal és l'avió. Cotxe: carburant + peatges (sempre «estimat»). Tren i autobús: estimació per km amb descompte per edats (de 4 a 13 anys, 60 %; menors de 4, gratis). Sense quota o si el proveïdor falla: última dada coneguda o estimació, i avís a l'execució.
  - **Puntuació**: pesos per defecte a `config/engine.php` (preu 30, encaix 25, activitats 20, trajecte 15, novetat 10). Pressupost de referència: escapada = `getaway_max_cents`; viatge = pressupost per nit × nits × 1,5.
  - **Activitats**: catàleg global `activities` alimentat per Overpass (OSM) amb edats i esforç orientatius per categoria; se'n desen 8 per proposta, filtrades per edat i esforç. Les fonts Wikivoyage i Claude i `activities_custom` queden per a F5.
  - **Composició** (Sonnet, `compose_plan`): només en obrir el detall (feina `engine.compose`). Activitats i allotjaments amb ids curts (`a1`, `h1`); l'esquema de cada crida enumera els ids vàlids i fixa el nombre de dies, i el servidor rebutja la sortida si n'hi ha d'inventats (un reintent; si torna a fallar, botó «Torna-ho a provar»). Opus només si `ENGINE_DEEP_ROUTES=true` i la ruta té diverses etapes. Es desa el model i l'empremta del prompt.
  - Tornar a generar una finestra substitueix les propostes noves (no guardades) de l'execució anterior; no es pot llançar una segona execució mentre n'hi ha una en marxa.
  - Consum típic d'una execució: 1 crida a Haiku, fins a 5 rutes d'ORS, fins a 5 cerques d'hotels a SerpApi (+ vols si cal), fins a 5 consultes d'Overpass i les fotos; tot amb memòria cau compartida.
  - Desviacions respecte de §8: `proposals` afegeix `transport_mode`, `travel_minutes`, `reason`, `photo_id`, `currency` i `compose_status`; `proposal_runs` afegeix `progress`, `state`, `notice`, `error` i `requested_by`.
  - Les escapades setmanals del divendres (`WeeklyGetaways`) i la vigilància de preus són de F7.
  - Interfície mínima de F4: botó «Genera propostes» a cada finestra del calendari, pàgina de progrés (consulta l'estat cada 2,5 s), llistat `/propostes` i detall funcional. El disseny definitiu del tauler i del detall és de F5.
  - S'ha corregit `tests/Isolation/FamilySqlScanTest.php`: la comprovació de `family_id` no reconeixia `CREATE TABLE IF NOT EXISTS` i no validava cap taula.

### F5 — Interfície principal
- Tauler, detall del pla, escapades i activitats segons `docs/disseny/`.
- **Proves**: revisió visual a mòbil i escriptori (captures amb Playwright), comprovació de contrast i navegació amb teclat.
- **Notes d'implementació (20-12-2026)** (sense captures, decisió Q1):
  - **Tauler** (`/`): capçalera fosca amb salutació i propera sortida, «En preparació» (execucions en curs), «Les vostres guardades», propostes de viatge i les quatre properes finestres d'escapada. `/propostes` redirigeix a `/`.
  - **Escapades** (`/escapades`): finestres d'escapada amb targetes compactes, filtre de preu (150, 300 i 500 €) i llista de descartades amb «Recupera».
  - **Accions**: guardar (commutador), descartar i recuperar (`POST /propostes/{id}/guarda|descarta|restaura`). El camp `back` només accepta camins locals.
  - **Detall** (`/propostes/{id}`): capçalera amb foto, franja de dades clau i accions; pla dia a dia; «On dormir» amb l'allotjament recomanat per Claude (`composition.lodging.item_id`) i les alternatives; activitats; desglossament del preu (trajecte i allotjament inclòs) i encaix.
  - **Activitats** (`/activitats`): zones (prop de casa i destins de les propostes vigents), filtres d'edat, tipus, només preferides i amagades. Cada família pot marcar preferides, amagar-ne i afegir-ne de pròpies (migració `006_activities_custom`). El motor descarta les amagades i posa les preferides al davant. La primera visita a una zona sense dades alimenta el catàleg global (Overpass, memòria cau de 30 dies).
  - Navegació principal: Inici, Escapades, Activitats, Calendari, Família (amb `aria-current`).

### F6 — Compartir entre famílies
- Modal de compartir, safata «Compartits amb nosaltres», veure, clonar i recalcular, comentaris, revocar.
- **Tests**: projecció pública sense dades privades; revocació efectiva; aïllament mantingut.

- **Notes d'implementació (20-12-2026)**:
  - Migració `007_sharing`: `shares` (`family_id` = família propietària, `proposal_id`, `target_family_id` NULL = totes, permisos, `revoked_at`) i `comments` (`family_id` = família de l'autor, `share_id` = fil). `resource_type` només admet `proposal` en v1.
  - `App\Services\Sharing\SharedAccess` és l'única classe fora dels repositoris de família que llegeix dades d'una altra família (exempció explícita al test estàtic). Comprova sempre compartició activa, no revocada, dirigida a la família activa o a totes, i família propietària activa.
  - Projecció pública: destinació, tipus, durada (mai dates), mode de transport (sense durada ni títol, que revelarien l'origen), allotjaments (sense enllaç de reserva, que porta les dates), activitats, títols dels dies i preus marcats «de referència de la família X». No hi surten els textos de Claude (per què, resums dels dies, consells), perquè s'han escrit amb les edats dels infants.
  - Compartir i revocar: només `family_admin`, amb `audit_log` (`share.created`, `share.updated`, `share.revoked`, `share.cloned`). Compartir una proposta la guarda, perquè no s'esborri en tornar a generar propostes de la finestra. Tornar a compartir amb la mateixa família n'actualitza els permisos.
  - Comentaris per fil (una conversa per compartició). Els autors de l'altra família surten només amb el nom visible de la família, mai amb el nom de l'usuari. Només l'autor esborra el seu comentari. Sense avisos per correu (F7).
  - Clonar: execució del motor amb un sol candidat (fase `clone` en lloc de `discover`, sense crida a Claude), sobre una finestra pròpia; la proposta resultant es desa guardada amb `source_proposal_id` i `origin_family_id`, i el pla dia a dia es redacta en obrir-la. No esborra les propostes que ja hi havia a la finestra.
  - Navegació: nova entrada «Compartits». El menú d'escriptori es mostra des de 1024 px i el selector de família des de 1280 px (abans, al menú desplegable).

### F7 — Seguiment
- Guardats, vigilància de preus (diària, amb reserva de quota), històric, alertes per correu, escapades del divendres, viatges fets.
- Decisions de l'usuari (20-12-2026):
  - **Alerta de preu**: cada usuari tria el llindar (per defecte 10 %, `PRICE_WATCH_DEFAULT_THRESHOLD`). Correu quan el total baixa com a mínim aquest percentatge respecte del preu de quan va activar la vigilància, o quan l'allotjament recomanat deixa d'estar disponible. Només a qui vigila.
  - **Escapades del divendres**: si hi ha una finestra d'escapada que comença en els 8 dies següents (`GETAWAY_LOOKAHEAD_DAYS`) sense propostes, se'n generen i s'envien les 3 millors per correu (`GETAWAY_EMAIL_TOP`). Si no, no s'envia res. Com a molt una execució per família i setmana.
- Implementació:
  - Migració `008_follow_up.sql`: `price_watches`, `price_history`, `votes`, `trips_done`.
  - `App\Services\Follow\PriceWatchService` (feina `prices.watch`, cada dia a les 7:10): torna a consultar vols i allotjament amb `CallContext::PURPOSE_ALERT` (quota de reserva), desa l'historial, actualitza el total i `price_delta_cents` i avisa. Només s'avisa amb preus consultats de debò, mai amb estimacions. L'allotjament es busca pel nom entre els resultats actuals; si no hi és, es marca com a no disponible. Màxim `PRICE_WATCH_MAX_PER_FAMILY` propostes per família i dia (les més properes primer). Les vigilàncies de viatges ja començats o de propostes no guardades es desactiven soles.
  - `App\Services\Follow\WeeklyGetaways` (feina `getaways.weekly`, divendres a les 8:05): llança el motor amb l'avís `weekly_getaway`; en acabar l'execució, el motor encua el resum per correu als membres actius.
  - Correus encuats (`mail.send`, `SendMailJob`, només plantilles permeses): resum d'escapades, compartició rebuda (només si va dirigida a una família concreta, no a «totes») i comentari nou (a qui va crear la compartició o, si comenta la propietària, a qui ha comentat abans des d'altres famílies). Els destinataris d'una altra família només veuen el nom visible de la família.
  - `/guardats`: propostes guardades futures ordenades per vots, vots +1/−1 per membre, vigilància amb llindar per usuari, historial de preus (gràfic petit amb resum textual) i viatges fets amb valoració d'1 a 5 i nota. També es pot votar i vigilar des del detall de la proposta.
  - Els viatges fets alimenten la descoberta: valoració ≥ 3 (o sense valorar) com a gustos; 1–2 estrelles, com a destinacions a evitar.

### F7 bis — Idiomes (català / castellà)

- Traduccions a `resources/lang/es/`, helper `t()`, idioma desat a `users.locale` (migració nova) i a la sessió per als visitants; selector a la capçalera i a les pàgines d'accés.
- Totes les vistes, els avisos, les validacions, les pàgines d'error i els correus (inclosos els de la F7) traduïts; dates i imports amb el format de cada idioma.
- Esquemes de Claude amb els textos en `ca` i `es`; les propostes antigues es mostren en català.
- Test que comprova que les dues llengües tenen les mateixes claus i que cap vista té text visible sense traduir.
- Implementació:
  - **Clau = text català.** El codi escriu el text en català dins de `t()` (p. ex. `t('Guardats')`), i el castellà és a `resources/lang/es/*.php` (`['text català' => 'text castellà']`, un fitxer per àrea: `base`, `auth_admin`, `family`, `planner`, `sharing`, `mail`). No cal fitxer `ca/`: si una clau no té traducció, surt el català. Helpers `t()`, `tn()` (singular/plural), `th()` (text escapat amb fragments HTML com a paràmetres) i `catalog()` (etiquetes dels catàlegs traduïdes). `App\Core\Lang` carrega les taules i fa `Lang::with($locale, fn)` per renderitzar en un altre idioma.
  - **Idioma actiu**, per ordre: idioma del compte (`users.locale`), idioma de la sessió, galeta `viatges_lang` (1 any, la desa el selector), `Accept-Language` del navegador i, per defecte, català. El selector (`POST /idioma`) desa l'idioma a la sessió, al compte i a la galeta, i torna a la mateixa pàgina (només rutes internes). És a la capçalera a totes les amplades i a les pàgines d'accés. Per fer-hi lloc, la navegació en línia es mostra a partir de 1280 px; per sota, al menú.
  - Migració `009_locales.sql` (idempotent): `users.locale` (`ca`/`es`, per defecte `ca`) i `proposals.reason_es`. Els usuaris nous es creen amb l'idioma en què naveguen.
  - **Correus:** l'assumpte és un text català amb `:paràmetres` i `Mailer::send()` el tradueix i renderitza la plantilla en l'idioma del destinatari (`users.locale`), no en el de qui fa l'acció. Les dates dels assumptes es formaten en l'idioma del destinatari.
  - **Claude:** `discover_destinations` torna `reason` i `reason_es`; `compose_plan` torna `why`/`why_es`, `title`/`title_es` i `summary`/`summary_es` de cada dia, `tips`/`tips_es` i el motiu de l'allotjament en tots dos idiomes. El helper `localized()` tria el camp `_es` quan l'usuari navega en castellà i, si no existeix (propostes antigues), el català.
  - **Textos desats:** els avisos de les execucions es desen com a frases catalanes separades per salts de línia i es tradueixen en mostrar-los; els elements de transport i d'allotjament estimat desen `title_key`/`method_key` amb paràmetres per traduir-los en mostrar-los. Les dades (noms de destinacions, establiments, festius, notes que escriu l'usuari) no es tradueixen; les notes de cap de setmana generades automàticament es desen en l'idioma de qui les crea.
  - Les dates curtes segueixen l'idioma (`dv. 3 d'abr. 2026` / `vie. 3 abr. 2026`); els imports es formaten igual en tots dos (`1.234,50 €`).
  - Tests: `tests/Unit/TranslationsTest.php` (cada clau de `t()`/`tn()`/`th()`, de catàleg i d'assumpte de correu té traducció amb els mateixos paràmetres, cap traducció sobrera ni contradictòria, cap vista amb text visible literal) i `tests/Integration/LocaleTest.php` (detecció, selector, idioma del compte, correus en l'idioma del destinatari, textos de Claude).

### F8 — Operació
- Revisió final de l'OTA, còpies de seguretat programades, tauler de consum, exportació i esborrat RGPD, revisió de seguretat i de rendiment.
- Implementació:
  - **Còpies de seguretat** (decisió 17): tasca programada `db-backup` cada nit a les 2:40 (feina `backup.db`), només la BD, `mysqldump` comprimit a `storage/backups/daily-AAAAMMDD-HHMMSS.sql.gz` (permisos `0640`). Es conserven `BACKUP_KEEP_DAYS` dies (14), sempre com a mínim la més recent; les còpies prèvies a una OTA (`db-*-pre-ota.sql.gz`) tenen la seva pròpia retenció (10). `bin/backup.php` fa una còpia manual, `--list` les llista i `--restore=<fitxer>` restaura (manteniment, còpia de seguretat prèvia, restauració, migracions pendents; si falla, torna enrere). El panell (**Administració → Còpies de seguretat**) les llista i en pot demanar una de manual, però **no permet descarregar-les** (contenen les dades privades de totes les famílies). La comprovació de salut avisa si l'última còpia té més de `BACKUP_MAX_AGE_HOURS` hores (36).
  - **RGPD** (decisió 18): a **Família → Exportar o esborrar les dades**, el family_admin pot descarregar un ZIP (`familia.json` amb els membres, `registre.json` amb el registre d'auditoria de la família, `dades/<taula>.json` de cada taula de família i un `LLEGEIX-ME.txt`) i esborrar la família. Les dues accions demanen la contrasenya; l'esborrat demana, a més, escriure el nom de la família. L'esborrat és immediat i definitiu (transacció): desvincula els clons que altres famílies han fet de les seves propostes, anonimitza el registre d'auditoria, esborra la família (en cascada, totes les taules de família) i els comptes que es queden sense cap família (no els superadmins), amb les seves sessions i intents d'accés, i la carpeta `storage/uploads/{id}`. Queda una entrada `family.deleted` sense dades personals. Les còpies de seguretat antigues caduquen soles en 14 dies.
  - **Tauler de consum**: a més de les quotes i del cost de Claude per model, mostra el cost de Claude per família del mes (les 20 que més gasten), el resum per proveïdor (crides, respostes de la memòria cau, preus estimats, quotes esgotades i errors) i l'evolució dels últims 6 mesos.
  - **Revisió de seguretat** (correccions):
    - Claude també té quota (migració `010_operations.sql`): 300 crides/hora, 1.500/dia i 400/mes per família, editables al panell. Si s'esgota, la proposta es mostra sense el text redactat, com quan Claude falla.
    - El superadmin no es pot afegir a si mateix a una família que ja té membres (ho ha de fer un administrador de la família); sí a una família nova i buida, per posar-la en marxa.
    - El bloqueig per intents fallits es compta per correu + IP (5 en 15 minuts), amb un límit global de 50 per correu: ningú pot bloquejar el compte d'una altra persona des de fora.
    - El correu de recuperació de contrasenya s'envia des de la cua (el token es genera dins la feina i no es desa a la cua): la resposta triga igual tant si el correu existeix com si no. Arriba en menys d'un minut.
    - Només s'accepten enllaços `http(s)` de les dades d'OpenStreetMap; la redirecció després d'iniciar sessió només admet camins interns.
    - `/salut` reaprofita el resultat de la comprovació durant 30 segons.
  - **Comentaris de les comparticions** (decisió 19): cada família destinatària conversa només amb la propietària. Migració `011_comment_threads.sql`: `comments.thread_family_id` (família no propietària de la conversa, amb els comentaris existents assignats). En una compartició dirigida hi ha una sola conversa; amb totes les famílies, la propietària veu una conversa per família que hi ha escrit i respon dins de cada una (no en pot obrir cap: espera que la família escrigui primer). Els avisos per correu només van a la família de la conversa. Els missatges antics de la propietària adreçats a totes les famílies es continuen mostrant a totes.
  - **Revisió de rendiment**: les targetes del tauler, de les escapades, de les execucions i de **Guardats** carreguen les línies, les fotos, les vigilàncies i l'historial de preus de totes les propostes alhora (abans, una consulta per targeta); la safata de comparticions mostra les 100 més recents; índexs nous a `login_attempts(attempted_at)` i `jobs(type, status)`.
  - **OTA**: la migració 010 és idempotent; les claus noves de `.env` (`BACKUP_KEEP_DAYS`, `BACKUP_MAX_AGE_HOURS`) tenen valor per defecte; la tasca de còpia nocturna l'encua el worker, de manera que no cal cap cron nou.

### Després de F8 — Configuració de claus i SMTP des del panell
- Demanat per l'usuari el 20-12-2026; opcions validades: el mode simulat/real de cada servei també es tria al panell; proves de correu i de claus; desar demana la contrasenya del superadmin; si una clau no es pot desxifrar, s'avisa i es fa servir el `.env`.
- Implementació (decisió 6):
  - **Administració → Configuració** (`/admin/configuracio`, només superadmin): mode i claus de Claude, SerpApi, LiteAPI, OpenRouteService, Unsplash i Openverse; mode dels serveis sense clau (carburants, llocs, Wikipedia); servidor SMTP (servidor, port, xifratge, usuari, contrasenya i remitent).
  - Es desa a la taula `settings` amb claus `config.<camp>` (`SettingsStore`). Els secrets es xifren amb libsodium (`SecretBox`, `crypto_secretbox`, clau derivada d'`APP_KEY`) i **mai es tornen a mostrar**: la pàgina només diu d'on surt cada valor (panell, `.env`, sense configurar o il·legible). Un camp de secret buit manté el valor; una casella l'esborra i es torna al `.env`. Els camps no secrets iguals al `.env` o buits s'esborren del panell.
  - `SettingsStore::apply()` s'executa a cada petició (`public/index.php`) i a les ordres de `bin/` (worker inclòs), just després de carregar la configuració; si la taula no existeix encara, no fa res. Si `APP_KEY` canvia, les claus desades queden il·legibles: es fa servir el `.env` i el panell demana tornar-les a introduir.
  - Desar demana la contrasenya del superadmin i escriu `settings.updated` a `audit_log` només amb els noms dels camps. Si canvien les credencials d'Openverse, s'esborra el token desat.
  - **Proves**: «Envia un correu de prova» (al superadmin, amb la configuració desada; mostra l'error SMTP si n'hi ha) i «Prova la clau desada» per a cada servei (`KeyChecker`), amb la crida més barata, respectant les quotes i registrada a `api_usage` (`key_check`). Els missatges d'error només contenen el servei i el codi HTTP.
  - Documentació consultada el 20-12-2026: SerpApi Account API (https://serpapi.com/account-api, `account.json`, no compta com a cerca); LiteAPI (https://docs.nuitee.com/reference/get_data-countries, `GET /v3.0/data/countries` amb `X-API-Key`); Unsplash (https://unsplash.com/documentation, `Authorization: Client-ID`, la cerca compta a les 50/hora del mode demo); Anthropic Models API (`GET /v1/models/{id}`, sense tokens). OpenRouteService i Openverse fan servir els mateixos endpoints que els connectors (vegeu F3).
  - **OTA**: sense migració nova (la taula `settings` ja existia); sense claus noves de `.env`; el `.env` continua sent el valor per defecte.

### Després de F8 — Graella del calendari (0.4.0)
- Demanat per l'usuari el 20-12-2026: marcar els dies disponibles directament sobre un calendari. Opcions validades: selecció d'un interval (primer i últim dia) i 3 mesos visibles, navegables.
- Implementació:
  - A **Calendari**, sobre la llista de finestres, hi ha una graella de 3 mesos (`calendar/_grid.php`), des del mes actual fins a 2 anys endavant, amb `?mes=AAAA-MM` (fora de límits es retalla). Els dies d'una finestra formen una banda (viatge en blau ple, escapada en blau clar) i enllacen a editar-la; els festius porten un punt; els dies passats no es poden triar.
  - Selecció amb Alpine (`rangePicker`, build CSP): el primer toc marca el primer dia i el segon l'últim (si és anterior, s'intercanvien). Una barra fixa a la part inferior mostra l'interval i el tipus: fins a 4 dies, escapada; més, viatge (es pot canviar). «Afegeix» desa la finestra amb el `POST /calendari` de sempre (mateixa validació al servidor); «Més opcions» passa les dates al formulari complet (tipus de viatge, transports i nota). Si l'interval toca una altra finestra o supera els 60 dies, s'avisa i no es pot desar.
  - Sense JavaScript, la graella es pot consultar i el formulari complet continua funcionant.
  - **OTA**: sense migracions ni claus noves de `.env`; CSS compilat i JS versionats.

### Després de F8 — Calendari a l'inici i població de sortida (0.5.0)
- Demanat per l'usuari el 20-12-2026: a la pàgina principal, un calendari de 3 mesos amb les propostes; en tocar-lo es veuen les propostes del període.
  - `dashboard/_calendar.php`: mateixa graella navegable que el calendari (`App\Services\Calendar\MonthGrid`, compartida amb `CalendarController`), amb `?mes=AAAA-MM&finestra=ID`. Els períodes amb propostes es pinten pel tipus (viatge o escapada) i els que encara no en tenen, en gris. Cada dia del període és un enllaç (sense JavaScript) que mostra a sota el bloc de la finestra amb les seves targetes o el botó per generar-ne. Una finestra que no és de la família s'ignora.
- Error reportat el 20-12-2026: en generar propostes, «No teniu població de sortida» tot i tenir-la. Causa: les coordenades només es calculaven en desar les preferències; si es van desar quan el geocodificador no estava configurat, la població quedava sense coordenades.
  - El motor (`Engine::locateOrigin`) la localitza en generar propostes i desa les coordenades; si no es troba, l'avís diu que no s'ha pogut localitzar (diferent de no tenir-ne).
  - Les geocodificacions sense resultat ja no es desen a la memòria cau compartida (`ProviderGateway::fetch(..., cacheable:)`).
  - Les preferències avisen si la població encara no s'ha pogut localitzar.
- Quan Claude retorna una sortida no vàlida, es registra el motiu d'aturada (`stop_reason`) i els tokens de sortida al registre `providers`, per diagnosticar errors com el del pla dia a dia.
- **OTA**: sense migracions ni claus noves de `.env`; CSS compilat versionat.

### Després de F8 — Propostes automàtiques i registre d'errors (0.6.0)
- Demanat per l'usuari el 21-12-2026: en desar dates al calendari, el sistema ha de buscar propostes sol, i el panell ha de tenir el registre d'errors per exportar-lo.
- **Propostes automàtiques** (`App\Services\Engine\AutoProposals`):
  - En afegir una finestra, en canviar-ne les dates o el tipus i en marcar caps de setmana de cop, es llança el motor per a les finestres desades, les més properes primer, fins a 3 per desada (`ENGINE_AUTO_ON_SAVE`). Si ja n'hi ha una execució en marxa, es reutilitza.
  - Tasca diària `auto-proposals` (9:20, `proposals.auto`): per a cada família activa, llança fins a 3 finestres (`ENGINE_AUTO_PER_FAMILY_DAY`) que encara no han tingut cap execució, dins de l'horitzó (`ENGINE_AUTO_HORIZON_DAYS`, 365). Així també es completen les finestres que ja existien.
  - Es pot desactivar amb `ENGINE_AUTO_PROPOSALS=false`. Els límits eviten que marcar un any de caps de setmana buidi les quotes (cost mínim); si les quotes s'esgoten, el motor continua amb preus estimats com sempre.
- **Registre d'errors** (Administració → Registre d'errors, `/admin/errors`, només superadmin): avisos i errors dels fitxers de `storage/logs`, feines de la cua amb error i crides als proveïdors amb error o sense quota, per a 1, 3, 7 o 14 dies. «Exporta el registre» descarrega un `.txt` sense correus, IP ni claus (`ErrorReport::redact`) i queda a `audit_log` (`errors.exported`).
- **Pla dia a dia**: `compose_plan` és l'única tasca amb Sonnet, que raona abans de respondre; el raonament compta dins de `max_tokens` i amb 6.000 el JSON bilingüe es podia tallar. S'apuja a 16.000 (només es paga l'ús real) i el temps d'espera de Claude a 240 s (`CLAUDE_TIMEOUT`). Pendent de confirmar amb el registre exportat.
- **OTA**: sense migracions; claus noves de `.env` opcionals amb valor per defecte al codi; la tasca nova s'executa amb el cron del worker de sempre.

---

### Després de F8 — Control de la despesa (0.7.0)
- Demanat per l'usuari el 21-12-2026: controlar des del panell la despesa en IA i en les API dels serveis.
- Decisions validades: quota fixa mensual + preu per crida per servei; avís per correu al 80 % i aturada al 100 %; pàgina pròpia **Administració → Despesa** (`/admin/despesa`). «Consum i quotes» continua amb els límits de crides.
- Migració `012_spending.sql`: taula `spend_budgets` (per servei: quota fixa, preu per crida i pressupost en microeuros; mes i nivell de l'últim avís). El tipus de canvi dòlar → euro per a Claude es desa a `settings` (`spend.usd_eur_rate`, 0,92 per defecte).
- `App\Services\Quota\SpendingService`: Claude = cost real dels tokens × tipus de canvi; la resta = crides reals facturables (sense memòria cau) × preu per crida; tots + quota fixa. Previsió a final de mes extrapolant la part variable. Despesa per família (només la part variable) i dels últims 6 mesos (amb els preus actuals; la quota fixa només els mesos amb ús).
- `QuotaService::denialReason` torna `budget` quan un servei arriba al pressupost: com amb una quota esgotada, el sistema continua amb preus estimats i Claude no genera text. Al 80 % i al 100 % s'envia el correu `spend-alert` als superadmins, un sol cop per nivell i mes (si es canvia el pressupost, es reactiven).
- Mesos naturals en UTC, com les quotes. Canvis registrats a `audit_log` (`spend.updated`, `spend.rate_updated`).

### Després de F8 — Correccions del registre d'errors (0.7.1)
- Analitzat el registre exportat per l'usuari el 21-12-2026.
- **Pla dia a dia:** l'API de Claude rebutjava l'esquema de `compose_plan` (`400 Enum value 'h1' does not match declared type ['string','null']`): no admet `enum` amb un tipus múltiple. `ClaudeAiClient::apiSchema` el converteix en `anyOf` (branca de text amb l'enumeració + branca `null`; si no hi ha allotjaments, només `null`). L'esquema local, que valida la resposta al servidor, no canvia.
- **PHP 8.5:** `imagedestroy()` és obsoleta i, com que el gestor d'errors convertia tot avís en excepció, feia fallar una fase del motor. Es treu, i el gestor d'errors ara només registra (nivell notice, un cop per missatge) les funcions obsoletes en lloc d'aturar la feina.
- **Overpass:** overpass-api.de respon 406 a gran part del trànsit d'aplicacions des de l'abril del 2026 i la seva política (FOSSGIS) en desaconsella l'ús en aplicacions que només llegeixen dades. Per defecte es fa servir https://overpass.private.coffee/api/interpreter (Private.coffee, sense límits, ús en aplicacions i comercial permès amb User-Agent identificatiu i consultes moderades; condicions consultades el 21-12-2026 a https://overpass.private.coffee/ i https://wiki.openstreetmap.org/wiki/Overpass_API). `OVERPASS_FALLBACK_URLS`: si el servidor principal respon 406, 429 o 5xx, o no respon, es prova el següent.
- **ORS:** les rutes responien 404 quan un punt quedava a més de 350 m d'una carretera (codi 2010). Ara s'envia `radiuses: -1` (el màxim que permet el servei). Els errors dels proveïdors porten el codi numèric de l'error (només el número, perquè el missatge pot repetir coordenades).

### Després de F8 — Població de sortida localitzada a Espanya (0.7.2)
- Reportat per l'usuari el 21-12-2026: una escapada des de «La Granada» amb 3 h de trajecte màxim fallava amb «Cap destinació no encaixa amb el temps màxim de trajecte».
- Causa probable: la població es geocodificava sense límit de país i un nom com «La Granada» podia acabar a Granada o fora d'Espanya; aleshores cap destinació quedava dins del temps màxim.
- `OriginLocator` busca només a Espanya (`boundary.country=ES` a Pelias/ORS; el país forma part de la clau de memòria cau) i desa el nom del lloc trobat (`preferences.origin_label`, migració `013_origin_label.sql`). La migració esborra les coordenades antigues perquè es tornin a localitzar soles.
- Les preferències mostren «Els trajectes es calculen des de: …» per poder comprovar-ho; si no és correcte, n'hi ha prou d'afegir la comarca o la província.
- Quan el pre-filtre descarta totes les destinacions, el missatge recomana revisar la població i el temps màxim, i el registre `engine` anota només xifres (candidats, transports, minuts màxims) per diagnosticar-ho.

### Després de F8 — Activitats a tot Catalunya, mapa i pla detallat (0.8.0)
- Demanat per l'usuari el 21-12-2026 i aprovat («Approve all three»).
- **Activitats a tot Catalunya.** «Activitats per als petits» té un selector agrupat: *Catalunya* («Tot Catalunya», per defecte, i sis zones: Barcelona, Girona, Tarragona, Lleida, Pirineu i Catalunya Central, caixes a `engine.activity_regions`), *Casa* i *Destins proposats*.
  - Cada zona es carrega amb **una sola consulta d'àrea** a Overpass (`PlacesQuery::area`, `nwr(sud,oest,nord,est)`), en segon pla (feina `activities.region`, sense família), i es renova cada 30 dies. L'estat es desa a `settings` (`activities.regions`); després d'un intent fallit s'espera una hora. Mentre es carrega, la pàgina ho diu i mostra el que ja hi ha.
  - A escala de zona s'ometen parcs i parcs infantils (n'hi ha milers; surten a «Prop de casa»). Límit de 400 llocs per zona.
  - A les zones de Catalunya els resultats s'ordenen per **distància des de casa** («A 34 km de casa»), amb els filtres d'edat i tipus de sempre i pàgines de 60.
  - Cost: 6 consultes a Overpass cada 30 dies per a tota la plataforma (memòria cau compartida). Private.coffee demana consultes optimitzades i poca concurrència: les zones es carreguen d'una en una pel worker.
- **Vista de mapa** (`/mapa`): viatges (blau fosc, avió), escapades (blau clar, tenda) i activitats (verd, tiquet) de la família, i casa. Una marca per destinació; la finestra mostra les dates i el preu de cada proposta i l'enllaç a la fitxa. Les activitats enllacen a la web del lloc, a OSM i a la pàgina d'activitats.
  - Accessos: «Veure en mapa» a l'inici (tot), «Veure les escapades en un mapa» a Escapades (`?tipus=escapades`) i «Veure les activitats en un mapa» a Activitats (`?tipus=activitats`, amb la zona si n'és una). Al mapa, caselles per mostrar o amagar cada tipus.
  - Activitats al mapa: les preferides i les pròpies sempre, i les 300 més properes a casa de la zona; mai les amagades. Només dades de la família activa (`MapIsolationTest`).
  - **Dependència nova (justificada):** Leaflet 1.9.4 (BSD-2-Clause, ~150 KB sense comprimir, ~40 KB amb gzip), servit localment a `public/assets/vendor/leaflet/` (no és de Composer). És la darrera versió estable; la 2.0 encara és beta (https://leafletjs.com/install.html, consultada el 21-12-2026). Alternativa descartada: OpenFreeMap (només teseles vectorials; caldria MapLibre GL, molt més pesant).
  - **Teseles:** `https://tile.openstreetmap.org/{z}/{x}/{y}.png`, carregades pel navegador (Referer i User-Agent del navegador, memòria cau del navegador), amb atribució visible i enllaç «Informeu d'un error al mapa». Sense descàrregues massives ni ús fora de línia. Política consultada el 21-12-2026 a https://operations.osmfoundation.org/policies/tiles/: sense SLA, poden bloquejar l'ús abusiu. Es pot canviar el servidor sense actualitzar el programari (`MAP_TILE_URL`, `MAP_ATTRIBUTION`, `MAP_MAX_ZOOM`); la CSP afegeix el seu origen a `img-src`. `Referrer-Policy: strict-origin-when-cross-origin` ja envia el Referer que demana la política.
- **Pla dia a dia detallat** (esquema `compose_plan` v2):
  - Cada dia: matí, tarda i vespre amb 1–3 parades (activitat o punt d'interès) amb hora aproximada, durada i per què encaixa amb les edats; on dinar i on sopar (2–3 llocs reals); un mapa del dia amb les parades numerades i els àpats.
  - Un passeig pel nucli antic amb punts ordenats, distància aproximada (en línia recta entre punts) i mapa.
  - Llocs: activitats adequades del catàleg (fins a 14) i **una consulta més a Overpass per destinació** (radi de 2,5 km, memòria cau de 30 dies) per a restaurants, cafeteries, gelateries, monuments, jaciments, restes, portals, catedrals i places. Claude rep només nom, tipus, distància al centre, cuina i horari; l'esquema de la crida enumera els identificadors vàlids per a cada camp i el servidor desa el lloc sencer (coordenades, web o enllaç a OSM). Sense restaurants, el pla diu «Busqueu on menjar a la zona».
  - Cost: sortida de Sonnet més llarga (`max_tokens` 20.000; temps d'espera de Claude a 420 s), visible a Administració → Despesa. Els plans anteriors (sense `version: 2`) es tornen a preparar en obrir-los.
  - La vista compartida mostra els noms de les parades de cada dia (llocs públics d'OSM).
  - Wikivoyage («See») no s'hi afegeix: els punts d'interès surten d'OSM, que ja dona coordenades per al mapa.
- **OTA**: sense migracions; claus noves de `.env` opcionals amb valor per defecte; la feina nova s'executa amb el cron del worker de sempre; Leaflet i el CSS compilat són al repositori.

### Després de 0.8.0 — Activitats i festius per comunitat autònoma (0.9.0)
- Demanat per l'usuari el 21-12-2026: les famílies de fora de Catalunya (p. ex. Madrid) han de veure les activitats de la seva comunitat autònoma, i els festius han d'incloure els nacionals i els de cada comunitat (i els locals).
- **Comunitat de la família** (`preferences.origin_region`, codi ISO 3166-2:ES sense «ES-», migració 014). Es dedueix en localitzar la població de sortida: primer pel nom que dona el geocodificador (Pelias `macroregion` / `region`) i, si no n'hi ha, per la caixa de la província on cau el punt (`config/regions.php`, caixes d'OSM/Nominatim consultades el 21-12-2026; on se solapen, guanya aquella en què el punt queda més endins). La família la pot corregir a Preferències («Comunitat autònoma»); es manté fins que canviï la població. Sense població de sortida, Catalunya. No surt cap dada nova cap a fora: només es fa servir la resposta del geocodificador que ja es demanava.
- **Activitats:** el selector agrupa *la comunitat de la família* («Tota la comunitat (…)», per defecte, i una zona per província; Catalunya manté les sis zones de la 0.8.0 i «Tot Catalunya»), *Casa* i *Destins proposats*. Les 54 zones de les 19 comunitats i ciutats autònomes són a `config/regions.php`; cada zona es carrega a Overpass **només quan una família la consulta** (mateixa feina `activities.region`, una consulta per zona cada 30 dies, compartida entre famílies). El mapa també mostra les activitats de la comunitat de la família.
- **Festius:** la taula `holidays` ja tenia `region`. La migració 014 hi afegeix les festes laborals de 2026 i 2027 de les 17 comunitats i de Ceuta i Melilla (nacionals i pròpies) segons el BOE: Resolució de 17-10-2025 (BOE-A-2025-21667, https://www.boe.es/diario_boe/txt.php?id=BOE-A-2025-21667) i Resolució de 8-10-2026 (BOE-A-2026-21254, https://www.boe.es/diario_boe/txt.php?id=BOE-A-2026-21254), consultades el 21-12-2026. Catalunya conserva les seves (DOGC, amb noms en català). Els noms de la resta són els oficials del BOE, en castellà.
  - El calendari de cada família fa servir els festius de la seva comunitat més els locals que afegeixi. A Administració → Festius hi ha un selector de comunitat per afegir-ne o esborrar-ne (els d'un any nou, quan el BOE publiqui la relació, cap a l'octubre).
  - **Festius locals:** els dos de cada municipi no surten al BOE (els publica cada comunitat o província al seu butlletí) i no hi ha cap font oberta i gratuïta que els cobreixi tots: cada família els afegeix al calendari, com fins ara. Les festes insulars de Canàries i la d'Aran (notes del BOE) també s'hi afegeixen com a locals.
  - Alternativa descartada: l'API de Nager.Date (https://date.nager.at, consultada el 21-12-2026). Les seves condicions només permeten l'ús privat o sense ànim de lucre sense patrocini, i les dades no coincideixen del tot amb el BOE (p. ex. hi surt el 2-5-2027 a Madrid, que cau en diumenge i el BOE no recull).
- **Mapa: teseles a través del servidor** (incidència de la 0.8.0 en producció: el mapa mostrava «Access blocked»). OSM respon amb aquesta imatge quan la petició del navegador no porta Referer, i alguns navegadors o extensions de privacitat no l'envien encara que la pàgina ho permeti. Ara, per defecte (`MAP_TILE_PROXY=true`), el navegador demana `/mapa/teseles/{z}/{x}/{y}` (només usuaris autenticats) i el servidor les obté d'OSM amb el User-Agent de l'aplicació i el Referer del web. Les desa a `storage/cache/tiles` durant `MAP_TILE_CACHE_DAYS` (7 dies) i les comparteix entre famílies. La neteja diària esborra les que fa 30 dies que no es miren. Si OSM no respon, es serveix la còpia antiga o una imatge buida. La política d'OSM admet aquest ús (User-Agent identificatiu, memòria cau, sense descàrregues massives) i, de pas, l'IP de les famílies ja no arriba a OSM. Amb `MAP_TILE_PROXY=false` es torna al comportament de la 0.8.0. La CSP ja no cal que permeti el servidor de teseles.
- **Botó de la finestra del mapa:** el text del botó blau («Web del lloc») tornava a ser blau perquè la regla era dins d'una capa de Tailwind i `leaflet.css` (fora de capa) guanyava sempre. Ara la regla és fora de capa.
- **Pendent (fora d'abast):** els aeroports i l'abast de les escapades de Preferències encara són els de Catalunya.
- **OTA:** una migració idempotent (014); claus noves de `.env` opcionals amb valor per defecte (`MAP_TILE_PROXY`, `MAP_TILE_CACHE_DAYS`); `storage/cache/tiles` es crea sol; CSS compilat al repositori.

### Després de 0.9.0 — Targetes sense foto (0.9.1)

- **Problema:** algunes propostes (p. ex. Port Aventura, Parc Natural del Montseny) es mostraven amb el bloc de color. Si la cerca de foto fallava un cop en crear la proposta (proveïdor saturat —Openverse i Commons responen sovint 429—, error temporal o cap candidata vàlida), la proposta es quedava amb `photo_id` buit per sempre.
- **Segona cerca:** `PhotoService` prova primer «nom + punt d'interès» i, si cap proveïdor hi troba res, el nom sol.
- **Reintent diferit:** quan no es troba foto, el motor programa la feina `photos.destination` (`DestinationPhotoJob`) a 6 h; si torna a fallar, a 1 dia i a 3 dies, i prou. Un sol reintent pendent per destinació.
- **Posada al dia:** la neteja diària programa, com a molt 20 per dia i esglaonades, les destinacions de la taula compartida `destinations` sense foto vigent i sense cap intent en els últims 30 dies (cobreix les propostes creades abans de 0.9.1). No llegeix propostes de les famílies.
- **Targetes:** si la proposta no té `photo_id`, la targeta (tauler, seguiment, safata de compartides) mostra la foto vigent de la destinació (`DestinationPhotoRepository::forRows/forRow`). No cal reescriure les propostes.
- **Menú superior:** icones d'idioma, tema i sortida més petites (el cercle visible és de 32 px, però l'àrea de toc continua sent de 44 px), Administració com a icona de configuració, Guardats com a icona de marcador a l'esquerra d'una pastilla gris clar amb la família (a dalt) i l'usuari (a sota). Al menú mòbil no canvia res.
- **Inici:** les guardades es mostren en targetes de resum (foto baixa, nom, dates, total i encaix) amb l'enllaç «Veure-les totes»; els viatges, amb la mateixa targeta compacta que les escapades.
- **OTA:** sense migració ni claus noves de `.env`.

### Després de 0.9.1 — Sense repeticions, «Genial, ho farem!», moure i valoracions (0.10.0)

- **Sense repeticions entre períodes:** una destinació ja proposada (no descartada i vigent) en un altre període no es torna a proposar. Només es pot repetir si el pla és molt diferent: Claude omple `theme` / `theme_es` (activitat diferencial) i el títol es mostra com a «Tarragona · Tarraco romana». El motor ho comprova al servidor (`Engine::isRepeat`): la proposta general no es repeteix mai, i un tema que ja existeix tampoc. Claude rep `already_proposed` (noms i temes).
- **«Genial, ho farem!»** (`POST /propostes/{id}/ho-farem`, commutador): guarda la proposta i en marca `planned_at`. Aquesta destinació, igual que les dels viatges fets (valorats), ja no es proposa en cap altre període, **ni amb un altre tema**: la plataforma és per descobrir llocs nous. Claude la rep a `never_again` i el servidor la filtra igualment. Treure-la de les guardades o descartar-la retira la marca.
- **Moure una proposta** (`POST /propostes/{id}/moure`, decisió de l'usuari: recalcular): una execució del motor amb un sol candidat (com clonar) que torna a consultar trajecte, allotjament i activitats per a les noves dates. En acabar s'actualitza la mateixa proposta (conserva id, estat, vots, comparticions i vigilància, amb el preu nou com a base) i el pla dia a dia es torna a redactar. Les propostes noves de la mateixa destinació al període de destí se substitueixen. Només a períodes futurs de la mateixa família.
- **Valoracions:** «M'agrada / No m'agrada» (els vots de F7) a qualsevol proposta vigent. La valoració d'1 a 5 estrelles amb nota es pot fer quan la proposta ja ha començat, sense haver-la de guardar abans (decisió de l'usuari), des del detall o des de Guardats.
- **Aprenentatge de l'assistent:** la descoberta rep `feedback` (`FamilyFeedback`): destinació, tema, estrelles, nota i «m'agrada». La nota és text lliure: el formulari demana que no s'hi posin noms i, abans d'enviar-la, `NoteSanitizer` treu els noms dels viatgers, dels membres i de la família, correus, telèfons i enllaços, i la retalla a 300 caràcters (decisió de l'usuari: enviar-la filtrada). El prompt demana proposar coses semblants a les ben valorades i evitar les semblants a les mal valorades, tenint en compte el perquè de les notes.
- **Esquema i prompts:** `discover_destinations.json` amb `theme` i `theme_es`; `compose_plan` rep `destination.theme` i en fa el fil del pla.
- **OTA:** migració `015_proposal_theme.sql` (idempotent): `proposals.theme`, `theme_es`, `planned_at` i `planned_by`. Sense claus noves de `.env`.

### Després de 0.10.0 — Activitats útils: fitxa, població, fotos i agenda (0.11.0)

- **Més dades d'OSM:** la consulta d'Overpass ja portava totes les etiquetes; ara se'n desen també `wikidata`, `wikipedia`, la població (`addr:city`, `addr:municipality`, `addr:town`, `addr:village`…), la descripció i `wheelchair`. `PlacesQuery::DATA_VERSION = 2` invalida la memòria cau i fa que les regions es tornin a carregar soles després de l'OTA (sense cap pas manual).
- **Enriquiment** (`ActivityEnricher`, feina `activities.enrich`, en lots, a la cua i amb memòria cau compartida): Wikidata (`wbgetentities`, 50 ids per crida: etiquetes, descripció, foto P18, municipi P131 i enllaços a la Viquipèdia), Viquipèdia (TextExtracts, primer paràgraf en català i castellà, 20 títols per crida), Wikimedia Commons (`imageinfo`, autor i llicència; es descarten les llicències NC/ND i qualsevol URL fora d'`upload.wikimedia.org`) i, si no hi ha població, Nominatim (decisió de l'usuari). Les dades són globals (`activity_details`, sense `family_id`), com el catàleg.
- **Text per a famílies amb Haiku** (decisió de l'usuari): tasca `activity_guide` (`CLAUDE_MODEL_FAST`, esquema `activity_guide.json`): «Què s'hi fa», «Per què val la pena amb nens» i un consell, en català i castellà. Només rep les dades de les fonts (nom, tipus, població, descripció, extractes, horari, edats); el prompt prohibeix inventar preus, horaris o serveis i, si les fonts tenen menys de 60 caràcters, no es crida. Es genera la primera vegada que algú obre la fitxa, es desa una sola vegada per a tothom i el cost s'imputa a la família que l'obre.
- **Targeta nova:** foto amb autor i llicència (o icona del tipus), població i distància, resum de 3 línies, edats, esforç, gratuïta, «Agendada: data» i botons Detall, «Mostrar al mapa» i «Agendar». Preferida i amagar passen a ser icones damunt la foto. Filtre nou de **població**. Ordre: preferides i pròpies, després les que tenen descripció o foto, i dins de cada grup per distància. Els llocs d'interès genèrics sense cap informació surten al final, darrere de «Mostra'n N més» (decisió de l'usuari).
- **Fitxa** (`GET /activitats/{id}`): foto gran, text per a famílies (amb avís que és redactat amb IA), «Sobre el lloc» (descripció i paràgraf de la Viquipèdia amb la font), mapa amb fins a 6 activitats properes numerades, dades pràctiques (edats, esforç, accessibilitat, horari d'OSM fet llegible), web, «Com arribar-hi» (enllaç a Google Maps, sense API) i «Mostrar al mapa» (`/mapa?activitat=ID`, centra i obre l'activitat).
- **Agenda** (decisió de l'usuari: data i hora opcional): taula de família `activity_plans` (amb `FamilyScopedRepository`), per a activitats del catàleg i pròpies, d'avui a dos anys. Es veu amb un punt verd a la graella del calendari de l'inici i de la pàgina Calendari i en una llista «Activitats agendades» amb opció de treure-les. Sense correus.
- **Panell:** modes nous «Wikidata i Viquipèdia» i «Nominatim» (gratuïts, sense clau; si es deixen buits segueixen el mode de llocs) i quotes `wikimedia` (600/hora) i `nominatim` (300/hora, 1.500/dia) a Consum.
- **OTA:** migració `016_activity_details.sql` (idempotent): columnes noves d'`activities` (les files antigues es marquen per tornar-les a carregar), taules `activity_details` i `activity_plans`, quotes. Claus noves opcionals de `.env` (`PROVIDER_WIKIMEDIA`, `PROVIDER_GEOCODER`) amb valor per defecte al codi.
- Documentació consultada el 21-12-2026:
  - Wikidata `wbgetentities`: https://www.wikidata.org/w/api.php?action=help&modules=wbgetentities (fins a 50 ids, `props`, `languages`, `sitefilter`); política d'User-Agent https://meta.wikimedia.org/wiki/User-Agent_policy; `maxlag` https://www.mediawiki.org/wiki/Manual:Maxlag_parameter.
  - TextExtracts: https://www.mediawiki.org/wiki/Extension:TextExtracts (`exintro`, `explaintext`, `exchars`; `exlimit` màxim 20). Text sota CC BY-SA 4.0, amb enllaç a l'article.
  - Commons `imageinfo`: https://www.mediawiki.org/wiki/API:Imageinfo (`iiurlwidth`, `extmetadata` amb `Artist`, `LicenseShortName`, `LicenseUrl`).
  - Nominatim: política https://operations.osmfoundation.org/policies/nominatim/ (màxim 1 petició per segon, User-Agent identificatiu, resultats en memòria cau, res d'ús massiu) i `reverse` https://nominatim.org/release-docs/latest/api/Reverse/ (`format=jsonv2`, `zoom`, `layer`, `accept-language`). Per complir-la: només activitats sense població d'OSM ni de Wikidata, com a màxim 30 per lot, 1,1 s entre crides, memòria cau d'un any i quota pròpia.


### Després de 0.11.0 — Refer totes les propostes des del panell (0.12.0)

- **Botó al panell** (inici d'Administració, `POST /admin/propostes/refer`, només superadmin, a `audit_log`): programa per a la nit el refet de les propostes vigents de **totes les famílies actives** (decisió de l'usuari). Es pot aturar (`POST /admin/propostes/refer/atura`); les execucions ja començades acaben.
- **Què es refà:** els períodes futurs que ja tenien propostes tornen a passar pel motor actual (les propostes noves se substitueixen, com sempre). Les **guardades** i les de «Genial, ho farem!» es **recalculen al seu període** amb la mateixa destinació i tema, com en «moure» (decisió de l'usuari): conserven l'id, l'estat, els vots, les comparticions i la vigilància de preu (que es rebasa al preu nou). El pla dia a dia es torna a redactar quan s'obre la proposta. Les descartades i les de dates passades no es toquen.
- **De nit** (decisió de l'usuari: franja amb límit): la tasca `proposals-refresh` comença a la 01:05 i la feina `proposals.refresh` es torna a encuar cada 5 minuts fins a les 06:00, amb com a molt 2 execucions alhora i 20 per nit. S'atura si el pressupost de Claude del mes s'esgota (per no omplir les propostes de preus estimats) i continua la nit següent. Configurable amb `ENGINE_REFRESH_START_HOUR`, `ENGINE_REFRESH_END_HOUR`, `ENGINE_REFRESH_PER_NIGHT` i `ENGINE_REFRESH_PARALLEL` (valors per defecte al codi).
- **Estat:** a `settings` (`proposals.refresh`): data de la petició, comptadors, ids de propostes ja intentades i execucions en curs; cap dada personal. Un període compta com a refet si té una execució posterior a la petició; una guardada, si la seva execució és posterior. El panell només mostra comptadors (fets i pendents per tipus, execucions de la nit i el motiu d'aturada).
- **OTA:** sense migració ni passos manuals; claus noves opcionals de `.env`.

### Després de 0.12.0 — On dinar i on sopar al pla dia a dia (0.13.0)

- **Causa:** el servidor d'Overpass per defecte (overpass.private.coffee) respon des del desembre del 2026 amb un error intern (HTTP 200 amb una pàgina HTML) i l'únic servidor de recanvi configurat era el mateix. Per això el pla no rebia cap restaurant. Les consultes fallides no es desen a la memòria cau.
- **Servidor de recanvi:** s'hi afegeix sempre `https://ovp.dresel.systems/api/interpreter` (constant `OverpassPlacesProvider::BUILTIN_FALLBACKS`), encara que el `.env` tingui un `OVERPASS_FALLBACK_URLS` antic. És una instància europea gratuïta per a aplicacions, sense clau, amb un màxim de 4 consultes simultànies per IP i User-Agent identificatiu. Condicions consultades el 21-12-2026 a https://wiki.openstreetmap.org/wiki/Overpass_API. Les respostes amb `remark` d'error (consulta interrompuda) també fan saltar al servidor següent.
- **On menjar el tria el servidor, no Claude** (decisió de l'usuari): Claude ja no rep restaurants i redacta les franges del dia. `MealPicker` hi afegeix 2 opcions per dinar, a prop de les parades del matí, i 2 per sopar, a prop de l'última parada del dia. Primer surten els restaurants, després les cafeteries, sense repetir el dinar al sopar. Si n'hi ha pocs, el radi s'amplia (1,2 km, 3 km i 8 km). Les consultes passen per la memòria cau compartida de 30 dies, amb el punt arrodonit (~100 m). No es crida Claude de més.
- **Plans ja redactats** (decisió de l'usuari): en obrir un pla amb dies sense on menjar, s'encua la feina `engine.meals`, com a molt una vegada al dia per proposta. Aquesta feina els busca sense tornar a cridar Claude. Mentrestant, el pla diu que s'estan buscant. Si OpenStreetMap no en té cap a prop, es diu i es mostra «Busca restaurants a prop», que obre el mapa d'OpenStreetMap a la zona del dia. Si el proveïdor no respon, el dia no es marca com a cercat i es torna a provar l'endemà.
- **OTA:** sense migració ni passos manuals. Els dies desen `lunch`, `dinner`, `meal_anchors` i `meals_checked_on` dins de `proposal_items.data`.

### Després de 0.13.0 — Webapp instal·lable a mòbils i tauletes (0.14.0)

- **Manifest** (`/app/manifest?lang=ca|es`, generat al servidor en l'idioma de l'usuari: el navegador el demana sense galetes). Conté el nom «Viatges», `display: standalone`, el color `#F7F8F9` i les dreceres Inici, Calendari i Activitats.
- **Icona** (decisió de l'usuari): la brúixola de Tabler en blanc sobre el blau dels botons `#0078AD`. Variants: 192 i 512 px, maskable de 512 px amb zona segura, `apple-touch-icon` de 180 px i favicon en SVG i en PNG de 32 px, a `public/assets/app/`. Es versionen i es tornen a generar amb `php bin/build-app-icons.php`, que les dibuixa amb Chromium (Node + Playwright) només a la màquina de desenvolupament.
- **Service worker** (`public/sw.js`, estàtic, registrat com a `/sw.js?v=VERSIÓ`). Només desa al dispositiu els fitxers de `/assets/` i la pàgina «sense connexió» (`/app/sense-connexio`), en català i en castellà, sense cap dada de família (decisió de l'usuari). Les pàgines sempre es demanen al servidor. Sense xarxa es mostra la pàgina «sense connexió» en l'idioma de l'últim usuari. A cada versió es crea una memòria nova i s'esborra l'anterior, de manera que les actualitzacions per OTA arriben soles.
- **Instal·lar** (decisió de l'usuari):
  - Android, Chrome i Edge: botó «Instal·la l'app» a la capçalera i al menú mòbil, només quan el navegador ho permet.
  - iPhone i iPad: Safari no permet cap botó, per això a l'inici surt una targeta tancable amb els passos (Compartir → «Afegeix a la pantalla d'inici»). La tria de tancar-la es desa a `localStorage` i no torna a sortir.
- **Seguretat:** la CSP continua sense `unsafe-inline` i declara `manifest-src 'self'` i `worker-src 'self'`. Cal HTTPS (el service worker no funciona sense).
- **OTA:** sense migració, sense claus noves de `.env` i sense passos manuals.

### Després de 0.14.0 — Viatges i escapades per Europa i segons l'època de l'any (0.15.0)

Problema: les escapades tenen com a molt 3 h de trajecte porta a porta, i l'avió suma 2 h 30 d'aeroport. Així, cap ciutat europea no hi cabia. En els viatges, el pre-filtre premia els trajectes curts i les destinacions de fora quedaven darrere.

- **Àmbit d'escapades «Europa amb vol directe»** (decisió de l'usuari), nou al catàleg `getaway_scope` (`europe_flights`):
  - Activat per defecte. La migració `017_seasons_europe.sql` l'afegeix a les famílies existents, i cada família el pot treure a les preferències.
  - Claude proposa ciutats i entorns europeus amb vol directe habitual des dels aeroports de la família. Per a aquestes, `airport_iata` és obligatori.
  - El motor compta **només el temps de vol** (distància ÷ 700 km/h + 30 min), fins a `engine.europe.getaway_flight_max_minutes` (150 min, `ENGINE_EUROPE_GETAWAY_FLIGHT_MINUTES`).
  - La resta de destinacions de l'escapada segueixen amb el temps porta a porta de les preferències.
- **Barreja garantida** (decisió de l'usuari):
  - La descoberta rep `europe` (`wanted`, `min_candidates`, `flight_max_minutes`; vegeu `EngineProfile::europe`). Si hi ha avió o tren en un viatge, o l'àmbit europeu en una escapada, com a mínim un terç de les candidates han de ser de fora d'Espanya i d'Andorra.
  - Al pre-filtre, `Engine::pickPriced` reserva el 40 % de les places valorades amb preus (`engine.europe.reserved_share`) per a les millors candidates de fora que hi encaixin, i treu les últimes de casa.
  - Si no n'hi ha cap de fora que passi el filtre, no es força res.
- **Època de l'any** (decisió de l'usuari: destinacions segons la temporada, i plans i consells de temporada):
  - La descoberta rep l'estació (`season`, a `Season::name`). Ha de triar llocs que valguin la pena en aquelles dates i evitar els que perden el sentit en aquella època.
  - Cada candidata porta un «Per què ara» (`why_now` / `why_now_es`, columnes noves de `proposals`), que es veu a la targeta, amb la icona de l'estació, i al detall.
  - El pla dia a dia rep l'estació i les hores de llum (`daylight`: sortida i posta del sol el primer dia), calculades al servidor amb `date_sun_info`.
  - Claude ha d'ordenar interior i exterior segons l'època i no posar parades d'exterior després de la posta del sol.
  - Ha d'incloure com a mínim dos consells de temporada: roba, llum i tradicions habituals d'aquell mes. Sense dates exactes, horaris ni preus.
- **Refer totes les propostes treu les de fora de temporada** (petició de l'usuari, decisions validades):
  - Abans de refer un període o una guardada, Claude Haiku (tasca `season_check`, esquema `resources/schemas/season_check.json`) decideix si la proposta encara té sentit en l'època del viatge. Només rep la destinació, el país, el tipus, el tema, el mes, l'estació i les nits, mai cap dada de la família. En cas de dubte, «de temporada».
  - Les **noves** i les **guardades** fora de temporada s'**esborren** (amb els vots, les comparticions i la vigilància de preu, per cascada) i queda escrit a `audit_log` (`proposal.out_of_season_deleted`). Les de **«Genial, ho farem!»** es mantenen sempre.
  - Si Claude no respon o s'esgota el pressupost, la proposta es manté. Les que s'esborren no gasten execucions del motor de la nit.
  - El panell mostra quantes se n'han esborrat.
- **No inclòs:** treure automàticament activitats de fora de temporada dins d'un pla. L'usuari no ho ha triat; es pot afegir més endavant.
- **Icones noves** (Tabler, MIT): `snowflake`, `flower`, `leaf`.
- **OTA:** una migració nova, una clau opcional de `.env` amb valor per defecte, i sense passos manuals. Les propostes que ja existeixen no tenen «Per què ara» fins que es refan (botó del panell, 0.12.0).

### Després de 0.15.0 — Motiu de descartar, fotos i mòbil (0.16.0)

- **Motiu de descartar.** El botó «Descarta» (targetes i detall) obre una finestra modal (`components/discard-dialog.php`, `<dialog>` natiu amb el component Alpine `modal`) per triar el motiu, desat a `proposals.discard_reason` (migració `018_discard_reason.sql`):
  - **Ja hi hem estat** (`been`): no es torna a proposar mai, en cap període ni amb cap tema (entra a `committedKeys()` com els viatges fets).
  - **No ens agrada** (`dislike`): no es torna a proposar (historial `avoid` de la descoberta i `discarded_keys`). Les descartades d'abans, sense motiu, es tracten igual.
  - **Per més endavant** (`later`): queda fora de l'historial; no es torna a proposar per a les mateixes dates (`laterKeysForWindow()` s'afegeix a `discarded_keys` de la finestra), però sí en altres períodes.
  - Sense motiu vàlid no es descarta res (avís «Trieu per què la descarteu.»). En recuperar-la, el motiu s'esborra. L'aïllament es comprova abans de validar el motiu (404 per a propostes d'una altra família).
- **Sense pastilla «Preu estimat».** Les targetes ja no mostren la pastilla; el preu continua marcat com a estimat amb l'etiqueta «Total estimat».
- **Fotos clicables.** A les targetes de proposta, escapada, guardades, compartides i activitats, tota la foto porta al detall (enllaç superposat `.photo-link`, fora del teclat i dels lectors de pantalla perquè duplica el títol; el crèdit queda a sobre).
- **Crèdit de les fotos plegat.** Vegeu §5 bis.
- **Mòbil.** El text dels botons ja no es parteix (`whitespace-nowrap` al `btn`) i els botons del detall passen a la línia següent quan no hi caben. S'ha revisat a 375 px que cap pàgina tingui desbordament horitzontal.

### Després de 0.16.0 — Fotos sense crèdit visible (0.16.1)

- El crèdit de les fotos (icona de càmera de 0.16.0) s'amaga per defecte a totes les pàgines: la plataforma és privada de la família. Nova clau `APP_PHOTO_CREDITS` (per defecte `false`, documentada a `.env.example`) per tornar-lo a mostrar sense actualitzar el programari. Test `tests/Unit/PhotoCreditTest.php`.

### Després de 0.16.1 — Llista de vols i d'allotjaments a la proposta (0.17.0)

- **Vols** (secció «Vols» de la pàgina de la proposta, `proposals/_flights.php`): fins a 10 ofertes de Google Flights (SerpApi) ordenades per preu, amb companyia, horaris de l'anada, durada, escales i números de vol, i enllaç «Mira-ho a Google Flights». El preu és d'anada i tornada per a tota la família. Es desa a `proposals.flights` (JSON; migració `019_proposal_flights.sql`):
  - Propostes en avió: la llista ve de la mateixa cerca que ja feia el motor (cap crida nova).
  - Resta de propostes amb aeroport a la destinació (i aeroports de sortida a les preferències): botó **«Busca vols»** (`POST /propostes/{id}/vols`). Només gasta quota de SerpApi quan la família el prem (decisió de l'usuari, 28-12-2026); «Torna a buscar» actualitza la llista. Si s'esgota la quota, avís i enllaç directe a Google Flights.
  - En moure una proposta a unes altres dates, la llista es renova (o s'esborra si no és en avió).
- **Allotjament**: fins a 10 opcions per proposta (`engine.lodging_options`; abans 3), de la mateixa cerca d'hotels. Se'n veuen 3 (i la recomanada) i la resta darrere de «Mostra'n :n més». La vigilància de preus continua fent una sola cerca per proposta.
- Tests: `EngineTest` (llista desada sense cerques noves, botó que només cerca quan es prem) i `EngineIsolationTest` (404 per a una altra família).

### Després de 0.17.0 — «Busca vols» amb resposta visible (0.17.1)

- En prémer «Busca vols» sense resultats (cap vol, quota esgotada o SerpApi sense resposta), l'avís sortia a dalt de la pàgina i la redirecció a `#vols` el deixava fora de la vista: semblava que el botó no feia res. Ara el motiu es desa a `proposals.flights` (`last_error`: `empty`, `quota` o `provider_error`, i `last_attempt_at`) i es mostra dins la secció «Vols», amb l'enllaç a Google Flights i el botó «Torna a provar». Una fallada no esborra una llista trobada abans.
- Mentre SerpApi respon, el botó es desactiva i diu «Buscant vols…» (component Alpine `busySubmit`).
- Si continua sense trobar vols a producció, cal revisar a Administració → Consum els errors de SerpApi (clau, quota o resposta del proveïdor).

### Després de 0.17.1 — Reserves d'hotels i vols amb Nuitee (0.18.0)

Decisions de l'usuari (29-12-2026): la plataforma reserva hotels i vols a través de Nuitee (LiteAPI); tots els pagaments es fan amb el formulari de pagament de Nuitee; és d'ús personal i no comercial (sense marge); les reserves queden al compte de la família i a l'historial; qualsevol membre de la família pot reservar i cancel·lar; les dades de viatge dels passatgers es desen xifrades a la fitxa de cada viatger; Nuitee substitueix SerpApi com a font de vols i d'hotels (SerpApi queda disponible amb `PROVIDER_FLIGHTS=serpapi` / `PROVIDER_HOTELS=serpapi`); hotels i vols en una sola versió.

Documentació consultada el 29-12-2026:
- https://docs.nuitee.com/reference/overview, https://docs.nuitee.com/docs/llms.txt
- Hotels: https://docs.nuitee.com/reference/post_hotels-rates, https://docs.nuitee.com/reference/post_rates-prebook, https://docs.nuitee.com/reference/post_rates-book, https://docs.nuitee.com/reference/put_bookings-bookingid, https://docs.nuitee.com/reference/get_bookings-bookingid
- Vols: https://docs.nuitee.com/docs/getting-access-to-flights, https://docs.nuitee.com/reference/post_flights-rates, https://docs.nuitee.com/reference/post_flights-verify, https://docs.nuitee.com/reference/post_flights-prebooks, https://docs.nuitee.com/reference/post_flights-bookings, https://docs.nuitee.com/docs/flight-cancellations-refunds
- Pagament: https://docs.nuitee.com/docs/implementing-payment, https://docs.nuitee.com/docs/user-payment
- Preus i límits: https://docs.nuitee.com/reference/api-pricing-usage-costs, https://docs.nuitee.com/reference/rate-limiting, https://docs.nuitee.com/docs/getting-a-sandbox-key, https://docs.nuitee.com/docs/regulatory-compliance

Punts clau de la documentació:
- Cerca, prebook i reserva d'hotels gratuïts mentre hi hagi com a màxim 5.000 cerques per reserva; vols, 1.500 (per sobre, 0,005 € per cerca) i comissió d'emissió de l'1 % (mínim 2 €, màxim 10 €). Claus de proves (`sand_…`): 5 peticions per segon.
- Flux: cerca → prebook (`usePaymentSdk: true`, torna `transactionId` i `secretKey`) → formulari de pagament de Nuitee (`https://payment-wrapper.liteapi.travel/dist/liteAPIPayment.js`, `publicKey` `sandbox` o `live`, que carrega Stripe de `js.stripe.com`) → `returnUrl` → book amb `payment.method = TRANSACTION_ID`. Nuitee cobra (és el comerç registrat) i nosaltres hem d'enviar la confirmació.
- Hotels: titular (`holder`: nom, cognom, correu, telèfon) i un hoste per habitació. Vols: contacte i passatgers (tipus, nom, cognom, data de naixement, sexe M|F, nacionalitat i, si la companyia ho demana, document) al prebook; els requisits de document els diu `/flights/verify` (`bookingRequirements`).
- Les ofertes caduquen: abans de reservar es torna a consultar l'hotel (o es verifica el vol) i es mostra el preu final.
- Vols a producció: Nuitee els ha d'activar al compte (Flights → Introduction al tauler) un cop el compte és de producció. A les proves, les dades de vols són limitades.
- No confirmat a la documentació: dominis de marcs i connexions de Stripe per a la CSP (s'han deduït del codi del formulari: `payment-wrapper.liteapi.travel` i `js.stripe.com`, i dels requisits públics de Stripe: `api.stripe.com`, `hooks.stripe.com`, `*.js.stripe.com`); durada d'un prebook; escriptura exacta dels estats (`CANCELED`/`CANCELLED`, tractats igual).

Disseny:
- Migració `020_bookings.sql`: taula `bookings` (de família) i `travelers.travel_doc` (JSON xifrat amb `SecretBox`, propòsit `travel-doc`).
- Proveïdors: `NuiteeFlightProvider` (vols, `FlightProvider`), `LiteApiHotelProvider` (hotels, `HotelProvider`, amb `hotel_id`) i `Booking\BookingProvider` (`MockBookingProvider` i `NuiteeBookingProvider`), seleccionat amb `PROVIDER_BOOKING=mock|real`. Les crides de reserva no es reintenten soles (evita reserves duplicades) i es registren a `api_usage` amb el propòsit `booking`.
- `App\Services\Booking\BookingService`: prepara la reserva (torna a consultar l'oferta i fa el prebook), la desa com a `pending_payment`, la confirma en tornar del pagament i la cancel·la. Cada pas va al registre d'auditoria.
- Rutes (qualsevol membre de la família activa; 404 per a una altra família): `/reserves` (historial: properes i passades), `/reserves/{id}`, `/reserves/{id}/pagament`, `/reserves/{id}/confirma` (GET: tornada de Nuitee; POST: botó del pagament simulat), `/reserves/{id}/cancela` (GET condicions, POST cancel·la), `POST /reserves/{id}/anula` (reserva sense pagar). Des de la proposta: `/propostes/{id}/hotels` (hotels de Nuitee a la destinació), `/propostes/{id}/hotels/{hotel}` (habitacions amb el preu d'ara i titular) i `/propostes/{id}/vols/{n}/reserva` (`n` comptant des d'1; passatgers i contacte). Només per a viatges que encara no han començat.
- Les ofertes triades es desen a la sessió entre la pàgina i l'enviament (el navegador només envia l'identificador i es comprova). La confirmació reclama la reserva de manera atòmica (`pending_payment` → `processing`) perquè una doble tornada no reservi dues vegades. Les dades del titular es desen xifrades fins a la confirmació i s'esborren després; les reserves sense pagar de més de 2 dies passen a «anul·lada».
- La pàgina de pagament té una CSP pròpia que només hi afegeix els dominis de Nuitee i Stripe, i `Permissions-Policy: payment` per a Apple Pay i Google Pay; la resta de pàgines mantenen la CSP estricta. El formulari s'inicia des de `public/assets/js/payment.js` (sense scripts en línia).
- En mode simulat (`mock`) el pagament és un botó «Simula el pagament»: tot el flux es pot provar sense claus. En mode real, la confirmació només arriba per la tornada de Nuitee (GET); si Stripe torna `redirect_status=failed`, la reserva queda pendent per tornar-ho a provar.
- Les dades de viatge es poden omplir a la fitxa del viatger (family_admin, opcional) o en reservar el vol (qualsevol membre); en tots dos casos es desen xifrades. L'exportació RGPD les inclou desxifrades i sense els secrets de pagament.
- Correcció de passada: a la capçalera, la icona de «Guardats» (i ara la de «Reserves») es veia també al mòbil perquè `hidden` i `inline-flex` anaven juntes; ara són només d'escriptori i al mòbil són al menú.
- Pendent de verificar amb una clau real (`sand_…`): la forma exacta de les respostes de `/flights/rates`, `/flights/verify` i de les cancel·lacions de vols, i els dominis de la CSP del formulari de pagament.

### Després de 0.18.0 — Cerca de vols amb Nuitee (0.18.1)

Problema reportat per l'usuari (29-12-2026): amb Nuitee activat, «Busca vols» no trobava cap vol i el text de la secció encara deia que es buscaven a Google Flights.

- Documentació tornada a consultar el 29-12-2026: https://docs.nuitee.com/reference/post_flights-rates i https://docs.nuitee.com/docs/search-flights-rates.md. En una cerca d'anada i tornada, cada cama porta `direction` (`OUTBOUND` / `INBOUND`); sense, el proveïdor la tracta com una anada. Ara s'envia, juntament amb `country: ES` (punt de venda) i l'ordre per preu. Una cerca sense resultats torna HTTP 200 amb `journeys` buit (també per dates fora de la finestra d'11 mesos o errors del proveïdor).
- Una cerca sense vols (o sense hotels) ja no es desa a la memòria cau compartida: abans quedava 24 h i «Torna a provar» tornava el buit sense preguntar al proveïdor. Les llistes buides desades abans es tracten com a caducades.
- Quan Nuitee no torna cap vol, el registre `providers` anota la ruta, les dates i quants viatges ha tornat la resposta (sense dades personals), per poder-ho diagnosticar.
- Text de la secció «Vols» sense referència a Google Flights (l'enllaç «Mira-ho a Google Flights» es manté com a alternativa).
- Pendent: amb la clau de proves, les dades de vols de Nuitee són limitades i poden no tenir rutes per a totes les dates.

### Després de 0.18.1 — Qui hi va, fitxa d'hotel, logotips i pla plegable (0.19.0)

Petició de l'usuari (30-12-2026). Decisions:

- **Qui hi va per proposta.** Cada proposta té `proposals.traveler_ids` (migració 021; `NULL` = tota la família). Qualsevol membre ho pot canviar mentre el viatge no ha passat ni s'ha descartat; cal com a mínim un adult. Resposta de l'usuari: afecta **les cerques i les reserves** (vols, hotels per reservar, vigilància de preu, passatgers i hostes). En canviar-ho, la llista de vols es buida i la vigilància pren referència nova a la propera consulta. El pressupost de l'IA **no** es recalcula (es diu a la pantalla).
- **Menors de 14 anys sense document.** Si viatgen amb adults a la mateixa reserva, el document i la caducitat són opcionals (`TravelDocuments::DOCUMENT_AGE`, edat a la data de sortida). A Nuitee el document és opcional al prebook (`documentType` `passport` | `id`), i si està en blanc no s'envia.
- **Logotips de companyies.** Surten de `carrier.marketingLogo` de cada segment de Nuitee. Si no n'hi ha, es mostra el codi IATA en una insígnia.
- **Fitxa d'hotel.** `GET /data/hotel` de LiteAPI dona descripció, fotos, ubicació, serveis, horaris i habitacions amb serveis i fotos. Es desa a la memòria cau compartida 30 dies (`hotel_details`). Les tarifes es demanen amb `roomMapping: true` per enllaçar cada oferta amb la seva habitació (`mappedRoomId`); si no ve, s'enllaça pel nom. Si la fitxa falla, les habitacions es poden reservar igualment.
- **Imatges dels proveïdors.** Les fotos d'hotel i els logotips es carreguen directament dels servidors de Nuitee/LiteAPI, només en https i només des dels servidors permesos a `LITEAPI_IMAGE_HOSTS` (valor per defecte al codi). Es carreguen amb `referrerpolicy="no-referrer"` i els mateixos servidors s'afegeixen a `img-src` de la CSP. No es descarreguen al servidor (cost mínim).
- **Pla dia a dia plegable**, plegat per defecte (`<details>`, sense JavaScript).
- **Extres del vol (seients, maletes i altres serveis).** Petició de l'usuari: «cal poder seleccionar les opcions igual que quan es reserva a la web de l'aerolínia». Nuitee les dona al prebook (`servicesAttachable`: grups `seat`, `baggage` i altres segons la companyia, per tram i tipus de passatger). S'hi afegeixen amb `POST /flights/prebooks/{prebookId}/services` (`selectedServices`: `passengerIndex`, `serviceId`, `quantity`), que substitueix tota la selecció i torna una transacció nova amb el total; el pagament es fa amb aquesta. Flux: passatgers → **pantalla d'extres** (`/reserves/{id}/extres`, opcional, amb el plànol de seients) → pagament (on es poden tornar a canviar). Els nadons no tenen seient. Dues persones no poden triar el mateix seient. El catàleg d'extres es desa a la reserva només fins que es paga o s'anul·la; després només hi queden els extres triats. També es mostra l'equipatge inclòs a la tarifa (`baggage.included` de la cerca). Documentació consultada el 30-12-2026: https://docs.nuitee.com/reference/post_flights-prebooks-prebookid-services, https://docs.nuitee.com/reference/post_flights-prebooks i https://docs.nuitee.com/docs/flight-seat-map-implementation-guide (les rutes del guia són antigues; valen les de la referència). No consta quines companyies ofereixen extres al sandbox: si no n'hi ha cap, es va directament al pagament.
- **Grup de la cerca de vols**: sempre els viatgers d'ara (els triats o tota la família), no el grup desat quan es va fer el pla. Abans, si la família canviava després de fer el pla, la reserva fallava amb «no coincideixen amb el grup de la cerca».
- **Detall del vol (0.19.1).** Petició de l'usuari: les targetes de vols no feien res en clicar-hi. Ara tota la targeta porta a `/propostes/{id}/vols/{n}`: trams d'anada i tornada amb horaris, número de vol, durada, escales amb el temps d'espera, equipatge inclòs, tarifa i cancel·lació, i el botó «Reserva aquest vol». Fa servir l'oferta desada de la cerca (no crida Nuitee); el preu es torna a comprovar en reservar. El botó «Reserva» de la targeta continua anant directament a la reserva.
- **Extres del vol amb Nuitee real (0.19.2).** L'usuari no veia el pas de seients i maletes a producció. La pantalla d'extres només surt si el prebook porta serveis, i fins ara es descartaven els seients sense `metadata.seat` (el guia de Nuitee diu que llavors cal llegir la fila i la lletra del nom, «Seat 12C») i les categories amb un altre nom («SEATS», «checked_bag»…). Ara s'accepten totes dues coses i també `booking.servicesAttachable`. Si la companyia no ofereix cap extra, la pàgina de pagament ho diu en lloc de saltar el pas en silenci. Cada prebook deixa al registre `storage/logs/providers-AAAA-MM-DD.log` un resum sense dades personals (grups i nombre de serveis de cada categoria) per veure què ofereix cada companyia. Documentació consultada el 31-12-2026: https://docs.nuitee.com/reference/post_flights-prebooks i https://docs.nuitee.com/docs/flight-seat-map-implementation-guide.
- **Vols caducats, modal d'espera i toasts (0.20.0).** Peticions de l'usuari: «quan els vols o els preus dels vols hagin caducat… cal que el sistema cerqui nous vols en prémer "Cercar vols". Ara no fa res», «quan el sistema estigui fent una acció o una cerca, mostra un avís en un modal "Hi estic treballant..." amb uns punts saltarins» i «que els avisos es mostrin com un toast… centrat a la zona superior».
  - Causa dels vols: la memòria cau de vols dura 24 h, però les ofertes de Nuitee caduquen abans; tornar a buscar tornava la mateixa llista caducada. Ara una resposta desada amb alguna oferta caducada o que caduca d'aquí a menys de 5 minuts no compta com a fresca (`TravelData::offersExpired`) i es torna a preguntar al proveïdor. La secció «Vols» avisa que els preus han caducat i el botó «Busca vols de nou» passa a ser el principal; el detall del vol també el té.
  - Modal «Hi estic treballant…» a tot el sistema (`public/assets/js/ui.js`, `partials/busy.php`): en enviar qualsevol formulari (al cap de 150 ms) i en obrir un enllaç intern que triga (al cap de 450 ms, perquè les pàgines ràpides no facin pampallugues). Esc l'amaga; els formularis de descàrrega porten `data-no-busy`.
  - Avisos del servidor com a toast a dalt i al centre, que s'amaguen sols al cap de 6,5 s (s'aturen amb el ratolí o el focus a sobre) i es poden tancar amb un botó.
- Documentació consultada el 30-12-2026: https://docs.nuitee.com/reference/getHotelDetails (fitxa d'hotel), https://docs.nuitee.com/reference/post_hotels-rates (`roomMapping`), https://docs.nuitee.com/reference/flights-overview i el prebook de vols (passatgers i `carrier.marketingLogo`).

## 13. Decisions preses

Validades per l'usuari el 20-12-2026 («d'acord amb les propostes»):

1. **Captures del disseny**: pendents d'afegir a `docs/disseny/`. Fins llavors, el tema es basa en els valors del §9 de requisits. A F5 (20-12-2026) l'usuari decideix continuar sense captures: la interfície principal segueix l'estil de soportic.es ja definit (guia d'estil) i les descripcions del prompt, i s'ajustarà quan arribin les captures.
2. **Client de Claude**: SDK oficial d'Anthropic per a PHP (`anthropic-ai/sdk` + `guzzlehttp/guzzle`). S'afegirà a F3, no abans.
3. **Desplegament**: el CSS compilat, les fonts, Alpine i el sprite d'icones es **versionen**; `vendor/` no. L'OTA executa `composer install --no-dev` al servidor quan canvia `composer.lock`.
4. **Mode fosc**: variables derivades per nosaltres amb contrast AA verificat (`resources/css/app.css`).
5. **Quota de SerpApi**: 50 cerques/mes de reserva per a alertes; límit per defecte de 40/mes per família; tot configurable.
6. **Claus d'API**: `.env` per defecte; sobreescriptura opcional des del panell, desada a `settings` xifrada amb `APP_KEY` (libsodium). Implementada després de F8 (**Administració → Configuració**), juntament amb el mode simulat/real de cada servei i el servidor SMTP; desar demana la contrasenya del superadmin i els secrets mai es tornen a mostrar.
7. **Fixar foto**: la fixa el family_admin **per a la seva família** (taula `family_photo_pins`); el superadmin pot fixar la foto global per defecte.
8. **Festius**: taula editable `holidays` amb els festius de Catalunya per any i festius locals opcionals per família.
9. **Permisos**: el calendari i la generació de propostes, qualsevol adult membre; les preferències i els membres, només el family_admin.
10. **OTA**: per **tags `vX.Y.Z`** de la branca principal, amb *deploy key* de només lectura si el repositori és privat.
11. **Correus**: en l'idioma de l'usuari destinatari (català o castellà, decisió 16); remitent configurable a `.env` (`MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`).

12. **Overpass** (validada el 20-12-2026, opció a): Viatges es considera ús no comercial (sense ingressos) i fa servir la instància principal (`https://overpass-api.de/api/interpreter`) amb un ritme molt baix i memòria cau de 30 dies. Si la política o l'ús canvien, n'hi ha prou de canviar `OVERPASS_URL`. *Actualització:* vegeu la nota d'Overpass al §12 (Private.coffee per defecte) i la secció de 0.13.0 (servidor de recanvi dresel.systems).

14. **Destinatari d'una compartició** (validada el 20-12-2026): desplegable amb les famílies actives (nom visible en compartir, `share_display_name`, o el nom si no n'hi ha), més l'opció «Totes les famílies».
15. **Dates d'un clon** (validada el 20-12-2026): la família que clona tria una finestra pròpia del calendari (primer les de durada semblant) i es recalculen transport, allotjament i activitats amb les seves dades.
16. **Idiomes** (decidida per l'usuari el 20-12-2026, durant F7): la plataforma és bilingüe **català / castellà**. Cada usuari tria l'idioma amb un selector a la capçalera (també abans d'iniciar sessió) i es desa al seu perfil; tota la interfície, els avisos, els missatges de validació, les pàgines d'error i els correus es mostren en l'idioma de l'usuari. Claude redacta els seus textos (per què encaixa, resums dels dies, consells) **en tots dos idiomes** dins la mateixa sortida JSON, i cada usuari veu la versió del seu idioma (gairebé el doble de tokens de sortida en la redacció, acceptat). Es fa com a fase pròpia (**F7 bis**) **després de validar la F7**; mentrestant la F7 es lliura en català. Els comentaris del codi, els commits i la documentació continuen en català.

17. **Còpies de seguretat** (validada el 20-12-2026): diàries, només la BD, conservades 14 dies.
18. **Esborrat RGPD** (validada el 20-12-2026): immediat, sense període de gràcia; els comptes que es queden sense cap família s'esborren també.

19. **Comentaris en comparticions amb totes les famílies** (validada el 20-12-2026): converses privades entre la propietària i cada família, no un fil comú.

Preguntes obertes:

13. **Unsplash**: nom de l'aplicació registrada per al `utm_source` (`UNSPLASH_APP_NAME`, per defecte `viatges_soportic`).

## 14. Requisit transversal: actualitzable per OTA des del primer dia

Totes les fases han de mantenir el sistema actualitzable amb l'OTA. Per això:

- **Res de passos manuals en una actualització.** Tot canvi d'esquema va en una migració; tot canvi de dades de referència (festius, peatges, quotes per defecte) també. Els assets compilats es versionen.
- **Migracions només cap endavant** i idempotents en la mesura del possible (`CREATE TABLE IF NOT EXISTS`, comprovacions abans d'`ALTER`). El rollback es fa restaurant la còpia de la BD, que **esborra totes les taules** abans d'importar (així s'eliminen també les taules creades per una migració fallida).
- **`.env`**: les claus noves sempre tenen valor per defecte al codi. `bin/health.php` avisa de les claus de `.env.example` que falten al `.env`, però no fa fallar l'actualització si tenen valor per defecte.
- **`storage/` i `.env` mai els toca git** (ignorats), de manera que un `checkout` no els altera.
- **L'OTA s'actualitza a si mateixa amb seguretat**: després del `checkout`, les migracions i el *health check* s'executen en **processos nous** (`php bin/migrate.php`, `php bin/health.php`) amb el codi nou; el procés OTA només coordina.
- **Bloqueig** (`storage/ota.lock`) per evitar dues actualitzacions alhora; el worker no agafa feines mentre hi ha manteniment.
- **OPcache**: en acabar, l'OTA deixa `storage/opcache-reset.flag`; la primera petició web en fa `opcache_reset()`.
- El fitxer `VERSION` i el tag han de coincidir; el *health check* ho comprova.
- `composer.json` permet el plugin `php-http/discovery` (`config.allow-plugins`, 0.4.1): sense això, `composer install` al servidor el preguntava i desava la resposta a `composer.json`, i l'OTA es negava a actualitzar per canvis locals.
- Dependències (0.3.3, 20-12-2026): el *health check* compara els paquets de producció de `composer.lock` amb `vendor/composer/installed.json` i avisa dels que falten; l'OTA executa `composer install` si ha canviat el lock **o** si en falta algun. Motiu: un servidor amb un `vendor/` incomplet des de la instal·lació inicial no tenia el SDK de Claude i cap actualització ho corregia.
- Els tags i les releases els crea sol el workflow `.github/workflows/release.yml` en fusionar a `main` un `VERSION` nou (afegit el 20-12-2026, a petició de l'usuari): no cal cap pas manual a GitHub.
- **Calendari**: l'OTA per línia d'ordres (`bin/ota.php`) es lliura ja a **F0** (amb tests de l'actualització correcta i del rollback); el botó al panell de superadmin arriba a **F1**; a F8 només s'hi afegeix la revisió final.

Flux d'una actualització (`php bin/ota.php --ref=vX.Y.Z`):

1. comprova el bloqueig, que l'arbre de treball sigui net i que el tag existeixi (`git fetch --tags`);
2. activa el mode manteniment;
3. fa la còpia de la BD (`mysqldump`, credencials en un fitxer temporal `0600`, mai a la línia d'ordres);
4. desa la referència actual i fa `git checkout` del tag;
5. `composer install --no-dev` si ha canviat `composer.lock`;
6. executa les migracions (procés nou);
7. *health check* (procés nou);
8. si qualsevol pas de 4–7 falla: `checkout` de la referència anterior, `composer install` si cal i restauració de la BD;
9. desactiva el mode manteniment i registra el resultat a `updates_log` i a `storage/logs/ota-*.log`.
