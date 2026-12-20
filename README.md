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
   cd ~/htdocs/viatges.soportic.es && git checkout v0.1.0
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

8. **SMTP**: omple les claus `MAIL_*` del `.env`. Sense `MAIL_HOST`, els correus (invitacions, restabliment de contrasenya) no s'envien i s'escriuen a `storage/logs/mail-*.log`.

9. **Crons** (*Cron Jobs* del lloc). Des de F1 cal el worker cada minut (executa, entre d'altres, les actualitzacions llançades des del panell):

   ```
   * * * * *   php /home/USUARI/htdocs/viatges.soportic.es/bin/worker.php
   ```

   A partir de F4 s'hi afegirà la còpia diària (vegeu `PLAN.md` §11):

   ```
   0 2 * * *   php /home/USUARI/htdocs/viatges.soportic.es/bin/backup.php --rotate
   ```

## Actualitzacions (OTA)

Les versions es publiquen com a **tags `vX.Y.Z`** de la branca principal, i el fitxer `VERSION` ha de coincidir amb el tag.

```bash
php bin/ota.php --list
```

```bash
php bin/ota.php --ref=v0.2.0
```

Seqüència: mode manteniment → còpia de la BD (`storage/backups/`) → `git checkout` del tag → `composer install` si ha canviat `composer.lock` → migracions → comprovació de salut → fi del manteniment. Si falla qualsevol pas, es torna al codi anterior i es restaura la BD (també s'eliminen les taules creades per la migració fallida). El registre queda a `storage/logs/ota-*.log` i a la taula `updates_log`.

L'OTA es nega a actualitzar si hi ha canvis locals al codi del servidor: no editis fitxers directament al servidor.

També es pot llançar des del panell: **Administració → Actualitzacions** (cal confirmar la contrasenya). El panell només crea una feina a la cua; l'executa el worker del cron al cap de menys d'un minut, i l'historial i el progrés es veuen a la mateixa pàgina.

### Publicar una versió nova (desenvolupament)

1. Actualitza `VERSION` (p. ex. `0.2.0`) i, si cal, compila el CSS amb `bin/tailwind.sh`.
2. Fes commit i crea el tag:

   ```bash
   git tag v0.2.0
   ```

   ```bash
   git push origin main --tags
   ```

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

Totes van al `.env` (mai al repositori). S'aniran necessitant a partir de F3:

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
