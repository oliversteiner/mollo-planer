# Mollo Planer

[English](README.md) · **Deutsch**

Ein selbst gehosteter Projektplaner für kleine Teams und die KI-Agenten, mit denen sie arbeiten. Menschen planen, Agenten übernehmen einen Teil der Arbeit, und beide arbeiten im selben Plan: Milestones, ToDos und Tasks, ein Kanban-Board und ein eingebauter MCP-Server, über den Agenten wie Claude mit eigenem Konto Tasks übernehmen.

Der Mollo Planer entsteht selbst so. Sein eigener Plan liegt im Mollo Planer, und seine Agenten holen sich dort ihre Arbeit.

Alle Funktionen im Überblick und was geplant ist: [docs/features.de.md](docs/features.de.md).

![Kanban-Board eines Projekts im Mollo Planer](handbuch/bilder/auto/de/task-anlegen/board.webp)

## Inhalt

- [So ist ein Plan aufgebaut](#so-ist-ein-plan-aufgebaut)
- [Planen](#planen)
- [Arbeiten mit Agenten](#arbeiten-mit-agenten)
- [Ruhig und barrierefrei arbeiten](#ruhig-und-barrierefrei-arbeiten)
- [Sicherheit](#sicherheit)
- [Ausserdem dabei](#ausserdem-dabei)
- [Hosting](#hosting)
- [Lokal ausprobieren](#lokal-ausprobieren)
- [Dokumentation](#dokumentation)
- [In Arbeit](#in-arbeit)
- [Lizenz](#lizenz)

## So ist ein Plan aufgebaut

```
Projekt
└── Milestone      Etappe mit Versionsnummer, wird als Ganzes veröffentlicht
    └── ToDo       Arbeit, die zusammengehört
        └── Task   einzelner Schritt, einer Person oder einem Agenten zugewiesen
```

Eine Task durchläuft `idea` → `planned` → `open` → `in_progress` → `review` → `done`. Den Status von ToDo und Milestone berechnet der Planer aus ihren Tasks; niemand setzt ihn von Hand. So stimmt die Übersicht immer mit der Arbeit überein.

Neben dem Plan führt jedes Projekt **Ideen**, die noch nicht eingeplant sind, einen **KI-Kontext**, der dem Assistenten und den Agenten Hintergrund gibt, und **Labels** für die Art der Arbeit (Feature, Fix, Chore, Design usw.).

## Planen

**Per Chat oder Sprache.** Beschreib ein Projekt, einen Milestone oder eine einzelne Task in eigenen Worten, geschrieben oder gesprochen. Der Assistent entwirft den Plan und zeigt ihn als Baum mit Milestones, ToDos, Tasks, Personen und Daten. Mit weiteren Nachrichten verfeinerst du ihn. Gespeichert wird erst, wenn du **Jetzt eintragen** wählst.

**Auf Board und Zeitachse.** Tasks wandern über das Kanban-Board. Die Zeitachse zeigt Fortschritt und Fälligkeit, ordnet Milestones nach Version und klappt alles auf einmal auf oder zu. *Meine Tasks* und das Dashboard zeigen, was heute bei dir liegt.

**Als Datei.** Ein ganzer Plan lässt sich als lesbare Datei im Format `planer-v2` (JSON oder Markdown) exportieren und wieder importieren, mit Trockenlauf vor jeder Änderung und einer Revisionsnummer, die verhindert, dass zwei Personen sich gegenseitig überschreiben. Das Befehlszeilenwerkzeug `mollo-planer` hält die Datei in einem Repository aktuell (`pull`, `push`, `sync`), und ein Webhook kann nach jeder Änderung eine GitHub Action starten.

**Aus Vorlagen.** Neue Projekte beginnen mit einer Vorlage, einer Datei oder einem bestehenden Projekt.

## Arbeiten mit Agenten

**Agenten gehören zum Team.** Ein Agent hat ein eigenes Konto mit der Rolle *Agent* und nur deren Rechten. Er übernimmt Tasks, setzt ihren Status, hält die Commits an der Task fest und meldet sich in Kommentaren zurück, wie alle anderen im Team. Die Menschen bleiben dabei: Sie prüfen, nehmen ab und entscheiden, was veröffentlicht wird.

**Agenten entstehen aus Vorlagen.** Admins legen Agenten mit Persona, Startprompt und bevorzugtem Modell an (Administration › Agenten). Zum Starten liefert der Planer ein eigenes Befehlszeilenprogramm mit:

```bash
npm i -g <dein-planer>/cli/mollo-planer.tgz
mollo-planer login <dein-planer>
mollo-planer agent setup <kennung>
mollo-planer agent <kennung>
```

Es holt Persona und gemeinsame Regeln jedes Mal frisch aus dem Planer und startet Claude Code. Die Zugangstoken liegen im Schlüsselbund (macOS, Linux), nie in einer Datei.

**Der MCP-Server spart Tokens.** Claude und andere Agenten verbinden sich über das Model Context Protocol, mit persönlichem Zugangstoken oder per OAuth. Die Werkzeuge lesen in Stufen, statt den ganzen Plan zu laden: Der Überblick über ein Projekt kostet rund 1000 Tokens, eine einzelne Task einige hundert. Jedes Werkzeug handelt mit den Rechten der Person oder des Agenten hinter dem Token und nach denselben Regeln wie die Oberfläche.

| Zweck | Werkzeuge |
|---|---|
| Orientierung | `whoami`, `list_projects`, `get_project_statistics`, `get_project_ai_context` |
| Tägliche Arbeit | `list_tasks`, `update_tasks`, `add_comment`, `list_comments` |
| Plan ändern | `export_plan`, `import_plan` (mit Trockenlauf), `reorder` |
| Dokumente | `list_documents`, `get_document`, `create_document`, `update_document` |
| Ideen | `create_idea`, `list_ideas`, `get_idea`, `update_idea` |
| Personen und Einrichtung | `list_users`, `list_templates`, `get_agent_launch_config`, `create_agent_token`, `revoke_agent_token` |

Eine Anleitung für Agenten liegt unter `/mcp/llms.txt`, das Schema des Formats daneben. Auch das Handbuch ist für Agenten veröffentlicht, als reines HTML, Markdown und `llms.txt` unter `/manual/`.

## Ruhig und barrierefrei arbeiten

- **Die Zen-Ansicht** blendet die Navigation und alles aus, was du gerade nicht brauchst. Ihr Farbschema lässt sich in Helligkeit und Kontrast einstellen; was immer du wählst, Text behält einen Kontrast von mindestens 4,5:1 und Nebentext mindestens 3:1, und das Verhältnis wird mit seiner WCAG-Stufe angezeigt.
- **Zuerst die Tastatur.** Die Befehlspalette (`Cmd/Ctrl+K`) erreicht jede Seite, jedes Projekt und viele Aktionen.
- **Jedes Formularfeld ist beschriftet** für Screenreader, und Animationen folgen der Systemeinstellung für reduzierte Bewegung.
- **Hell und dunkel**, durchgehend **Deutsch und Englisch** und ein Handbuch in der App unter **Hilfe**, mit oder ohne Bilder.

## Sicherheit

- Ein zweiter Faktor ist für alle Pflicht: Authenticator-App oder Passkey, mit Wiederherstellungscodes.
- Heikle Aktionen fragen im selben Dialog noch einmal nach dem Passwort.
- Rechte gelten je Projekt und kommen über Rollen, die Admins anpassen können. Neue Konten warten auf Freigabe.
- Der Planer kann Anmeldedienst für andere Apps sein (OAuth 2.1 mit PKCE und OpenID Connect).

## Ausserdem dabei

- **Dokumente** je Projekt (Protokolle, Abläufe, Analysen), für alle oder einzelne Personen freigegeben, mit Versionsverlauf und PDF-Export
- **Abrechnung** aus abgeschlossenen Milestones: Preise je Milestone, Kunden, Rechnungen als PDF mit Schweizer QR-Rechnung
- **Statistik** je Projekt, Projekt-**Vorlagen**, Label-Sets und ein **Papierkorb**, aus dem sich Gelöschtes zurückholen lässt

## Hosting

Der Mollo Planer läuft auf einfachem Webhosting: kein Node, kein Docker, kein Root-Zugang und kein dauernd laufender Prozess auf dem Server. Du brauchst:

- PHP 8.5 mit gängigen Erweiterungen (u. a. `gd`, `sodium`, `bcmath`, `mbstring`, `pdo_mysql`)
- Apache mit `mod_rewrite`
- MariaDB
- einen Cronjob
- SSH mit Git und Composer, für Einrichtung und Updates

Das Frontend wird vorher gebaut und als statische Dateien hochgeladen. Einzelheiten: [docs/installation.md](docs/installation.md).

**Technik:** Laravel 13 mit GraphQL (Lighthouse), Fortify und Sanctum für die Anmeldung · Nuxt 4 (Vue 3) als Single-Page-App mit Web Awesome und TipTap · MCP-Server im Backend, Claude API für den Assistenten.

## Lokal ausprobieren

Du brauchst PHP 8.5 mit Composer, Node 24 und eine Lizenz für [Web Awesome Pro](https://webawesome.com); ohne sie baut das Frontend nicht (Einrichtung in [frontend/README.md](frontend/README.md)). Font Awesome Pro ist freiwillig; ohne Lizenz kommen die freien Symbole zum Zug.

```bash
git clone https://github.com/oliversteiner/mollo-planer.git && cd mollo-planer/backend
composer install && cp .env.example .env && php artisan key:generate
touch database/database.sqlite && php artisan migrate
php artisan db:seed --class=DemoSeeder   # fragt nach einem Passwort (leer: es wird eines erzeugt), zeigt es einmal
php artisan serve                        # API auf http://localhost:8000

# zweites Terminal, Web Awesome Pro wie in frontend/README.md beschrieben
cd mollo-planer/frontend && npm run webawesome:fetch && npm ci --prefer-offline && npm run dev   # App auf http://localhost:3000
```

Melde dich als `anna.keller@example.ch` (Admin) mit dem Passwort an, das der Seeder ausgegeben hat.

## Dokumentation

- [docs/features.de.md](docs/features.de.md): alle Funktionen im Überblick und was geplant ist
- **Den Planer benutzen:** das Handbuch, in der App unter Hilfe und in [`handbuch/`](handbuch/)
- [docs/installation.md](docs/installation.md): Voraussetzungen und erste Einrichtung
- [docs/lokal.md](docs/lokal.md): lokal arbeiten, Demodaten, Claude anbinden
- [docs/deployment.md](docs/deployment.md): automatisches Deployment in zwei Umgebungen
- [docs/betrieb.md](docs/betrieb.md): Konten auf dem Server verwalten
- [docs/claude-connector.md](docs/claude-connector.md): alle MCP-Werkzeuge
- [spec/format-v2.md](spec/format-v2.md): das Format der Plan-Datei
- [docs/README.md](docs/README.md): alle Entscheide und Pläne

## In Arbeit

Anhänge an Tasks, ein Protokoll, wer was geändert hat, Abhängigkeiten zwischen Tasks, Web-Push-Mitteilungen und Volltextsuche, unter anderem. Die ganze Liste steht unter [Geplant](docs/features.de.md#geplant). Termine versprechen wir keine.

## Lizenz

Die Lizenz ist in Vorbereitung: vorgesehen ist die GNU AGPL v3.0 oder neuer. Bis sie im Repository liegt, sind alle Rechte vorbehalten. Web Awesome Pro und Font Awesome Pro gehören nicht zu diesem Repository und brauchen eine eigene Lizenz.
