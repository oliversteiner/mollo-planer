# Mollo Planer Frontend (Nuxt)

Single-page app für die Projektverwaltung: Nuxt 4 mit Web Awesome Pro (Web Components, Theme „Matter“), gebaut als statische Dateien (`nuxt generate`). Entscheidungen und Bau-Reihenfolge: `../docs/frontend-plan.md`, Umstellung der Oberfläche: `../docs/frontend-webawesome-plan.md`.

## Font Awesome: Free im Build, Pro auf dem Server

Der Build enthält **nur Font Awesome Free** (`@fortawesome/fontawesome-free`, Stil «solid») mit einem Katalog aus dessen Metadaten (`scripts/icon-source.mjs`). Er braucht für die Symbole kein Secret und darf weitergegeben werden.

Font Awesome Pro (Stil «Duotone Light») kommt **zur Laufzeit** dazu: Wer die lizenzierten Dateien hat, legt sie auf dem Server neben den Build (`/icons-pro/<version>/`), und ein Admin wählt sie unter **Administration › App-Einstellungen › Symbole**. Die Wahl gilt für die ganze Installation. Fehlen die Dateien, zeigt die App Free und sagt es in den Einstellungen (`app/composables/useIconSet.ts`). Ablegen auf dem Server: `../docs/deploy-template.md`, Abschnitt «Font Awesome Pro».

- **Namen:** Der Code nennt die Symbole mit den Namen von Duotone Light. Was es in Free nicht gibt, ersetzt `app/utils/icon-free-names.ts`, nur bei Free. Ein neues Symbol muss es in Free geben (`npm run pro:check`, Test `icon-free-names`).
- **Holen:** `npm run icons:fetch -- --target <Ordner>` klont den Stand aus `pro-assets.json` (privates Repository, Tag, Commit, Version) mit der Anmeldung von git/gh und schreibt `<Ordner>/<version>/`. Stimmt der Commit oder die Version des Katalogs nicht, schreibt es nichts. Ordner, die in den Build gelangen (`public/`, `.output/`), lehnt es ab.
- **Auf dem eigenen Rechner:** Ohne `--target` landen die Symbole in `vendor/fontawesome/<version>/` (nicht versioniert). Nur der Entwicklungsserver (`npm run dev`) liefert sie aus, so lässt sich Pro in den Einstellungen ausprobieren.
- **Wächter:** Dieses Repository ist **öffentlich**, die Pro-Symbole dürfen **nie** hineinkommen (auch nicht als Teilmenge oder Katalog): `npm run icons:check` und der Test `tests/unit/no-pro-assets.test.ts`. Nach dem Build prüft `npm run icons:check-build`, dass in `.output/public` keine Pro-Datei liegt (auch in der CI und im Deploy).
- **Neue Version von Font Awesome:** Pro «For the Web» (ZIP) laden, **ausserhalb** der Repositories entpacken (z. B. `~/www/_vendor/fontawesome-pro-<version>-web/`) und `npm run icons:update -- <entpackter Ordner> <Arbeitskopie von mollo-pro-assets>` ausführen. Im privaten Repo committen, taggen (`fontawesome-<version>`), dann `version`, `ref` und `commit` in `pro-assets.json` setzen und die Symbole neu auf den Server legen.

## Web Awesome Pro

Das Abo von Web Awesome Pro ist abgelaufen, die private Registry (Cloudsmith) antwortet mit 401. Die Perpetual License erlaubt die letzte Version aus der Abo-Zeit für immer: **3.14.0**, fest gepinnt (`package.json` und Lockfile, ohne `^`); es gibt keine Updates mehr. Das Original-Tarball liegt im privaten Repository `oliversteiner/mollo-pro-assets` (`webawesome/3.14.0/webawesome-pro-3.14.0.tgz`, Tag `webawesome-3.14.0`), genau wie die Symbole von Font Awesome. Ein Token für die Registry, eine `.npmrc` oder `WEBAWESOME_NPM_TOKEN` braucht es nicht mehr.

- **Holen und installieren (einmal nach dem Klonen, in `frontend/`):** `npm run webawesome:fetch && npm ci --prefer-offline`. Das Skript klont den Stand aus `pro-assets.json` (Eintrag `webawesome`: Tag, Version, Datei) mit der Anmeldung von git/gh nach `frontend/vendor/webawesome/<version>/` (nicht versioniert, in `.gitignore`) und legt das Tarball mit `npm cache add` in den npm-Cache. `npm ci` findet das Paket dann über die Prüfsumme aus `package-lock.json`, ohne die Registry. Die Adresse in der Lock-Datei (alte Registry) bleibt unverändert und wird nicht angefragt.
- **Ohne Zugriff:** Das Skript bricht mit einer Meldung ab. Gebaut wird nie ohne Web Awesome Pro (anders als bei den Symbolen gibt es keinen Ersatz).
- **CI und Deploy:** Der Schritt «Web Awesome Pro (private repository)» läuft vor `npm ci`, mit dem Secret `PRO_ASSETS_TOKEN`. `setup-node` hat dort kein `cache: npm`, damit das Pro-Paket in keinen Actions-Cache gelangt. Das Secret `WEBAWESOME_NPM_AUTH_TOKEN` wird nicht mehr gebraucht.
- **Aktualisieren:** nicht vorgesehen. Müsste es je sein, kommt das neue Tarball ins private Repo (Tag `webawesome-<version>`), dann `pro-assets.json`, `package.json` und Lockfile anpassen.

Die Skills `webawesome` und `webawesome-design` stammen aus dem Pro-Paket und liegen **nicht im Repository** (öffentlich, Lizenz unklar; Auftrag 42 C): `frontend/.claude/skills/webawesome*/` ist in `.gitignore`, der Wächter `npm run icons:check` schlägt an, wenn sie versioniert werden. Lokal einrichten, nach `npm ci`:

```bash
# LOKAL (auf deinem Mac), im Ordner frontend/
mkdir -p .claude/skills
cp -R node_modules/@web.awesome.me/webawesome-pro/dist/skills/webawesome .claude/skills/
cp -R node_modules/@web.awesome.me/webawesome-pro/dist/skills/webawesome-design .claude/skills/
```

`skills-lock.json` bleibt versioniert: sie nennt nur Quellpfade und Prüfsummen, keine lizenzierten Inhalte, und sagt, woher die Skills kommen. Die Dateien bleiben in der Git-Historie; ob die Historie bereinigt wird, entscheidet Oliver nach Klärung der Lizenz.

## Befehle (im Ordner `frontend/`)

- `npm install`: Abhängigkeiten installieren
- `npm run dev`: Entwicklungsserver auf `http://localhost:3000`, im WLAN erreichbar unter `http://<IP des Macs>:3000` (z. B. vom iPad). Das Backend läuft auf `http://localhost:8000`, im Entwicklungsmodus aus dem Host der Seite abgeleitet (`http://<Host>:8000`), sonst mit `NUXT_PUBLIC_API_BASE` (siehe `.env.example`)
- `npm run lint`: ESLint
- `npm run typecheck`: TypeScript
- `npm test`: Tests (Vitest): `tests/unit` ohne Nuxt, `tests/nuxt` für Komponenten und Middleware in einer Nuxt-Umgebung
- `npm run codegen`: GraphQL-Typen neu erzeugen (nach `composer schema:frontend` im Backend oder einer neuen Abfrage). Während der Entwicklung am besten `npm run codegen -- --watch` in einem zweiten Terminal: Eine neue oder geänderte `graphql(...)`-Abfrage ohne Codegen führt im Browser zum Apollo-Fehler 115 („Expecting a parsed GraphQL document“).
- `npm run build`: statische Dateien in `.output/public`

Node 24 aus nvm verwenden (`nvm use`, liest `.nvmrc`). Nuxt 4.6 läuft nicht auf Node 23. Prüfen mit `node -v`.
