# App-Icon Mollo Planer (Auftrag 104)

> **Replaced on 2026-12-28 (task 168, approved by Oliver):** the icon now shows a timeline on the clipboard instead of the kanban board. The files in `web/` and `apple/` come from the App Icon Generator (`src/icons.rs`, ramp `v2-slate-violet`, symbol from `mollo-icons`, `planer/originals/`). The text below describes the first version; do **not** run `build_final.py`, it would overwrite the new files with the old drawing.

**Historisch (erste Fassung, ersetzt am 28.12.2026):** gewählte Gestaltung, Entscheid Oliver 14.12.2026:

* **Zeichen:** **Richtung 1 · Plantafel** (schräges Kanban-Klemmbrett mit drei gestaffelten Spalten 3 / 2 / 1, `#12141A` mit echten Trennfugen, innerhalb des 80-%-Sicherheitskreises `r = 358,3 px ≤ 409,6 px`)
* **Hintergrund:** **V2 · Schiefer-Violett** (`hintergruende/hintergrund-v2-schiefer-violett.png`, umgefärbt aus `hintergrund-original-warm.png` wie bei Glyph Atelier)
* **Task-Symbol (X2 aus M6):** **`list-check`** (Font Awesome Free, in Duotone Light; ersetzt `square-check` an allen 12 Stellen in 9 Dateien, vollständige Liste in `vorschlag.md`)
* **Abschluss-Vorschau:** `vorschau/final-satz-vorschau.png`

---

## 1. Web-Satz – welche Datei wohin (Einbau durch Bob)

Alle fertigen Web-Dateien liegen in `design/app-icon/web/`. Einbauziel im Frontend ist `frontend/public/`:

| Quelldatei (`design/app-icon/web/`) | Ziel im Frontend | Grösse / Format | Zweck |
|---|---|---|---|
| `favicon.svg` | `frontend/public/favicon.svg` | SVG 32 × 32 | Modernes Tab-Icon (vereinfachte 3 Spalten auf Schiefer-Violett: `#564a7e` hell, `#7b6ea8` dunkel via `prefers-color-scheme: dark`) |
| `favicon.ico` | `frontend/public/favicon.ico` | ICO (16 / 32 / 48 px) | Fallback für Browser ohne SVG-Favicon |
| `apple-touch-icon.png` | `frontend/public/apple-touch-icon.png` | PNG 180 × 180 RGB (ohne Alpha) | iPad-Home-Bildschirm & Safari-Favoriten |
| `icon-192.png` | `frontend/public/icon-192.png` | PNG 192 × 192 RGB (ohne Alpha) | Web-Manifest (`purpose: "any"`) |
| `icon-512.png` | `frontend/public/icon-512.png` | PNG 512 × 512 RGB (ohne Alpha) | Web-Manifest (`purpose: "any"`) |
| `icon-512-maskable.png` | `frontend/public/icon-512-maskable.png` | PNG 512 × 512 RGB (ohne Alpha) | Web-Manifest (`purpose: "maskable"`, Inhalt im 80-%-Sicherheitskreis) |

### Farben für `theme-color` und `site.webmanifest`

Abgestimmt auf Web Awesome Theme «Matter» (Palette «Mild») und V2 Schiefer-Violett:

* **`theme-color` Hell:** `#f4f3f4` (`--wa-color-gray-95`, ruhige helle Kopfleiste)
* **`theme-color` Dunkel:** `#1f1d22` (`--wa-color-gray-10`, dunkle Kopfleiste)
* **Manifest `theme_color`:** `#564a7e` (Schiefer-Violett, identisch zu `favicon.svg` Hell)
* **Manifest `background_color` (Hell):** `#edebf1` (V2-Lichtton für den Startbildschirm; im HTML-Dunkelmodus bleibt die Hintergrundfläche `#121214` aus `--wa-color-gray-05`)

Beispiel für `<head>` (in `frontend/app/app.vue` oder `nuxt.config.ts`):

```html
<link rel="icon" href="/favicon.ico" sizes="48x48">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">
<link rel="manifest" href="/site.webmanifest">
<meta name="theme-color" content="#f4f3f4" media="(prefers-color-scheme: light)">
<meta name="theme-color" content="#1f1d22" media="(prefers-color-scheme: dark)">
```

Beispiel für `frontend/public/site.webmanifest`:

```json
{
  "name": "Mollo Planer",
  "short_name": "Planer",
  "start_url": "/",
  "display": "standalone",
  "theme_color": "#564a7e",
  "background_color": "#edebf1",
  "icons": [
    { "src": "/icon-192.png", "sizes": "192x192", "type": "image/png", "purpose": "any" },
    { "src": "/icon-512.png", "sizes": "512x512", "type": "image/png", "purpose": "any" },
    { "src": "/icon-512-maskable.png", "sizes": "512x512", "type": "image/png", "purpose": "maskable" }
  ]
}
```

---

## 2. Apple-Quellen für später (macOS, iOS, Desktop-App)

Die Dateien in `design/app-icon/apple/` sind Quellen für spätere native Apps (`mollo-planer-ios`, spätere macOS-/Tauri-App); hier wird noch kein `AppIcon.appiconset` gebaut:

| Datei (`design/app-icon/apple/`) | Grösse / Format | Hinweis |
|---|---|---|
| `symbol-plantafel-1024.svg` | SVG 1024 × 1024 (transparent) | Reine Vektorquelle ohne Masken (`#12141A`), direkt verwendbar in Apple Icon Composer (`.icon`) für künftige macOS-/iOS-Liquid-Glass-Ebenen |
| `AppIcon-macOS-1024.png` | PNG 1024 × 1024 RGBA | macOS-Superellipse (`n = 5`, 824 px auf 1024, Rand 100 px, Schatten 35 %, Unschärfe 12 px, +10 px nach unten — wie Glyph Atelier). Kleinere Grössen (16–512 px) bei Bedarf aus dieser Datei per Lanczos verkleinern |
| `AppIcon-iOS-1024-light.png` | PNG 1024 × 1024 RGB (ohne Alpha) | iOS 18+ Standard (Hell), Plantafel `#12141A` auf V2 Schiefer-Violett |
| `AppIcon-iOS-1024-dark.png` | PNG 1024 × 1024 RGB (ohne Alpha) | iOS 18+ Dunkel, helle Plantafel `#ECEAF6` auf tiefem Nacht-Schiefer-Violett |
| `AppIcon-iOS-1024-tinted.png` | PNG 1024 × 1024 RGB (ohne Alpha) | iOS 18+ Eingefärbt, reines Graustufenbild (Apple HIG) für System-Tönung |

---

## 3. Skripte und Nachvollziehbarkeit

Alle Skripte liegen unter `design/app-icon/` und beruhen auf `GlyphAtelier/Design/AppIcon/color_grade.py` und `draw_icon.py`. Benötigt wird Python mit Pillow, NumPy und CairoSVG (ausserhalb des Repos, z. B. `~/.venvs/app-icon`):

```bash
# 1. Violett-Rampen aus dem gemeinsamen Originalfoto erzeugen
PYTHONDONTWRITEBYTECODE=1 ~/.venvs/app-icon/bin/python design/app-icon/color_grade.py \
  "/pfad/zu/hintergrund-original-warm.png"

# 2. Alle drei Entwurfs-Richtungen rendern & 80-%-Sicherheitskreis prüfen
PYTHONDONTWRITEBYTECODE=1 ~/.venvs/app-icon/bin/python design/app-icon/draw_icons.py

# 3. Entwurfs-Vorschauen (Teil A) erzeugen
PYTHONDONTWRITEBYTECODE=1 ~/.venvs/app-icon/bin/python design/app-icon/render_previews.py \
  --banderole "/pfad/zu/Banderole/AppIcon-macOS-512.png" \
  --glyph "/pfad/zu/GlyphAtelier/AppIcon-macOS-512.png"

# 4. Finalen Web- und Apple-Dateisatz (Teil B) sowie Abschluss-Vorschau erzeugen
PYTHONDONTWRITEBYTECODE=1 ~/.venvs/app-icon/bin/python design/app-icon/build_final.py \
  --banderole "/pfad/zu/Banderole/AppIcon-macOS-512.png" \
  --glyph "/pfad/zu/GlyphAtelier/AppIcon-macOS-512.png"
```
