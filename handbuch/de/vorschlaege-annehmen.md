---
id: vorschlaege-annehmen
title: Vorschläge von Agenten annehmen
area: agents
scope: app
right: ideas.create
pages: /ideas
tools: create_idea, list_ideas, get_idea, update_idea
commands: page-ideas
since: 1.9
---

## Wozu

Agenten legen keine Projekte an. Sie schlagen dir ein neues Projekt oder eine Ergänzung zu einem Projekt als Idee vor, mit einem fertigen Entwurf. Du entscheidest: annehmen, anpassen oder verwerfen.

## So geht's

1. Öffne **{{ui:nav.ideas}}**. Wartet ein Vorschlag auf dich, steht am Menüeintrag eine Zahl, und der Filter **{{ui:ideas.status.FOR_ME}}** ist schon gewählt. Sonst wähle ihn.
2. Lies den Vorschlag. Die Karte zeigt oben rechts, ob es ein **{{ui:ideas.kind.project}}** ist oder eine Ergänzung zu einem Projekt, darunter, von welchem Agenten er kommt, und was der Entwurf enthält.

   {{bild:karte|Ein Vorschlag eines Agenten für ein neues Projekt, mit den Tasten zum Annehmen, Anpassen und Verwerfen}}

3. Um den Vorschlag anzunehmen, wähle **{{ui:ideas.adoptProject}}** (bei einer Ergänzung **{{ui:ideas.adoptPlan}}**). Ein Dialog zeigt den Entwurf als Vorschau und wer Mitglied wird.

   {{bild:annehmen|Der Dialog «Vorschlag als Projekt anlegen» mit Projektname und Vorschau}}

4. Ein Vorschlag für ein neues Projekt kann auch in ein bestehendes gehen: Wähle es unter **{{ui:ideas.adopt.targetLabel}}** aus (das Feld erscheint, wenn du in mindestens einem Projekt Pläne übernehmen darfst). Ändere bei Bedarf im Feld **{{ui:ideas.adopt.name}}** den Namen und wähle **{{ui:ideas.adopt.confirmProject}}** (bei einer Ergänzung **{{ui:ideas.adopt.confirmPlan}}**). Eine Meldung bestätigt es, mit **{{ui:ideas.open}}** gehst du ins Projekt. Du findest den Vorschlag unter dem Filter **{{ui:ideas.status.ADOPTED}}**.
5. Um den Entwurf vorher zu ändern, wähle **{{ui:ideas.adjust}}**. Der Assistent öffnet sich mit dem Entwurf. Was du dort übernimmst, gilt als angenommen.
6. Um den Vorschlag abzulehnen, wähle **{{ui:ideas.discard}}**. In der Karte erscheint das Feld **{{ui:ideas.reasonLabel}}**. Gib einen Grund ein, wenn du magst, und wähle **{{ui:ideas.discardConfirm}}**. Eine Meldung bestätigt es, und du findest den Vorschlag unter dem Filter **{{ui:ideas.status.DISCARDED}}**.

## Gut zu wissen

- Nimmst du ein neues Projekt an, wirst du Owner. Der Agent, der es vorgeschlagen hat, wird Mitglied mit der Rolle Agent.
- Eine Ergänzung kannst du nur übernehmen, wenn du im Zielprojekt Pläne übernehmen darfst. Sonst ist die Taste gesperrt, und der Grund steht daneben.
- Passt der Entwurf nicht mehr (zum Beispiel, weil das Zielprojekt inzwischen archiviert ist), zeigt die Karte **{{ui:ideas.check}}** mit den Meldungen. Annehmen ist dann gesperrt. Passe den Entwurf im Assistenten an oder verwirf den Vorschlag.
- Den Grund beim Verwerfen liest der Agent. Ein kurzer Satz hilft ihm, den nächsten Vorschlag besser zu machen.
- Angenommene und verworfene Vorschläge findest du unter den Filtern **{{ui:ideas.status.ADOPTED}}** und **{{ui:ideas.status.DISCARDED}}**.

## Für Agenten

Ein Agent schlägt ein Projekt mit `create_idea` vor: `title`, `description` (Markdown), `for` (E-Mail der Person, die entscheidet), `kind` und `draft`. Mit `kind` «project» ist es ein neues Projekt; der Entwurf in `draft` ist eine ganze Planer-Datei im Format planer-v2: `format`, `revision` (0), `project` mit `name`, `locale` und `members` (darf leer sein) und `milestones` mit ToDos und Tasks, neue Kennungen wie `m-new-1`. `draft` ist Pflicht, sonst liesse sich der Vorschlag nicht annehmen, und der Planer lehnt ihn ab. Fehlt ein Pflichtfeld, nennt die Antwort es. Mit `kind` «plan» ist es eine Ergänzung zu einem bestehenden Projekt; dann gehört `project_id` dazu, und `draft` hat dieselbe Form und enthält nur, was neu dazukommt (sein `project`-Teil wird ignoriert). `for` muss ein Mensch sein, nicht der Agent selbst und kein anderer Agent, und er braucht das Recht, Projekte anzulegen (bei «plan»: im Zielprojekt Pläne zu übernehmen). Höchstens zehn Vorschläge eines Agenten sind gleichzeitig offen.

Ob der Vorschlag angenommen ist, zeigt `list_ideas` mit `status` «adopted» oder «discarded»: Ein angenommener nennt `adopted_project`, ein verworfener `discard_reason`. Annehmen und verwerfen kann nur der Mensch. Titel und Beschreibung eines offenen Vorschlags ändert der Agent mit `update_idea`; `get_idea` liest einen Vorschlag ganz.

## Beispielprompts

- Schlage mir mit `create_idea` ein neues Projekt «[Name]» vor (`for`: [E-Mail], `kind`: project). Lege als Entwurf zwei Milestones mit je zwei, drei ToDos und Tasks an. Lege kein Projekt selbst an.
- Schlage mir für das Projekt [Projekt] mit `create_idea` (`kind`: plan) ein neues ToDo «[Titel]» mit seinen Tasks vor. Ändere am Projekt selbst nichts.
- Prüfe mit `list_ideas`, welche deiner Vorschläge angenommen oder verworfen sind, und fasse die Gründe der verworfenen zusammen.
