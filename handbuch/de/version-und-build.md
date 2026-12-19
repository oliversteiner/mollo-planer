---
id: version-und-build
title: Version und Build
area: admin
scope: core
right:
pages: /system/version, /system/status
tools: whoami
commands: page-status, page-version
since: 1.4
---

## Wozu

Die Version sagt, welchen Stand die App hat. Der Build sagt genau, welche Ausgabe gerade läuft: Wenn etwas nicht stimmt, nennst du den Build, und die Entwicklung weiss, welchen Stand du siehst.

## So geht's

Ein Build sieht so aus: **1.1 · Build 412 · a1b2c3d**. Das ist die Version, die laufende Nummer der Ausgabe und die Kennung des Commits (der Stand des Programmcodes).

1. Schau in der Seitenleiste unter das Benutzermenü. Dort steht die Version, rechts daneben **MCP**.
2. Zeige mit dem Mauszeiger auf die Version oder gehe mit der Tabulatortaste darauf. Ein Hinweis zeigt die Version, den Build, wann er gebaut wurde und, ausser auf dem echten System, die Umgebung (zum Beispiel «TEST»).
3. Wähle die Version. Die Seite **{{ui:nav.version}}** öffnet sich. Oben unter **{{ui:build.installation}}** stehen die Version, der Build, das Datum und, ausser auf dem echten System, die Umgebung.
4. Um den Build in eine Fehlermeldung zu übernehmen, wähle rechts daneben die Taste mit dem Kopier-Symbol (**{{ui:build.copy}}**). Die App kopiert die ganze Kennung, zum Beispiel «1.1 · Build 412 · a1b2c3d», und bestätigt es kurz. Füge sie in deine Meldung ein. Darunter stehen die früheren Versionen mit ihren Neuerungen. Um auch die geplanten zu sehen, schalte **{{ui:systemVersion.showPlanned}}** ein.
5. Um zu prüfen, dass alles auf demselben Stand läuft, öffne **{{ui:nav.admin}} → {{ui:nav.status}}**. Die Zeilen **{{ui:systemStatus.frontend}}** und **{{ui:systemStatus.backend}}** zeigen je den Build und die Commit-Kennung.

## Gut zu wissen

- Die Commit-Kennung nach dem Punkt ist bei Frontend und Backend gleich, wenn alles zusammenpasst. Weichen sie ab, zeigt die Statusseite den Hinweis «{{ui:systemStatus.buildsDiffer}}». Das ist eine Warnung, kein Fehler. Lade die Seite neu. Bleibt der Hinweis, melde ihn mit dem kopierten Build.
- Auf dem Testsystem zeigt ein Band «TEST» oben an, dass du nicht auf den echten Daten arbeitest. Der Build steht dort wie überall.
- Wird die App auf deinem eigenen Rechner entwickelt, heisst der Build **dev**, und die Commit-Kennung endet auf **-dirty**, wenn Änderungen noch nicht gespeichert sind.
- Siehst du keinen Build, sondern nur die Version, konnte die App die Angabe nicht laden. Die App funktioniert trotzdem.
- Die Angaben sind nicht geheim. Sie enthalten keine Adressen und keine Zugangsdaten.

## Für Agenten

Der Agent sieht den Stand ohne weiteren Aufruf: `whoami` liefert zusätzlich zum Konto das Objekt `build` mit `version`, `build`, `shortSha` und `environment`. In einem Bericht oder einer Fehlermeldung nennt er sie als «1.1 · Build 412 · a1b2c3d». Ausserdem gibt `GET /status` der API das Objekt `build` aus, dazu `builtAt`.

## Beispielprompts

- Prüfe mit `whoami`, auf welchem Build der Planer läuft, und nenne ihn als «Version · Build · Kennung».
- Ich melde einen Fehler im Projekt [Projekt]. Schreibe dazu einen Kommentar, der den Build nennt, auf dem er auftritt.
