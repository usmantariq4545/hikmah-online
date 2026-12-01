"""Render the certificate background from the approved design (config/assets/certificate-seal.html).

Strips the dynamic text (name, course, wording, date, ID, QR, header course label, site host) and screenshots the page with
headless Edge/Chrome at 3x (A4 landscape = 1123 x 794 CSS px) into config/assets/certificate-bg.png.
Needs network for the Google Fonts (Jost, Inter). Run: python scripts/dev/make_certificate_bg.py
Layout numbers for the template elements live in config/settings/100-certificates.php.
"""
import re
import subprocess
import tempfile
from pathlib import Path

root = Path(__file__).resolve().parents[2]
src = (root / 'config' / 'assets' / 'certificate-seal.html').read_text(encoding='utf-8')
for text in ('>Muhammad Usman<', '>has successfully completed the three-part online course<',
             '>Three live sessions with Maulana Khizer Khalid · 1–3 December 2026<', '>3 December 2026<',
             '>HKM-FIQH-2026-0001<', '>Foundations of Fiqh<', '>hikmahonline.com<'):
    assert text in src, text
    src = src.replace(text, '>&nbsp;<')
src, n = re.subn(r'>The World Behind an <span[^>]*>Islamic Ruling</span><', '>&nbsp;<', src)
assert n == 1
src, n = re.subn(r'(<svg role="img" aria-label="QR code[^>]*>).*?(</svg>)', r'\1\2', src, flags=re.S)
assert n == 1

browsers = [r'C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe',
            r'C:\Program Files\Google\Chrome\Application\chrome.exe']
browser = next(b for b in browsers if Path(b).exists())
with tempfile.TemporaryDirectory() as tmp:
    page = Path(tmp) / 'static.html'
    page.write_text(src, encoding='utf-8')
    out = root / 'config' / 'assets' / 'certificate-bg.png'
    subprocess.run([browser, '--headless', '--disable-gpu', '--hide-scrollbars', '--force-device-scale-factor=3',
                    '--window-size=1123,794', '--virtual-time-budget=8000', f'--screenshot={out}', page.as_uri()],
                   check=True)
    print(out)
