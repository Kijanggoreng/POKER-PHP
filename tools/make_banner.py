#!/usr/bin/env python3
"""Builds docs/banner.png and docs/social-preview.png from the real screenshots in docs/screenshots/.
Run after `SHOTS=1 python3 tests/e2e/run.py`.  Requires Pillow."""
import os
from PIL import Image, ImageDraw, ImageFilter, ImageFont

ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), '..'))
SH = os.path.join(ROOT, 'docs', 'screenshots')
def font(size, bold=True):
    for p in ('/usr/share/fonts/truetype/dejavu/DejaVuSerif-Bold.ttf', '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf', 'DejaVuSerif-Bold.ttf'):
        try: return ImageFont.truetype(p, size)
        except OSError: continue
    return ImageFont.load_default()
def rounded(im, r):
    m = Image.new('L', im.size, 0); ImageDraw.Draw(m).rounded_rectangle([0, 0, im.size[0], im.size[1]], r, fill=255); out = im.convert('RGBA'); out.putalpha(m); return out
def shadowed(base, im, xy, blur=24, alpha=170):
    sh = Image.new('RGBA', base.size, (0, 0, 0, 0)); d = Image.new('RGBA', im.size, (0, 0, 0, alpha)); sh.paste(d, (xy[0] + 6, xy[1] + 14), im.split()[3]); base.alpha_composite(sh.filter(ImageFilter.GaussianBlur(blur))); base.alpha_composite(im, xy)

def fit(d, text, size, maxw, bold=True):
    while size > 10 and d.textlength(text, font=font(size, bold)) > maxw: size -= 2
    return font(size, bold)

def build(w, h, path):
    bg = Image.new('RGBA', (w, h), (6, 14, 11, 255)); px = bg.load()
    for y in range(h):
        for x in range(w):
            t = x / w; px[x, y] = (int(8 + 16 * t), int(20 + 40 * (1 - abs(0.5 - t))), int(15 + 20 * t), 255)
    d = ImageDraw.Draw(bg); maxw = int(w * 0.42); x0 = int(w * 0.04)
    d.text((x0, h * 0.14), 'POKER', font=fit(d, 'POKER', int(h * 0.27), maxw), fill=(243, 215, 122))
    lines = [("Free play-money Texas Hold'em", 0.060, (247, 241, 227), False), ('14 AI characters · difficulty 1-10', 0.042, (190, 200, 190), False), ('Coach · 10 languages · installable PWA', 0.042, (190, 200, 190), False), ('PHP + vanilla JS · play money only', 0.040, (212, 175, 55), True)]
    y = h * 0.50
    for text, k, col, bold in lines:
        d.text((x0, y), text, font=fit(d, text, int(h * k), maxw, bold), fill=col); y += h * (k + 0.045)
    t = Image.open(os.path.join(SH, 'table-desktop.png')).convert('RGB'); tw = int(w * 0.42); t = rounded(t.resize((tw, int(tw * t.size[1] / t.size[0]))), 18)
    shadowed(bg, t, (int(w * 0.46), int(h * 0.12)))
    m = Image.open(os.path.join(SH, 'table-mobile.png')).convert('RGB'); mh = int(h * 0.78); m = rounded(m.resize((int(mh * m.size[0] / m.size[1]), mh)), 26)
    shadowed(bg, m, (w - m.size[0] - int(w * 0.02), int(h * 0.15)))
    bg.convert('RGB').save(path, optimize=True)

build(1600, 800, os.path.join(ROOT, 'docs', 'banner.png'))
build(1280, 640, os.path.join(ROOT, 'docs', 'social-preview.png'))
print('banner + social preview written')
