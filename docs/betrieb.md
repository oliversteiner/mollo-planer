# Betrieb: auf dem Server

Was man auf dem laufenden Server tut, per SSH im Ordner `backend/`. Erste Einrichtung: `installation.md`. Updates: `deployment.md`. Agent-Konten, OAuth-Server und Datenbank-Sicherung: `deploy-template.md`, Abschnitt 13.

## Nutzer auf dem Server verwalten

Wenn sich niemand anmelden kann (Passwort vergessen, E-Mail-Adresse falsch oder nicht mehr erreichbar, Gerät für den zweiten Faktor verloren) oder ein Konto auf die Freigabe wartet, helfen diese Befehle. Sie laufen im Ordner `backend/` auf dem Server, per SSH. `<Nutzer>` ist die E-Mail-Adresse (Gross-/Kleinschreibung egal) oder die ID.

```bash
# AUF DEM SERVER, im Ordner backend/
php artisan app:user-password <Nutzer>          # neues Passwort (fragt es zweimal, versteckt)
php artisan app:user-email <Nutzer>             # zeigt Adresse und Stand der Bestätigung
php artisan app:user-email <Nutzer> <neue-E-Mail> [--unverified]
php artisan app:user-email <Nutzer> --verified  # oder --unverified, ohne neue Adresse
php artisan app:user-role <Nutzer> [<Rolle>]     # Systemrolle setzen (ohne Rolle: Auswahl; der letzte Admin bleibt Admin)
php artisan app:user-approve <Nutzer>            # wartendes Konto freigeben (mit Mail an die Person)
php artisan app:user-2fa <Nutzer>               # wählt die Aktion per Auswahl
php artisan app:user-2fa <Nutzer> status        # zeigt alles, schreibt nichts
php artisan app:user-2fa <Nutzer> reset         # Gerät verloren: alles zurücksetzen
php artisan app:user-2fa <Nutzer> authenticator # nur die Authenticator-App samt Wiederherstellungscodes
php artisan app:user-2fa <Nutzer> passkeys [--id=<ID>]  # alle Passkeys oder einen
php artisan app:user-2fa <Nutzer> recovery-codes        # neue Wiederherstellungscodes (einmal angezeigt)
php artisan app:create-user <Name> <E-Mail> [--role=mitglied] [--password [--verified]] [--locale=de]  # Konto anlegen
php artisan app:project-member <Projekt>                  # Mitglieder des Projekts anzeigen (Projekt: ID oder genauer Name)
php artisan app:project-member <Projekt> <Nutzer> [<Projektrolle>]   # hinzufügen oder Rolle ändern (ohne Rolle: Auswahl)
php artisan app:project-member <Projekt> <Nutzer> --remove           # aus dem Projekt nehmen
php artisan app:user-deactivate <Nutzer>                 # Person deaktivieren (kommt nirgends mehr hinein, Daten bleiben)
php artisan app:user-deactivate <Nutzer> --reactivate    # und wieder hineinlassen
php artisan app:user-delete <Nutzer> [--force]            # Konto löschen (fragt die E-Mail-Adresse zur Bestätigung)
php artisan planer:user                                   # Menü: alle Konten, neues Konto, Projekt zuweisen, löschen
```

Was die Befehle tun und lassen:

- **Sprache der Ausgabe:** Die Befehle sprechen Englisch (Open-Source-App). `CONSOLE_LOCALE=de` in der `.env` stellt sie auf Deutsch; es gilt für alle artisan-Befehle und ist unabhängig von `APP_LOCALE`. Der Queue-Worker und der Zeitplan bleiben in der Sprache der Anwendung. `--locale` bei `app:create-admin` und `app:create-user` ist die Sprache der **Einladungsmail** (Standard `APP_LOCALE`), nicht die der Ausgabe.
- **Passwort** nie als Parameter, nur im Terminal. Danach sind alle Zugänge des Nutzers beendet: Zugänge für Claude, „angemeldet bleiben“ und, wenn die Sitzungen in der Datenbank liegen (Produktion), die Sitzungen. Der zweite Faktor bleibt.
- **E-Mail:** Eine geänderte Adresse gilt als bestätigt (auf dem Server handelt ein Admin); `--unverified` verlangt die Bestätigung neu. Solange die Adresse nicht bestätigt ist, bleibt die API für das Konto gesperrt, und nicht freigegebene, unbestätigte Konten löscht `app:prune-unverified-users` täglich nach 7 Tagen. Der Befehl verschickt keine Mail und beendet keine Zugänge.
- **Zweiter Faktor:** Zweifaktor-Anmeldung ist Pflicht, es gibt keine Ausnahme je Nutzer. Wird der letzte Faktor entfernt, muss die Person beim nächsten Login einen neuen einrichten, und ihre Zugänge und Sitzungen enden. Bleibt ein Faktor, ändert sich nur der entfernte Teil.
- **Konto anlegen** (`app:create-user`): Standard ist die Systemrolle `mitglied` und eine Einladungsmail (die Person setzt ihr Passwort selbst). Mit `--password` fragt der Befehl das Passwort versteckt ab, nie aus der Befehlszeile. Mit `--password --verified` gilt die Adresse als bestätigt und das Konto als freigegeben: für Testkonten mit Adressen, die keine Mail empfangen. Ohne `--verified` wartet das Konto wie bei einer Selbstanmeldung auf die Bestätigungsmail und die Freigabe (`app:user-approve`). `--role=admin` geht mit einer Warnzeile; Agent-Konten legt nur `app:create-agent` an, und Namen wie `<Name>@agent.invalid` lehnt der Befehl ab.
- **Projekt zuweisen** (`app:project-member`): dieselben Regeln wie in der Oberfläche (nur gültige Projektrollen, das Projekt behält immer eine Person, die es löschen darf, ein Agent-Konto nur als Agent und eine Person nie). Das Recht, Mitglieder zu verwalten, wird nicht geprüft: wer auf dem Server arbeitet, darf, was ein Owner darf. Sind alle Argumente angegeben, fragt der Befehl nicht nach; es geht auch mit `--no-interaction`. Beim Entfernen werden die Tasks der Person in diesem Projekt freigegeben.
- **Person deaktivieren** (`app:user-deactivate`): dasselbe wie in der Oberfläche unter Administration › Benutzer. Sitzungen, „angemeldet bleiben“, Zugänge (Tokens und OAuth) und offene Links für Passwort oder Einladung enden sofort; Anmelden, Passwort-Reset und Mails gehen nicht mehr. Daten, zugewiesene Tasks, Mitgliedschaften, Passkeys und 2FA bleiben, darum braucht `--reactivate` keine neue Einrichtung (widerrufene Zugänge kommen nicht zurück). Die letzte aktive Person mit „Nutzer verwalten“ oder „Rollen verwalten“ und Agent-Konten lehnt der Befehl ab.
- **Konto löschen** (`app:user-delete`): zeigt Konto, Rolle und was mitgeht (Mitgliedschaften, Kommentare und Ideen werden gelöscht, zugewiesene Tasks freigegeben), dann tippst du zur Bestätigung die E-Mail-Adresse. `--force` ersetzt die Frage, nötig ohne Terminal. Es gelten die Regeln der Oberfläche: die letzte Person mit „Nutzer verwalten“ oder „Rollen verwalten“ und die einzige Person mit „Projekt löschen“ in einem Projekt bleiben, ein Agent-Konto wird hier nicht gelöscht.
- Jeder Befehl, der schreibt, fragt vorher nach (Ausnahmen: `app:create-user` und `app:project-member`, deren Argumente die Entscheidung sind, und `app:user-delete --force`). Mit `--no-interaction` wird nichts geschrieben (nur `status`, die Anzeige von `app:user-email`, `app:create-user` ohne `--password`, `app:project-member` mit allen Argumenten und `app:user-delete --force` gehen ohne Terminal).
- Je Eingriff steht eine Zeile im Log (`storage/logs`), mit Nutzer-ID, Befehl und Aktion, ohne Passwort, Hash oder Adresse.

**Testkonto für eine Sichtprüfung** (ein Konto, das nur für eine Prüfung gebraucht wird):

```bash
# AUF DEM SERVER, im Ordner backend/
php artisan app:create-user "Tina Test" tina.test@example.com --password --verified   # Passwort zweimal eingeben
php artisan app:user-2fa tina.test@example.com                                         # nur wenn die Prüfung den zweiten Faktor braucht
php artisan app:project-member "Spielprojekt" tina.test@example.com member             # dem Prüfprojekt zuweisen
# … anmelden und prüfen …
php artisan app:user-delete tina.test@example.com                                      # danach wieder löschen
```


## Moving an environment (restore the data of another one)

When the data of one environment moves to another (e.g. the planning from TEST to PROD), the restored database still holds what belongs to the old environment: its queue, second factors encrypted with its `APP_KEY`, passkeys bound to its domain, sessions, caches and OAuth tokens signed with its key. `planer:after-move` removes that. Both environments must run the same build.

```bash
# ON THE OLD SERVER, in the app folder: final backup
deploy/db-backup.sh deploy final-state
deploy/files-backup.sh deploy final-state

# ON THE NEW SERVER, in the app folder (cron entries of the new environment still off)
deploy/db-restore.sh <path to the dump>        # asks for the value of APP_ENV
deploy/files-restore.sh <path to the archive>
cd backend
php artisan down
php artisan planer:after-move --old-host=<old host>             # dry run: counts, changes nothing
php artisan planer:after-move --execute --old-host=<old host>   # asks for the name of the environment
php artisan config:cache && php artisan route:cache && php artisan event:cache
php artisan up
# only now: cron entries (schedule:run, daily backup)
```

* **What it does** (one transaction, no notification): empties `jobs`, `job_batches`, `failed_jobs` first, then `passkeys`, `sessions`, `password_reset_tokens`, `cache`, `cache_locks` and the OAuth tokens and codes; sets the second factor and `remember_token` of every account to `NULL` (passwords stay); writes a new secret for every webhook with the own `APP_KEY`.
* **What stays:** all planning data, invoices, comments, ideas, e-mail addresses, personal access tokens (agents keep working), OAuth clients.
* **Output:** accounts, tokens, OAuth clients (redirect hosts on the old host marked), webhooks, projects (test projects marked), the 2FA setting, the next invoice number and the list of what is left to do by hand. Never a secret.
* **Only once:** `--execute` runs only with `APP_ENV=production` (or `--allow-env=<name>`) and marks the database (`app_settings.moved_from_test_at`). A second `--execute` is refused, because on a running installation it would sign everybody out and remove every second factor; only `--again-i-know-what-this-deletes` overrides that. The dry run works any time.
* **Afterwards by hand:** admins sign in with their password and set up 2FA or a passkey again; enter the new webhook secrets in the project settings and at the other side; point agents and connectors to the new address.

## All commands at a glance

All custom Artisan commands defined by Mollo Planer (`backend/app/Console/Commands/`). Run them via SSH in `backend/` (`php` is 8.5 there only with the line for `PATH` in `~/.bash_profile`, see `deploy-template.md`, section 12).

| Command | Purpose | Changes data |
|---|---|---|
| `app:create-admin {name} {email} {--password} {--locale=}` | Creates an admin user and sends an invitation mail, or sets the password interactively with `--password`. | yes |
| `app:create-agent {name} {email?}` | Creates an agent account with no browser login, verified and approved immediately, for connector token access only. | yes |
| `app:create-user {name} {email} {--role=mitglied} {--password} {--verified} {--locale=}` | Creates a user account (`mitglied` by default) by invitation mail or with an interactively entered password. | yes |
| `app:mcp-usage {--days=7}` | Sums up AI client tool calls and characters per tool and per account from `mcp_tool_calls` over the last days. | no |
| `app:project-member {project} {user?} {role?} {--remove}` | Lists the members of a project, adds a user or changes their project role, or removes them with `--remove`. | yes (no without `user`) |
| `app:prune-unverified-users {--days=7}` | Deletes self-registered accounts whose e-mail address was not confirmed within the given number of days. | yes |
| `app:user-2fa {user} {action?} {--id=}` | Shows or changes a user's second factor (`status`, `reset`, `authenticator`, `passkeys`, or `recovery-codes`). | yes (no with `status`) |
| `app:user-approve {user}` | Releases a self-registered account that is waiting for approval and sends the approval mail. | yes |
| `app:user-deactivate {user} {--reactivate}` | Deactivates a person (sessions, tokens and links end, no login, data stays), or lets them in again with `--reactivate`. Same rules as in the app. | yes |
| `app:user-delete {user} {--force}` | Deletes a user account after showing what goes with it and asking for the e-mail address (skipped with `--force`). | yes |
| `app:user-email {user} {email?} {--verified} {--unverified}` | Shows or changes a user's e-mail address and whether it counts as confirmed. | yes (no without `email` or options) |
| `app:user-password {user}` | Changes a user's password interactively and revokes their active sessions and tokens while keeping 2FA. | yes |
| `app:user-role {user} {role?}` | Shows the current system role and sets a new system role for a user. | yes |
| `app:user-token {user} {name=Claude} {--revoke}` | Creates a connector access token (shown once) for an agent account, or revokes all its tokens with `--revoke`. | yes |
| `assistant:ping` | Sends a small real request with the real answer schema to the Claude API (requires `ANTHROPIC_API_KEY`). | no |
| `permissions:sync-defaults {--check} {--add-missing}` | Writes the standard roles and rights from `config/permissions.php` into the database (resets them without options, refused when nobody active would keep `users.manage` or `roles.manage`; `--add-missing` only adds new entries; `--check` only lists what is missing). | yes (no with `--check`) |
| `planer:after-move {--execute} {--force} {--allow-env=} {--old-host=} {--again-i-know-what-this-deletes}` | Counts (dry run) or removes environment-specific data (queue, 2FA, passkeys, sessions, caches, OAuth tokens) and rotates webhook secrets after restoring another environment's database. | yes (no without `--execute`) |
| `planer:check-limits` | Lists every project whose existing data breaks a limit of the planer file (counts, description length) without changing data. | no |
| `planer:sync-templates` | Writes the built-in templates (`spec/templates/*.planer.json`) into the database. | yes |
| `planer:user` | Opens an interactive menu that lists all users (with admins marked) and runs the user and project-member commands on them. | yes (via called commands) |

Examples:

```bash
# ON THE SERVER, in backend/
php artisan permissions:sync-defaults --check
php artisan permissions:sync-defaults --add-missing
php artisan planer:check-limits
php artisan planer:sync-templates
php artisan assistant:ping
php artisan app:mcp-usage --days=14
php artisan app:create-user "Alice Test" alice.test@example.com --role=mitglied --password --verified
php artisan app:user-2fa alice.test@example.com status
php artisan app:project-member 1 alice.test@example.com member
php artisan app:user-delete alice.test@example.com
php artisan app:prune-unverified-users --days=7
```
