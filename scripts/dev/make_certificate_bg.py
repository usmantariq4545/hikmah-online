"""Draw the Hikmah standard certificate background (A4 landscape, 12 px/mm) with no dependencies.

Follows docs/design.md: plain paper, ink band for the logo, a short sun rule before the eyebrow,
the sunburst arch (section 6) bottom-right and never behind text, a muted signature line.
Run: python scripts/dev/make_certificate_bg.py  ->  config/assets/certificate-bg.png
Layout numbers (mm) are shared with config/settings/100-certificates.php.
"""
import struct
import zlib
from pathlib import Path

PX = 12
W, H = 297 * PX, 210 * PX
PAPER, INK, SUN, MUTED = (251, 250, 246), (26, 26, 26), (255, 224, 0), (92, 91, 85)
BLUE, YELLOW = (23, 151, 211), (254, 222, 25)
rows = [bytearray(bytes(PAPER) * W) for _ in range(H)]


def rect(x, y, w, h, colour):
    x0, y0, x1, y1 = (max(0, round(v * PX)) for v in (x, y, x + w, y + h))
    x1, y1 = min(x1, W), min(y1, H)
    chunk = bytes(colour) * (x1 - x0)
    for r in range(y0, y1):
        rows[r][x0 * 3:x1 * 3] = chunk


def polygon(points, colour):
    """Even-odd scanline fill; points are in pixels."""
    n = len(points)
    for y in range(max(0, int(min(p[1] for p in points))), min(H, int(max(p[1] for p in points)) + 1)):
        yc = y + 0.5
        xs = sorted(
            points[i][0] + (yc - points[i][1]) * (points[(i + 1) % n][0] - points[i][0])
            / (points[(i + 1) % n][1] - points[i][1])
            for i in range(n)
            if (points[i][1] <= yc) != (points[(i + 1) % n][1] <= yc))
        for a, b in zip(xs[::2], xs[1::2]):
            x0, x1 = max(0, round(a)), min(W, round(b))
            if x1 > x0:
                rows[y][x0 * 3:x1 * 3] = bytes(colour) * (x1 - x0)


# Sunburst arch, design.md section 6 (viewBox 346 x 235), 52 mm wide, bottom-right, running off the edge.
ARCH = [
    ('0,219 20,233 23,233 53,204 11,195', BLUE), ('344,219 341,209 333,194 292,205 323,233', BLUE),
    ('344,125 322,111 292,141 334,150', BLUE), ('0,127 11,150 53,140 21,111', BLUE),
    ('298,46 271,44 260,85 301,72', BLUE), ('46,47 44,73 85,85 72,44', BLUE),
    ('218,0 194,11 205,53 233,22 232,18', BLUE), ('126,0 112,19 111,23 141,53 150,11', BLUE),
    ('71,173 55,154 52,154 18,173 17,175 55,194', YELLOW), ('273,171 286,187 292,191 328,170 289,151', YELLOW),
    ('37,96 38,100 59,132 84,123 80,97', YELLOW), ('306,93 263,95 259,121 284,130', YELLOW),
    ('93,39 95,82 121,85 129,64 129,60', YELLOW), ('248,37 212,60 222,84 248,79', YELLOW),
    ('170,16 151,53 151,56 172,71 190,56 191,53', YELLOW),
]
scale = 52 / 346 * PX
ox, oy = 250 * PX, 176 * PX
for pts, colour in ARCH:
    polygon([(ox + float(a) * scale, oy + float(b) * scale) for a, b in (p.split(',') for p in pts.split())], colour)

rect(0, 0, 297, 44, INK)  # ink band behind the white logo (logo at x 20, y 10, 50 mm wide)
rect(20, 59.6, 10, 0.9, SUN)  # short sun rule before the eyebrow
rect(78, 172, 90, 0.3, MUTED)  # signature line

raw = b''.join(b'\x00' + bytes(r) for r in rows)


def chunk(tag, data):
    body = tag + data
    return struct.pack('>I', len(data)) + body + struct.pack('>I', zlib.crc32(body))


png = (b'\x89PNG\r\n\x1a\n' + chunk(b'IHDR', struct.pack('>IIBBBBB', W, H, 8, 2, 0, 0, 0))
       + chunk(b'IDAT', zlib.compress(raw, 9)) + chunk(b'IEND', b''))
out = Path(__file__).resolve().parents[2] / 'config' / 'assets' / 'certificate-bg.png'
out.write_bytes(png)
print(out, len(png))
