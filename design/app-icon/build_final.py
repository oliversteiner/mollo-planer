"""
Builds the final Mollo Planer app icon set (Teil B, Entscheid Oliver 14.12.):
  - Direction: Richtung 1 · Plantafel (Kanban-Klemmbrett)
  - Ramp:      V2 · Schiefer-Violett

Outputs:
  design/app-icon/web/
    - favicon.svg           (maintained source, light #564a7e / dark #7b6ea8)
    - favicon.ico           (multi-size 16 / 32 / 48 px)
    - apple-touch-icon.png  (180x180 RGB, full bleed, no alpha)
    - icon-192.png          (192x192 RGB, Web Manifest any)
    - icon-512.png          (512x512 RGB, Web Manifest any)
    - icon-512-maskable.png (512x512 RGB, Web Manifest maskable, 80% safe zone)

  design/app-icon/apple/
    - symbol-plantafel-1024.svg  (vector source for future macOS/iOS builds)
    - AppIcon-macOS-1024.png     (1024x1024 RGBA, Glyph Atelier superellipse n=5 + shadow)
    - AppIcon-iOS-1024-light.png (1024x1024 RGB, no alpha)
    - AppIcon-iOS-1024-dark.png  (1024x1024 RGB, no alpha, iOS 18+ dark appearance)
    - AppIcon-iOS-1024-tinted.png (1024x1024 RGB, no alpha, iOS 18+ tinted grayscale)

  design/app-icon/vorschau/
    - final-satz-vorschau.png    (visual verification sheet of the complete set)

Adapted from GlyphAtelier/Design/AppIcon/color_grade.py and draw_icon.py.

Usage:
    PYTHONDONTWRITEBYTECODE=1 ~/.venvs/app-icon/bin/python design/app-icon/build_final.py \
        [--banderole "/path/to/Banderole/AppIcon-macOS-512.png"] \
        [--glyph "/path/to/GlyphAtelier/AppIcon-macOS-512.png"]
"""

import argparse
import io
import re
import struct
import sys
from pathlib import Path

sys.dont_write_bytecode = True

import cairosvg
import numpy as np
from PIL import Image, ImageDraw, ImageFilter, ImageFont

from draw_icons import BG_DIR, HERE, INK, S, check_maskable_safe_zone, compose_ios, mac, render_svg_alpha

WEB_DIR = HERE / 'web'
APPLE_DIR = HERE / 'apple'
PREVIEW_DIR = HERE / 'vorschau'

BG_V2 = BG_DIR / 'hintergrund-v2-schiefer-violett.png'
SYMBOL_SVG = APPLE_DIR / 'symbol-plantafel-1024.svg'
FAVICON_SVG = WEB_DIR / 'favicon.svg'

# Luminance ramps for iOS 18+ Dark and Tinted backgrounds derived from V2 luminance
DARK_BG_STOPS = [
    (0.00, (18, 16, 28)),
    (0.35, (32, 28, 50)),
    (0.68, (54, 48, 80)),
    (0.90, (82, 75, 114)),
    (1.00, (108, 100, 142)),
]
DARK_INK = (236, 234, 246)  # #ECEAF6 crisp soft lavender-white

# Pure grayscale for iOS 18+ Tinted Mode (Apple HIG)
TINTED_BG_STOPS = [
    (0.00, (24, 24, 24)),
    (0.35, (42, 42, 42)),
    (0.68, (68, 68, 68)),
    (0.90, (96, 96, 96)),
    (1.00, (118, 118, 118)),
]
TINTED_INK = (236, 236, 236)  # #ECECEC crisp neutral light gray

FONT_PATH = '/System/Library/Fonts/SFNS.ttf'
FONT_FALLBACK = '/System/Library/Fonts/Helvetica.ttc'


def get_font(size: int) -> ImageFont.FreeTypeFont:
    for p in (FONT_PATH, FONT_FALLBACK):
        if Path(p).exists():
            try:
                return ImageFont.truetype(p, size)
            except OSError:
                continue
    return ImageFont.load_default()


def regrade_background(src_path: Path, stops: list[tuple[float, tuple[int, int, int]]]) -> Image.Image:
    """Re-grades a studio background into a target luminance ramp (same method as color_grade.py)."""
    src = Image.open(src_path).convert('RGB').resize((S, S), Image.LANCZOS)
    a = np.asarray(src, dtype=np.float32) / 255.0
    lum = 0.2126 * a[..., 0] + 0.7152 * a[..., 1] + 0.0722 * a[..., 2]
    lo, hi = np.percentile(lum, 0.5), np.percentile(lum, 99.5)
    t = np.clip((lum - lo) / (hi - lo), 0.0, 1.0)
    xs = np.array([s[0] for s in stops], dtype=np.float32)
    cols = np.array([s[1] for s in stops], dtype=np.float32) / 255.0
    out = np.zeros(t.shape + (3,), dtype=np.float32)
    for c in range(3):
        out[..., c] = np.interp(t, xs, cols[:, c])
    return Image.fromarray((np.clip(out, 0.0, 1.0) * 255.0 + 0.5).astype(np.uint8), 'RGB')


def compose_with_ink(bg_img: Image.Image, alpha_mask: np.ndarray, ink_rgb: tuple[int, int, int]) -> Image.Image:
    bg = np.asarray(bg_img.convert('RGB').resize((S, S), Image.LANCZOS), dtype=np.float32)
    out = bg * (1.0 - alpha_mask[..., None]) + np.array(ink_rgb, dtype=np.float32) * alpha_mask[..., None]
    return Image.fromarray(np.clip(out + 0.5, 0, 255).astype(np.uint8), 'RGB')


def render_favicon_png(svg_path: Path, size: int, dark: bool = False) -> Image.Image:
    text = svg_path.read_text(encoding='utf-8')
    if dark:
        text = re.sub(r'\.bg\s*\{\s*fill:\s*#[0-9a-fA-F]+;\s*\}', '.bg { fill: #7b6ea8; }', text)
    png = cairosvg.svg2png(bytestring=text.encode('utf-8'), output_width=size, output_height=size)
    return Image.open(io.BytesIO(png)).convert('RGBA')


def write_multi_ico(svg_path: Path, out_path: Path, sizes: tuple[int, ...] = (16, 32, 48)) -> None:
    """Writes a standard PNG-compressed multi-resolution ICO file with exact crisp renders per size."""
    frames: list[tuple[int, bytes]] = []
    for sz in sizes:
        im = render_favicon_png(svg_path, sz, dark=False)
        buf = io.BytesIO()
        im.save(buf, format='PNG', optimize=True)
        frames.append((sz, buf.getvalue()))

    # ICONDIR header: reserved=0, type=1 (ICO), count=len(frames)
    header = struct.pack('<HHH', 0, 1, len(frames))
    offset = 6 + 16 * len(frames)
    entries = bytearray()
    payload = bytearray()
    for sz, data in frames:
        w = 0 if sz >= 256 else sz
        h = 0 if sz >= 256 else sz
        entries += struct.pack('<BBBBHHII', w, h, 0, 0, 1, 32, len(data), offset)
        payload += data
        offset += len(data)
    out_path.write_bytes(header + bytes(entries) + bytes(payload))


def ios_squircle(img: Image.Image, size: int) -> Image.Image:
    s2 = size * 2
    yy, xx = np.mgrid[0:s2, 0:s2] / float(s2)
    u = np.abs(xx * 2.0 - 1.0)
    v = np.abs(yy * 2.0 - 1.0)
    m = ((u ** 5.0 + v ** 5.0) <= 1.0).astype(np.float32)
    mask = Image.fromarray((m * 255).astype(np.uint8)).resize((size, size), Image.LANCZOS)
    resized = img.convert('RGBA').resize((size, size), Image.LANCZOS)
    resized.putalpha(mask)
    return resized


def build_final_preview(
    ios_light: Image.Image,
    ios_dark: Image.Image,
    ios_tinted: Image.Image,
    mac_1024: Image.Image,
    banderole_path: str | None,
    glyph_path: str | None,
) -> None:
    W, H = 1520, 980
    canvas = Image.new('RGBA', (W, H), (246, 245, 249, 255))
    draw = ImageDraw.Draw(canvas)

    draw.text((40, 28), 'Mollo Planer · Finaler Dateisatz (Teil B · Richtung 1 Plantafel auf V2 Schiefer-Violett)', fill=(24, 22, 32), font=get_font(24))
    draw.text((40, 60), 'Web-Satz (favicon.svg, favicon.ico 16/32/48, apple-touch-icon 180, Manifest 192/512/maskable) & Apple-Quellen (macOS, iOS Hell/Dunkel/Eingefärbt)', fill=(94, 90, 108), font=get_font(14))

    # Row 1: Web set (left) + Apple iOS 3 appearances & macOS (right)
    # Left panel: Web set
    draw.rounded_rectangle([40, 102, 740, 560], radius=18, fill=(255, 255, 255, 255), outline=(224, 220, 234, 255))
    draw.text((64, 120), 'Web-Satz (design/app-icon/web/)', fill=(32, 30, 42), font=get_font(17))

    # Favicon light & dark
    f_l_48 = render_favicon_png(FAVICON_SVG, 48, dark=False)
    f_l_32 = render_favicon_png(FAVICON_SVG, 32, dark=False)
    f_l_16 = render_favicon_png(FAVICON_SVG, 16, dark=False)
    f_d_48 = render_favicon_png(FAVICON_SVG, 48, dark=True)
    f_d_16 = render_favicon_png(FAVICON_SVG, 16, dark=True)

    # Light pill
    draw.rounded_rectangle([64, 156, 384, 238], radius=12, fill=(242, 242, 246, 255), outline=(218, 218, 226, 255))
    draw.text((78, 164), 'favicon.svg / .ico · Hell (#564a7e)', fill=(74, 72, 86), font=get_font(12))
    canvas.paste(f_l_48, (78, 184), f_l_48)
    canvas.paste(f_l_32, (140, 196), f_l_32)
    canvas.paste(f_l_16, (186, 206), f_l_16)
    draw.text((216, 204), '48 · 32 · 16 px', fill=(96, 94, 108), font=get_font(12))

    # Dark pill
    draw.rounded_rectangle([400, 156, 716, 238], radius=12, fill=(40, 40, 48, 255), outline=(72, 72, 84, 255))
    draw.text((414, 164), 'favicon.svg · Dunkel (#7b6ea8)', fill=(214, 212, 226), font=get_font(12))
    canvas.paste(f_d_48, (414, 184), f_d_48)
    canvas.paste(f_d_16, (476, 206), f_d_16)
    draw.text((506, 204), 'prefers-color-scheme: dark', fill=(176, 174, 190), font=get_font(12))

    # apple-touch-icon 180 (shown as iOS squircle) + icon-192 + icon-512-maskable with 80% safe circle
    ati_sq = ios_squircle(ios_light, 148)
    canvas.paste(ati_sq, (72, 276), ati_sq)
    draw.text((66, 434), 'apple-touch-icon.png', fill=(32, 30, 42), font=get_font(13))
    draw.text((92, 452), '180 × 180 RGB', fill=(102, 98, 114), font=get_font(12))

    i192 = ios_light.resize((148, 148), Image.LANCZOS)
    canvas.paste(i192, (286, 276))
    draw.text((294, 434), 'icon-192 / 512.png', fill=(32, 30, 42), font=get_font(13))
    draw.text((292, 452), 'Manifest (purpose: any)', fill=(102, 98, 114), font=get_font(12))

    imask = ios_light.resize((148, 148), Image.LANCZOS).convert('RGBA')
    ov = Image.new('RGBA', (148, 148), (0, 0, 0, 0))
    r_safe = int(round(148 * 0.4))
    ImageDraw.Draw(ov).ellipse([74 - r_safe, 74 - r_safe, 74 + r_safe, 74 + r_safe], outline=(255, 255, 255, 220), width=2)
    imask.alpha_composite(ov)
    canvas.paste(imask, (502, 276), imask)
    draw.text((494, 434), 'icon-512-maskable.png', fill=(32, 30, 42), font=get_font(13))
    draw.text((506, 452), '80-%-Kreis (r = 358 px)', fill=(102, 98, 114), font=get_font(12))

    # Theme & Manifest swatches
    swatches = [
        ('theme-color Hell', '#f4f3f4', (244, 243, 244)),
        ('theme-color Dunkel', '#1f1d22', (31, 29, 34)),
        ('Manifest BG Hell', '#edebf1', (237, 235, 241)),
        ('Manifest Theme', '#564a7e', (86, 74, 126)),
    ]
    for idx, (lbl, hx, rgb) in enumerate(swatches):
        sx = 64 + idx * 164
        draw.rounded_rectangle([sx, 490, sx + 28, 518], radius=6, fill=rgb, outline=(196, 192, 206))
        draw.text((sx + 36, 488), lbl, fill=(40, 38, 50), font=get_font(11))
        draw.text((sx + 36, 504), hx, fill=(102, 98, 114), font=get_font(11))

    # Right panel: Apple sources (macOS + iOS Light / Dark / Tinted)
    draw.rounded_rectangle([764, 102, 1480, 560], radius=18, fill=(255, 255, 255, 255), outline=(224, 220, 234, 255))
    draw.text((788, 120), 'Apple-Quellen für später (design/app-icon/apple/)', fill=(32, 30, 42), font=get_font(17))

    mac_thumb = mac_1024.resize((180, 180), Image.LANCZOS)
    canvas.paste(mac_thumb, (790, 166), mac_thumb)
    draw.text((810, 356), 'macOS 1024 px', fill=(32, 30, 42), font=get_font(13))
    draw.text((796, 374), 'Superellipse n=5 + Schatten', fill=(102, 98, 114), font=get_font(12))

    # Three iOS 18+ appearances side by side on appropriate neutral backdrops
    ios_items = [
        ('iOS Hell (1024)', ios_squircle(ios_light, 136), (236, 234, 242), (40, 38, 50)),
        ('iOS Dunkel (1024)', ios_squircle(ios_dark, 136), (26, 24, 34), (236, 234, 246)),
        ('iOS Eingefärbt (1024)', ios_squircle(ios_tinted, 136), (34, 34, 38), (230, 230, 236)),
    ]
    for idx, (lbl, sq, bg_c, fg_c) in enumerate(ios_items):
        bx = 994 + idx * 156
        draw.rounded_rectangle([bx, 166, bx + 148, 396], radius=14, fill=bg_c)
        canvas.paste(sq, (bx + 6, 186), sq)
        bbox = draw.textbbox((0, 0), lbl, font=get_font(12))
        tw = bbox[2] - bbox[0]
        draw.text((bx + (148 - tw) / 2, 346), lbl, fill=fg_c, font=get_font(12))

    draw.text((788, 428), 'Hinweise: Alle iOS-1024-Quellen sind randlos RGB (ohne Alpha). Die Tinted-Fassung ist reines', fill=(94, 90, 108), font=get_font(13))
    draw.text((788, 448), 'Graustufenbild (Apple HIG). Die Vektorquelle symbol-plantafel-1024.svg erlaubt später den', fill=(94, 90, 108), font=get_font(13))
    draw.text((788, 468), 'Aufbau als .icon (Icon Composer) für macOS/iOS ohne Qualitätsverlust.', fill=(94, 90, 108), font=get_font(13))

    # Bottom panel: Family Dock (Light & Dark) with final chosen V2 Plantafel
    draw.rounded_rectangle([40, 584, 1480, 944], radius=18, fill=(255, 255, 255, 255), outline=(224, 220, 234, 255))
    draw.text((64, 602), 'Familien-Probe im macOS-Dock (Banderole · Glyph Atelier · Mollo Planer final auf V2 Schiefer-Violett)', fill=(32, 30, 42), font=get_font(16))

    sibs = []
    for p, fallback in ((banderole_path, (218, 152, 82)), (glyph_path, (98, 128, 170))):
        if p and Path(p).exists():
            sibs.append(Image.open(p).convert('RGBA'))
        else:
            sibs.append(ios_squircle(Image.new('RGB', (512, 512), fallback), 512))

    def paste_mac(im: Image.Image, x: int, y: int, vis: int) -> None:
        full = int(round(vis * 1024 / 824))
        pad = (full - vis) // 2
        r = im.resize((full, full), Image.LANCZOS)
        canvas.paste(r, (x - pad, y - pad), r)

    for col_idx, dark in enumerate((False, True)):
        px = 64 + col_idx * 704
        py = 640
        pw, ph = 684, 276
        wall_top = (30, 27, 44) if dark else (226, 225, 236)
        wall_bot = (16, 15, 24) if dark else (202, 200, 216)
        wall = Image.new('RGB', (pw, ph))
        wd = ImageDraw.Draw(wall)
        for y in range(ph):
            t = y / (ph - 1)
            wd.line([(0, y), (pw, y)], fill=tuple(int(wall_top[i] * (1 - t) + wall_bot[i] * t) for i in range(3)))
        m = Image.new('L', (pw, ph), 0)
        ImageDraw.Draw(m).rounded_rectangle([0, 0, pw - 1, ph - 1], radius=16, fill=255)
        canvas.paste(wall, (px, py), m)

        draw.text((px + 20, py + 16), 'macOS-Dock · Dunkelmodus' if dark else 'macOS-Dock · Hellmodus', fill=(224, 222, 236) if dark else (52, 50, 64), font=get_font(13))

        # Safari tab strip inside the same panel
        tab_y = py + 48
        tab_bg = (52, 52, 60) if dark else (255, 255, 255)
        bar_bg = (36, 36, 42) if dark else (238, 238, 242)
        draw.rounded_rectangle([px + 20, tab_y, px + pw - 20, tab_y + 42], radius=10, fill=bar_bg)
        draw.rounded_rectangle([px + 86, tab_y + 6, px + 340, tab_y + 36], radius=7, fill=tab_bg)
        ft = f_d_16 if dark else f_l_16
        canvas.paste(ft, (px + 98, tab_y + 13), ft)
        draw.text((px + 122, tab_y + 12), 'Mollo Planer · Tab (16 px)', fill=(238, 238, 246) if dark else (30, 30, 36), font=get_font(13))

        # Dock glass pill
        ov_d = Image.new('RGBA', canvas.size, (0, 0, 0, 0))
        ImageDraw.Draw(ov_d).rounded_rectangle(
            [px + 60, py + 134, px + pw - 60, py + 246],
            radius=28,
            fill=(56, 54, 68, 185) if dark else (255, 255, 255, 180),
            outline=(255, 255, 255, 45) if dark else (255, 255, 255, 225),
            width=2,
        )
        canvas.alpha_composite(ov_d)
        vis = 76
        gap = 36
        dock_icons = [sibs[0], sibs[1], mac_1024]
        tot = len(dock_icons) * vis + (len(dock_icons) - 1) * gap
        sx = px + (pw - tot) // 2
        iy = py + 150
        for idx, im in enumerate(dock_icons):
            paste_mac(im, sx + idx * (vis + gap), iy, vis)
        # Running dot under Planer
        dot_x = sx + 2 * (vis + gap) + vis // 2
        draw = ImageDraw.Draw(canvas)
        draw.ellipse([dot_x - 3, py + 234, dot_x + 3, py + 240], fill=(235, 235, 245) if dark else (45, 45, 55))

    out_path = PREVIEW_DIR / 'final-satz-vorschau.png'
    canvas.convert('RGB').save(out_path, optimize=True)
    print(f'Wrote {out_path.relative_to(HERE)}')


def main() -> None:
    parser = argparse.ArgumentParser()
    parser.add_argument('--banderole', default=None, help='Optional path to Banderole AppIcon-macOS-512.png')
    parser.add_argument('--glyph', default=None, help='Optional path to GlyphAtelier AppIcon-macOS-512.png')
    args = parser.parse_args()

    WEB_DIR.mkdir(parents=True, exist_ok=True)
    APPLE_DIR.mkdir(parents=True, exist_ok=True)
    PREVIEW_DIR.mkdir(parents=True, exist_ok=True)

    alpha_mask = render_svg_alpha(SYMBOL_SVG)
    check_maskable_safe_zone('plantafel-final', alpha_mask)

    # 1. Master 1024 iOS Light (Richtung 1 on V2 Schiefer-Violett)
    ios_light = compose_ios(BG_V2, alpha_mask)

    # 2. Web set
    write_multi_ico(FAVICON_SVG, WEB_DIR / 'favicon.ico', sizes=(16, 32, 48))
    ios_light.resize((180, 180), Image.LANCZOS).save(WEB_DIR / 'apple-touch-icon.png', optimize=True)
    ios_light.resize((192, 192), Image.LANCZOS).save(WEB_DIR / 'icon-192.png', optimize=True)
    ios_light.resize((512, 512), Image.LANCZOS).save(WEB_DIR / 'icon-512.png', optimize=True)
    ios_light.resize((512, 512), Image.LANCZOS).save(WEB_DIR / 'icon-512-maskable.png', optimize=True)
    print('Wrote web/: favicon.ico (16/32/48), apple-touch-icon.png (180), icon-192.png, icon-512.png, icon-512-maskable.png')

    # 3. Apple sources (macOS 1024 + iOS 1024 Light / Dark / Tinted)
    mac_1024 = mac(ios_light)
    mac_1024.save(APPLE_DIR / 'AppIcon-macOS-1024.png', optimize=True)
    ios_light.save(APPLE_DIR / 'AppIcon-iOS-1024-light.png', optimize=True)

    dark_bg = regrade_background(BG_V2, DARK_BG_STOPS)
    ios_dark = compose_with_ink(dark_bg, alpha_mask, DARK_INK)
    ios_dark.save(APPLE_DIR / 'AppIcon-iOS-1024-dark.png', optimize=True)

    tinted_bg = regrade_background(BG_V2, TINTED_BG_STOPS)
    ios_tinted = compose_with_ink(tinted_bg, alpha_mask, TINTED_INK)
    ios_tinted.save(APPLE_DIR / 'AppIcon-iOS-1024-tinted.png', optimize=True)
    print('Wrote apple/: AppIcon-macOS-1024.png, AppIcon-iOS-1024-{light,dark,tinted}.png')

    # 4. Final inspection montage
    build_final_preview(ios_light, ios_dark, ios_tinted, mac_1024, args.banderole, args.glyph)


if __name__ == '__main__':
    main()
