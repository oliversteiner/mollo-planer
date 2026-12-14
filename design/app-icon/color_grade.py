"""
Grades the shared Mollo studio window background photo into violet variants
for Mollo Planer.

Adapted from GlyphAtelier/Design/AppIcon/color_grade.py (same luminance
normalisation and five-stop ramp, tuned for Mollo Planer's violet palette).

Usage:
    ~/.venvs/app-icon/bin/python design/app-icon/color_grade.py \
        "/path/to/hintergrund-original-warm.png"
"""

import sys
from pathlib import Path
import numpy as np
from PIL import Image

HERE = Path(__file__).resolve().parent
OUT_DIR = HERE / 'hintergruende'
TARGET_SIZE = 1024

# Luminance ramp stops: (t in [0, 1], (R, G, B))
# Reference (Glyph Atelier winter blue):
#   [(0, (48, 70, 108)), (0.35, (98, 128, 170)), (0.68, (172, 196, 222)),
#    (0.9, (236, 238, 240)), (1, (255, 250, 238))]
VARIANTS = {
    # V1: Brand violet (aligned with logo.svg #612692 & Matter purple #624c92),
    #     matching Glyph Atelier's saturation and warm sunlit window highlight.
    'v1-planer-violett': [
        (0.00, (68, 48, 108)),
        (0.35, (122, 98, 168)),
        (0.68, (188, 174, 218)),
        (0.90, (238, 235, 243)),
        (1.00, (255, 249, 238)),
    ],
    # V2: Muted slate-violet (closer to Matter "Mild" palette), cooler and quieter.
    'v2-schiefer-violett': [
        (0.00, (62, 54, 92)),
        (0.35, (115, 106, 148)),
        (0.68, (185, 180, 206)),
        (0.90, (237, 235, 241)),
        (1.00, (253, 250, 244)),
    ],
    # V3: Warmer amethyst / plum, stronger colour separation from Glyph Atelier's
    #     cool blue while bridging towards Banderole's warm amber.
    'v3-amethyst-warm': [
        (0.00, (86, 46, 102)),
        (0.35, (142, 96, 158)),
        (0.68, (204, 174, 212)),
        (0.90, (242, 234, 240)),
        (1.00, (255, 247, 235)),
    ],
}


def grade(src_path: Path) -> None:
    src = Image.open(src_path).convert('RGB')
    if src.size != (TARGET_SIZE, TARGET_SIZE):
        src = src.resize((TARGET_SIZE, TARGET_SIZE), Image.LANCZOS)
    a = np.asarray(src, dtype=np.float32) / 255.0
    lum = 0.2126 * a[..., 0] + 0.7152 * a[..., 1] + 0.0722 * a[..., 2]
    lo, hi = np.percentile(lum, 0.5), np.percentile(lum, 99.5)
    t = np.clip((lum - lo) / (hi - lo), 0.0, 1.0)

    OUT_DIR.mkdir(parents=True, exist_ok=True)
    for name, stops in VARIANTS.items():
        xs = np.array([s[0] for s in stops], dtype=np.float32)
        cols = np.array([s[1] for s in stops], dtype=np.float32) / 255.0
        out = np.zeros(t.shape + (3,), dtype=np.float32)
        for c in range(3):
            out[..., c] = np.interp(t, xs, cols[:, c])
        out_path = OUT_DIR / f'hintergrund-{name}.png'
        Image.fromarray((np.clip(out, 0.0, 1.0) * 255.0 + 0.5).astype(np.uint8)).save(
            out_path, optimize=True
        )
        print(f'Wrote {out_path.relative_to(HERE)}')


if __name__ == '__main__':
    source = Path(sys.argv[1]) if len(sys.argv) > 1 else HERE / 'hintergrund-original-warm.png'
    if not source.exists():
        raise SystemExit(
            f'Source background not found: {source}\n'
            'Pass the path to hintergrund-original-warm.png (from GlyphAtelier/Design/AppIcon/).'
        )
    grade(source)
