# UI ACCEPTANCE - JDIH UPNVJT

Date: 2026-12-19 · Deployment: `http://127.0.0.1:18080` · Browser: Edge (headless,
driven over the Chrome DevTools Protocol)

## Method

Nine pages were loaded at six viewports, 54 combinations in total:

Pages: `/`, `/dokumen`, `/kontak`, `/tanya-ai`, `/statistik`, `/site/survey`,
`/dokumen-pembentukan-puu`, `/berita/index`, `/site/login`.

Viewports: 1920x1080, 1440x900, 1280x720, 768x1024, 390x844, 360x800.

For every combination the probe recorded:

- horizontal document overflow (`scrollWidth > clientWidth`);
- elements extending past the viewport;
- uncaught JavaScript exceptions;
- console errors;
- a full-page screenshot for visual review.

Probe script (session artefact, not committed): `viewport-sweep.js`.
Screenshots: `C:\tmp\ildis\shots\`.

## Automated results

| Check | Result | Status |
|---|---|---|
| Combinations run | 54 / 54 | PASS |
| Horizontal document overflow | 0 | PASS |
| Uncaught JS errors | 0 | PASS |
| Console errors | 0 | PASS |
| Elements past the viewport edge | 27 combinations, one element tree | PASS (expected) |

The 27 flagged combinations all point at the same element:
`aside.mobile-nav-drawer` and its children (`div.mobile-nav-header`,
`div.mobile-nav-header__brand`, `a.mobile-nav-header__logo-link`,
`img.mobile-nav-header__logo`). This is the off-canvas mobile menu: when
closed it is positioned off-screen to the right by design, so its bounding
box extends past the viewport while the page itself never scrolls
horizontally. No other element overflows at any viewport.

## Visual review (sampled screenshots)

| Page | Viewport | Observation | Status |
|---|---|---|---|
| `/` | 1920x1080 | Green/gold identity, campus photo, batik backdrop, readable nav, Inter renders | PASS |
| `/` | 390x844 | Hamburger menu, stacked hero, no overflow | PASS |
| `/dokumen` | 1440x900 | Catalog with Tema/Sumber/Ketersediaan PDF filters renders | PASS |
| `/dokumen` | 360x800 | Filter accordion stacked, readable | PASS |
| `/tanya-ai` | 1440x900 | AI workspace renders with input form | PASS |
| `/statistik` | 390x844 | Cards stack; local Chart.js chart draws | PASS |
| `/site/survey` | 768x1024 | Survey form and aggregate chart render | PASS |
| `/site/login` | 1440x900 | Split layout, campus photo, login form aligned | PASS |

## Design identity

- Institutional green and gold palette is preserved.
- Campus photography is present on the home page and the login split layout.
- Batik ornaments remain in the section backgrounds.

## Notes

- Screenshots are full-page captures of the viewport; interactions (opening
  the mobile drawer, submitting filters) are covered functionally by the
  isolated Codeception suite, not by this visual sweep.
- The sweep ran against the Docker deployment on this Windows host, which
  serves the same application code as the LXC target; browser rendering does
  not depend on which host serves the HTML.
