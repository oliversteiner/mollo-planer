# UX design: Kanban for large projects

Auftrag 85 · ToDo `t-575` (tasks `k-2224` survey, `k-2225` design, `k-2226` sketch and questions) · Laura, 2026-12-23 · Status: **decided by Oliver on 2026-12-23** (section 12). The build order follows after the review.

Page: `/projects/:id/kanban` (`frontend/app/pages/projects/[id]/kanban.vue`, `components/task/Card.vue`). Sketch and pictures (not in the repository): `next-work/abnahme/85/`; the sketch `skizze-kanban.html` can be used (scope, filters, groups, loading more, dragging; `?lang=en`, `?dark=1`).

Rule numbers such as «UX 7» refer to Oliver's UX rules. Decisions Oliver made on 2026-11-27: default scope is every milestone that is not released; «Done» shows the newest 20 first; a limit with loading more in the other columns too; groups per ToDo; a filter by person.

---

## 1. Survey (part A)

Numbers of our largest project (read only, 2026-12-23): 43 milestones (26 released), 212 ToDos, 745 tasks. Measured in the app with a made-up project of the same size (throwaway database of the browser tests, development build, Chromium).

| Column | Today | In milestones not released | ToDos in the column |
|---|---|---|---|
| Idea | 73 | 73 | |
| Planned | 14 | 14 | |
| Open | 132 | **132** | 45 |
| In progress | 0 | 0 | 0 |
| Review | 14 | 14 | 8 |
| Done | 512 | **172** | |

| Measured today | 1440 px | 390 px |
|---|---|---|
| Height of the page | 86 000 px | 88 000 px |
| Cards in the page (ideas and planned hidden) | 658 | 658 |
| Elements in the page | 20 800 | 20 800 |
| Controls in the board (title and menu of each card) | 1316 | 1316 |
| Answer of the server | 268 kB | |
| Board starts at | 476 px | 556 px |

**What this means**

* **The scope alone solves half of it.** It takes «Done» from 512 to 172, but «Open» stays at 132: none of its tasks is in a released milestone. There the groups and the limit have to do the work.
* **Most ToDos are small.** 132 open tasks spread over 45 ToDos, mostly 1 to 5 tasks, at most 15. A list of ToDos is a readable overview; a list of 132 cards is not.
* **Almost all open tasks have no assignee**, so «Unassigned» is as useful as «My tasks».

**Findings**

* **F1 (high) · No way to an overview.** After two screens nobody knows which column or topic they are in: the column titles scroll away, and the ToDo is a small cut-off line on each card.
* **F2 (high) · «Done» starts with the oldest task.** What was finished today is at the very end, 86 000 px further down.
* **F3 (medium) · Filtering locks dragging without a word.** The cards still show the grab cursor, but nothing moves (`:disabled="… || filtering"`).
* **F4 (medium) · «Move up/down» works on hidden cards while filtering.** The menu counts the neighbours that the filter hides; the card changes place with one of them and nothing visible happens. (From the code.)
* **F5 (medium) · «Move to …» puts the card at the end of the column.** In a long column it disappears from view. Moved into a hidden column (Idea, Planned) it is gone without a message (UX 25).
* **F6 (low) · Switch, hint and filter stand below each other** and push the board down to 476 px.

**Good, stays:** the card (status colour at the edge, title in full, reference, labels, avatar), the menu on every card as the way without dragging, the count at the column title, the sentence that says how many ideas and planned tasks are hidden, details with one click and editing with a double-click.

---

## 2. Principles

1. **Never cut silently.** What the board does not show, it says, with a number and a way to it.
2. **Groups first, cards second.** In a long column all ToDos are visible as rows; cards open for the first ones only.
3. **Dragging means what the eye sees.** A card dropped between two visible cards lands between them, whatever is hidden or not loaded. So dragging needs no lock while filtering (UX 20: solve the cause).
4. **Small projects stay as simple as they are.** Every control appears only when it does something (UX 3).

---

## 3. Layout

```
[Unreleased milestones v] [Everyone v] [(o) Bug v]  [View v]          (o) = filter active, field in the colour of the label
Filtered by "Bug": 57 of 405 tasks from 17 unreleased milestones. [Reset filters]

+--+ +--+  Open (132)     <<  In progress (0) <<  Review (14)    <<  Done (172)      <<
|73| |14|  v Clarification 2    No tasks          v Operation 2        [card]
|I | |P |    1.24 Trial                             1.27 Reports       [card]
|d | |l |    [card]                                 [card]             ...
|e | |a |    [card]                               > Layout 1           Show older (152)
|a | |n |  > Foundation 2                         > Interface 1
+--+ +--+  > Clarification 2
 closed columns as tabs
```

One row of controls, one line of text, then the board. The controls take about 100 px less height than today. Below 40em the controls stand under each other in full width.

| Control | Component | Shown when |
|---|---|---|
| Milestones | `FormSelect` (`wa-select`), label «Milestones» hidden, 21rem | the project has 2 or more milestones |
| Person | `wa-select` with avatars, label «Person» hidden, 13rem | the project has 2 or more members |
| Label | today's filter, 13rem | the project has labels |
| View | `wa-dropdown` with `wa-dropdown-item type="checkbox"`, button «View» with caret | always |

`wa-select`, not `wa-combobox`: the combobox is Pro and must not get new uses. Avatars in the options: `UserAvatar size="xs"`, agents with the robot.

**Menu «View»:** ☑ Group by ToDo · (line) · Expand all ToDos · Collapse all ToDos. The last two only while grouping is on. The switch «Show ideas and planned tasks» and its hint are gone: those two are columns like the others and are closed or open (section 5.1).

### 3.1 An active filter is coloured

**Rule: a coloured field means a filter is active. No colour, no filter.**

| Field | Active when | Colour |
|---|---|---|
| Label | a label is chosen | **the colour of this label** |
| Person | «My tasks», «Unassigned» or a person | brand |
| Milestones | a single milestone | brand. «Unreleased» and «All» are not coloured: they are the normal views |

* Field: background 22 % of the colour on `--wa-color-surface-default`, border 2 px in the colour, darkened towards the text colour (72 %) so that it stands out in the light theme too; text in the normal text colour.
* The label field also shows the **dot** of the label before its name, the same as on the cards; every label in the open list has its dot. So the colour can be recognised again.
* A label without a colour uses brand.
* Colour is never the only sign: the field names the choice, and the line of text says «Filtered by …» with «Reset filters».

---

## 4. Scope (which milestones)

Options, in this order: **Unreleased milestones** (default) · **All milestones** · line · group «Unreleased»: each milestone («2.1 Personal dashboard», without a version only the title) · group «Released»: each milestone. Order as in the project. One choice, not several.

* «Unreleased» means: the release is not `released`, **or the milestone has no version** (for example «Backlog»). A finished milestone stays until it is released.
* **No released milestone in the project:** «Unreleased milestones» and both group titles are left out; the default is called «All milestones». Nobody has to know what a release is.
* **«All milestones» needs no warning** (UX 24): the limits keep the board short in this case too.
* **Remembered** per project in this browser: `localStorage`, key `mollo.kanban.<projectId>.scope`, value `unreleased`, `all` or the id. An unknown id (deleted) falls back to the default. Person and label are **not** remembered, so that nobody finds a half-empty board the next day; they are in the address (`?person=me|none|<id>&label=<id>`), so reload, back and links keep them. The scope is in the address too when it is not the default (`?milestones=all|<id>`); the address wins over the remembered value and is not remembered itself.
* `?task=<id>` opens the details as today, also when the task is outside the scope.

**The line of text** (UX 7) is always there and takes over today's hint (Auftrag 90):

| Case | Text |
|---|---|
| Default | 405 tasks from 17 unreleased milestones. |
| All | 745 tasks from 43 milestones. |
| One milestone | 21 tasks from “2.1 Personal dashboard”. |
| Filtered | Filtered by “My tasks”, “Bug”: 6 of 405 tasks from 17 unreleased milestones. **[Reset filters]** |

The numbers count **all** columns, also the closed ones; each tab carries its own number. «Reset filters» resets person and label, not the scope. The line has `data-help="kanban-scope"`; the hint of Auftrag 90 (`kanban-hidden-hint`) is replaced by the tabs.

---

## 5. Columns

### 5.1 Closing and opening

**Every column can be closed.** A closed column becomes a **tab at the left edge** of the board; the open columns share the freed width equally.

* **Closing:** button `angles-left` at the right of the column head, `appearance="plain"`, name and tooltip «Close column “Idea”».
* **Tab:** 2.75rem wide, as high as the board, in the status colour like the column head (5.2), count as a pill, icon, title turned by 90° (reads upwards). Order as on the board, whatever was closed first. The whole tab is one `<button>`; choosing it opens the column at its usual place. Name: «Open column “Idea”, 73 tasks».
* Count and title of the tab stay visible while scrolling. The count follows scope and filter.
* **The last open column cannot be closed**, its button is missing.
* **Dropping a card on a tab moves it** into that column, at the top; the tab is outlined during the drag and stays closed. The message has a «Show» button (8.3).
* **Default:** «Idea» and «Planned» closed (as they are hidden today), the others open.
* **Remembered** in this browser for all projects: `mollo.kanban.closedColumns`. Whoever has today's switch for ideas on starts with all columns open.
* **Width:** columns are at least 10.5rem wide. Below that they wrap into a second row; closing a column avoids it. In a column narrower than 15.5rem the icon of the card and the words «Newest first» are left out, and titles are hyphenated (`hyphens: auto; hyphenate-limit-chars: 7 3 3`).
* **Narrow (below 40em):** the tabs lie in a row above the columns, not turned.
* Focus: after closing on the tab, after opening on the close button of the column.

### 5.2 Content

**Head:** icon, title, count as a pill (UX 6), in «Done» the words «Newest first». The whole head, and the tab of a closed column, has the **colour of the status**, the same pair as `StatusBadge`, so column, card edge and badge belong together.

| Status | Icon | Light: fill / text | Dark: fill / text |
|---|---|---|---|
| Idea | `lightbulb` | purple-90 / purple-30 | purple-20 / purple-90 |
| Planned | `calendar` | gray-80 / gray-20 | gray-20 / gray-90 |
| Open | `circle` | gray-80 / gray-20 | gray-20 / gray-90 |
| In progress | `circle-half-stroke` | blue-90 / blue-30 | blue-20 / blue-90 |
| Review | `eye` | orange-90 / orange-30 | orange-20 / orange-90 |
| Done | `circle-check` | green-90 / green-30 | green-20 / green-90 |

(`--wa-color-…`.) Only «Open» differs from its badge in the light theme (gray-80 instead of gray-90): gray-90 is as light as the page, the head would disappear. While the head sticks to the top, its corners are square, so that no card shows through. Title, icon and close button take the text colour; the pill has `--wa-color-surface-default`. The icons are decoration (no name for screen readers), all are in Font Awesome Free. Icons and colours belong in **one** place that `StatusBadge`, card and board share. Today `StatusBadge` shows «Idea» in gray in the dark theme, because its rule for purple is overridden; correct it at the same time.

The count is the real total for scope and filter, not the number of loaded cards. The head **stays visible while scrolling** (`position: sticky` below the header of the app), so the column is known everywhere and a drag has a target.

**Card:** the menu «…» no longer stands beside the title, where it took a third of its width. From top to bottom:

1. Row: icon · reference (`ItemRef`) · menu «…» at the right end. The button is 1.75rem high, at least 24 px as a target.
2. **Title over the full width.**
3. ToDo name on a **line of its own**, in full, only where the column is not grouped («Done», or grouping off).
4. Labels, due date, comments and avatar as today.

The title grows from 147 to 193 px with four columns and from 81 to 127 px with six; cards get about 15 % lower with six and stay about as high as before with four (average of all columns, with the extra line in «Done»). The menu stays visible, not only on hover (touch). In the calm view the reference is hidden as today; icon and menu keep the row. The title stays the heading of the card for screen readers; the order of the focus follows the picture: menu, then title.

**Order:** «Done» by the time of finishing, newest first (`done_at`, then id). All other columns by their place, as today.

**How much is shown**

| | Grouped (default) | Not grouped |
|---|---|---|
| Idea, Planned, Open, In progress, Review | **All ToDos as rows, only the first one is open**, all others are closed. Opening a ToDo loads its cards | the first **30** cards, then «Show more (102)», 30 at a time |
| Done | never grouped: the newest **20**, then «Show older (152)», 20 at a time | the same |

* ToDo rows are cheap and are not limited up to 50; from the 51st: «Show more ToDos (n)».
* A ToDo with more than 30 cards in one column shows 30 and «Show more (n)» at its end.
* The number in the button is what is still missing; without a rest there is no button. Button: `appearance="plain" variant="brand" size="s"`, left, below the last card (UX 4).
* A new scope or filter starts at the top again. The polling (every 30 seconds) keeps what is loaded and open.

**Why «Done» is not grouped** (deviation from decision 4, confirmed on 2026-12-23): groups would tear the order by time apart, and the question to this column is «what was finished last?». Its cards show the ToDo name, as today.

---

## 6. Groups per ToDo

Row: arrow (`chevron-right`, `chevron-down`) · **ToDo title** in full, wrapping (UX 15) · below it quietly version and milestone · count in this column as an outlined pill.

* **Order:** milestones in the order of the project, then ToDos in the order of their milestone. The same ToDo stands in the same relative place in every column. Inside a ToDo: the place on the board.
* A ToDo without a card in a column (after filtering) has no row there.
* Cards in a group leave out the ToDo name; it is in the row above.
* The row is one `<button>` with `aria-expanded` and `aria-controls`, over the full width, like the todos on the project page. Enter and Space toggle, the focus stays.
* Open and closed is per column, for this visit, not remembered. What the person toggled wins over the rule «only the first one». «Expand all ToDos» loads up to the limits above.
* Grouping is **on by default** and remembered for all projects in this browser (`useStoredSwitch('mollo.kanban.groupByTodo', true)`). With only one ToDo in the scope there are no rows, and the menu entry is left out (UX 3).

---

## 7. Filter by person

Options: **Everyone** (default) · **My tasks** · **Unassigned** · line · group «Members»: name with avatar, by name, agents with the robot and the word «Agent» as in the choice of a person. Former members who still have tasks here are listed at the end.

Person and label work together (both must match). «My tasks» is left out for someone who is not a member.

---

## 8. Moving

### 8.1 Dragging, case by case

**Dragging from column to column always works**: Open → In progress → Review → Done and back, with filters, with groups, and onto a closed column. It changes the status; the task keeps its ToDo.

| Case | Rule |
|---|---|
| Scope, person or label filter active | **allowed.** The card lands directly after the visible card above it (or before the one below, at the top) |
| Not everything loaded | **allowed**, the same rule. Nothing has to be loaded first |
| Within a ToDo | allowed, line shows the place |
| Into another column, grouped | allowed. **The whole column is the target** (outline). The card goes to **its own ToDo** there; the row appears or opens. Dropped on a card of the same ToDo it takes that place, otherwise the first place |
| Onto another ToDo in the same column | **not possible**, with hint: «Moving does not change the ToDo. Select “Edit” for that.» Nothing changes on dropping |
| Onto the tab of a closed column | allowed, first place of its ToDo there; the column stays closed, message with «Show» |
| Into «Done» | allowed, always lands on top |
| Within «Done» | **not possible**, with hint: «Sorted by date: newest first.» |
| Without the right `task.move`, or project archived | no dragging and no grab cursor, no hint |

**Another ToDo by dragging: no.** One movement would change two things, status and plan, and the second one by accident: the target column mostly shows other ToDos. The way is «Edit» → ToDo (exists), or the project page, where dragging means exactly that.

**The hint** appears during the drag below the column head, over the cards (`position: absolute`), so that nothing shifts under the pointer. `wa-callout` look in the brand colour with `circle-info`; gone when the drag leaves or ends.

A closed ToDo of the same task opens after 600 ms (as on the project page).

### 8.2 Without dragging

Card menu, in this order: Edit · Move up · Move down · Move to «…» (other columns) · Delete.

* «Move up/down» count **visible** neighbours within the ToDo (without groups: within the column); missing at the ends and in «Done». This fixes F4.
* «Move to …» puts the card in the **first** place of its ToDo there (without groups: of the column) instead of the last, so it stays visible (F5).
* The focus stays with the card: after moving it is on the title of the card in its new place. Screen reader: «“{title}” is now in “{column}”.»

### 8.3 When a card leaves the view (UX 25)

A message with the button «Show» (`useToast` with `action`, look from Auftrag 122):

| Trigger | Message | «Show» does |
|---|---|---|
| Moved to a closed column | “{title}” is now in “Planned”. | opens the column and the ToDo, focus on the card |
| Edited so that the filter no longer matches | “{title}” is no longer in this filter. | resets the filters, focus on the card |
| New task outside scope or filter | Task “{title}” created. | opens the details of the task |

---

## 9. States

| State | What is shown |
|---|---|
| First load | as today (`LoadingState variant="cards"`); the controls are there already |
| Scope or filter changes | the old board stays with `aria-busy="true"` until the answer is there; only after 300 ms it turns quiet (opacity 0.6). No flicker |
| Loading more, opening a ToDo | button with `loading`, or three `wa-skeleton` in the ToDo; the rest stays usable |
| Error at first load | as today (Auftrag 114) |
| Error while loading more | at the place of the button (UX 26): «These tasks could not be loaded.» with «Try again» |
| Column empty | «No tasks», with a filter «No task matches the filter.» |
| One milestone without tasks | instead of the board: «There are no tasks in this milestone yet.» with «+ Create task» |
| Project without milestones or ToDos | `EmptyState`: «Tasks belong to a ToDo. Start with a milestone.» with a button to the project page. No controls |
| Very long title | wraps in full, words break (`overflow-wrap: anywhere`) |

---

## 10. Keyboard, screen reader, calm view, narrow

* **Tab order:** Milestones → Person → Label → View → buttons in the line → tabs of closed columns → column by column: close button → ToDo row → its cards (menu, title) → next row → «Show more». With groups closed, a column is one stop per ToDo.
* **After «Show more/older»** the focus goes to the title of the **first new card** (the button moves down with the list), without scrolling. `aria-live="polite"`: «20 more tasks loaded.»
* **Column** is a `section` with the column name; the pill gets the hidden word «tasks».
* **Dark theme:** tokens only. Contrast measured in the sketch, light/dark: line of text 5.6/6.6, ToDo title 15.1/15.1, milestone below it 6.3/5.6, ToDo name on the card 7.0/6.2 (needed 4.5); text in a coloured field at least 13.4/12.7, column head at least 7.5/10.1. Border of a coloured field against the page 3.9/8.9 (needed 3).
* **Calm view (Zen):** the row of controls is hidden (`data-zen="hide"`). The line of text stays **only while a filter or a single milestone is chosen**, with its reset button, otherwise tasks seem to be missing. ToDo rows, column heads, tabs and «Show more» stay.
* **Palette** (`useCommands`): «Kanban: only my tasks» / «Kanban: everyone», «Reset filters» (when filtering), «Kanban: all milestones» / «… unreleased milestones», «Group by ToDo» on/off, «Expand all ToDos», «Collapse all ToDos», «Close column …» / «Open column …» for each column (replaces the two for ideas).
* **Narrow:** columns below each other as today, no overflow at 390 and 820 px. Improving it further belongs to the idea «Schmale Ansicht optimieren».

---

## 11. Texts

English is the source. Existing keys stay unless listed as replaced.

| Key | EN | DE |
|---|---|---|
| `kanban.scope.label` | Milestones | Milestones |
| `kanban.scope.unreleased` | Unreleased milestones | Nicht veröffentlichte Milestones |
| `kanban.scope.all` | All milestones | Alle Milestones |
| `kanban.scope.groupUnreleased` | Unreleased | Nicht veröffentlicht |
| `kanban.scope.groupReleased` | Released | Veröffentlicht |
| `kanban.person.label` | Person | Person |
| `kanban.person.everyone` | Everyone | Alle Personen |
| `kanban.person.me` | My tasks | Meine Tasks |
| `kanban.person.none` | Unassigned | Nicht zugewiesen |
| `kanban.person.members` | Members | Mitglieder |
| `kanban.view.label` | View | Ansicht |
| `kanban.view.group` | Group by ToDo | Nach ToDo gruppieren |
| `kanban.view.expandAll` | Expand all ToDos | Alle ToDos aufklappen |
| `kanban.view.collapseAll` | Collapse all ToDos | Alle ToDos zuklappen |
| `kanban.line.tasks` | {count} task from {scope}. \| {count} tasks from {scope}. | {count} Task aus {scope}. \| {count} Tasks aus {scope}. |
| `kanban.line.filtered` | Filtered by {names}: {count} of {total} tasks from {scope}. | Gefiltert nach {names}: {count} von {total} Tasks aus {scope}. |
| `kanban.line.scopeUnreleased` | {count} unreleased milestone \| {count} unreleased milestones | {count} nicht veröffentlichten Milestone \| {count} nicht veröffentlichten Milestones |
| `kanban.line.scopeAll` | {count} milestone \| {count} milestones | {count} Milestone \| {count} Milestones |
| `kanban.line.scopeOne` | “{title}” | «{title}» |
| `kanban.line.reset` | Reset filters | Filter zurücksetzen |
| `kanban.closeColumn` | Close column “{column}” | Spalte «{column}» schliessen |
| `kanban.openColumn` | Open column “{column}”, {count} task \| Open column “{column}”, {count} tasks | Spalte «{column}» öffnen, {count} Task \| Spalte «{column}» öffnen, {count} Tasks |
| `kanban.newestFirst` | Newest first | Neueste zuerst |
| `kanban.showMore` | Show more ({count}) | Weitere anzeigen ({count}) |
| `kanban.showOlder` | Show older ({count}) | Ältere anzeigen ({count}) |
| `kanban.showMoreTodos` | Show more ToDos ({count}) | Weitere ToDos anzeigen ({count}) |
| `kanban.loaded` | {count} more task loaded. \| {count} more tasks loaded. | {count} weiterer Task geladen. \| {count} weitere Tasks geladen. |
| `kanban.loadMoreError` | These tasks could not be loaded. | Diese Tasks konnten nicht geladen werden. |
| `kanban.empty` | No tasks | Kein Task |
| `kanban.emptyFiltered` | No task matches the filter. | Kein Task passt zum Filter. |
| `kanban.emptyMilestone` | There are no tasks in this milestone yet. | In diesem Milestone gibt es noch keine Tasks. |
| `kanban.emptyProject` | Tasks belong to a ToDo. Start with a milestone. | Tasks gehören zu einem ToDo. Beginne mit einem Milestone. |
| `kanban.hintOtherTodo` | Moving does not change the ToDo. Select “Edit” for that. | Verschieben ändert das ToDo nicht. Wähle dafür «Bearbeiten». |
| `kanban.hintByDate` | Sorted by date: newest first. | Hier gilt das Datum: Neueste zuerst. |
| `kanban.movedTo` | “{title}” is now in “{column}”. | «{title}» ist jetzt in «{column}». |
| `kanban.leftFilter` | “{title}” is no longer in this filter. | «{title}» ist nicht mehr in diesem Filter. |
| `kanban.show` | Show | Zeigen |

`kanban.showIdeas`, `kanban.showIdeasHint` and the texts of the hint from Auftrag 90 are no longer needed.

Help anchors (`data-help`): `kanban-scope`, `kanban-person`, `kanban-view`, `kanban-group`, `kanban-column`, `kanban-more`.

---

## 12. Decisions (Oliver, 2026-12-23)

1. **«Done» without groups**, newest first: yes.
2. **All ToDos as rows:** yes. Changed: by default **only the first ToDo of each column is open** (the draft had opened up to 30 cards).
3. **Dragging:** moving from Open to In progress to Review has to work. It does, in every state (8.1). The task keeps its ToDo; that is changed with «Edit» or on the project page.
4. **«Move to …» puts the card first:** yes.
5. **Remember the scope, not person and label:** yes.
6. **New: an active filter is coloured**, the label filter in the colour of its label (3.1).
7. **New: icon in every column head, head in the colour of the status** (5.2).
8. **New: every column can be closed** and becomes a tab at the left edge; the open ones share the width (5.1).
9. **New: the menu of a card stands in a row with the reference above the title**, the ToDo name on its own line (5.2).

---

## 13. Notes for the build (for Stuard)

**What the board needs from the server**

* Arguments: scope (unreleased, all, one milestone), person (me, none, id), label, grouped or not.
* Per column: total for scope and filter; the totals of closed columns too, but not their cards; those are loaded on opening; the total without person and label for «6 of 405».
* Grouped: per column all ToDo rows (id, title, milestone with version, count) and the cards of the first one. Then the cards of one ToDo in one column on request.
* Not grouped and «Done»: cards with a cursor or offset. «Done» sorted by `done_at` (index `project_id, done_at` exists).
* Per project: the milestones with version and release for the choice (exists in other queries).

**Risks**

1. **`moveTask` takes an absolute place in the whole column** (`Ordering::move`). With filter, scope, groups or a partly loaded column the page does not know it. The design needs «after task X / before task X» (or «first»), resolved by the server under the project lock. **Without it dragging would have to be locked in nearly every state, also in the default one.** So this comes first.
2. **Neighbour gone:** if task X was moved or deleted meanwhile, the server should not fail but put the card first in its own ToDo in the target column (without groups: first in the column; «Done»: on top); the answer brings the real place.
3. **`board_position` in «Done»** loses its meaning for the page. The server keeps writing it (other places may read it), it is only no longer used for the order on the page.
4. **`done_at` of old tasks:** check whether imported tasks have a value; without one they go to the end. If values are filled in later: a separate migration that only touches empty ones.
5. **Polling and own changes** (`useProjectRevision`): a reload must fetch the loaded range again, otherwise the board jumps back to the first 20 or 30 cards.
6. **`ProjectRefresh` and the caches:** today every place reads the whole board from one query. After creating, editing or deleting a task, counts and ToDo rows have to follow.
7. **`editTask` looks for the task in the loaded columns** to learn `viewerCanUpdate`; with `?task=` outside the scope this has to come from the task itself.
8. **Sticky head** needs the height of the app header (`--header-height` and friends from `wa-page`) and must not end up under an ancestor with `overflow`.
9. **Label categories, MCP and CLI are not affected**; `kanban(projectId)` without arguments should keep its answer while old pages are open.
10. **Rights:** hiding the drag cursor and the menu entries is comfort only. `moveTask` stays behind its policy (`@can`, `Rights::allows` with `task.move`), also with a neighbour. The neighbour must be in the same project; an id from elsewhere is treated like a missing one (risk 2), so that the answer reveals nothing about other projects.
11. **`moveTask` never changes the ToDo of a task**, whatever ToDo the neighbour belongs to. Without groups a neighbour from another ToDo is normal and only gives the place.

**Suggested order:** (1) server: neighbour in `moveTask`; (2) scope, «Done» by date, limits, line of text; (3) closing columns; (4) person filter, coloured fields, dragging while filtering; (5) groups.

**Tests that matter:** a drop while filtering lands between the visible neighbours and leaves the hidden ones in order; the same with a partly loaded column; totals with scope and filter; a milestone without a version counts as unreleased; moving into «Done» comes first; dropping on a closed column; the last open column stays; focus after loading more; no moving without `task.move`; a neighbour from another project or a deleted one; a neighbour from another ToDo leaves the ToDo unchanged.

---

## 14. Check against the UX rules

| Rule | Here |
|---|---|
| 3 Only when it does something | controls depend on the number of milestones, members, labels, ToDos |
| 4 Main action at the end of a list | «Show more/older» at the end. **Deviation:** «+ Create task» is not repeated below each column; four to six equal buttons would be more noise than help |
| 5 «+» | only at «Create task» |
| 6 Numbers as pills | column heads and ToDo rows; in buttons in brackets, as decided on 2026-11-27 |
| 7 Description | the line of text |
| 13 Names, not ids | person and milestone by name |
| 15 Nothing cut off | ToDo titles wrap. The ToDo name on cards wraps too |
| 16 Three or five options | person: 3 fixed ones, members as a group; scope: 2 fixed ones, milestones in two groups; menu «View»: 1 + 2. **Deviation** for the scope: every entry is needed, grouping keeps it readable |
| 17 The easiest way | dragging works in every state instead of an instruction to reset the filter |
| 20 Solve the cause | place by neighbour instead of a lock |
| 21 About the matter | «Unassigned», «Newest first». «Unreleased» is only used where the project has releases |
| 22, 25, 26 Effect, never gone silently, message at the place | live texts, message with «Show», hint in the column, error at the button |
| 23 Nothing hidden | closed columns stay visible as tabs with name and count |
| 24 Warnings | none for «All milestones» |
| R11 No dialog over a dialog | no dialog involved |

## 15. Checked and not checked

**Checked** in the sketch (Chromium, headless, 745 tasks): 1440, 820 and 390 px without overflow, light and dark, German and English; dragging into another column, onto another ToDo, within «Done» and while filtering; the chain Open → In progress → Review → Done → Open; onto a closed column and «Show»; closing and opening columns with the keyboard; one to six open columns; loading older tasks and closing a ToDo with the keyboard; contrast. The default board has 24 cards instead of 658 and is 4400 px high instead of 86 000.

**Not checked:** Safari, Firefox, a real iPad (dragging by touch), VoiceOver; loading times with the new query (there is none yet); the calm view, the states in section 9 except the empty columns, and the limits for more than 50 ToDos or more than 30 cards in one ToDo (specified, not in the sketch).
