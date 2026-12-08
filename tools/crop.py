"""Обрезает белые поля у PNG: python3 tools/crop.py файл.png [отступ]"""
import sys
from PIL import Image, ImageChops
p = sys.argv[1]; pad = int(sys.argv[2]) if len(sys.argv) > 2 else 16
im = Image.open(p).convert("RGB")
bbox = ImageChops.difference(im, Image.new("RGB", im.size, (255, 255, 255))).getbbox()
if bbox:
    l, t, r, b = bbox
    im.crop((max(0, l - pad), max(0, t - pad), min(im.width, r + pad), min(im.height, b + pad))).save(p)
