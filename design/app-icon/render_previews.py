"""
Generates visual preview montages for Mollo Planer app icon proposals:
  - vorschau/violett-rampen.png       (3 violet ramps vs. Banderole & Glyph Atelier)
  - vorschau/richtung-1-vorschau.png  (sizes 16/32/180/512, Safari light/dark, Dock, iPad)
  - vorschau/richtung-2-vorschau.png  (same for direction 2)
  - vorschau/richtung-3-vorschau.png  (same for direction 3)
  - vorschau/uebersicht-vergleich.png (all 3 directions side by side)

Optional sibling icon paths (Banderole, Glyph Atelier macOS 512 px PNGs) can be
passed via CLI arguments to render the full Mollo app family in Dock previews:
    ~/.venvs/app-icon/bin/python design/app-icon/render_previews.py \
        --banderole "/path/to/Banderole/AppIcon-macOS-512.png" \
        --glyph "/path/to/GlyphAtelier/AppIcon-macOS-512.png"
"""

import argparse
import io
import re
import sys
from pathlib import Path

sys.dont_write_bytecode = True

import cairosvg
import numpy as np
from PIL import Image, ImageDraw, ImageFilter, ImageFont

from draw_icons import BG_DIR, DIRECTIONS, HERE, compose_ios, mac, render_svg_alpha

OUT_DIR = HERE / 'vorschau'
FONT_PATH = '/System/Library/Fonts/SFNS.ttf'
FONT_FALLBACK = '/System/Library/Fonts/Helvetica.ttc'


def get_font(size: int) -> ImageFont.FreeTypeFont:
    for path in (FONT_PATH, FONT_FALLBACK):
        if Path(path).exists():
            try:
                return ImageFont.truetype(path, size)
            except OSError:
                continue
    return ImageFont.load_default()


def render_favicon(svg_path: Path, size: int, dark: bool = False) -> Image.Image:
    """Renders a simplified tab favicon SVG at exact pixel size (optional dark mode fill)."""
    text = svg_path.read_text(encoding='utf-8')
    if dark:
        # Force the dark-mode fill colour for CairoSVG (which ignores prefers-color-scheme)
        text = re.sub(r'\.bg\s*\{\s*fill:\s*#[0-9a-fA-F]+;\s*\}', '.bg { fill: #7f69b0; }', text)
    png = cairosvg.svg2png(bytestring=text.encode('utf-8'), output_width=size, output_height=size)
    return Image.open(io.BytesIO(png)).convert('RGBA')


def ios_squircle(img: Image.Image, size: int) -> Image.Image:
    """Applies an iOS/iPadOS continuous rounded-square mask (superellipse n=5) to a full-bleed icon."""
    s2 = size * 2
    yy, xx = np.mgrid[0:s2, 0:s2] / float(s2)
    u = np.abs(xx * 2.0 - 1.0)
    v = np.abs(yy * 2.0 - 1.0)
    m = ((u ** 5.0 + v ** 5.0) <= 1.0).astype(np.float32)
    mask = Image.fromarray((m * 255).astype(np.uint8)).resize((size, size), Image.LANCZOS)
    resized = img.convert('RGBA').resize((size, size), Image.LANCZOS)
    resized.putalpha(mask)
    return resized


def draw_neutral_dock_icon(size: int, bg_rgb: tuple[int, int, int], glyph: str = '') -> Image.Image:
    """Creates a quiet neutral companion icon for Dock/iPad context."""
    base = Image.new('RGB', (size, size), bg_rgb)
    draw = ImageDraw.Draw(base)
    # Subtle vertical sheen
    for y in range(size):
        t = y / max(1, size - 1)
        c = tuple(int(np.clip(ch + (1 - t) * 18 - t * 14, 0, 255)) for ch in bg_rgb)
        draw.line([(0, y), (size, y)], fill=c)
    if glyph:
        f = get_font(int(size * 0.42))
        bbox = draw.textbbox((0, 0), glyph, font=f)
        tw, th = bbox[2] - bbox[0], bbox[3] - bbox[1]
        draw.text(((size - tw) / 2 - bbox[0], (size - th) / 2 - bbox[1]), glyph, fill=(255, 255, 255), font=f)
    return ios_squircle(base, size)


def load_sibling(path_str: str | None, fallback_rgb: tuple[int, int, int], label: str) -> Image.Image:
    if path_str and Path(path_str).exists():
        return Image.open(path_str).convert('RGBA')
    return draw_neutral_dock_icon(512, fallback_rgb, label)


def paste_mac_in_dock(canvas: Image.Image, mac_icon: Image.Image, x: int, y: int, visual_size: int) -> None:
    """macOS icons have 824/1024 art + 100 px padding; scale so the squircle matches visual_size."""
    full_size = int(round(visual_size * 1024 / 824))
    pad = (full_size - visual_size) // 2
    resized = mac_icon.resize((full_size, full_size), Image.LANCZOS)
    canvas.paste(resized, (x - pad, y - pad), resized)


def draw_safari_tabs(
    canvas: Image.Image,
    x0: int,
    y0: int,
    width: int,
    fav_light: Image.Image,
    fav_dark: Image.Image,
    photo_16: Image.Image,
) -> None:
    """Draws realistic macOS Safari light & dark tab bars showing simplified 16 px & @2x 32 px tabs."""
    draw = ImageDraw.Draw(canvas)
    f_label = get_font(13)
    f_tab = get_font(14)
    f_small = get_font(12)

    modes = [
        (
            'Safari-Tab · Hell (16 px vereinfacht + Vergleich Foto)',
            y0,
            (236, 236, 240),
            (255, 255, 255),
            (214, 214, 220),
            (32, 32, 36),
            (110, 110, 118),
            fav_light,
        ),
        (
            'Safari-Tab · Dunkel (16 px vereinfacht + Vergleich Foto)',
            y0 + 78,
            (38, 38, 42),
            (58, 58, 64),
            (78, 78, 86),
            (240, 240, 244),
            (156, 156, 166),
            fav_dark,
        ),
    ]

    for title, top, bar_bg, tab_bg, border_c, fg, fg_dim, fav in modes:
        draw.text((x0, top), title, fill=(90, 88, 96), font=f_small)
        bar_y = top + 20
        bar_h = 44
        draw.rounded_rectangle([x0, bar_y, x0 + width, bar_y + bar_h], radius=10, fill=bar_bg, outline=border_c)

        # Traffic lights
        for idx, col in enumerate(((255, 95, 87), (254, 188, 46), (40, 200, 64))):
            cx = x0 + 18 + idx * 18
            cy = bar_y + bar_h // 2
            draw.ellipse([cx - 5, cy - 5, cx + 5, cy + 5], fill=col)

        # Active tab 1: Simplified flat-violet favicon (16x16)
        tx1 = x0 + 76
        tw1 = 230
        draw.rounded_rectangle([tx1, bar_y + 6, tx1 + tw1, bar_y + bar_h - 6], radius=7, fill=tab_bg, outline=border_c)
        f16 = fav.resize((16, 16), Image.LANCZOS)
        canvas.paste(f16, (tx1 + 10, bar_y + 14), f16)
        draw.text((tx1 + 34, bar_y + 13), 'Mollo Planer · Vereinfacht', fill=fg, font=f_tab)

        # Inactive tab 2: Photo icon at 16x16 for honest direct comparison
        tx2 = tx1 + tw1 + 10
        tw2 = 205
        draw.rounded_rectangle([tx2, bar_y + 6, tx2 + tw2, bar_y + bar_h - 6], radius=7, fill=bar_bg, outline=border_c)
        canvas.paste(photo_16, (tx2 + 10, bar_y + 14), photo_16)
        draw.text((tx2 + 34, bar_y + 13), 'Foto 16 px (Vergleich)', fill=fg_dim, font=f_tab)

        # Compact @2x Retina sample at right
        tx3 = tx2 + tw2 + 16
        f32 = fav.resize((32, 32), Image.LANCZOS)
        canvas.paste(f32, (tx3, bar_y + 6), f32)
        draw.text((tx3 + 40, bar_y + 14), '32 px (@2x)', fill=fg_dim, font=f_label)


def draw_dock_panel(
    canvas: Image.Image,
    x0: int,
    y0: int,
    width: int,
    height: int,
    mac_icon: Image.Image,
    banderole: Image.Image,
    glyph: Image.Image,
    dark: bool,
) -> None:
    """Draws a macOS Dock strip on light or dark wallpaper with the Mollo app family."""
    draw = ImageDraw.Draw(canvas)
    # Wallpaper strip
    top_c = (32, 28, 46) if dark else (222, 224, 236)
    bot_c = (18, 16, 28) if dark else (196, 198, 214)
    wall = Image.new('RGB', (width, height))
    wdraw = ImageDraw.Draw(wall)
    for y in range(height):
        t = y / max(1, height - 1)
        col = tuple(int(top_c[i] * (1 - t) + bot_c[i] * t) for i in range(3))
        wdraw.line([(0, y), (width, y)], fill=col)

    # Round wallpaper panel
    mask = Image.new('L', (width, height), 0)
    ImageDraw.Draw(mask).rounded_rectangle([0, 0, width - 1, height - 1], radius=14, fill=255)
    canvas.paste(wall, (x0, y0), mask)

    # Dock glass pill
    dock_w = width - 48
    dock_h = 84
    dx = x0 + 24
    dy = y0 + height - dock_h - 14
    overlay = Image.new('RGBA', canvas.size, (0, 0, 0, 0))
    odraw = ImageDraw.Draw(overlay)
    dock_fill = (54, 52, 66, 175) if dark else (255, 255, 255, 170)
    dock_edge = (255, 255, 255, 45) if dark else (255, 255, 255, 220)
    odraw.rounded_rectangle([dx, dy, dx + dock_w, dy + dock_h], radius=22, fill=dock_fill, outline=dock_edge, width=2)
    canvas.alpha_composite(overlay)

    # Icons inside Dock: Finder-like neutral, Safari-like neutral, Banderole, Glyph Atelier, Mollo Planer, Mail-like neutral
    icon_sz = 58
    items: list[tuple[str, Image.Image, bool]] = [
        ('neutral1', draw_neutral_dock_icon(128, (76, 146, 232)), False),
        ('Banderole', banderole, True),
        ('Glyph Atelier', glyph, True),
        ('Mollo Planer', mac_icon, True),
        ('neutral2', draw_neutral_dock_icon(128, (112, 116, 128)), False),
    ]
    spacing = 18
    total_w = len(items) * icon_sz + (len(items) - 1) * spacing
    start_x = dx + (dock_w - total_w) // 2
    iy = dy + (dock_h - icon_sz) // 2 - 2

    draw = ImageDraw.Draw(canvas)
    f_cap = get_font(12)
    label_c = (210, 208, 224) if dark else (55, 52, 66)
    draw.text((x0 + 16, y0 + 10), 'macOS-Dock · Dunkel (Familie: Banderole · Glyph Atelier · Planer)' if dark else 'macOS-Dock · Hell (Familie: Banderole · Glyph Atelier · Planer)', fill=label_c, font=f_cap)

    for idx, (lbl, im, is_mac_png) in enumerate(items):
        ix = start_x + idx * (icon_sz + spacing)
        if is_mac_png:
            paste_mac_in_dock(canvas, im, ix, iy, icon_sz)
        else:
            r = im.resize((icon_sz, icon_sz), Image.LANCZOS)
            canvas.paste(r, (ix, iy), r)
        # Running indicator dot under Mollo Planer
        if lbl == 'Mollo Planer':
            dot_c = (235, 235, 245) if dark else (45, 45, 55)
            draw.ellipse([ix + icon_sz // 2 - 2, dy + dock_h - 8, ix + icon_sz // 2 + 2, dy + dock_h - 4], fill=dot_c)


def draw_ipad_panel(
    canvas: Image.Image,
    x0: int,
    y0: int,
    width: int,
    height: int,
    ios_icon: Image.Image,
    banderole_mac: Image.Image,
    glyph_mac: Image.Image,
    dark: bool,
) -> None:
    """Draws an iPad Home Screen tile preview on light or dark wallpaper."""
    top_c = (44, 34, 62) if dark else (232, 228, 242)
    bot_c = (22, 18, 34) if dark else (206, 202, 222)
    wall = Image.new('RGB', (width, height))
    wdraw = ImageDraw.Draw(wall)
    for y in range(height):
        t = y / max(1, height - 1)
        col = tuple(int(top_c[i] * (1 - t) + bot_c[i] * t) for i in range(3))
        wdraw.line([(0, y), (width, y)], fill=col)

    mask = Image.new('L', (width, height), 0)
    ImageDraw.Draw(mask).rounded_rectangle([0, 0, width - 1, height - 1], radius=14, fill=255)
    canvas.paste(wall, (x0, y0), mask)

    draw = ImageDraw.Draw(canvas)
    f_cap = get_font(12)
    f_app = get_font(12)
    fg = (240, 238, 248) if dark else (38, 36, 48)
    draw.text((x0 + 16, y0 + 10), 'iPad-Home-Bildschirm · Dunkel' if dark else 'iPad-Home-Bildschirm · Hell', fill=fg, font=f_cap)

    tile = 68
    # Crop sibling macOS icons back to clean full-bleed square for iPad squircle consistency
    def mac_to_ios_tile(mac_im: Image.Image) -> Image.Image:
        m1024 = mac_im.resize((1024, 1024), Image.LANCZOS)
        crop = m1024.crop((100, 100, 924, 924))
        return ios_squircle(crop, tile)

    apps = [
        ('Mollo Planer', ios_squircle(ios_icon, tile)),
        ('Glyph Atelier', mac_to_ios_tile(glyph_mac)),
        ('Banderole', mac_to_ios_tile(banderole_mac)),
        ('Notizen', draw_neutral_dock_icon(tile, (238, 198, 72))),
    ]
    gap = 30
    total_w = len(apps) * tile + (len(apps) - 1) * gap
    sx = x0 + (width - total_w) // 2
    sy = y0 + 38

    for idx, (name, icon_im) in enumerate(apps):
        ax = sx + idx * (tile + gap)
        # Soft iOS drop shadow
        sh = Image.new('RGBA', (tile + 16, tile + 16), (0, 0, 0, 0))
        ImageDraw.Draw(sh).rounded_rectangle([8, 10, tile + 8, tile + 10], radius=16, fill=(0, 0, 0, 55))
        sh = sh.filter(ImageFilter.GaussianBlur(5))
        canvas.paste(sh, (ax - 8, sy - 6), sh)
        canvas.paste(icon_im, (ax, sy), icon_im)
        bbox = draw.textbbox((0, 0), name, font=f_app)
        tw = bbox[2] - bbox[0]
        draw.text((ax + (tile - tw) / 2, sy + tile + 8), name, fill=fg, font=f_app)


def build_direction_sheet(
    slug: str,
    title: str,
    subtitle: str,
    svg_path: Path,
    fav_path: Path,
    bg_path: Path,
    banderole: Image.Image,
    glyph: Image.Image,
) -> tuple[Image.Image, Image.Image, Image.Image, Image.Image]:
    """Builds the full preview sheet for one direction and returns key assets for the overview."""
    alpha_mask = render_svg_alpha(svg_path)
    ios_1024 = compose_ios(bg_path, alpha_mask)
    mac_1024 = mac(ios_1024)
    mac_512 = mac_1024.resize((512, 512), Image.LANCZOS)
    fav_light = render_favicon(fav_path, 64, dark=False)
    fav_dark = render_favicon(fav_path, 64, dark=True)

    W, H = 1520, 1180
    canvas = Image.new('RGBA', (W, H), (247, 246, 250, 255))
    draw = ImageDraw.Draw(canvas)

    # Header
    draw.text((40, 28), title, fill=(24, 22, 32), font=get_font(28))
    draw.text((40, 64), subtitle, fill=(96, 92, 108), font=get_font(16))

    # Left card: Large 512 px macOS icon
    draw.rounded_rectangle([40, 106, 592, 690], radius=18, fill=(255, 255, 255, 255), outline=(228, 224, 236, 255))
    draw.text((62, 122), '512 px · macOS (Superellipse n=5, Schatten 35 %)', fill=(96, 92, 108), font=get_font(14))
    canvas.paste(mac_512, (60, 154), mac_512)

    # Right top card: Size ladder 180 / 32 / 16 + Maskable safe zone
    draw.rounded_rectangle([616, 106, 1480, 444], radius=18, fill=(255, 255, 255, 255), outline=(228, 224, 236, 255))
    draw.text((640, 122), 'Grössenreihe (180 / 32 / 16 px) & Maskable-Sicherheitszone (80 %)', fill=(96, 92, 108), font=get_font(14))

    # 180 px macOS
    m180 = mac_1024.resize((180, 180), Image.LANCZOS)
    canvas.paste(m180, (644, 168), m180)
    draw.text((688, 360), '180 px (Dock)', fill=(70, 68, 80), font=get_font(13))

    # 180 px iOS / Maskable with 80% safe circle overlay
    ios180 = ios_1024.resize((180, 180), Image.LANCZOS).convert('RGBA')
    safe_overlay = Image.new('RGBA', (180, 180), (0, 0, 0, 0))
    sdraw = ImageDraw.Draw(safe_overlay)
    r_safe = int(round(180 * 0.4))
    sdraw.ellipse([90 - r_safe, 90 - r_safe, 90 + r_safe, 90 + r_safe], outline=(255, 255, 255, 210), width=2)
    ios180.alpha_composite(safe_overlay)
    canvas.paste(ios180, (852, 168), ios180)
    draw.text((854, 360), '180 px iOS · 80-%-Kreis', fill=(70, 68, 80), font=get_font(13))

    # 32 px & 16 px: simplified flat-violet vs photo icon (1:1 + 3x loupe)
    col_x = 1074
    draw.text((col_x, 160), 'Tab-Fassung (flaches Violett):', fill=(45, 42, 56), font=get_font(13))
    f32 = fav_light.resize((32, 32), Image.LANCZOS)
    f16 = fav_light.resize((16, 16), Image.LANCZOS)
    canvas.paste(f32, (col_x, 190), f32)
    draw.text((col_x + 42, 198), '32 px (1:1)', fill=(90, 88, 100), font=get_font(12))
    canvas.paste(f16, (col_x + 138, 198), f16)
    draw.text((col_x + 162, 198), '16 px (1:1)', fill=(90, 88, 100), font=get_font(12))
    # 3x nearest-neighbor loupe of 16px so pixel crispness is unmistakable
    f16_loupe = f16.resize((64, 64), Image.NEAREST)
    canvas.paste(f16_loupe, (col_x + 258, 174), f16_loupe)
    draw.text((col_x + 248, 244), '16 px (4× Lupe)', fill=(110, 108, 120), font=get_font(11))

    draw.text((col_x, 286), 'Foto-Icon zum Vergleich (zu fein):', fill=(110, 106, 120), font=get_font(13))
    p32 = ios_squircle(ios_1024, 32)
    p16 = ios_squircle(ios_1024, 16)
    canvas.paste(p32, (col_x, 316), p32)
    draw.text((col_x + 42, 324), '32 px Foto', fill=(110, 108, 120), font=get_font(12))
    canvas.paste(p16, (col_x + 138, 324), p16)
    draw.text((col_x + 162, 324), '16 px Foto', fill=(110, 108, 120), font=get_font(12))
    p16_loupe = p16.resize((64, 64), Image.NEAREST)
    canvas.paste(p16_loupe, (col_x + 258, 300), p16_loupe)
    draw.text((col_x + 248, 370), '16 px (4× Lupe)', fill=(110, 108, 120), font=get_font(11))

    # Right middle card: Safari tabs (light & dark)
    draw.rounded_rectangle([616, 466, 1480, 690], radius=18, fill=(255, 255, 255, 255), outline=(228, 224, 236, 255))
    draw.text((640, 482), 'Browser-Tab (Safari Hell & Dunkel)', fill=(96, 92, 108), font=get_font(14))
    draw_safari_tabs(canvas, 640, 510, 816, fav_light, fav_dark, p16)

    # Bottom row: macOS Dock (light & dark) on left, iPad Home Screen (light & dark) on right
    draw.rounded_rectangle([40, 714, 752, 1144], radius=18, fill=(255, 255, 255, 255), outline=(228, 224, 236, 255))
    draw_dock_panel(canvas, 60, 734, 672, 186, mac_1024, banderole, glyph, dark=False)
    draw_dock_panel(canvas, 60, 938, 672, 186, mac_1024, banderole, glyph, dark=True)

    draw.rounded_rectangle([776, 714, 1480, 1144], radius=18, fill=(255, 255, 255, 255), outline=(228, 224, 236, 255))
    draw_ipad_panel(canvas, 796, 734, 664, 186, ios_1024, banderole, glyph, dark=False)
    draw_ipad_panel(canvas, 796, 938, 664, 186, ios_1024, banderole, glyph, dark=True)

    out_path = OUT_DIR / f'{slug}-vorschau.png'
    canvas.convert('RGB').save(out_path, optimize=True)
    print(f'Wrote {out_path.relative_to(HERE)}')
    return mac_512, ios_1024, fav_light, fav_dark


def build_violet_ramps_sheet(banderole: Image.Image, glyph: Image.Image) -> None:
    """Renders the three violet ramp variants side by side with Banderole and Glyph Atelier."""
    sample_alpha = render_svg_alpha(HERE / 'richtung-2-meilenstein.svg')
    ramps = [
        ('V1 · Planer-Violett (warm)', 'Empfehlung · #612692 / #624C92', BG_DIR / 'hintergrund-v1-planer-violett.png'),
        ('V2 · Schiefer-Violett', 'Kühler & ruhiger · Matter «Mild»', BG_DIR / 'hintergrund-v2-schiefer-violett.png'),
        ('V3 · Amethyst warm', 'Wärmer · starker Kontrast zu Blau', BG_DIR / 'hintergrund-v3-amethyst-warm.png'),
    ]

    W, H = 1520, 760
    canvas = Image.new('RGBA', (W, H), (247, 246, 250, 255))
    draw = ImageDraw.Draw(canvas)
    draw.text((40, 28), 'Violett-Rampen im Familien-Vergleich (gemeinsamer Grund hintergrund-original-warm.png)', fill=(24, 22, 32), font=get_font(24))
    draw.text((40, 62), 'Links: bestehende Geschwister (Banderole orange, Glyph Atelier blau) · Rechts: drei Violett-Varianten für Mollo Planer (am Beispiel Richtung 2)', fill=(96, 92, 108), font=get_font(15))

    cards = [
        ('Banderole (Vorlage)', 'Warmes Orange', banderole.resize((240, 240), Image.LANCZOS), None),
        ('Glyph Atelier (Vorlage)', 'Winter-Blau (Var. 03)', glyph.resize((240, 240), Image.LANCZOS), None),
    ]
    for name, desc, bg_path in ramps:
        ios = compose_ios(bg_path, sample_alpha)
        m = mac(ios).resize((240, 240), Image.LANCZOS)
        bg_thumb = Image.open(bg_path).convert('RGB').resize((200, 200), Image.LANCZOS)
        cards.append((name, desc, m, bg_thumb))

    card_w = 276
    gap = 15
    x0 = 40
    for idx, (name, desc, icon_im, bg_thumb) in enumerate(cards):
        cx = x0 + idx * (card_w + gap)
        outline = (127, 105, 176, 255) if idx == 2 else (226, 222, 236, 255)
        width_o = 3 if idx == 2 else 1
        draw.rounded_rectangle([cx, 104, cx + card_w, 720], radius=16, fill=(255, 255, 255, 255), outline=outline, width=width_o)
        canvas.paste(icon_im, (cx + (card_w - 240) // 2, 126), icon_im)
        draw.text((cx + 16, 382), name, fill=(24, 22, 32), font=get_font(14))
        draw.text((cx + 16, 404), desc, fill=(96, 92, 108), font=get_font(12))
        if bg_thumb is not None:
            canvas.paste(bg_thumb, (cx + (card_w - 200) // 2, 444))
            draw.text((cx + 38, 656), 'Reiner Hintergrund (ohne Zeichen)', fill=(110, 106, 120), font=get_font(12))
        else:
            # Show small Dock context note for siblings
            draw.rounded_rectangle([cx + 20, 444, cx + card_w - 20, 644], radius=12, fill=(244, 243, 248, 255))
            draw.text((cx + 36, 526), 'Bestehendes Mollo-App-Icon', fill=(110, 106, 120), font=get_font(13))
            draw.text((cx + 36, 548), '(Vorlage der App-Familie)', fill=(110, 106, 120), font=get_font(13))

    out_path = OUT_DIR / 'violett-rampen.png'
    canvas.convert('RGB').save(out_path, optimize=True)
    print(f'Wrote {out_path.relative_to(HERE)}')


def build_overview_sheet(
    results: list[tuple[str, str, Image.Image, Image.Image, Image.Image, Image.Image]],
    banderole: Image.Image,
    glyph: Image.Image,
) -> None:
    """One-glance executive comparison of all 3 directions."""
    W, H = 1520, 820
    canvas = Image.new('RGBA', (W, H), (247, 246, 250, 255))
    draw = ImageDraw.Draw(canvas)
    draw.text((40, 28), 'Mollo Planer · Vergleich der drei Richtungen (auf Violett-Rampe V1)', fill=(24, 22, 32), font=get_font(26))
    draw.text((40, 64), 'Alle drei Richtungen nutzen denselben violetten Grund, die dunkle Silhouette #12141A mit Trennfugen sowie eine vereinfachte 16/32-px-Tab-Fassung.', fill=(96, 92, 108), font=get_font(15))

    col_w = 460
    gap = 30
    for idx, (title, subtitle, mac_512, ios_1024, fav_light, fav_dark) in enumerate(results):
        cx = 40 + idx * (col_w + gap)
        highlight = idx == 1  # Richtung 2 is our recommendation
        draw.rounded_rectangle(
            [cx, 108, cx + col_w, 782],
            radius=18,
            fill=(255, 255, 255, 255),
            outline=(127, 105, 176, 255) if highlight else (226, 222, 236, 255),
            width=3 if highlight else 1,
        )
        draw.text((cx + 22, 126), title, fill=(24, 22, 32), font=get_font(19))
        draw.text((cx + 22, 154), subtitle, fill=(96, 92, 108), font=get_font(13))

        # 300 px macOS icon
        m300 = mac_512.resize((300, 300), Image.LANCZOS)
        canvas.paste(m300, (cx + (col_w - 300) // 2, 182), m300)

        # Mini family dock strip (Banderole, Glyph Atelier, this direction)
        strip_y = 498
        draw.rounded_rectangle([cx + 22, strip_y, cx + col_w - 22, strip_y + 92], radius=16, fill=(235, 234, 242, 255))
        draw.text((cx + 36, strip_y + 8), 'Im Dock neben Banderole & Glyph Atelier:', fill=(90, 88, 100), font=get_font(12))
        for j, im in enumerate((banderole, glyph, mac_512)):
            paste_mac_in_dock(canvas, im, cx + 116 + j * 84, strip_y + 28, 52)

        # Tab comparison (light & dark)
        ty = 608
        draw.rounded_rectangle([cx + 22, ty, cx + col_w - 22, ty + 62], radius=12, fill=(242, 242, 246, 255))
        f16_l = fav_light.resize((16, 16), Image.LANCZOS)
        f32_l = fav_light.resize((32, 32), Image.LANCZOS)
        canvas.paste(f16_l, (cx + 42, ty + 23), f16_l)
        draw.text((cx + 66, ty + 22), 'Mollo Planer', fill=(32, 32, 38), font=get_font(14))
        canvas.paste(f32_l, (cx + 356, ty + 15), f32_l)
        draw.text((cx + 396, ty + 24), '32 px', fill=(110, 108, 120), font=get_font(11))

        ty2 = 682
        draw.rounded_rectangle([cx + 22, ty2, cx + col_w - 22, ty2 + 62], radius=12, fill=(44, 44, 52, 255))
        f16_d = fav_dark.resize((16, 16), Image.LANCZOS)
        f32_d = fav_dark.resize((32, 32), Image.LANCZOS)
        canvas.paste(f16_d, (cx + 42, ty2 + 23), f16_d)
        draw.text((cx + 66, ty2 + 22), 'Mollo Planer', fill=(238, 238, 246), font=get_font(14))
        canvas.paste(f32_d, (cx + 356, ty2 + 15), f32_d)
        draw.text((cx + 396, ty2 + 24), '32 px', fill=(166, 164, 178), font=get_font(11))

    out_path = OUT_DIR / 'uebersicht-vergleich.png'
    canvas.convert('RGB').save(out_path, optimize=True)
    print(f'Wrote {out_path.relative_to(HERE)}')


def main() -> None:
    parser = argparse.ArgumentParser()
    parser.add_argument('--banderole', default=None, help='Path to Banderole AppIcon-macOS-512.png')
    parser.add_argument('--glyph', default=None, help='Path to GlyphAtelier AppIcon-macOS-512.png')
    args = parser.parse_args()

    OUT_DIR.mkdir(parents=True, exist_ok=True)
    banderole = load_sibling(args.banderole, (218, 152, 82), 'B')
    glyph = load_sibling(args.glyph, (98, 128, 170), 'G')
    bg_v1 = BG_DIR / 'hintergrund-v1-planer-violett.png'

    meta = [
        (
            'richtung-1',
            'Richtung 1 · Plantafel (Kanban)',
            'Schräges Klemmbrett mit 3 Spalten (3 / 2 / 1) · Struktur',
            HERE / 'richtung-1-plantafel.svg',
            HERE / 'richtung-1-favicon.svg',
        ),
        (
            'richtung-2',
            'Richtung 2 · Meilenstein-Fähnchen ★',
            'Schräge Markiernadel auf der Tischkante · Familie',
            HERE / 'richtung-2-meilenstein.svg',
            HERE / 'richtung-2-favicon.svg',
        ),
        (
            'richtung-3',
            'Richtung 3 · Etappen-M',
            'Skulpturales M aus 4 Etappen-Balken · Marke & 16 px',
            HERE / 'richtung-3-etappen-m.svg',
            HERE / 'richtung-3-favicon.svg',
        ),
    ]

    results = []
    for slug, title, subtitle, svg_path, fav_path in meta:
        mac_512, ios_1024, fav_l, fav_d = build_direction_sheet(
            slug, title, subtitle, svg_path, fav_path, bg_v1, banderole, glyph
        )
        results.append((title, subtitle, mac_512, ios_1024, fav_l, fav_d))

    build_violet_ramps_sheet(banderole, glyph)
    build_overview_sheet(results, banderole, glyph)


if __name__ == '__main__':
    main()
