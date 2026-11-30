# Hikmah Online — Design Guide

How Hikmah Online looks and sounds: colours, type, components, motifs and the agreed course-poster layout. Taken from the website (online.hikmahinstitute.org.pk) and settled while designing the *World Behind an Islamic Ruling* posters, November 2026.

---

## 1. Brand at a glance

- **Name:** Hikmah Online (the platform of Hikmah Institute)
- **Tagline:** *Seek knowledge with wisdom*
- **Feel:** calm, scholarly and modern. Deep ink surfaces, warm paper, one bright sun-yellow accent, and sky blue for detail.
- **Signature moves:** a key word set on a yellow box ("with **wisdom**"), and the yellow-and-blue sunburst.

---

## 2. Colour

| Token | Hex | Use |
|---|---|---|
| `ink` | `#1a1a1a` | Hero panels, footers, main text |
| `ink-2` | `#262624` | Raised surfaces on ink |
| `paper` | `#fbfaf6` | Page background |
| `paper-2` | `#f4f1e7` | Alternate sections |
| `sun` | `#ffe000` | Primary buttons, highlight boxes, time pills |
| `sky` | `#1597d5` | Accents, small shapes |
| `sky-deep` | `#0a6a9c` | Links, secondary buttons, numbers and labels on paper |
| `muted` | `#5c5b55` | Secondary text on paper |
| `line` | `rgba(26,26,26,0.1)` | Hairlines, card outlines |
| `live` | `#e5484d` | "Live" dot only (with a 28% halo) |
| `arch-blue` | `#1797d3` | Sunburst artwork |
| `arch-yellow` | `#fede19` | Sunburst artwork |

**Rules**
- Text on `sun` is always `ink`, never white.
- White text on `ink` can drop to 70–78% opacity for secondary copy.
- Use one yellow element per group: highlight the key word, the main pill or the CTA, not everything.

```css
:root{
  --hk-ink:#1a1a1a; --hk-ink-2:#262624;
  --hk-paper:#fbfaf6; --hk-paper-2:#f4f1e7;
  --hk-sun:#ffe000; --hk-sky:#1597d5; --hk-sky-deep:#0a6a9c;
  --hk-muted:#5c5b55; --hk-line:rgba(26,26,26,.1);
  --hk-live:#e5484d;
}
```

---

## 3. Typography

| Role | Font |
|---|---|
| Headings / display | **Jost** (300 for large titles, 500 for headings and highlights, 600 for eyebrows) |
| Body / UI | **Inter** (400 / 500 / 600) |
| Arabic headings | Noto Kufi Arabic |
| Arabic body | Noto Naskh Arabic |

```html
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Jost:wght@300;400;500;600&family=Noto+Kufi+Arabic:wght@700&family=Noto+Naskh+Arabic&display=swap">
```

**Global text settings:** turn on kerning, ligatures and optimised rendering. Use tabular figures wherever numbers line up (times, prices, numbering).

```css
body{font-kerning:normal;text-rendering:optimizeLegibility;-webkit-font-smoothing:antialiased;font-feature-settings:"kern" 1,"liga" 1,"calt" 1}
.num{font-variant-numeric:tabular-nums}
```

### Type scale (1080×1440 social post)

| Role | Style | Letter-spacing |
|---|---|---|
| Display title | Jost 300 · 74px · lh 1.1 | −2.2px |
| Highlighted words | Jost 500 on a `sun` box (radius 6, padding 0 18 6) | inherits |
| Eyebrow | Jost 600 · 18px · CAPS, short 40×3 `sun` rule before it | 4.2px |
| Lead / description | Inter 400 · 21px · lh 1.55 | −0.2px |
| Section heading | Jost 500 · 32px, 36×4 `sun` bar above | −0.8px |
| Big numeral | Jost 300 · 52px · `sky-deep` · tabular | −1.5px |
| Small label | Inter 600 · 14px · CAPS | 1.6–2.2px |
| Item title | Inter 600 · 25px · lh 1.25 | −0.5px |
| Item description | Inter 400 · 18px · `muted` | −0.15px |
| Pills / buttons | Inter 500–600 · 17–20px | −0.2px |
| Price | Jost 500 · 44px · tabular | −1.2px |

**Tracking rule of thumb:** large light display type gets tighter, small uppercase labels get looser, and body text stays near zero.

---

## 4. Components

**Pills and buttons** (radius `999px`)
- **Sun:** `sun` background with `ink` text. Use it for the primary CTA and the date pill.
- **Sky:** `sky-deep` background with white text. Use it for secondary actions.
- **Ghost:** transparent with a 1.5px inset outline (`rgba(255,255,255,.4)` on ink, `rgba(26,26,26,.18)` on paper).
- **Live pill:** ghost pill with a 10px `live` dot and a 4px halo at 28% before the label.

**Cards**
- On paper: white, radius 18–20px, 1px inset `line` outline, 16–24px padding.
- On ink: `ink`, radius 20px.
- Hero panel: radius 32px.

**Eyebrow:** a short rule followed by uppercase Jost 600 text, e.g. `— FOUNDATIONS OF FIQH`.

**Highlight word:** the one or two words that carry the meaning go on a `sun` box in Jost 500, e.g. *Seek knowledge with **wisdom***, *The World Behind an **Islamic Ruling***.

---

## 5. Logo

- Arabic wordmark **حكمة** above **HIKMAH**, with spaced **ONLINE** beneath. The sunburst dots sit inside the Arabic letterform.
- Use white on `ink`. Over photos, use a transparent-background version; never put it in a dark box.
- Source files on the site are the theme PNGs `logo-dark` / `logo-light` (900×434). Always use the originals, not screenshots.

---

## 6. Sunburst arch (signature motif)

There are 15 pieces: eight blue tilted squares on the outside and seven yellow parallelograms on the inside. Use it as vector so it stays sharp. On posters, it sits in the bottom-right of the ink hero, partly running off the right edge, and never behind text.

```svg
<svg viewBox="0 0 346 235" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
<polygon points="0,219 20,233 23,233 53,204 11,195" fill="#1797d3"/>
<polygon points="344,219 341,209 333,194 292,205 323,233" fill="#1797d3"/>
<polygon points="344,125 322,111 292,141 334,150" fill="#1797d3"/>
<polygon points="0,127 11,150 53,140 21,111" fill="#1797d3"/>
<polygon points="298,46 271,44 260,85 301,72" fill="#1797d3"/>
<polygon points="46,47 44,73 85,85 72,44" fill="#1797d3"/>
<polygon points="218,0 194,11 205,53 233,22 232,18" fill="#1797d3"/>
<polygon points="126,0 112,19 111,23 141,53 150,11" fill="#1797d3"/>
<polygon points="71,173 55,154 52,154 18,173 17,175 55,194" fill="#fede19"/>
<polygon points="273,171 286,187 292,191 328,170 289,151" fill="#fede19"/>
<polygon points="37,96 38,100 59,132 84,123 80,97" fill="#fede19"/>
<polygon points="306,93 263,95 259,121 284,130" fill="#fede19"/>
<polygon points="93,39 95,82 121,85 129,64 129,60" fill="#fede19"/>
<polygon points="248,37 212,60 222,84 248,79" fill="#fede19"/>
<polygon points="170,16 151,53 151,56 172,71 190,56 191,53" fill="#fede19"/>
</svg>
```

The website also uses a full-ring version of the motif with حكمة in the centre.

---

## 7. Photography

- **Subjects:** classical Arabic books, gold-tooled spines, manuscripts, libraries.
- **Avoid:** books whose visible titles are off-topic (other languages, unrelated subjects), and stock "people pointing at laptops".
- **Treatment:** place photos behind the ink hero under an `ink` layer at about 88% opacity, so they read as texture.
- **Licensing:** use free-licence images (e.g. Unsplash License) or your own.

---

## 8. Course poster template (1080×1440)

```
┌──────────────────────────────────────────┐
│ ┌──────── INK HERO (radius 32) ───────┐  │
│ │ [logo]                              │  │
│ │ — EYEBROW                           │  │
│ │ Title in Jost Light                 │  │
│ │ [Key Words on yellow]       ◢ arch  │  │
│ │ One-line description         ◢◢     │  │
│ │ (date) (3 sessions) (● Live online) │  │
│ └─────────────────────────────────────┘  │
│  ▬ What the course covers   ▬ Class times │
│  01 SESSION 1 · TUE 1 DEC   Pakistan  [8:00–9:30 PM]
│     Title                   PKT · GMT+5   │
│     Description             … each zone … │
│  02 …                       ┌instructor┐  │
│  03 …                       │photo name│  │
│                             └──────────┘  │
├──────────────── INK FOOTER ──────────────┤
│ (Enroll now) online.hikmahinstitute.org.pk   INVESTMENT  PKR 1,500 │
└──────────────────────────────────────────┘
```

**Rules**
- **CTA left, price right** in the footer.
- **Time zones:** show the country, then the zone code and GMT offset beneath it (`PKT · GMT+5`, `AST · GMT+3`, `GST · GMT+4`, `EST · GMT−5` in winter / `EDT · GMT−4` in summer). Put each time in a `sun` pill.
- **Don't repeat facts:** if the hero pills show dates and format, the body doesn't.
- **Keep the paper plain:** no patterns on the paper area. Leave whitespace instead.
- **Margins:** 40px around the hero, 64px inner padding, at least 40px between hero and body.
- **A4 print version:** 794×1123px, with body text no smaller than 12px.

---

## 9. Voice and wording

- Warm, clear and scholarly; no hype.
- Course labels: **Live · Self-paced · Hybrid**.
- Spell it **Enroll** (not *Enrol*).
- Write prices as **PKR 1,500**, with a comma and no "Rs".
- Write dates as **1–3 Dec 2026**, with an en dash and no ordinals.
- Credit instructors with their title, name and short credentials, e.g. *Maulana Khizer Khalid · Co-founder, Hikmah Institute · LUMS graduate*.
