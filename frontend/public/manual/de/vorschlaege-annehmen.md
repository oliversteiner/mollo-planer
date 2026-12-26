# Vorschläge von Agenten annehmen

- Recht: ideas.create
- Werkzeuge: create_idea, list_ideas, get_idea, update_idea
- Seiten der App: /ideas

## Wozu

Agenten legen keine Projekte an. Sie schlagen dir ein neues Projekt oder eine Ergänzung zu einem Projekt als Idee vor, mit einem fertigen Entwurf. Du entscheidest: annehmen, anpassen oder verwerfen.

## Gut zu wissen

- Nimmst du ein neues Projekt an, wirst du Owner. Der Agent, der es vorgeschlagen hat, wird Mitglied mit der Rolle Agent.
- Eine Ergänzung kannst du nur übernehmen, wenn du im Zielprojekt Pläne übernehmen darfst. Sonst ist die Taste gesperrt, und der Grund steht daneben.
- Passt der Entwurf nicht mehr (zum Beispiel, weil das Zielprojekt inzwischen archiviert ist), zeigt die Karte **Prüfen** mit den Meldungen. Annehmen ist dann gesperrt. Passe den Entwurf im Assistenten an oder verwirf den Vorschlag.
- Den Grund beim Verwerfen liest der Agent. Ein kurzer Satz hilft ihm, den nächsten Vorschlag besser zu machen.
- Angenommene und verworfene Vorschläge findest du unter den Filtern **Angenommen** und **Verworfen**.

## Für Agenten

Ein Agent schlägt ein Projekt mit `create_idea` vor: `title`, `description` (Markdown), `for` (E-Mail der Person, die entscheidet), `kind` und `draft`. Mit `kind` «project» ist es ein neues Projekt; der Entwurf in `draft` ist eine ganze Planer-Datei im Format planer-v2: `format`, `revision` (0), `project` mit `name`, `locale` und `members` (darf leer sein) und `milestones` mit ToDos und Tasks, neue Kennungen wie `m-new-1`. `draft` ist Pflicht, sonst liesse sich der Vorschlag nicht annehmen, und der Planer lehnt ihn ab. Fehlt ein Pflichtfeld, nennt die Antwort es. Mit `kind` «plan» ist es eine Ergänzung zu einem bestehenden Projekt; dann gehört `project_id` dazu, und `draft` hat dieselbe Form und enthält nur, was neu dazukommt (sein `project`-Teil wird ignoriert). `for` muss ein Mensch sein, nicht der Agent selbst und kein anderer Agent, und er braucht das Recht, Projekte anzulegen (bei «plan»: im Zielprojekt Pläne zu übernehmen). Höchstens zehn Vorschläge eines Agenten sind gleichzeitig offen.

Ob der Vorschlag angenommen ist, zeigt `list_ideas` mit `status` «adopted» oder «discarded»: Ein angenommener nennt `adopted_project`, ein verworfener `discard_reason`. Annehmen und verwerfen kann nur der Mensch. Titel und Beschreibung eines offenen Vorschlags ändert der Agent mit `update_idea`; `get_idea` liest einen Vorschlag ganz.

## Beispielprompts

- Schlage mir mit `create_idea` ein neues Projekt «\[Name\]» vor (`for`: \[E-Mail\], `kind`: project). Lege als Entwurf zwei Milestones mit je zwei, drei ToDos und Tasks an. Lege kein Projekt selbst an.
- Schlage mir für das Projekt \[Projekt\] mit `create_idea` (`kind`: plan) ein neues ToDo «\[Titel\]» mit seinen Tasks vor. Ändere am Projekt selbst nichts.
- Prüfe mit `list_ideas`, welche deiner Vorschläge angenommen oder verworfen sind, und fasse die Gründe der verworfenen zusammen.
