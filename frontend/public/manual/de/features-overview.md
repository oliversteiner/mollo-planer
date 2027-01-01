# Funktionen im Überblick

- Recht: –
- Werkzeuge: –
- Seiten der App: –

Diese Aufgabe erledigen Menschen in der App. Die Schritte stehen in der Hilfe der App (Hilfe).

## Wozu

Diese Seite zeigt, was der Planer heute kann, nach Bereichen geordnet, und was geplant ist. Zu jedem Bereich gibt es ein eigenes Kapitel oder es kommt eines; diese Seite ist die Übersichtskarte. Stand: 23. Dezember 2026.

### Konten und Sicherheit

- **Anmelden:** mit E-Mail und Passwort oder mit einem Passkey. Du bleibst angemeldet, solange du die App nutzt (Kapitel «Anmelden und angemeldet bleiben»).
- **Registrierung:** mit Bestätigung per E-Mail. Admins nehmen neue Konten an oder lehnen sie ab. Du kannst Personen auch per E-Mail einladen.
- **Zweiter Faktor für alle:** Authenticator-App mit Wiederherstellungscodes oder Passkeys. Bis er eingerichtet ist, verlangt die App ihn zuerst.
- **Passwort zurücksetzen** und eine Passwort-Richtlinie.
- **Heikle Aktionen** fragen im selben Dialog nach deinem Passwort.
- **Profil:** Name, E-Mail, Passwort, Avatar, Mitteilungseinstellungen, persönliche Zugänge und Claude-Zugang.
- **Benutzerverwaltung:** Personen anlegen, bearbeiten und löschen, Konten annehmen oder ablehnen, den zweiten Faktor zurücksetzen.
- **Mit dem Planer anmelden** in anderen Apps (OAuth mit OpenID Connect), mit Verwaltung der Clients für Admins.

### Rechte und Rollen

- **Rollen und Funktionen:** eine Matrix der Rechte, Standardrollen, Duplizieren, Zurücksetzen und eine Standardrolle für neue Personen.
- **Projektrollen und Mitglieder:** jedes Projekt hat eigene Mitglieder und Rollen.
- **Sichtbarkeit:** du siehst nur, was du sehen darfst. Rechte prüft der Server, nie nur die Oberfläche.
- **Rechte-Übersicht** unter System.

### Projekte und Plan

- **Projekte:** anlegen, bearbeiten, archivieren, löschen, Mitglieder verwalten; ein Feld für das Repository mit GitHub-Link bei Commits.
- **Milestones** mit Version, Release, Fälligkeit und Preis, nach Version geordnet.
- **ToDos und Tasks** mit Status (Idee, Geplant, Offen, In Arbeit, Review, Erledigt), User Story, Fälligkeit und Zuweisung. Der Status von ToDos und Milestones ergibt sich aus ihren Tasks.
- **Mehrere Commits pro Task** (Kapitel «Task anlegen und bearbeiten»).
- **Kanban-Board, Meine Tasks und Dashboard** als Einstieg.
- **Zeitachse** und **Statistik** je Projekt.
- **Kommentare** an Tasks mit formatiertem Text, dazu **E-Mails**, wenn dir ein Task zugewiesen wird oder jemand kommentiert.
- **Labels** für Art, Phase und Status, jedes mit einem englischen Schlüssel, den du setzen kannst. Der Assistent kann neue Labels vorschlagen.
- **Papierkorb:** wiederherstellen oder endgültig löschen.
- **Projektvorlagen:** aus einer Datei oder aus einem bestehenden Projekt.

### Assistent und Ideen

- **Ideen:** Vorschläge sammeln, übernehmen oder verwerfen. Jedes Projekt kann Hintergrundtext und Dateien für den Assistenten halten (sein Kontext).
- **Assistent:** Chat per Tastatur oder Sprache, mit Vorschau des Plans, bevor sich etwas ändert.

### Plan als Datei und Werkzeuge

- **Plandatei** im Format `planer-v2` (JSON oder Markdown): Export, Import mit Trockenlauf und eine Revision, die vor dem Überschreiben neuerer Änderungen schützt.
- **Befehlszeile** `mollo-planer`: einen Plan prüfen, umwandeln, holen, senden und mit einer Datei in deinem Repository abgleichen. Dazu gehören eine Vorlage für eine GitHub Action und ein Webhook je Projekt.

### Agenten und MCP

- **Agentenkonten** mit eigener Rolle und eigenen Rechten; sie lassen sich ein- und ausschalten.
- **Zugänge für Agenten:** erzeugen und widerrufen, und festlegen, welche Projekte ein Agent nutzen darf.
- **Agentenvorlagen:** Persona, Startprompt, Modell und Werkzeug; eingebaute und eigene, dazu Regeln, die für alle Agenten gelten. Die App bereitet die Startkonfiguration für einen Agenten vor.
- **MCP-Server** mit Werkzeugen für Pläne, Tasks, Kommentare, Ideen und das Finden über die Kennung, mit einer Anleitung unter `/mcp/` und `llms.txt`. Die Werkzeuge lesen in kleinen Schritten, damit ein Agent wenig Tokens braucht (Kapitel «Tasks über MCP ändern»).
- **Nutzungsprotokoll** der MCP-Aufrufe, ohne deren Inhalt.
- **Befehlszeile** `mollo-planer agent`: einen Agenten mit deinem Werkzeug einrichten und starten.
- **Handbuch für Agenten** neben der Hilfe in der App.

### Dokumente

- **Dokumente je Projekt** in Markdown, mit Arten, einem Besitzer, lesbar oder privat, und Freigabe für einzelne Personen.
- **Versionsverlauf** mit Vergleich, einem Dialog bei Konflikten und Wiederherstellen älterer Versionen.
- **PDF-Export** mit Briefpapier und Übertragen eines Dokuments an eine andere Person.

### Abrechnung

- **Kunden** mit strukturierter Adresse für die Schweizer QR-Rechnung.
- **Preise je Milestone,** eine Übersicht, was verrechenbar ist, und ein Preis-Schalter je Projekt.
- **Rechnungen:** Entwurf, ausstellen, als bezahlt markieren, stornieren; Nummernformat und Schweizer QR-Rechnung als PDF.
- **Absender, Briefpapier** und eine Beispielrechnung.

### Hilfe und Bedienung

- **Befehlspalette** (⌘K) für Seiten, Projekte und Aktionen.
- **Finden über die Kennung:** gib `k-12`, `t-3` oder `m-5` in der Befehlspalette ein (auch `p-` für Projekte, `i-` für Ideen, `d-` für Dokumente) und spring dorthin; in einem Projekt findet `M13` den Milestone mit dieser Nummer. Tasks, ToDos und Milestones zeigen ihre Kennung, und der Assistent versteht Kennungen in deiner Nachricht.
- **Zen-Ansicht:** eine ruhige Ansicht ohne Nebenbereiche, in drei Stufen.
- **Hell und dunkel,** **Deutsch und Englisch.**
- **Editor** für formatierten Text, Symbol-Auswahl, lokale Entwürfe, eine Warnung vor ungespeicherten Änderungen und Spracheingabe.
- **Hilfe in der App** mit einem Kapitel je Funktion und Beispielprompts zum Kopieren.

### Betrieb

- **Version und Build** in der App und im Status.
- **System-Seiten:** Status, Version, Rechte und eine Ansicht der Datenbank nur zum Lesen (braucht ein eigenes Recht).
- **Deploy-Skripte** und Sicherung und Wiederherstellung von Datenbank und Dateien.
- **Warteschlange per Cron** für Hoster ohne dauerhaften Worker.

## Gut zu wissen

- **Geplant** heisst: beschlossen oder vorgeschlagen, aber noch nicht gebaut. Es gibt keine Termine und keine Zusagen. Die Liste ändert sich; wer eine Funktion ausliefert, rückt sie in die Bereiche oben.
- Manche Funktionen brauchen ein Recht. Siehst du eine hier beschriebene Seite oder Taste nicht, frag eine Admin oder einen Admin.

### Geplant

- **Volltextsuche** in der Befehlspalette, auf einer Suchseite, in Kommentaren und Dokumenten und über MCP. (geplant)
- **Hilfe:** ein «?» auf jeder Seite und eine Suche im Handbuch. (geplant)
- **Protokoll:** wer wann was geändert hat, gefiltert nach Person oder Agent, mit einer Übersicht über die Arbeit der Agenten. (geplant)
- **Personen deaktivieren und reaktivieren** statt löschen. (geplant)
- **Ideen archivieren** und nachvollziehen, was daraus geworden ist. (geplant)
- **Fester Umfang und Behälter** für Milestones, dazu **Themen** über Milestones und ToDos. (geplant)
- **Persönliche Projekt-Ordner** in der Seitenleiste. (geplant)
- **Anhänge an Tasks** (Dateien, Bilder, PDF) und MCP-Werkzeuge für Dokumente und Anhänge. (geplant)
- **Abhängigkeiten und Blockierungen** zwischen Tasks und **Akzeptanzkriterien** mit Nachweis beim Erledigen, auch über MCP lesbar. (geplant)
- **Kanban für grosse Projekte.** (geplant)
- **Push-Mitteilungen** im Browser und ein Zähler am App-Symbol; ein Hinweis, wenn eine neue Version bereitsteht. (geplant)
- **Webhooks** bei Ereignissen wie Statuswechsel, Kommentar und Zuweisung. (geplant)
- **MCP:** feste Fehlercodes mit Hinweis, ob ein Wiederholen sinnvoll ist, sicheres Wiederholen von Anlege-Aufrufen, eine Schema-Version in `whoami`. (geplant)
- **Gerätezugang** für native Apps: Geräte auflisten, widerrufen, nach einer Passwortänderung überall abmelden. (geplant)
- **Kopiertaste** für den 2FA-Schlüssel. (geplant)
- **Installation ohne Shell:** ein Release-Paket und Einrichtung im Browser. (in Überlegung)
- **Kalenderansicht** für Fälligkeiten, nur lesen. (in Überlegung)

## Beispielprompts

- Erkläre mir anhand des Kapitels «Funktionen im Überblick», was der Planer heute kann und was erst geplant ist.
- Welche Funktionen des Planers kann ein Agent über MCP nutzen und welche nur Personen in der App?
