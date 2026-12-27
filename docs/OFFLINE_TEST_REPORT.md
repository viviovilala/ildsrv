# OFFLINE TEST REPORT - JDIH UPNVJT

Date: 2026-12-19 · Deployment: `http://127.0.0.1:18080` (container `ildis-prod-app`)

Purpose: verify the portal keeps working on an intranet/air-gapped host
without internet access, and that no visitor data is sent to third parties.

## Method

A headless Edge browser was driven over the Chrome DevTools Protocol. For each
page, every request to an external host (`https://*`, CDN and Google Fonts
hosts) was blocked at the network layer while the local deployment stayed
reachable. All network events, failed loads and JavaScript errors were recorded.

Probe scripts (session artefacts, not committed): `offline-probe.js`,
`chart-probe.js`, `chart-paint-probe.js`.

## Result summary

| Page | Requests | External requests | JS errors | Status |
|---|---|---|---|---|
| `/` | 51 | 0 | 0 | PASS |
| `/dokumen` | 48 | 0 | 0 | PASS |
| `/kontak` | 47 | 0 | 0 | PASS |
| `/tanya-ai` | 48 | 0 | 0 | PASS |
| `/statistik` | 47 | 0 | 0 | PASS |
| `/site/survey` | 49 | 0 | 0 | PASS |
| `/dokumen-pembentukan-puu` | 49 | 0 | 0 | PASS |
| `/berita/index` | 54 | 0 | 0 | PASS |

No page requested any external host. The only recorded failed load is the
usual `net::ERR_ABORTED` for a navigation-in-progress request, not a missing
resource.

## Chart rendering (previously CDN-dependent)

The statistics and survey pages used to load Chart.js from
`cdn.jsdelivr.net`, which fails without internet. Chart.js 2.9.4 was already
installed by Composer (`bower-asset/chartjs`), so it is now served locally via
`frontend/assets/ChartJsAsset.php`, and the chart options were adapted to the
v2 API.

| Page | Chart loaded | Canvas painted pixels | Status |
|---|---|---|---|
| `/statistik` | v2.9.4 local | `chart-type` 49,684 · `chart-status` 89,712 · `chart-jenis` 21,127 | PASS |
| `/site/survey` | v2.9.4 local | `survey-distribution-chart` 4,705 | PASS |

## Fonts

Google Fonts (`fonts.googleapis.com`, `fonts.gstatic.com`) was the last
external dependency in the layout. Inter (latin subset, weights 400-700) is
now self-hosted at `frontend/assets/fonts/inter/` and declared in
`frontend/assets/css/fonts-inter.css` (registered by `AppAsset`). The
`@import` of remote Google Fonts was also removed from
`frontend/assets/css/plugins/default.css`. Fallback text still uses the local
JDIH font stack if the font files are ever missing.

## Remaining external references

| Location | Reference | Impact | Status |
|---|---|---|---|
| - | none in the frontend layout or loaded CSS | - | PASS |

The Content-Security-Policy in `docker/nginx/default.conf` and
`deploy/apache/jdih.kemenkum.go.id.conf` still lists the CDN and Google Fonts
hosts. That is now unnecessary but harmless (a permissive allow-list entry,
not a request); tightening it is optional hardening.

## Notes

- `JDIH_AI_URL`/Ollama health is checked separately; when the AI backend is
  down, Tanya AI renders a readable unavailable state (see the blackbox test).
- Offline behaviour was verified in a browser against the local deployment,
  not inside the LXC container.
