# Version und Build

- Recht: –
- Werkzeuge: whoami
- Seiten der App: /system/version, /system/status

## Wozu

Die Version sagt, welchen Stand die App hat. Der Build sagt genau, welche Ausgabe gerade läuft: Wenn etwas nicht stimmt, nennst du den Build, und die Entwicklung weiss, welchen Stand du siehst.

## Gut zu wissen

- Die Commit-Kennung nach dem Punkt ist bei Frontend und Backend gleich, wenn alles zusammenpasst. Weichen sie ab, zeigt die Statusseite den Hinweis «Frontend und Backend laufen auf verschiedenen Ständen.». Das ist eine Warnung, kein Fehler. Lade die Seite neu. Bleibt der Hinweis, melde ihn mit dem kopierten Build.
- Auf dem Testsystem zeigt ein Band «TEST» oben an, dass du nicht auf den echten Daten arbeitest. Der Build steht dort wie überall.
- Wird die App auf deinem eigenen Rechner entwickelt, heisst der Build **dev**, und die Commit-Kennung endet auf **-dirty**, wenn Änderungen noch nicht gespeichert sind.
- Siehst du keinen Build, sondern nur die Version, konnte die App die Angabe nicht laden. Die App funktioniert trotzdem.
- Die Angaben sind nicht geheim. Sie enthalten keine Adressen und keine Zugangsdaten.

## Für Agenten

Der Agent sieht den Stand ohne weiteren Aufruf: `whoami` liefert zusätzlich zum Konto das Objekt `build` mit `version`, `build`, `shortSha` und `environment`. In einem Bericht oder einer Fehlermeldung nennt er sie als «1.1 · Build 412 · a1b2c3d». Ausserdem gibt `GET /status` der API das Objekt `build` aus, dazu `builtAt`.

## Beispielprompts

- Prüfe mit `whoami`, auf welchem Build der Planer läuft, und nenne ihn als «Version · Build · Kennung».
- Ich melde einen Fehler im Projekt \[Projekt\]. Schreibe dazu einen Kommentar, der den Build nennt, auf dem er auftritt.
