# UX-Entwurf: eigene Themes für das Kit

Auftrag 159 · ToDo `t-1840` · Laura, 27.12.2026 · Stand: **Richtung entschieden (Oliver, 27.12.2026), Werte noch nicht umgesetzt.** Vergleichsseiten, Bilder und die ganze Kontrasttabelle liegen im privaten Arbeits-Repo `mollo-label-core-arbeit` unter `konzepte/mollo-theme/entwuerfe/` (nicht in diesem Repo).

## Ziel

Alle Produkte auf dem Kit bekommen Themes, die wir selbst besitzen und mit dem Kit weitergeben dürfen. Im Mollo Planer ersetzt das neue Theme «Matter» mit der Palette «Mild» (beide Web Awesome Pro).

## Entscheid

| Theme | Für | Richtung |
|---|---|---|
| `web` | Web-Apps, zuerst der Mollo Planer | **Aufbau von B · Leinen auf dem Hintergrund «Kreide»** |
| `app` | Web- und Windows-Versionen der Apple-Apps | **A und C als ein Theme mit zwei Stufen**, umschaltbar: normal für alle, kompakt für Profis |

Das Theme `app` hat **eine** Farbwelt (die von C) und **eine** Schrift (**Inter**, SIL OFL 1.1, mitgeliefert; Oliver, 27.12.2026). Der Umschalter ändert nur die Masse, nie Farbe, Schrift oder Reihenfolge. Sonst sähe die App nach dem Umschalten aus wie eine andere.

| | Normal | Kompakt |
|---|---|---|
| Schrift | 14 px | 13 px |
| Bedienelement / Zeile | 36 / 44 px | 28 / 36 px |
| Listenzeile mit Piktogramm | 56 px | 38 px |
| Radius Element / Fläche | 8 / 12 px | 5 / 6 px |
| Gruppen | Karten | Linien |
| Medienliste im Label Editor, 12 Einträge | 725 px hoch | 498 px hoch |
| Medienformular im Label Editor | 697 px hoch | 556 px hoch |

Kompakt zeigt höchstens doppelt so viel wie normal. Zeilen mit Piktogramm brauchen Luft um das Bild.

**Schriften im Theme `web`:** Grundschrift **Inter**, für H1 und H2 **Aleo** (beide SIL OFL 1.1, mitgeliefert; Oliver, 27.12.2026). In Aleo stehen Seitentitel, Abschnitte, Milestones und der Titel der Task-Details. H1 28 px (Handy 25 px), Abschnitte und Milestones 16 px, Titel der Task-Details 18 px. Kleine Titel wie Kanban-Spalten und Navigation bleiben in Inter.

**Schriftgrössen im Theme `web`** folgen der heutigen App, weil der Planer viel Text zeigt (Oliver, 27.12.2026). Inter läuft 7 bis 8 % breiter als Wix Madefor Text, darum sind die Pixelwerte kleiner: 14 px für Navigation, Titel in Listen, Felder und Lesetext (App 16 px), 13 px für die Zeilen der Milestones, Titel der Karten und Kommentare (App 14 px), 12 px für Kennung, Status, Labels und Datum. Darunter nur Zähler und Initialen. Zeile in den Milestones 38 px.

**Hintergrund im Theme `web`: «Kreide»**, fast neutral, hell `#FAFAF9`, dunkel `#171716` (Oliver, 27.12.2026). Das warme Papier der ersten Runde lag zu nah an der Zen-Ansicht; es bleibt der Zen-Ansicht vorbehalten, damit man den Wechsel spürt.

**Ebenen im Mollo Planer** erkennt man an der Fläche, nicht nur am Einzug (Oliver, 27.12.2026): Milestone = graues Band (hell `#EDECE8`, dunkel `#292826`), ToDo = keine Fläche, fett, Tasks = weisser Kasten mit feinem Rand (dunkel `#1F1F1E`). Auf dem Board trägt der Spaltentitel eine zarte Statusfarbe, die Tasks sind weisse Karten. Der Akzent bleibt für Bedienung und Auswahl.

**Leitgedanke für den Mollo Planer: ein von Hand gezeichneter Plan** (Oliver, 27.12.2026). Linien gliedern die Seite, eine kräftige über jedem Abschnitt, feine zwischen den Zeilen. Flächen gibt es nur, wo Ebenen verschachtelt sind (Milestones) oder Karten bewegt werden (Board).

**Dropdowns und Tasten mit Rahmen im Theme `web`** haben einen zarten Rahmen, der beim Zeigen, mit Fokus und bei «Mehr Kontrast» kräftig wird (Oliver, 27.12.2026). Wert und Pfeil oder die Beschriftung zeigen, was es ist; der Rahmen darf darum unter 3:1 liegen. Textfelder behalten den kräftigen Rahmen, weil ein leeres Feld sonst nicht zu erkennen ist.

**Karten auf dem Board:** Der Titel ist 13 px gross (Oliver, 27.12.2026). Den Aufbau der Karte und den Platz des Menüs legt das neue Karten-Design fest, nicht dieses Dokument.

**Pfad über dem Titel im Mollo Planer:** ein einziger Link zur Seite darüber («← Projekte»), grau und ohne Unterstrich, statt der ganzen Breadcrumbs (Oliver, 27.12.2026). Das Ziel ist die Seite darüber, nicht der Verlauf des Browsers. Auf Projektseiten ist es «Projekte». Seiten der obersten Ebene und Seiten, über denen nur ein Abschnitt ohne eigene Seite liegt («Administration»), haben keinen Link. Screenreader hören «Zurück zu Projekte».

**Tiefe im Theme `app`:** Tasten haben einen feinen Verlauf und Schatten, Eingabefelder, Listen und Navigation bleiben flach. Der Verlauf ist ein einziger Wert für alle Akzente und folgt der Schriftfarbe: unter heller Schrift nur dunkler, unter dunkler Schrift nur heller. So sinkt der Kontrast nie. Gruppierte Tasten sind zusammen eine erhabene Taste mit feinen Trennlinien; das Gewählte ist hineingedrückt und in der Akzentfarbe getönt, im dunklen Modus kräftiger und mit fast weisser Schrift.

**Auswahl in der Navigation im Theme `app`:** zarter Ton mit Strich links, gleich wie die gewählte Zeile einer Liste. Kräftig in der Akzentfarbe ist nur die Haupttaste.

**«Mehr Kontrast» im Theme `web`:** Jede feine Linie nimmt den Wert der kräftigen, Bänder und Spaltentitel bekommen einen Rand, grauer Text erreicht 7:1, der Fokusring ist 3 px in der Textfarbe.

**Kontrastdesigns von Windows (`forced-colors`):** Flächen und Schatten fallen dort weg. Was sie sagen, braucht darum eine Linie in Systemfarbe: Band, Kasten, Auswahl in Liste und Navigation, gewählter Reiter. Farbe als Inhalt (Farbwahl, Punkt eines Labels) behält ihren Wert mit `forced-color-adjust: none`, nur auf diesem Element.

**Schmal (390 px):** Tasten, Felder, Filter, Reiter und Zeilentitel sind mindestens 44 px hoch. Die zweite Zeile eines Tasks beginnt unter dem Titel; Datum und Person brechen nur zusammen um.

## Grundsätze für alle Richtungen

1. **Ausgangspunkt ist das freie Theme «Default»** aus `@awesome.me/webawesome` (MIT). Darüber liegen nur eigene Werte für `--wa-*`. Aus Pro-Themes und Pro-Paletten wird nichts übernommen. Frei sind die Themes Default, Awesome und Shoelace und die Paletten Default, Bright und Shoelace (Stand 3.16.0).
2. **Ein Akzent je App, ein einziger Wert** (`--kit-accent`). Das Theme leitet Text, Haupttaste, Fortschritt, Auswahl und Fokusring in OKLCH daraus ab und bestimmt die Helligkeit selbst, damit der Kontrast für jede Farbe stimmt. Der Wert kommt aus dem App-Icon: Mollo Planer `#564A7E`, Banderole `#D7A068`, Glyph Atelier `#6280AA`.
3. **Kontrast nach WCAG 2.2 AA, gemessen, hell und dunkel:** Text mindestens 4.5:1 auf jedem Untergrund, auch auf Hover und Auswahl. Linien, die etwas tragen (Rand von Textfeldern, Fortschritt, Auswahl, Fokus), mindestens 3:1. Feine Trennlinien dürfen darunter liegen, wenn Abstand oder Einzug dasselbe sagen. **Ausnahme:** Der Rahmen von Dropdowns und Tasten im Theme `web` darf unter 3:1 liegen (hell 2.1, dunkel 2.0). WCAG 1.4.11 verlangt 3:1 nur für das, was man zum Erkennen braucht; das sind hier Wert und Pfeil oder die Beschriftung, beide mindestens 4.5:1. Ein Bedienelement ohne sichtbaren Inhalt, etwa ein leeres Textfeld, fällt nie unter die Ausnahme.
4. **Status nie nur durch Farbe:** immer Symbol und Wort.
5. **Schrift frei lizenziert und mitgeliefert** (SIL OFL 1.1) oder die Systemschrift; kein Aufruf bei fremden Servern.

## Die fünf Richtungen der ersten Runde (überholt)

Nur zum Nachlesen, wie der Entscheid entstand. **Es gelten die Werte im Abschnitt «Entscheid»**, auch wo diese Tabelle andere nennt: Schriften, Masse und Hintergrund von A, B und C sind ersetzt.

| | A · Heimat | B · Leinen | C · Raster | D · Tinte | E · Fläche |
|---|---|---|---|---|---|
| Idee | heutiges Aussehen, aufgeräumt | Zen-Ansicht als Alltag, nur Linien | möglichst viel auf einen Blick | Schwarz auf Weiss, jede Linie trägt | keine Linie, Töne aus dem Akzent |
| Schrift | Figtree | Hanken Grotesk | Systemschrift | Atkinson Hyperlegible Next | Instrument Sans |
| Zeile | 42 px | 40 px | 28 px, Finger 44 px | 42 px | 44 px |
| Radius Element / Fläche | 8 / 12 | 4 / 4 | 5 / 8 | 0 / 0 | 10 / 18 |
| Höhe der Zeitachse im Beispiel, 1280 px | 746 px | 686 px | 492 px | 703 px | 800 px |
| Höhe des Dialogs «Agent anlegen» | 1154 px | 1152 px | 899 px | 1240 px | 1163 px |
| Kontrast, Paare mit Ziel | bestanden | bestanden | bestanden | bestanden | bestanden |

## Offen für die Ausarbeitung

* Blau als Akzent liegt nahe beim Status «In Arbeit».
* Das Theme `web` in Editor, Zen-Ansicht und den übrigen Tabellen der Administration.
* Ort des Umschalters (Vorschlag: Einstellungen und Menü «Ansicht», Vorgabe normal) und eine dritte Stufe für Finger (44 px).
* «Mehr Kontrast» (`prefers-contrast`) im Theme `app`, nach dem Muster von `web`.
* Prüfung auf iPad, iPhone und Windows, mit Screenreader und Kontrastdesigns.
