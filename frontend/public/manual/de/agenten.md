# Agent einsetzen

- Recht: agents.manage
- Werkzeuge: –
- Seiten der App: /admin/agents, /admin/agents/[id], /admin/agents/templates/[id], /admin/users
- Funktionen: agent.create, agent.set-projects, agent.edit-persona, agent.start, agent.edit-rules, agent.create-token, agent.storeToken, agent.deactivate

## Wozu

Ein Agent ist ein eigenes Konto für Claude. Er arbeitet über den Connector (MCP) in den Projekten, denen du ihn zuweist, mit seiner Persona und den Gemeinsamen Regeln. Du legst ihn im Planer an und startest ihn auf deinem eigenen Rechner mit dem Programm `mollo-planer`.

## Gut zu wissen

- Ein Agent aus einer Vorlage bekommt eine Kopie ihrer Anweisungen. Änderst du später die Vorlage, bleibt der Agent, wie er ist; änderst du den Agenten, bleibt die Vorlage.
- Was für alle Agenten gilt, steht im Reiter **Gemeinsame Regeln**. Jeder Agent erhält beim Start zuerst diese Regeln, dann seine Persona. Passe sie an, bevor du den ersten Agenten startest.
- Ohne Projekt sieht der Agent nichts. Projekte weist du im Dialog oder später auf der Seite des Agenten unter **Projekte** zu. Dort stehen nur Projekte, in denen du Mitglieder verwalten darfst.
- Der Zugang eines Agenten ist ein Geheimnis. `mollo-planer` legt ihn im Schlüsselbund ab, nie in einer Datei. Mit den Schritten 11 und 12 musst du selbst nichts ablegen: Das erledigt `mollo-planer agent setup` auf macOS und Linux.
- Einen Zugang zum Kopieren brauchst du nur, wenn du den Agenten von Hand verbindest, zum Beispiel mit einer eigenen `.mcp.json` statt mit dem Startbefehl. Erzeuge ihn auf der Seite des Agenten unter **Zugänge**; er wird nur einmal angezeigt. Darunter findest du **Token im Schlüsselbund ablegen**, mit den Befehlen für macOS, Linux und WSL 2. Diese Anleitung steht auch im Dialog **Agent anlegen**, wenn du dort **Zugang gleich hier erzeugen** einschaltest. Claude Desktop liest keinen Schlüsselbund; dort gilt die Anleitung unter `/mcp/`.
- Meldet `mollo-planer agent`, der Agent sei noch nicht eingerichtet, fehlt Schritt 11 auf diesem Rechner.
- Wer den Agenten nicht mehr braucht: Seite des Agenten, **Agent deaktivieren**. Alle Zugänge werden widerrufen; Tasks und Kommentare bleiben bei ihm. Du kannst ihn später reaktivieren.
- Unter **Administration → Benutzer** stehen nur Menschen. Agenten legst und verwaltest du hier unter **Agenten**; die Seite der Benutzer verweist darauf.
- `mollo-planer` läuft auf macOS (Schlüsselbund) und Linux (Secret Service). Den kurzen Befehl `agent` richtet `mollo-planer agent --alias` ein.

## Für Agenten

Ein Agent legt keine Agenten an und erzeugt keine Zugänge für andere. Zu Beginn jeder Sitzung prüft er mit `whoami`, dass er mit seinem eigenen Konto arbeitet, und mit `list_projects`, welche Projekte er sieht. Fehlt ein Projekt, bittet er einen Menschen mit dem Recht «Agenten verwalten», ihn zuzuweisen. Seine Persona und die Gemeinsamen Regeln erhält er beim Start von `mollo-planer`; ändern kann er sie nicht.

## Beispielprompts

- Prüfe mit `whoami`, als wer du arbeitest, und nenne mir die Projekte, die du mit `list_projects` siehst.
- Lies im Projekt \[Projekt\] deine offenen Tasks mit `list_tasks` (assignee «me») und sag mir, mit welchem du anfangen würdest und warum. Ändere noch nichts.
- Setze den Task \[Kennung\] auf «in\_progress», arbeite ihn ab und schreibe am Schluss einen kurzen Bericht als Kommentar an den Task.
