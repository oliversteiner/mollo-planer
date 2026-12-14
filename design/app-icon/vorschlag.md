# Vorschlag: App-Icon für den Mollo Planer (Auftrag 104 · Teil A & C)

> **Entscheid Oliver (14.12.2026):** **Richtung 1 · Plantafel (Kanban-Klemmbrett)** auf **V2 · Schiefer-Violett**; für X2 (Teil C) **`list-check`** (Font Awesome Free). Der fertige Dateisatz (Teil B) liegt unter `web/` und `apple/`, die Einbau-Übersicht für Bob in `README.md` und die Abschluss-Vorschau in `vorschau/final-satz-vorschau.png`.

Dieser Entwurf legt drei eigenständige Richtungen für das App-Icon des Mollo Planers, drei Varianten der violetten Farbrampe sowie Ersatzvorschläge für das Task-Symbol (X2 aus der Sichtprüfung M6) vor.

---

## Einordnung in die Familie der Mollo-Apps

| App | Heutiger Stand | Farbe & Grund | Zeichen |
|---|---|---|---|
| **Banderole** | eigenes App-Icon (PNG) | Warmes Orange (`hintergrund-original-warm.png`) | Schwarze Druckerpresse mit hellen Trennfugen |
| **Glyph Atelier** | eigenes App-Icon (Skript + PNG) | Winter-Blau (Umfärbung Var. 03 desselben Fotos) | Schräger Füllfederhalter (`#12141A`) mit hellen Trennfugen, Feder auf der Tischkante |
| **Club DB** | nur Standard-`favicon.ico` | noch keine Linie | noch keines |
| **Mollo Planer (neu)** | bisher nur Standard-`favicon.ico` | **Violett** (Umfärbung desselben Fotos) | Eigenes Zeichen im selben Stil (`#12141A` + helle Trennfugen, schräg, kein Blatt, kein Häkchen im Quadrat) |

Alle drei Richtungen halten sich an die gemeinsame Linie (Entscheid 11.12.):

* **Grund:** dasselbe Studio-Fensterfoto (`hintergrund-original-warm.png`), über eine fünfstufige Helligkeitsrampe violett umgefärbt (`color_grade.py`, angepasst aus `GlyphAtelier/Design/AppIcon/color_grade.py`).
* **Zeichen:** dunkle Silhouette `#12141A` mit echten, transparenten Trennfugen (9–14 px im 1024er-Raster), reine Vektor-SVGs ohne Masken (`richtung-*.svg`).
* **Form:** macOS-Superellipse (`n = 5`, 824 px auf 1024, Rand 100 px, Schatten 35 %, Unschärfe 12 px, +10 px nach unten — exakt wie `mac()` in `GlyphAtelier/Design/AppIcon/draw_icon.py`); iOS 1024 px randlos ohne Alpha.
* **Sicherheitszone (`maskable`):** Jede der drei Richtungen liegt vollständig innerhalb des mittleren 80-%-Kreises (`r ≤ 409,6 px` um `(512, 512)`), geprüft durch `draw_icons.py`.
* **16 px und 32 px im Browser-Tab:** Auf einem Foto gehen bei 16 px und 32 px die feinen Trennfugen und der Hintergrund unter (in den Vorschauen ehrlich danebengestellt). Deshalb bringt jede Richtung eine **vereinfachte Tab-Fassung** auf flachem Planer-Violett (`#624C92` hell, `#7F69B0` im Dunkelmodus über `prefers-color-scheme: dark`, weisses vereinfachtes Zeichen) mit.

---

## A1. Drei Varianten der violetten Rampe

Übersicht im direkten Vergleich mit Banderole und Glyph Atelier:
**`vorschau/violett-rampen.png`**

Die Helligkeitskurve entspricht exakt der Vorlage von Glyph Atelier (tiefste Schatten ≈ 27 % Helligkeit, hellstes Fensterlicht ≈ 98 %), damit die Silhouette `#12141A` denselben Kontrast hat und alle drei Apps im Dock gleich schwer wirken.

| Variante | Charakter | Farbstopps (Helligkeit → RGB) | Einordnung |
|---|---|---|---|
| **V1 · Planer-Violett (warm)** *(Empfehlung)* | Angelehnt an `logo.svg` (`#612692`) und Matter Purple (`#624C92`), mit dem gleichen warmen Sonnenlicht-Hauch im Fenster wie Glyph Atelier. | `0.00` (68, 48, 108) · `0.35` (122, 98, 168) · `0.68` (188, 174, 218) · `0.90` (238, 235, 243) · `1.00` (255, 249, 238) | Harmonischstes Gegenstück zu Glyph Atelier `03`; erkennbar das Violett der App. |
| **V2 · Schiefer-Violett** | Kühler, gedämpfter, noch näher an der ruhigen Palette «Mild». | `0.00` (62, 54, 92) · `0.35` (115, 106, 148) · `0.68` (185, 180, 206) · `0.90` (237, 235, 241) · `1.00` (253, 250, 244) | Sehr edel und zurückhaltend; im kleinen Dock neben dem blauen Glyph Atelier aber etwas weniger farblich abgesetzt. |
| **V3 · Amethyst warm** | Leicht rötlicher Pflaumenton mit warmem Abendlicht. | `0.00` (86, 46, 102) · `0.35` (142, 96, 158) · `0.68` (204, 174, 212) · `0.90` (242, 234, 240) · `1.00` (255, 247, 235) | Grösster Farbabstand zum kühlen Blau von Glyph Atelier; schlägt eine Brücke zum warmen Orange von Banderole. |

---

## A2. Drei Richtungen zur Wahl

Gesamtvergleich auf einen Blick: **`vorschau/uebersicht-vergleich.png`**

### Richtung 1 · Plantafel (Kanban-Klemmbrett)

* **Vektorquellen:** `richtung-1-plantafel.svg` (1024 × 1024, max. Radius `358,3 px` → OK), `richtung-1-favicon.svg` (32 × 32)
* **Vorschau:** **`vorschau/richtung-1-vorschau.png`**
* **Idee:** Ein schräggestelltes (+11°) Projekt-Klemmbrett mit oberem Klemmbügel (Öse), kräftigem Rahmen und drei gestaffelten Kanban-Spalten (3 / 2 / 1 Karten), die den Arbeitsfluss ohne Häkchen und ohne Schrift abbilden.
* **Stärken:** Sofort als Planungs- und Kanban-Werkzeug verständlich; der offene Rahmen lässt das Fensterlicht ähnlich lebendig durchscheinen wie bei Banderole.
* **Ehrliche Einschätzung 16 / 32 px:** Das Foto-Icon verschwimmt bei 16 px zu einem grauvioletten Block. Die **vereinfachte Tab-Fassung** (drei pixelgenaue weisse Spalten auf flachem Violett) ist dagegen selbst bei **16 × 16 px** gestochen scharf und in hellen wie dunklen Safari-Tabs sofort erkennbar.

### Richtung 2 · Meilenstein-Fähnchen *(Empfehlung)*

* **Vektorquellen:** `richtung-2-meilenstein.svg` (1024 × 1024, max. Radius `382,8 px` → OK), `richtung-2-favicon.svg` (32 × 32)
* **Vorschau:** **`vorschau/richtung-2-vorschau.png`**
* **Idee:** Eine schräge (+21°) Markiernadel mit Knauf, zwei Schaft-Trennfugen (direktes Familien-Echo auf den Füllfederhalter von Glyph Atelier) und einem dreigeteilten Etappen-Wimpel (Milestone · ToDo · Task). Die feine Nadelspitze ruht exakt auf der Tischkante (`y ≈ 826`), im selben Winkel wie der Füller nebenan.
* **Stärken:** Stärkster Familien-Zusammenhalt im Dock und auf dem iPad-Home-Bildschirm — Banderole (Presse), Glyph Atelier (Füller) und Mollo Planer (Meilenstein-Nadel) wirken wie eine aus einem Guss gestaltete Werkzeug-Suite.
* **Ehrliche Einschätzung 16 / 32 px:** Das Foto-Icon trägt bei 16 px nicht (Nadel und Fugen lösen sich auf). Die **vereinfachte Tab-Fassung** (kräftigerer weisser Schaft ohne Mikro-Fugen + geschlossener Wimpel auf flachem Violett) ist bei **32 px (`@2x` Retina)** sehr klar und bei **16 px (1×)** gut als schräges Fähnchen erkennbar — wegen der diagonalen Linie bei echtem 1× 16 px aber geringfügig weicher als die achsenparallelen Balken von Richtung 1 und 3.

### Richtung 3 · Etappen-M (Monogramm & Aufstieg)

* **Vektorquellen:** `richtung-3-etappen-m.svg` (1024 × 1024, max. Radius `372,9 px` → OK), `richtung-3-favicon.svg` (32 × 32)
* **Vorschau:** **`vorschau/richtung-3-vorschau.png`**
* **Idee:** Verbindung aus Wortmarke («M» von Mollo) und Etappen-Aufstieg: ein leicht geneigtes (−5°), skulpturales «M» aus vier getrennten Segmenten mit 12–14 px Trennfugen und einem höher aufragenden rechten Meilenstein-Pfeiler mit abgesetztem Kopf.
* **Stärken:** Stärkste Markenbindung an «Mollo» und maximale Prägnanz aus der Ferne; die **vereinfachte Tab-Fassung** ist bei **16 px und 32 px** die lesbarste der drei Varianten.
* **Abwägung:** Entfernt sich inhaltlich etwas von den gegenständlichen Atelier-Werkzeugen (Druckerpresse, Füller) — wirkt grafischer und eigenständiger.

---

## A3. Empfehlung

**Empfehlung: Richtung 2 (Meilenstein-Fähnchen) auf Violett-Rampe V1 (Planer-Violett).**
Begründung: Die schräge Markiernadel auf der Tischkante fügt sich mit Abstand am natürlichsten neben den Füllfederhalter von Glyph Atelier und die Presse von Banderole ein, bildet mit dem dreigeteilten Wimpel die Planer-Struktur ohne Text oder Häkchen ab und trägt über die vereinfachte Tab-Fassung auch in hellen und dunklen Safari-Tabs zuverlässig.

*(Alternativen je nach Schwerpunkt: Willst du im Dock sofort «Kanban» zeigen, nimm **Richtung 1**; steht dir maximale 16-px-Prägnanz und das «M» der Wortmarke im Vordergrund, nimm **Richtung 3**; willst du im Dock noch stärkeren Farbkontrast zum Blau von Glyph Atelier, kombiniere mit **V3 · Amethyst warm**.)*

---

## C. Ersatz-Symbol für Tasks (X2 aus der Sichtprüfung M6)

### Befund im Code und in Font Awesome Duotone Light

Das überall genutzte «Häkchen im Quadrat» ist **`square-check`**. In der Vorschau des Assistenten (`frontend/app/components/planer/Tree.vue:174`) steht `<wa-icon name="square-check">` direkt neben dem echten `<wa-checkbox>` zum Streichen — dort wirkt es tatsächlich wie ein zweites, ausgegrautes Kontrollkästchen.

Zur sauberen Trennung der Ebenen:

* **Milestone:** `flag` (bzw. `flag-checkered` als Fallback)
* **ToDo:** `list-check` (drei Zeilen mit winzigen Haken, **ohne** Quadrat — sieht neben einer Checkbox nicht wie ein Kontrollkästchen aus)
* **Task:** bisher **`square-check`** ← **das ist das zu tauschende Symbol**

*(Hinweis zu `list-check`: Falls auch bei ToDos gar kein Haken mehr erscheinen soll, wären `layer-group` oder `bars-staggered` freie Alternativen aus Font Awesome Free; das akute X2-Problem entsteht jedoch durch das Quadrat von `square-check` bei Tasks.)*

### Drei Ersatzvorschläge aus Font Awesome Free (geprüft in Duotone Light)

Alle drei Symbole sind in `@fortawesome/fontawesome-free` enthalten (bestehen also `npm run pro:check`), liegen in Duotone Light vor und kollidieren nicht mit bestehenden Ebenen-Symbolen (`folder`, `flag`, `list-check`, `file-lines`, `lightbulb`, `comment`, `table-columns`).

| Vorschlag | Font-Awesome-Name | Wirkung in Duotone Light (neben `<wa-checkbox>`) | Doppelbelegung in der App |
|---|---|---|---|
| **1. Ticket** *(Empfehlung)* | **`ticket-simple`** | Schlichte horizontale Karte mit seitlichen Kerben; weiche Duotone-Füllung, klares Profil bei 16 px, null Verwechslungsgefahr mit einer Checkbox. Klassisches Bild für ein einzelnes Arbeitspaket/Task. | **keine** |
| **2. Haftnotiz / Karte** | **`note-sticky`** | Quadratische Kanban-Karte mit umgeklappter Ecke unten rechts; in Duotone Light sehr ruhig und sofort als Karte erkennbar, deutlich abgesetzt von einer Checkbox. | einmal in `frontend/app/components/task/ShareSection.vue:84` (Teilen-Menü: Apple Notizen) |
| **3. Baustein** | **`cube`** | Klarer geometrischer Würfel («Arbeitspaket»); in Duotone Light sehr fein und neutral, unverwechselbar neben einer Checkbox, allerdings abstrakter als Ticket oder Karte. | **keine** |

**Empfehlung für C:** **`ticket-simple`** — eindeutig ein einzelner Task, in Duotone Light angenehm leicht, null Checkbox-Anmutung und nirgends sonst in der App belegt.

**Entscheid Oliver (14.12.2026) für C:** **`list-check`** (Font Awesome Free, in Duotone Light geprüft). Damit nutzen ToDos und Tasks künftig gemeinsam `list-check` (drei Zeilen mit kleinen Haken ohne Quadrat), und in der Assistenten-Vorschau (`Tree.vue`) steht kein Quadrat-Kästchen mehr neben dem echten `<wa-checkbox>`. *(Der ursprünglich erwogene Name `list-tree` ist nur in Font Awesome Pro enthalten und würde von `npm run pro:check` abgewiesen.)*

### Vollständige Liste der Stellen im Repo (`square-check`)

Insgesamt **12 Stellen in 9 Dateien** (alle unter `frontend/app/`):

| Datei | Zeile | Verwendung |
|---|---|---|
| `frontend/app/components/planer/Tree.vue` | 174 | Task-Zeile in der Plan- und Assistenten-Vorschau *(direkt neben `<wa-checkbox>` — Hauptauslöser X2)* |
| `frontend/app/components/trash/List.vue` | 31 | Typ-Symbol `TASK` im Papierkorb |
| `frontend/app/components/project/TimelineTask.vue` | 54 | Fallback-Symbol eines Tasks in der Zeitachse |
| `frontend/app/components/task/Card.vue` | 67 | Fallback-Symbol auf der Kanban-Karte |
| `frontend/app/components/task/FormModal.vue` | 157 | Fallback-Symbol im Task-Formular |
| `frontend/app/components/task/Detail.vue` | 192, 202 | Kopf-Symbol und Fallback in den Task-Details |
| `frontend/app/layouts/default.vue` | 94 | Navigationseintrag «Meine Tasks» |
| `frontend/app/utils/commands.ts` | 44 | Befehlspalette (`Cmd+K`) für «Meine Tasks» |
| `frontend/app/pages/index.vue` | 122, 141 | Dashboard-Abschnitt «Meine Tasks» (Kopf + Fallback) |
| `frontend/app/pages/my-tasks.vue` | 102, 119 | Seite «Meine Tasks» (Kopf + Fallback) |

*(Zur Information — falls `list-check` für ToDos separat mitgeprüft werden soll: `Tree.vue:143`, `trash/List.vue:30`, `Timeline.vue:707`, `item/FormModal.vue:191`, `pages/index.vue:172,191`, `pages/projects/[id].vue:58`, `pages/projects/[id]/todos.vue:124,139`. Die Stellen `rich-text/Editor.vue:128` (Aufgabenliste im Editor), `layouts/default.vue:106` & `pages/billing/billable.vue:90` (Abrechenbar) sowie `utils/icon-search.ts:6` betreffen keine ToDos und sollten unabhängig davon bleiben.)*

---

## Nachvollziehbarkeit (Skripte & Dateien in `design/app-icon/`)

* `color_grade.py` *(Quelle: `GlyphAtelier/Design/AppIcon/color_grade.py`)* — erzeugt `hintergruende/hintergrund-v1-planer-violett.png`, `v2-schiefer-violett.png` und `v3-amethyst-warm.png` aus `hintergrund-original-warm.png`.
* `draw_icons.py` *(Quelle: `GlyphAtelier/Design/AppIcon/draw_icon.py`)* — prüft den 80-%-Sicherheitskreis (`maskable`) und rendert iOS-1024- sowie macOS-512-Dateien nach `render/`.
* `render_previews.py` — erzeugt die fünf Vorschau-Montagen unter `vorschau/`.
* `richtung-1-plantafel.svg`, `richtung-2-meilenstein.svg`, `richtung-3-etappen-m.svg` — Vektorquellen (1024 × 1024).
* `richtung-1-favicon.svg`, `richtung-2-favicon.svg`, `richtung-3-favicon.svg` — vereinfachte Tab-Fassungen (32 × 32, Hell/Dunkel).

Erneutes Erzeugen (mit der lokalen Python-Umgebung ausserhalb des Repos):

```bash
~/.venvs/app-icon/bin/python design/app-icon/color_grade.py "/pfad/zu/hintergrund-original-warm.png"
~/.venvs/app-icon/bin/python design/app-icon/draw_icons.py
~/.venvs/app-icon/bin/python design/app-icon/render_previews.py \
  --banderole "/pfad/zu/Banderole/AppIcon-macOS-512.png" \
  --glyph "/pfad/zu/GlyphAtelier/AppIcon-macOS-512.png"
```
