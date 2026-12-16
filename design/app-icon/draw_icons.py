"""
Renders the three Mollo Planer app icon directions from their standalone SVG
sources onto the graded violet background, matching Glyph Atelier's exact
macOS superellipse (n=5, 824 px on 1024, 100 px margin, 35% shadow, blur 12 px,
+10 px y-offset) and iOS full-bleed 1024 px format.

Adapted from GlyphAtelier/Design/AppIcon/draw_icon.py.

Usage:
    ~/.venvs/app-icon/bin/python design/app-icon/draw_icons.py
"""

import io
from pathlib import Path
import cairosvg
import numpy as np
from PIL import Image, ImageFilter

S = 1024
HERE = Path(__file__).resolve().parent
BG_DIR = HERE / 'hintergruende'
OUT_DIR = HERE / 'render'
INK = (18, 20, 26)  # #12141A, same silhouette ink as Glyph Atelier

DEFAULT_BG = BG_DIR / 'hintergrund-v1-planer-violett.png'

DIRECTIONS = [
    ('richtung-1-plantafel', HERE / 'richtung-1-plantafel.svg'),
    ('richtung-2-meilenstein', HERE / 'richtung-2-meilenstein.svg'),
    ('richtung-3-etappen-m', HERE / 'richtung-3-etappen-m.svg'),
]


def render_svg_alpha(svg_path: Path) -> np.ndarray:
    """Renders a 1024x1024 SVG at 2x supersampling and returns its alpha mask [0..1]."""
    png = cairosvg.svg2png(url=str(svg_path), output_width=S * 2, output_height=S * 2)
    im = Image.open(io.BytesIO(png)).convert('RGBA').split()[3].resize((S, S), Image.LANCZOS)
    return np.asarray(im, dtype=np.float32) / 255.0


def check_maskable_safe_zone(name: str, alpha_mask: np.ndarray) -> float:
    """Returns max distance (px) of non-transparent pixels from center (512, 512).
    Web manifest maskable safe zone is 80% diameter => radius 409.6 px."""
    ys, xs = np.nonzero(alpha_mask > 0.05)
    if len(xs) == 0:
        return 0.0
    dists = np.sqrt((xs - 512.0) ** 2 + (ys - 512.0) ** 2)
    max_r = float(dists.max())
    status = 'OK' if max_r <= 409.6 else 'EXCEEDS 80% SAFE CIRCLE'
    print(f'  [{name}] max radius = {max_r:.1f} px (limit 409.6 px) -> {status}')
    return max_r


def compose_ios(bg_path: Path, alpha_mask: np.ndarray) -> Image.Image:
    """Composites the #12141A silhouette onto the full-bleed 1024x1024 background."""
    bg = np.asarray(
        Image.open(bg_path).convert('RGB').resize((S, S), Image.LANCZOS), dtype=np.float32
    )
    out = bg * (1.0 - alpha_mask[..., None]) + np.array(INK, dtype=np.float32) * alpha_mask[..., None]
    return Image.fromarray(np.clip(out + 0.5, 0, 255).astype(np.uint8), 'RGB')


def mac(ios: Image.Image) -> Image.Image:
    """Exact macOS superellipse + shadow from GlyphAtelier/Design/AppIcon/draw_icon.py."""
    n = 5.0
    size = 824
    off = 100
    yy, xx = np.mgrid[0 : S * 2, 0 : S * 2] / 2.0
    u = np.abs((xx - off - size / 2) / (size / 2))
    v = np.abs((yy - off - size / 2) / (size / 2))
    m = ((u ** n + v ** n) <= 1).astype(np.float32)
    m = (
        np.asarray(Image.fromarray((m * 255).astype(np.uint8)).resize((S, S), Image.LANCZOS)).astype(
            np.float32
        )
        / 255.0
    )
    sh = (
        Image.fromarray((m * 255).astype(np.uint8))
        .transform((S, S), Image.AFFINE, (1, 0, 0, 0, 1, -10))
        .filter(ImageFilter.GaussianBlur(12))
    )
    sh = np.asarray(sh, dtype=np.float32) / 255.0 * 0.35
    art = np.zeros((S, S, 3), dtype=np.float32)
    art[off : off + size, off : off + size] = np.asarray(ios.resize((size, size), Image.LANCZOS))
    a = m + sh * (1.0 - m)
    rgb = (art * m[..., None]) / np.maximum(a, 1e-6)[..., None]
    return Image.fromarray(np.dstack([np.clip(rgb, 0, 255), a * 255]).astype(np.uint8), 'RGBA')


def main() -> None:
    OUT_DIR.mkdir(parents=True, exist_ok=True)
    for name, svg_path in DIRECTIONS:
        a = render_svg_alpha(svg_path)
        check_maskable_safe_zone(name, a)
        ios = compose_ios(DEFAULT_BG, a)
        m = mac(ios)
        ios.save(OUT_DIR / f'{name}-ios-1024.png', optimize=True)
        m.resize((512, 512), Image.LANCZOS).save(OUT_DIR / f'{name}-mac-512.png', optimize=True)
        print(f'  Wrote {name} (iOS 1024 & macOS 512)')


if __name__ == '__main__':
    main()
