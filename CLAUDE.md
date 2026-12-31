# CLAUDE.md — Viatges (viatges.soportic.es)

Guia de treball per a Claude Code en aquest repositori. El pla detallat (arquitectura, esquema de dades, fases) és a [`PLAN.md`](PLAN.md). La font original dels requisits és el document de prompt del projecte; si aquest fitxer i `PLAN.md` el contradiuen, preval l'última decisió validada per l'usuari i cal actualitzar els dos fitxers.

## Què és

Plataforma web autoallotjada i **multifamília** que fa d'assessor de viatges per a famílies: proposa viatges, escapades low cost i activitats per a infants a partir del calendari de disponibilitat i les preferències de cada família. Des de 0.18.0 **es pot reservar hotels i vols des de la plataforma a través de Nuitee (LiteAPI)**: la plataforma no toca mai cap targeta, el pagament el fa la persona al formulari de pagament de Nuitee, que és qui cobra. Totes les reserves queden desades al compte de la família (historial). És una plataforma d'ús personal, no comercial: no hi afegim marge (`margin` 0). Requisit transversal: **cost mínim** (plans gratuïts, memòria cau compartida, crides sota demanda).

## Regles de treball (obligatòries)

1. **Fase per fase** (vegeu `PLAN.md` §12). Al final de cada fase: llista del que s'ha fet i de com provar-ho, execució dels tests, i **aturada fins a la validació** de l'usuari. No s'avança a la fase següent sense validació.
2. **Si una decisió no està clara, pregunta abans de suposar.** Les preguntes obertes es registren a `PLAN.md` §13.
3. **Connectors externs:** abans d'implementar-ne cap, consulta la **documentació vigent del proveïdor** (endpoints, límits, preus, condicions d'ús). Primer el **mock** amb dades realistes, després el real. Anota a `PLAN.md` la data i l'URL de la documentació consultada.
4. **Idioma:** la plataforma és **bilingüe català / castellà**. Cada usuari tria el seu idioma (selector a la capçalera, desat al perfil) i tota la interfície, els avisos, els errors i els correus es mostren en aquest idioma. Cap text visible pot quedar escrit directament a les vistes o als controladors: tot passa per `t()` amb el text català com a clau i la traducció castellana a `resources/lang/es/` (el test `tests/Unit/TranslationsTest.php` ho comprova). Els comentaris del codi, els missatges de commit i la documentació continuen en **català**; els identificadors de codi (classes, mètodes, taules, columnes), en anglès.
5. **Res de secrets al repositori.** Tot va a `.env` (hi ha un `.env.example` sense valors reals).
6. No es fa *scraping* de webs de reserves (Booking, Skyscanner, aerolínies…).
7. **El sistema s'ha de poder actualitzar sempre per OTA** (`PLAN.md` §14): cap pas manual en una actualització, tot canvi d'esquema o de dades de referència en una migració nova, assets compilats versionats, claus noves de `.env` amb valor per defecte al codi, i `VERSION` igual al tag. Qualsevol canvi que trenqui el test `tests/Integration/OtaTest.php` no es pot lliurar.

## Stack

- **PHP 8.2+**, MVC propi i lleuger (router, controladors, repositoris, vistes PHP). **Sense Laravel ni Symfony.**
- **Composer** només per al mínim: `vlucas/phpdotenv`, `phpmailer/phpmailer`, `phpunit/phpunit` (dev). Qualsevol altra dependència s'ha de **justificar** a `PLAN.md` i validar abans d'afegir-la.
- **MySQL 8**, InnoDB, `utf8mb4` / `utf8mb4_0900_ai_ci`. Migracions SQL numerades a `database/migrations/NNN_nom.sql`, registrades a la taula `migrations`. Les migracions **mai es modifiquen** un cop aplicades: se'n crea una de nova.
- **Tailwind CSS** compilat amb el **CLI standalone** (sense Node en producció) + **Alpine.js** servit localment. Pàgines renderitzades al servidor; res de SPA.
- **Cua de feines** a la taula `jobs` + worker PHP (`bin/worker.php`) cridat pel cron de CloudPanel cada minut. Sense Redis.
- **Correu** per SMTP configurable (`.env`).
- **IA:** API de Claude, models a `.env`: `CLAUDE_MODEL_FAST` (Haiku, volum), `CLAUDE_MODEL_MAIN` (Sonnet, redacció de plans), `CLAUDE_MODEL_DEEP` (Opus, opcional, rutes complexes).
- Zona horària `Europe/Madrid`; locales `ca_ES` (per defecte) i `es_ES`, segons l'idioma de l'usuari.

## Estructura de carpetes

```
app/
  Core/            Router, Request, Response, View, Session, Csrf, Auth, Db, Config, Migrator, Mailer, Logger, Validator
  Http/
    Controllers/   Auth/, Admin/, Family/, Planner/, Sharing/, Media/
    Middleware/    StartSession, VerifyCsrf, SecurityHeaders, CheckMaintenance, Authenticate,
                   RequireFamily (família activa), RequireFamilyAdmin, RequireSuperadmin
  Repositories/    FamilyScopedRepository (base) i repositoris concrets
  Services/        Engine/, Pricing/, Quota/, Cache/, Sharing/, Photos/, Gdpr/, Ota/
  Providers/       Flights/, Hotels/, Availability/, Routes/, Fuel/, Places/, Wiki/, Photos/, Ai/
                   (cada carpeta: interfície + Mock + implementació real)
  Jobs/            una classe per tipus de feina
bin/               install.php, migrate.php, worker.php, schedule.php, backup.php, ota.php, tailwind.sh
config/            app.php, providers.php, quotas.php (llegeixen .env)
database/
  migrations/      NNN_nom.sql
  seeds/           dades de desenvolupament (famílies i viatgers ficticis)
docs/disseny/      captures del disseny aprovat (referència visual obligatòria)
public/            document root: index.php, assets/{css,js,fonts,icons}
resources/
  views/           layouts/, partials/, components/, pàgines per mòdul
  css/app.css      entrada de Tailwind
  lang/es/         traduccions al castellà (clau = text català)
  prompts/         plantilles de prompts de Claude (fitxers .md versionats)
  schemas/         esquemes JSON de les sortides de Claude
storage/           logs/, cache/, photos/, backups/, uploads/{family_id}/  (fora de /public, no versionat)
tests/             Unit/, Integration/, Isolation/, Fixtures/
```

## Normes de codi

- `declare(strict_types=1);` a tots els fitxers PHP. PSR-4 (`App\` → `app/`), PSR-12.
- **Base de dades:** només PDO amb sentències preparades. Res de SQL concatenat amb dades d'usuari.
- **Aïllament per família (crític):** tota taula de dades de família té `family_id NOT NULL` indexat. **Està prohibit** consultar-les sense passar per `FamilyScopedRepository`, que aplica sempre el `family_id` de la família activa de la sessió. L'accés a recursos d'altres famílies només es fa a través de `Services/Sharing` (comparticions explícites i no revocades). Qualsevol ruta nova que toqui dades de família ha de tenir test d'aïllament.
- **Autorització centralitzada:** cada controlador declara rol mínim i si requereix família activa (middleware). El `superadmin` **no** veu dades privades de famílies de les quals no és membre.
- **Vistes:** tota sortida s'escapa amb el helper `e()`. Res d'HTML sense escapar llevat de contingut generat i sanejat explícitament.
- **Formularis:** CSRF a tots els POST; controls reals amb `<label>`.
- **Proveïdors externs:** cada un implementa la seva interfície, té *mock* equivalent i es selecciona per `.env` (`PROVIDER_X=mock|real`). Totes les crides passen per la capa de **memòria cau compartida** i de **quotes**, i registren el consum a `api_usage`. Si la quota s'esgota o el proveïdor falla, el sistema **mai falla**: torna a "preus estimats" marcats com a tals. Excepció: les crides de reserva (prebook, book, cancel·lació) no passen per la memòria cau ni es reintenten soles; si fallen, l'usuari veu l'error i res no es cobra sense confirmació.
- **Claude:** sortides sempre amb **esquema JSON** (fitxer a `resources/schemas/`) i validades al servidor. Claude **no pot inventar** preus, horaris ni establiments: només rep i fa servir dades dels proveïdors. A Claude només s'envien edats a la data del viatge, nombre de viatgers i preferències; **mai noms ni dades personals**. Registra tokens i cost per família i model.
- **Fotos:** sempre reals. L'atribució (autor i font) es desa sempre, però des de 0.16.1 no es mostra per defecte perquè la plataforma és privada de la família (decisió de l'usuari); es torna a mostrar amb `APP_PHOTO_CREDITS=true` (`PLAN.md` §5 bis). La clau d'Unsplash mai arriba al navegador.
- **RGPD:** dels infants, als càlculs i a Claude, només mes i any de naixement. Cap dada sanitària.
- **Dades de viatge (des de 0.18.0, decisió de l'usuari):** per reservar vols calen el nom complet, la data de naixement, el sexe, la nacionalitat i el document de cada passatger (des de 0.19.0, el document és opcional per als menors de 14 anys que viatgen amb adults a la mateixa reserva). Des de 0.19.0 cada proposta indica qui hi va (`proposals.traveler_ids`), i les cerques i reserves només compten aquests viatgers. Es desen a la fitxa del viatger **xifrades** (`travelers.travel_doc`, `SecretBox` amb clau pròpia), mai es mostren fora dels formularis de reserva i de viatgers, i **només s'envien a Nuitee** en el moment de reservar (titular i passatgers). Mai als registres, a Claude ni a cap altre proveïdor. A la reserva desada només hi queden els noms dels viatgers, no el document ni la data de naixement.
- Les accions sensibles (usuaris, rols, comparticions, actualitzacions, exportacions i esborrats) s'escriuen a `audit_log`.

## Interfície

- Disseny de referència: `docs/disseny/disseny-tauler-i-escapades.png` i `docs/disseny/disseny-pla-i-preferencies.png`.
- Estil soportic.es: Fraunces (títols i preus grans) i Plus Jakarta Sans (resta), **allotjades localment** en woff2 (latin i latin-ext), mai de Google Fonts.
- Colors com a variables CSS i tema de Tailwind: `--blue #009FE3` (només decoratiu), `--accent-ink #006D9E` (text blau), `--accent-btn #0078AD` / hover `#00669A` (botons primaris), `--ink #26292C`, `--ink-soft #5B6066`, `--bg #F7F8F9`, `--surface #FFFFFF`, `--surface-alt #EFEFEF`, `--line #E0E3E6`, `--brand #616161`, `--dark #303336`, `--on-dark #ECEEF0`, `--on-dark-soft #B9C0C6`, blau sobre fosc `#7FCDF1`.
- Botons píndola, targetes de radi 18 px amb franja superior de 4 px segons tipus, *kickers* en majúscules.
- Avisos del servidor com a **toast** a dalt i al centre; mentre s'envia un formulari o es carrega una pàgina lenta, modal «Hi estic treballant…» (`public/assets/js/ui.js`). Un formulari o enllaç que descarrega un fitxer porta `data-no-busy`.
- **Responsive real** (mòbil primer), **AA** (contrast, focus visible, objectius ≥ 44 px), **sense emojis**: icones SVG de traç de Tabler Icons (MIT).

## Ordres habituals

```bash
composer install
php bin/migrate.php                 # aplica migracions pendents
php bin/migrate.php --status        # estat de les migracions
php -S localhost:8000 -t public     # servidor de desenvolupament
bin/tailwind.sh --watch             # compila CSS (CLI standalone a tools/, no versionat)
vendor/bin/phpunit                  # tots els tests
vendor/bin/phpunit --testsuite integration
php bin/health.php                  # comprovació de salut detallada
php bin/ota.php --list              # versions disponibles (OTA)
php bin/build-icons.php             # regenera el sprite d'icones
php bin/build-app-icons.php         # regenera les icones de la webapp (cal Node + Playwright)
```

Els tests d'integració i d'aïllament fan servir una BD pròpia (`DB_DATABASE_TEST` a `.env`) que es recrea a cada execució.

## Git

- Missatges de commit en català, en imperatiu i concisos (p. ex. «Afegeix la capa d'aïllament per família»).
- Mai es versionen `.env`, `storage/*` (llevat dels `.gitkeep`), `vendor/` ni el binari de Tailwind. **Sí** es versionen el CSS compilat, les fonts, Alpine i el sprite d'icones.
- Versions: tags `vX.Y.Z` a la branca principal, amb `VERSION` actualitzat al mateix commit.
