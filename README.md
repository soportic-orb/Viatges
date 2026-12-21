# Viatges

Assessor de viatges per a famílies, autoallotjat a **viatges.soportic.es**. Proposa viatges, escapades low cost i activitats per a infants a partir del calendari i les preferències de cada família. No reserva ni cobra res: sempre enllaça a la web del proveïdor.

- Normes de treball: [`CLAUDE.md`](CLAUDE.md)
- Pla i arquitectura: [`PLAN.md`](PLAN.md)

Estat actual: **F0 (bastida)**. Versió al fitxer `VERSION`.

## Requisits

- PHP 8.2+ amb `pdo_mysql`, `mbstring`, `intl`, `curl`, `gd` (amb WebP), `zip`, `sodium`, `openssl`
- MySQL 8
- Composer, git, `mysqldump` i `mysql` (per a les actualitzacions OTA)

Node **no** és necessari: el CSS compilat es versiona.

## Desplegament a CloudPanel (primera vegada)

1. **Crea el lloc** a CloudPanel: *Add Site → Create a PHP Site*, domini `viatges.soportic.es`, PHP 8.2 o superior.
2. **Document root**: a *Settings* del lloc, posa'l a `htdocs/viatges.soportic.es/public`. La plantilla de vhost per defecte de CloudPanel ja envia les peticions a `index.php`.
3. **Base de dades**: *Databases → Add Database* (p. ex. `viatges`, usuari `viatges`). Apunta't la contrasenya.
4. **SSL**: *SSL/TLS → New Let's Encrypt Certificate*.
5. **Codi** (per SSH, amb l'usuari del lloc):

   Si el repositori és privat, crea primer una *deploy key* de només lectura:

   ```bash
   ssh-keygen -t ed25519 -f ~/.ssh/viatges_deploy -N ""
   ```

   Afegeix `~/.ssh/viatges_deploy.pub` a GitHub (*Settings → Deploy keys* del repositori, sense permís d'escriptura) i configura-la:

   ```bash
   printf 'Host github.com\n  IdentityFile ~/.ssh/viatges_deploy\n  IdentitiesOnly yes\n' >> ~/.ssh/config
   ```

   Clona el repositori a la carpeta del lloc (ha de ser buida) i situa't al tag de la versió:

   ```bash
   cd ~/htdocs && rm -rf viatges.soportic.es && git clone git@github.com:soportic-orb/Viatges.git viatges.soportic.es
   ```

   ```bash
   cd ~/htdocs/viatges.soportic.es && git checkout v0.10.0
   ```

6. **Dependències i instal·lació**:

   ```bash
   composer install --no-dev --optimize-autoloader
   ```

   ```bash
   php bin/install.php
   ```

   L'instal·lador comprova els requisits, crea el `.env` (permisos `0600`, amb `APP_KEY` generada), executa les migracions, **crea el primer superadmin** (correu, nom i contrasenya que tries tu; l'entrada no es mostra per pantalla) i fa una comprovació de salut. La resta d'usuaris s'hi incorporen per invitació des del panell.

7. **Comprova** que `https://viatges.soportic.es/salut` respon `{"status":"ok", ...}` i que pots entrar a `/entrar` amb el superadmin.

8. **SMTP**: es configura a **Administració → Configuració** (amb un botó per enviar un correu de prova) o amb les claus `MAIL_*` del `.env`; el que es desa al panell té prioritat. Sense `MAIL_HOST`, els correus (invitacions, restabliment de contrasenya) no s'envien i s'escriuen a `storage/logs/mail-*.log`.

9. **Cron** (*Cron Jobs* del lloc). Només cal el worker cada minut:

   ```
   * * * * *   php /home/USUARI/htdocs/viatges.soportic.es/bin/worker.php
   ```

   El worker executa les feines de la cua (actualitzacions llançades des del panell, propostes…) i també encua les tasques periòdiques (còpia de seguretat de la BD a les 2:40, neteja de la memòria cau a les 3:15, preus del carburant a les 6:30, vigilància de preus a les 7:10, escapades del divendres a les 8:05 i propostes automàtiques per a les dates que encara no en tenen a les 9:20). Per això una actualització mai demana crons nous. Per llançar-ne una a mà: `php bin/schedule.php fuel-prices`.

10. **Proveïdors externs** (opcional; per defecte tot funciona en mode simulat, `PROVIDER_X=mock`). Per activar-ne un, posa la clau i el mode «Real» a **Administració → Configuració** (on també pots provar la clau), o bé posa la clau al `.env` i canvia el seu `PROVIDER_X` a `real`:

   | Àmbit | `.env` | On s'obté la clau |
   |---|---|---|
   | Vols i hotels | `PROVIDER_FLIGHTS`, `PROVIDER_HOTELS`, `SERPAPI_KEY` | serpapi.com (pla gratuït: 250 cerques/mes) |
   | Disponibilitat real | `PROVIDER_AVAILABILITY`, `LITEAPI_KEY` | liteapi.travel (la clau de proves comença per `sand_`) |
   | Rutes i geocodificació | `PROVIDER_ROUTES`, `ORS_API_KEY` | openrouteservice.org (HeiGIT) |
   | Carburant (ES, FR) | `PROVIDER_FUEL` | Sense clau (dades obertes oficials) |
   | Llocs i Wikivoyage | `PROVIDER_PLACES`, `OVERPASS_URL` | Sense clau (vegeu `PLAN.md` §13, Q12) |
   | Fotos | `PROVIDER_PHOTOS`, `UNSPLASH_ACCESS_KEY`, `UNSPLASH_APP_NAME`, `OPENVERSE_CLIENT_ID`, `OPENVERSE_CLIENT_SECRET` | unsplash.com/developers; api.openverse.org (registre opcional) |
   | Claude | `PROVIDER_AI`, `ANTHROPIC_API_KEY` | console.anthropic.com |

   Les quotes, el consum del mes (també el cost estimat de Claude), els preus del carburant i la taula de peatges es veuen i s'editen a **Administració → Consum i quotes**. La despesa en euros (Claude i API de pagament), la previsió del mes i els pressupostos per servei, a **Administració → Despesa**. Si una quota s'esgota o un proveïdor falla, l'aplicació continua amb l'última dada coneguda marcada com a «preu estimat».

## Còpies de seguretat

El worker fa cada nit (2:40) una còpia de la BD a `storage/backups/daily-*.sql.gz` i conserva les dels últims 14 dies (`BACKUP_KEEP_DAYS`). Els fitxers d'usuari (`storage/uploads`, `storage/photos`) i el `.env` no hi són: inclou `storage/` i el `.env` a les còpies del servidor de CloudPanel si els vols conservar.

```bash
php bin/backup.php --list
```

```bash
php bin/backup.php
```

Per restaurar-ne una (activa el manteniment, fa abans una còpia de seguretat de l'estat actual i aplica les migracions pendents en acabar):

```bash
php bin/backup.php --restore=daily-20261220-024000.sql.gz
```

Les còpies es veuen a **Administració → Còpies de seguretat**, on també se'n pot demanar una de manual. No es poden descarregar des del web: contenen les dades de totes les famílies.

## Actualitzacions (OTA)

Les versions es publiquen com a **tags `vX.Y.Z`** de la branca principal, i el fitxer `VERSION` ha de coincidir amb el tag.

```bash
php bin/ota.php --list
```

```bash
php bin/ota.php --ref=v0.2.0
```

Seqüència: mode manteniment → còpia de la BD (`storage/backups/`) → `git checkout` del tag → `composer install` si ha canviat `composer.lock` o si a `vendor/` hi falta algun paquet → migracions → comprovació de salut → fi del manteniment. Si falla qualsevol pas, es torna al codi anterior i es restaura la BD (també s'eliminen les taules creades per la migració fallida). El registre queda a `storage/logs/ota-*.log` i a la taula `updates_log`.

L'OTA es nega a actualitzar si hi ha canvis locals al codi del servidor: no editis fitxers directament al servidor.

També es pot llançar des del panell: **Administració → Actualitzacions** (cal confirmar la contrasenya). El panell només crea una feina a la cua; l'executa el worker del cron al cap de menys d'un minut, i l'historial i el progrés es veuen a la mateixa pàgina.

### Publicar una versió nova (desenvolupament)

1. A la branca de treball, actualitza `VERSION` (p. ex. `0.3.2`) i, si cal, compila el CSS amb `bin/tailwind.sh`.
2. Obre la PR cap a `main` i fusiona-la.
3. El workflow **Release** (`.github/workflows/release.yml`) crea sol el tag `vX.Y.Z` i la release de GitHub, amb les notes de les PR. Si el tag ja existeix, no fa res. També es pot llançar a mà des de la pestanya *Actions*.

## Desenvolupament local

```bash
composer install
```

```bash
cp .env.example .env
```

Edita el `.env` (BD local i `DB_DATABASE_TEST`, que ha de ser una BD diferent: els tests la buiden).

```bash
php bin/migrate.php
```

```bash
php -S localhost:8000 -t public
```

```bash
bin/tailwind.sh --watch
```

`bin/tailwind.sh` descarrega el CLI standalone de Tailwind (v4) a `tools/` el primer cop.

Icones: copia l'SVG *outline* de [Tabler Icons](https://tabler.io/icons) a `resources/icons/` i executa:

```bash
php bin/build-icons.php
```

### Tests

```bash
vendor/bin/phpunit
```

Inclou tests unitaris, d'integració amb MySQL (BD de tests) i una prova real de l'OTA amb repositoris git temporals (actualització correcta i rollback).

## Claus d'API

Mai van al repositori. Es poden posar al `.env` o desar a **Administració → Configuració**, on es xifren amb `APP_KEY`, tenen prioritat sobre el `.env` i no es tornen a mostrar mai. Si canvies `APP_KEY`, les claus desades al panell s'han de tornar a introduir (mentrestant es fa servir el `.env`).

| Clau | On s'obté |
|---|---|
| `SERPAPI_KEY` | serpapi.com (pla gratuït) |
| `LITEAPI_KEY` | liteapi.travel |
| `ORS_API_KEY` | openrouteservice.org (pla gratuït) |
| `UNSPLASH_ACCESS_KEY` | unsplash.com/developers |
| `OPENVERSE_CLIENT_ID` / `OPENVERSE_CLIENT_SECRET` | api.openverse.org (registre d'aplicació) |
| `ANTHROPIC_API_KEY` | console.anthropic.com |
| `MAIL_*` | proveïdor SMTP (p. ex. Mailjet) |

## Llicències de tercers

- Fonts Fraunces i Plus Jakarta Sans: SIL Open Font License 1.1 (`public/assets/fonts/LICENSE-*.txt`).
- Tabler Icons: MIT (`resources/icons/LICENSE.txt`).
- Alpine.js: MIT.
