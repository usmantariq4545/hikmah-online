"""Draw the Hikmah standard certificate background (A4 landscape, 8 px/mm) with no dependencies.

Palette from plugins/theme/hikmah/scss/pre.scss (ink, sun, sky on warm paper).
Run: python scripts/dev/make_certificate_bg.py  ->  config/assets/certificate-bg.png
"""
import struct
import zlib
from pathlib import Path

PX = 8
W, H = 297 * PX, 210 * PX
PAPER, INK, SUN, SKY, LINE = (251, 250, 246), (26, 26, 26), (255, 224, 0), (21, 151, 213), (92, 91, 85)
rows = [bytearray(bytes(PAPER) * W) for _ in range(H)]


def rect(x, y, w, h, colour):
    x0, y0, x1, y1 = (round(v * PX) for v in (x, y, x + w, y + h))
    chunk = bytes(colour) * (x1 - x0)
    for r in range(y0, y1):
        rows[r][x0 * 3:x1 * 3] = chunk


def frame(inset, thick, colour):
    rect(inset, inset, 297 - 2 * inset, thick, colour)
    rect(inset, 210 - inset - thick, 297 - 2 * inset, thick, colour)
    rect(inset, inset, thick, 210 - 2 * inset, colour)
    rect(297 - inset - thick, inset, thick, 210 - 2 * inset, colour)


frame(8, 0.7, INK)
frame(10.5, 1.4, SUN)
for cx, cy in ((8, 8), (297 - 8 - 9, 8), (8, 210 - 8 - 9), (297 - 8 - 9, 210 - 8 - 9)):
    rect(cx, cy, 9, 9, SKY)
    rect(cx + 2.5, cy + 2.5, 4, 4, SUN)
rect(103, 172, 91, 0.35, LINE)  # signature line

raw = b''.join(b'\x00' + bytes(r) for r in rows)


def chunk(tag, data):
    body = tag + data
    return struct.pack('>I', len(data)) + body + struct.pack('>I', zlib.crc32(body))


png = (b'\x89PNG\r\n\x1a\n' + chunk(b'IHDR', struct.pack('>IIBBBBB', W, H, 8, 2, 0, 0, 0))
       + chunk(b'IDAT', zlib.compress(raw, 9)) + chunk(b'IEND', b''))
out = Path(__file__).resolve().parents[2] / 'config' / 'assets' / 'certificate-bg.png'
out.write_bytes(png)
print(out, len(png))
