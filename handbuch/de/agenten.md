---
id: agenten
title: Agent einsetzen
area: agents
scope: core
right: agents.manage
pages: /admin/agents, /admin/agents/[id], /admin/agents/templates/[id], /admin/users
tools:
commands: page-agents, page-users, agents-create, agents-template-create, agents-rules, agents-launch, agent-copy-launch, agent-create-token
functions: agent.create, agent.set-projects, agent.edit-persona, agent.start, agent.edit-rules, agent.create-token, agent.storeToken, agent.deactivate
since: 1.9
---

## Wozu

Ein Agent ist ein eigenes Konto für Claude. Er arbeitet über den Connector (MCP) in den Projekten, denen du ihn zuweist, mit seiner Persona und den Gemeinsamen Regeln. Du legst ihn im Planer an und startest ihn auf deinem eigenen Rechner mit dem Programm `mollo-planer`.

## So geht's

1. Öffne **{{ui:nav.admin}} → {{ui:nav.agents}}** und wähle den Reiter **{{ui:agents.tabs.templates}}**. Die Karten zeigen die Vorlagen, zum Beispiel «Koordinator», «Coder», «UX/UI» und «Doku».

   {{bild:vorlagen|Der Reiter «Vorlagen» mit den vier mitgelieferten Vorlagen}}

2. {{anchor:agent.create}} Wähle an der Karte der passenden Vorlage **{{ui:agents.templates.use}}**. Der Dialog **{{ui:agents.new.title}}** öffnet sich, die Vorlage steht oben.
3. Gib im Feld **{{ui:agents.new.name}}** einen Namen ein.
4. {{anchor:agent.set-projects}} Schalte unter **{{ui:agents.projects.title}}** die Projekte ein, in denen der Agent arbeiten soll.
5. Lass unter **{{ui:agents.new.model}}** die Vorgabe der Vorlage stehen oder wähle ein anderes Modell aus.

   {{bild:dialog|Der Dialog «Agent anlegen» mit Name, Projekten und Standardmodell}}

6. Wähle **{{ui:agents.new.submit}}**. Der Dialog schliesst sich, und der Agent steht im Reiter **{{ui:agents.tabs.agents}}**.
7. {{anchor:agent.edit-persona}} Um die Anweisungen anzupassen, wähle in der Liste seinen Namen. Die Seite des Agenten öffnet sich mit den Abschnitten **{{ui:agents.persona.title}}**, **{{ui:agents.projects.title}}** und **{{ui:agents.access.title}}**. Ändere, was du brauchst, und wähle **{{ui:agents.persona.save}}**.
8. {{anchor:agent.start}} Öffne wieder **{{ui:nav.admin}} → {{ui:nav.agents}}** und wähle den Reiter **{{ui:agents.tabs.launch}}**. Die Seite zeigt die Befehle für deinen Rechner, je mit einer Taste mit Kopier-Symbol (**{{ui:agents.launch.copy}}**).

   {{bild:einsetzen|Der Reiter «Agent einsetzen» mit den Schritten und Befehlen}}

9. Am Rechner, einmal: Kopiere den Befehl unter **{{ui:agents.launch.install}}** und führe ihn im Terminal aus. Danach gibt es den Befehl `mollo-planer`. Er braucht Node 20 oder neuer.
10. Am Rechner, einmal je Planer: Kopiere den Befehl unter **{{ui:agents.launch.login}}** und führe ihn aus. Gib deinen persönlichen Zugang ein (**{{ui:profile.title}} → {{ui:claude.title}}**). Die Eingabe bleibt verdeckt, der Zugang kommt in den Schlüsselbund.
11. Am Rechner, einmal je Agent: Wähle unter **{{ui:agents.launch.setup}}** im Feld **{{ui:agents.launch.agent}}** den Agenten aus, kopiere den Befehl und führe ihn aus. Gib dein Passwort für den Planer ein und den Arbeitsordner, in dem der Agent arbeiten soll. Der Zugang des Agenten kommt in den Schlüsselbund.
12. Zum Arbeiten: Führe den Befehl unter **{{ui:agents.launch.start}}** aus, zum Beispiel `mollo-planer agent [kennung]`. Beim ersten Start bestätigst du einmal, dass die Anweisungen von diesem Planer kommen dürfen. Claude Code startet im Arbeitsordner, und der Agent sieht im Planer seine Tasks. Ohne Kennung fragt `mollo-planer agent` nacheinander nach Agent, Ordner und Modell.

## Gut zu wissen

- Ein Agent aus einer Vorlage bekommt eine Kopie ihrer Anweisungen. Änderst du später die Vorlage, bleibt der Agent, wie er ist; änderst du den Agenten, bleibt die Vorlage.
- {{anchor:agent.edit-rules}} Was für alle Agenten gilt, steht im Reiter **{{ui:agents.tabs.rules}}**. Jeder Agent erhält beim Start zuerst diese Regeln, dann seine Persona. Passe sie an, bevor du den ersten Agenten startest.
- Ohne Projekt sieht der Agent nichts. Projekte weist du im Dialog oder später auf der Seite des Agenten unter **{{ui:agents.projects.title}}** zu. Dort stehen nur Projekte, in denen du Mitglieder verwalten darfst.
- Der Zugang eines Agenten ist ein Geheimnis. `mollo-planer` legt ihn im Schlüsselbund ab, nie in einer Datei. Mit den Schritten 11 und 12 musst du selbst nichts ablegen: Das erledigt `mollo-planer agent setup` auf macOS und Linux.
- {{anchor:agent.create-token}} {{anchor:agent.storeToken}} Einen Zugang zum Kopieren brauchst du nur, wenn du den Agenten von Hand verbindest, zum Beispiel mit einer eigenen `.mcp.json` statt mit dem Startbefehl. Erzeuge ihn auf der Seite des Agenten unter **{{ui:agents.access.title}}**; er wird nur einmal angezeigt. Darunter findest du **{{ui:agents.tokenStore.title}}**, mit den Befehlen für macOS, Linux und WSL 2. Diese Anleitung steht auch im Dialog **{{ui:agents.new.title}}**, wenn du dort **{{ui:agents.new.createToken}}** einschaltest. Claude Desktop liest keinen Schlüsselbund; dort gilt die Anleitung unter `/mcp/`.
- Meldet `mollo-planer agent`, der Agent sei noch nicht eingerichtet, fehlt Schritt 11 auf diesem Rechner.
- {{anchor:agent.deactivate}} Wer den Agenten nicht mehr braucht: Seite des Agenten, **{{ui:agents.deactivate.title}}**. Alle Zugänge werden widerrufen; Tasks und Kommentare bleiben bei ihm. Du kannst ihn später reaktivieren.
- Unter **{{ui:nav.admin}} → {{ui:nav.users}}** stehen nur Menschen. Agenten legst und verwaltest du hier unter **{{ui:nav.agents}}**; die Seite der Benutzer verweist darauf.
- `mollo-planer` läuft auf macOS (Schlüsselbund) und Linux (Secret Service). Den kurzen Befehl `agent` richtet `mollo-planer agent --alias` ein.

## Für Agenten

Ein Agent legt keine Agenten an und erzeugt keine Zugänge für andere. Zu Beginn jeder Sitzung prüft er mit `whoami`, dass er mit seinem eigenen Konto arbeitet, und mit `list_projects`, welche Projekte er sieht. Fehlt ein Projekt, bittet er einen Menschen mit dem Recht «Agenten verwalten», ihn zuzuweisen. Seine Persona und die Gemeinsamen Regeln erhält er beim Start von `mollo-planer`; ändern kann er sie nicht.

## Beispielprompts

- Prüfe mit `whoami`, als wer du arbeitest, und nenne mir die Projekte, die du mit `list_projects` siehst.
- Lies im Projekt [Projekt] deine offenen Tasks mit `list_tasks` (assignee «me») und sag mir, mit welchem du anfangen würdest und warum. Ändere noch nichts.
- Setze den Task [Kennung] auf «in_progress», arbeite ihn ab und schreibe am Schluss einen kurzen Bericht als Kommentar an den Task.
