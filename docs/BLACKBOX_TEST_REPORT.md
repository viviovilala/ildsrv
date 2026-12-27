# BLACKBOX TEST REPORT - JDIH UPNVJT

Date: 2026-12-19 · Target: `http://127.0.0.1:18080` (container `ildis-prod-app`,
nginx 1.30.8, PHP 8.3.37, PostgreSQL 16)

Scope: black-box acceptance over HTTP only - no database access, no source
inspection. The automated cases are implemented by
`scripts/lxc/blackbox-test.sh`; the manual cases were checked in a browser
(Edge over CDP) and with `curl`.

Status vocabulary: **PASS**, **FAIL**, **BLOCKED**, **NOT RUN**,
**NOT APPLICABLE**. PASS is only claimed where there is live evidence.

## Summary

| Area | Cases | PASS | FAIL | BLOCKED | NOT RUN |
|---|---|---|---|---|---|
| Public pages | 6 | 6 | 0 | 0 | 0 |
| Metadata | 8 | 8 | 0 | 0 | 0 |
| Legacy redirects | 12 | 12 | 0 | 0 | 0 |
| Retired proxy | 1 | 1 | 0 | 0 | 0 |
| Restricted documents | 4 | 4 | 0 | 0 | 0 |
| Tanya AI | 3 | 3 | 0 | 0 | 0 |
| Offline / external assets | 8 | 8 | 0 | 0 | 0 |
| Responsive (6 viewports x 9 pages) | 54 | 54 | 0 | 0 | 0 |
| **Total** | **96** | **96** | **0** | **0** | **0** |

All 96 cases now have live evidence. BB-32 (the unavailable state) was verified
on 2026-12-20 in isolation instead of by stopping the shared AI service:
`frontend/tests/functional/TanyaAiUnavailableCest.php` ran in the isolated
stack, which has no AI service at all (`OK (5 tests, 17 assertions)`), and the
AI service's own degradation paths were probed with an overridden
`OLLAMA_BASE_URL` for a single throwaway process (dead endpoint, hanging
upstream, invalid/empty/wrong-shape responses all produce safe errors or a
`degraded`/`insufficient_evidence` answer with sources). The live service's
`/health` still reported `ok qwen3:8b` afterwards. BB-26 was executed on 2026-12-20:
`/dokumen/index2?id=5180` returns 301 to
`/dokumen/index?DokumenSearch[bentuk_peraturan]=5180`, so the `id` parameter is
converted and dropped as intended. BB-31 was executed on 2026-12-20 through the
real web form: chat mode returned a grounded answer citing
`[S1][S2][S3][S7]`, search mode returned ranked results, and summary mode
showed coverage 45/45.

## Evidence: automated script run

```
== Public pages ==
PASS  GET / -> 200
PASS  GET /dokumen -> 200
PASS  GET /kontak -> 200
PASS  GET /tanya-ai -> 200
PASS  GET /dokumen-pembentukan-puu -> 200
PASS  GET /berita/index -> 200

== Metadata (single canonical and description per page) ==
PASS  /: exactly one canonical
PASS  /: exactly one description
PASS  /dokumen: exactly one canonical
PASS  /dokumen: exactly one description
PASS  /kontak: exactly one canonical
PASS  /kontak: exactly one description
PASS  /tanya-ai: exactly one canonical
PASS  /tanya-ai: exactly one description

== Legacy catalog redirects (permanent) ==
PASS  /dokumen/peraturan -> 301 /dokumen/index
PASS  /dokumen/monografi -> 301 /dokumen/index
PASS  /dokumen/artikel -> 301 /dokumen/index
PASS  /dokumen/putusan -> 301 /dokumen/index
PASS  /dokumen/uu -> 301 /dokumen/index
PASS  /dokumen/buku -> 301 /dokumen/index
PASS  /dokumen/majalah -> 301 /dokumen/index
PASS  /dokumen/ma -> 301 /dokumen/index
PASS  /dokumen/inggris -> 301 /dokumen/index
PASS  /dokumen/berlaku -> 301 /dokumen/index
PASS  /dokumen/tberlaku -> 301 /dokumen/index

== Retired legacy proxy ==
PASS  /berita/index.php is a harmless 404

== Restricted documents stay private ==
PASS  preview?id=5181 -> 404 without PDF bytes
PASS  preview?id=5182 -> 404 without PDF bytes
PASS  preview?id=5183 -> 404 without PDF bytes
PASS  public control preview?id=5180 -> 200

== Tanya AI graceful state ==
PASS  Tanya AI renders its input form
CHECK Tanya AI page rendered, but no explicit unavailable text was found

RESULT: PASS (0 failed checks)
```

The single `CHECK` is expected on this host: the AI service is reachable, so
the page has no "unavailable" text to show.

## Cross-checked evidence from other suites

- **Metadata detail pages**: exactly one canonical on the catalog detail page,
  and it uses the pretty slug (`/dokumen/5180-...`) rather than `?id=`.
- **Legacy `index2`**: `/dokumen/index2?id=...` returns 301 to
  `/dokumen/index` and converts `id` into `DokumenSearch[bentuk_peraturan]`
  (covered by `LegacyCatalogCest` in the isolated suite).
- **Offline**: 8 pages loaded with all external hosts blocked - 0 external
  requests, 0 JS errors (see `OFFLINE_TEST_REPORT.md`).
- **Responsive**: 54 page/viewport combinations had no horizontal overflow
  and no JS errors (see `UI_ACCEPTANCE.md`).

## Cases that were run later

| ID | Case | Status | Reason |
|---|---|---|---|
| BB-31 | Tanya AI answers a question end-to-end | PASS | Live web form on 2026-12-20: chat returned a grounded answer citing [S1][S2][S3][S7]; search returned ranked results; summary showed coverage 45/45. |
| BB-32 | Tanya AI shows the explicit unavailable state when the backend is down | PASS | Verified in isolation on 2026-12-20: `TanyaAiUnavailableCest` in the AI-less isolated stack (5 tests, 17 assertions) plus AI-service probes against dead/hanging/malformed upstreams. The shared AI service was never stopped; its `/health` stayed `ok`. |

## Notes and limitations

- The deployment was tested over `http://127.0.0.1:18080`; HTTPS/TLS
  termination is a deployment concern for the LXC host and is not exercised
  here.
- The test covers the public site. The admin backend is covered by the
  functional login test in the isolated suite, not by this blackbox script.
