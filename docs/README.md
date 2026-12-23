# Dokumente von Mollo Planer: Einstieg

Stand: 2026-11-13 (D1). Wer neu einsteigt, Mensch oder Agent, liest zuerst dieses Dokument.

## Was gilt (Vorrang von oben nach unten)

1. **`umsetzung.md`**: Arbeitsschritte, Reihenfolge, Meilensteine M1 bis M6, Stand. Was dort steht, wird gebaut. Darstellungsschicht „Zen-Modus“ (ruhige Ansicht, Fokus, Befehlspalette): `zen-modus.md`. Dazu je Meilenstein `auftrag-m<N>.md` (präzisierter Auftrag) und `abnahme-m<N>.md` (Checkliste für Oliver).
2. **`planer-abgleich.md`**: Entscheidungen zu Format Planer v2, Import/Export, Labels, Vorlagen, Werten, Status, Rich Text, Webhook.
3. **`rollen-funktionen-rechte.md`**: Rechte, Funktionen, Rollen, Grundregeln.
4. **`assistent-ideen-konzept.md`**: KI-Assistent, Ideen, KI-Kontext.
5. **`../spec/format-v2.md`** und **`../spec/planer-v2.schema.json`**: das Format Planer v2 (technisch verbindlich).
6. **`schema-review.md`**: Datenmodell der App (A1 bis A7, B1 bis B3). Rechte-Angaben dort sind Standardbelegung, siehe 3.
7. **`neubewertung-2026-11-13.md`**: Bewertung des Stands, Begründung der Meilensteine.

Bei Widerspruch gilt das weiter oben genannte Dokument. Widersprüche nicht still auflösen, sondern nachfragen.

## Arbeitsweise

- Code auf Englisch, Oberfläche und Mails DE/EN über die Übersetzungsdateien, technische Werte klein und englisch.
- Rechte prüft der Code nur über `App\Support\Rights`, nie über Rollennamen (außer den Grundregeln, die bis R1 Stufe 3b umgestellt werden).
- Prüfungen vor jedem Commit: siehe `../CLAUDE.md` bzw. `../AGENTS.md` (Backend, Frontend, `tools/planer`).
- Planungsdokumente entstehen in der Planungssitzung und liegen hier. Die Umsetzung führt den Stand in `umsetzung.md` nach.

## Weiterhin gültig (Fachthemen)

- `frontend-webawesome-plan.md`, `frontend-plan.md`: Oberfläche (Web Awesome, Seiten)
- `registrierung-plan.md`: Selbstregistrierung und Freigabe
- `system-plan.md`: Status und Datenbank-Doku
- `installation.md`: Anforderungen an den Server (Shared Hosting), erste Einrichtung, erster Admin, KI-Assistent
- `lokal.md`: lokal arbeiten: Demo-Daten, Postman, Anmelden per API, Claude lokal anbinden
- `deployment.md`: automatisches Deployment mit zwei Umgebungen (TEST, PROD), Fehlersuche, Zurückrollen
- `betrieb.md`: auf dem laufenden Server: Nutzer, E-Mail, Rolle, Freigabe, zweiter Faktor
- `deploy-template.md`: Deployment beim Webhoster
- `abrechnung.md`: Abrechnung (Auftrag 39), PDF mit dompdf und FPDI, FPDF für den Zahlteil
- `ux-projektseite.md`: UX-Review und Spezifikation der Projektseite: Milestones auf- und zuklappen, Preise am Milestone (Auftrag 61, entschieden 25.11.)
- `ux-kanban.md`: UX design of the Kanban for large projects: scope, limits, groups per ToDo, filter by person, moving, closing columns (Auftrag 85, decided 23.12., English)
- `lokale-konten.md`: lokale Konten bleiben bei jedem Neuaufbau der Datenbank, Dump von TEST lokal einspielen
- `tests-lokal.md`: Tests schnell laufen lassen (parallel, Gruppe `mariadb`), Recht und Einstellungen der lokalen MariaDB nur für Tests
- `handbuch.md`: Handbuch aus einer Quelle (Hilfe in der App, Prompts, Ausgabe für Agenten); Leitfaden für Kapitel in `handbuch/README.md`
- `desktop-plan.md`: geplante Desktop-App (Tauri)
- `claude-connector.md`: heutiger Connector (bis I3)
- `beispiel-planer.md`: Beispiel der Markdown-Ansicht von Planer v2
- `entwicklung.md`: Seed des Projekts „Mollo Planer · Entwicklung“ (altes v1-Format, wird in I4 umgestellt)
- `claude-desktop-kontext.md`: Kurzfassung für ein Claude-Desktop-Projekt

## Historisch (nur zum Nachlesen)

`backend-plan.md`, `graphql-kontext.md`, `rollen-plan.md`, `refactoring-vor-umsetzung.md`, `umsetzung-planer-v2.md`, `planer-vs-mollo-version.md`, `connector-erweiterung-plan.md`; teilweise `planer-datei-ssot.md` und `labels-plan.md`. Jedes trägt oben einen Hinweis.
