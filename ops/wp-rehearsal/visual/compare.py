"""Pixel-compare the screenshots from shots.js: <page>-<size>-prod.png against
<page>-<size>-local.png. Prints the share of differing pixels; for any difference,
writes <page>-<size>-side.png (production left, local right) around the changed area.
Usage: python3 -I compare.py <out-dir>   (needs Pillow)"""
import sys, glob
from PIL import Image, ImageChops

d = sys.argv[1]
changed = 0
for a in sorted(glob.glob(d + '/*-prod.png')):
    b = a.replace('-prod.png', '-local.png')
    A, B = Image.open(a).convert('RGB'), Image.open(b).convert('RGB')
    name = a.split('/')[-1][:-9]
    if A.size != B.size:
        print(f'{name:22s} DIFFERENT SIZE prod={A.size} local={B.size}'); changed += 1; continue
    diff = ImageChops.difference(A, B).convert('L').point(lambda v: 255 if v > 24 else 0)
    n = diff.histogram()[255]
    print(f'{name:22s} {100 * n / (A.size[0] * A.size[1]):6.3f}% of pixels differ')
    if n:
        changed += 1
        _, y0, _, y1 = diff.getbbox()
        box = (0, max(0, y0 - 40), A.size[0], min(A.size[1], y1 + 40))
        out = Image.new('RGB', (A.size[0] * 2 + 10, box[3] - box[1]), 'white')
        out.paste(A.crop(box), (0, 0)); out.paste(B.crop(box), (A.size[0] + 10, 0))
        out.save(a.replace('-prod.png', '-side.png'))
sys.exit(1 if changed else 0)
