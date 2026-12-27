# TEST REPORT — JDIH UPNVJT (ildis_prod)

Deployment: http://localhost:18080 · DB: `siridum` (container `ildis-prod-postgres`, user `ildis`)
All results below were run against the live deployment with a real browser (Playwright/Chromium)
or real DB/API calls. No metrics are fabricated.

## Environment sanity
| Check | Result |
|---|---|
| `ildis-prod-app` container | Up, healthy |
| `ildis-prod-postgres` container | Up, healthy |
| `ildis-prod-ai-service` container | Up, healthy, `127.0.0.1:18010` |
| AI `/health` | 200 `{"status":"ok","models":["qwen3:8b","embeddinggemma:latest",...]}` |
| Horizontal overflow (all pages) | none (desktop 1440 + mobile 390) |

## Frontend visual + functional (PASS unless noted)
| Area | Test | Result |
|---|---|---|
| Homepage | campus wallpaper + green gradient + kawung backdrop + content | PASS |
| Produk Hukum | compact heritage banner, readable breadcrumb/title | PASS |
| Document detail | proportionate h1, correct classification "Keputusan Rektor" (id 4178) | PASS |
| Document detail | floating stack (AI FAB / back-to-top / a11y) no overlap | PASS |
| PDF serving (public) | `/dokumen/preview?id=5180` → 200 `application/pdf` (910,994 bytes) | PASS |
| Informasi | white heading, gold eyebrow (was gold-on-gold), whitespace 110px→32px | PASS |
| Tanya AI | modern workspace, kawung ornament, AI FAB hidden on AI page | PASS |
| Footer | gold batik strip, kawung watermark, logo on white plate | PASS |
| Login | rebuilt split layout, campus photo, clean form | PASS |
| Navigation | "Tentang" removed; `/site/about` → 301 → `/site/kontak` | PASS |
| Berita | real photos (hero 1280px, cards 480–1024px), campus wallpaper hero | PASS |
| Berita | gold eyebrow readable (was gold-on-gold pill) | PASS |

## Tanya AI (live, local Ollama — qwen3:8b + embeddinggemma)
| Mode | Test | Result |
|---|---|---|
| Search | POST → PRG redirect → GET `/tanya-ai?q=...` renders results | PASS |
| Search | retrieval meta "mode: hybrid · leksikal 40 · semantik 40" | PASS |
| Refresh/PRG | reload after POST returns 200 (no ERR_CACHE_MISS) | PASS |
| Chat | grounded answer 652 chars, citations [S1]/[S2], qwen3:8b badge, semantic | PASS |
| Summary | `?mode=summary&id=5181` rendered summary with no warning at baseline (pre-restriction); the same document is now excluded from the AI index by design | PASS (baseline) / excluded by policy |
| CSRF | POST without token → 400 (protection intact) | PASS |
| Rate limiter admission (atomic, fixed-window) | sequential 1..5→reject, 8 parallel → 4 admitted, migration applied | PASS |

## AI rate limiter (atomic admission)
| Test | Result |
|---|---|
| Sequential boundary (live window, cap 5): RETURNING=1,2,3,4,5 then 0 | PASS |
| Parallel race (8 workers, seed=1, cap 5): 4 admitted (2,3,4,5) / 4 rejected (0); stored counter=0 | PASS |
| Rejected requests never bump a live counter (only admitted ones advance it) | PASS |
| Expired-window rollover: RETURNING=1, window_start advanced | PASS |
| Migration `uq_ai_rate_limit_key` unique index present | PASS |
| Distinct-user isolation / fail-closed on DB error | needs_validation (not exercised) |

The admission decision is a single conditional upsert. `AiController::throttleAi()` returns
true only when `attempt_count` >= 1 is returned. The reject path writes 0, which doubles as an
exhaustion marker: the increment branch requires `attempt_count > 0`, so a rejected request
cannot re-arm the budget mid-window. The parallel race stored 0 after the 4 admitted requests
had exhausted the cap of 5 (seed 1 + 4 admitted); every admitted row is individually visible in
the `RETURNING` output (2, 3, 4, 5), so admission accounting is provable from the statement, not
just the final stored value. Fixed window of 10s, caps: search 30 / chat 5 / summary 5
(baseline values, not tuned).

## Admin / backend (jdih_admin_test)
| Test | Result |
|---|---|
| `/backend/site/login` loads 200 | PASS |
| `jdih_admin_test` login → 302 `/backend/site/index` | PASS |
| Dashboard renders (5,186 Peraturan, menu: Verifikasi/Master Data/Akses Kontrol/Keluar) | PASS |
| `/backend/peraturan/index` list loads (20 of 5186, action buttons) | PASS |
| Original `admin` (id 178) untouched | PASS (only `jdih_admin_test` credential rotated) |

## Data reality (not a defect, documented)
- Only **11 of 5,186** documents have a PDF binary (`data_lampiran.dokumen_lampiran` non-empty,
  ids 5180–5190). The other 5,175 are source-linked SIRIDUM metadata records with no file in this
  deployment. The template correctly shows "PDF dokumen belum tersedia" for these. This is a data
  coverage gap, not a template/rendering bug. PDF serving for docs that DO have a file works.

## Document reconciliation (2026-12-11)
The 11 supplied documents already existed as records 5180-5190 with their PDFs attached; no new
catalog document was created for them. Verified corrections applied in one transaction (all
identities confirmed from the actual PDFs via pdftotext/OCR, not from filenames):

| Doc | Correction | Evidence |
|---|---|---|
| 5181 | Keputusan Presiden -> Keputusan Rektor; number `741/UN63/BAKK/2025` | PDF heading |
| 5186 | Peraturan Presiden -> Peraturan Rektor | PDF heading |
| 5190 | Type 162 -> 7 (UNDANG-UNDANG); number `Nomor 12 Tahun 2012` | PDF heading |
| 5182 | year 2025 -> 2026; number `48/UN63/BMN/2026` | PDF heading |
| 5187 | year 2025 -> 2026 (cover says 13/2026) | PDF cover; number conflict queued for review |
| 5180 | number `6521` -> `65121/MPK.A/KP.06.02/2022` | PDF heading |
| 5183/5188/5189 | full official numbers `04/UN63/UM/2024`, `02/UN63/SU/2018`, `6/UN63/UM/2024` | PDF headings |
| 5184 | misattached Pedoman PDF detached (MoU now metadata-only) | PDF text is the Pedoman, not an MoU |
| 5191 | new **draft** (unpublished) Pedoman record carrying `1-1687312627.pdf` | staged for review |

Idempotency verified: a second run of the same transaction changed 0 rows and created no
duplicates. Candidate duplicate pairs (131/5188, 100/5190, 132/5180) and the personal-data
attachments (5181, 5182, 5183) were queued in `catatan_verifikasi` for administrator review; no
record was deleted and no publication flag was changed. Backup taken before the change:
`_jdih_backups/20261211-preimport/siridum.dump` (SHA-256 `2EAD7443...D1F3`).

## Attachment-level privacy (2026-12-11)

Three annexes are confirmed to contain personal data from their own content (student identities
and academic results: attachment 3 of document 5181; employee identities: attachment 9 of 5182;
internal nota dinas naming individuals: attachment 7 of 5183). They were marked
`akses_lampiran='restricted'` in `data_lampiran`; nothing else was changed. The unpublished draft
(5191 / attachment 12) remains unpublished and is not part of any public surface.

Enforcement is server-side on every public path. Hiding the buttons alone is not authorization;
the check runs before `SafeDownload` opens the file, fails closed on any non-public marker, and
throws a 404 (not 403) so the existence of a restricted attachment is not disclosed.

**Live verification (all against `http://localhost:18080`, real DB, 2026-12-11):**

| Path | Restricted input | Result | Public control |
|---|---|---|---|
| `/dokumen/preview` (`id` or `attachmentId`) | 5181, 5182, 5183, `attachmentId=3` | HTTP 404 (HTML body, no `%PDF`) | `?id=5180` → 200 `application/pdf` |
| `/dokumen/download` (`id`; legacy `docId` + filename; bare filename) | 5181, 5182, 5183, `id=741-1767836636.PDF&docId=5181`, bare filename | HTTP 404 | `?id=5180` → 200; `?id=53-1695628346.pdf` → 200 |
| `/ai/pdf` (SIRIDUM-side PDF path) | 5181, 5182, 5183 | HTTP 404 | `?id=5180` → 200 `application/pdf` |
| Static `/uploads/dokumen/...` | `741-1767836636.PDF` | HTTP 404 (not web-served) | `6521-1678265231.pdf` → 404 (also not web-served) |
| JDIHN feed `/feed/document.json` | `urlDownload` / `urlAbstrak` | no reference to the 3 restricted files | feed 200; document still listed |
| Detail view `/dokumen/view?id=5181` | attachment section | "Akses terbatas" notice; no preview/download link emitted | public document renders its links |
| Unpublished draft `?id=5191` (unrestricted file) | attachment 12 | 404 — `is_publish = 0`, not in the public scope | `?id=5189` → 200 |

Content checks: restricted responses are HTML error pages whose bodies contain no `%PDF` and no
attachment bytes; no HTTP 200 ever returns restricted content. The unrestricted public control
was byte-identical to the on-disk file (SHA-256 `7D162985…E9FC618` computed on both the server
file and the downloaded bytes). The restricted originals were left untouched — no copy, deletion,
redaction or derivative was created.

**AI and indexing boundary:** the indexer's public query excludes documents with restricted
annexes (`WHERE NOT EXISTS`) and refuses to attach a restricted filename (`lampiran_file` only
selects public markers). Document lookup used by the summary path
(`public_document`) also excludes restricted documents. The legacy rows were reconciled:
9 stale chunks deleted, 1,394 chunks remain, and the 3 `jdih_ai_documents` rows for 5181–5183
are marked `restricted` (no fabricated embeddings were generated). Ingestion of restricted PDFs
is prevented at the SQL boundary, not merely by skipping a filename.

**Administrator path unchanged:** the backend file routes (`/backend/peraturan/...`) remain
protected by backend RBAC; an anonymous request redirects to `/backend/site/login` (302), while
the authorized operator keeps full access. The public frontend exposes no bypass.

**Regression tests (synthetic fixtures, no production data):** `frontend/tests/document/DokumenFlowTest.php`
now includes a restricted fixture attachment (id 31) and verifies (16 tests / 60 assertions):
preview and download refuse it through both id-based and filename-based calls, the detail view
renders the restricted notice and no link to it, and the document's first public attachment
still serves. The same suite covers catalog filters and pagination.

## Isolated Codeception suite (2026-12-19)

Run with `testing/run-tests.ps1` against the Docker-internal test network and a throwaway
PostgreSQL (`jdih-isolated-tests-postgres-1`), never the deployment database.
`php -d output_buffering=4096` is required because the CLI SAPI otherwise has no output buffer
and Yii can no longer configure the session after the first rendered view.

Result: **105 tests, 397 assertions, 0 failures, 0 errors, 10 skipped**, exit code 0.

| Suite | Result |
|---|---|
| `common/tests/unit` | PASS (42 tests) |
| `frontend/tests/document` | PASS (17 tests, incl. legacy 301 redirects) |
| `frontend/tests/functional` | PASS (19 tests: metadata, legacy redirects, login, home, contact) |
| `frontend/tests/unit` | PASS (8 tests) |
| `backend/tests/functional` | PASS (2 tests: admin login, wrong password) |
| `backend/tests/unit` | PASS (10 tests) |
| `tests/unit` | PASS (7 tests) |

The 10 skipped tests are `PeraturanWorkflowTest` cases that require the local
`DATABASE/ildis_v4.sql` dump, which is intentionally excluded from the isolated context.

## Isolated Codeception suite (2026-12-27, final release pass)

Run with `testing/run-tests.ps1` against the Docker-internal test network and the throwaway
PostgreSQL (`jdih-isolated-tests-postgres-1`), never the deployment database.

Result: **127 tests, 571 assertions, 0 failures, 0 errors, exit code 0.**

| Suite | Result |
|---|---|
| `common/tests/unit` | PASS (48 tests, incl. 6 new `ErrorPageStatusTest` cases) |
| `frontend/tests/document` | PASS (17 tests, incl. legacy 301 redirects) |
| `frontend/tests/functional` | PASS (24 tests: metadata, legacy redirects, login, home, contact) |
| `frontend/tests/unit` | PASS (8 tests) |
| `backend/tests/functional` | PASS (2 tests: admin login, wrong password) |
| `backend/tests/unit` | PASS (10 tests) |
| `tests/unit` | PASS (18 tests, incl. `SecurityAndCrudRegressionTest` and `RbacAuthorizationMatrixTest`) |

The new `common/tests/unit/views/ErrorPageStatusTest.php` was checked for teeth: pointed at the
pre-fix `backend/views/site/error.php` it fails 3 of 6 cases (the 410, 403 and 404 wording
assertions), and passes 6 of 6 against the fixed view.

## Defects fixed in the 2026-12-27 pass

| # | Defect | How it was found | Fix | Regression |
|---|---|---|---|---|
| D1 | `backend/views/site/error.php` hardcoded "404 Oops! Page not found" for every status, so a 410/403/500 read as a 404 | Route acceptance: `410 Gone` rendered as "not found" | View reports the real `$exception->statusCode` and an Indonesian heading per status | `ErrorPageStatusTest` (3 wording cases) |
| D2 | `Html::encode(Yii::$app->homeUrl)` raised "Array to string conversion" because `backend/config/main.php` sets `homeUrl` to `['site/index']`; every 403/410 became a second error | Codeception `LoginCest`, then reproduced live | The view resolves the array through the URL manager and falls back to a literal path | `ErrorPageStatusTest::testErrorPageNeverRaisesOnArrayHomeUrl` |
| D3 | `frontend/views/site/error.php` used the same hardcoded-404 wording/styling | Live 404 probe | Renders the real status and a generic message when none is supplied | `ErrorPageStatusTest::testFrontendErrorViewReportsRealStatus` |
| D4 | The fixed Tanya AI launcher covered footer text at 390x844 and 360x800 on short pages (the error page) | `viewport-sweep.mjs` check `float-hides-nothing` | Launcher is raised above the footer via `--jdih-ai-float-lift` (never hidden, it is the only public Tanya AI entry point), plus a ResizeObserver so late layout shifts do not leave a stale offset | `viewport-sweep.mjs` (30/30) |
| D5 | The isolated acceptance stack never bound `/images` and `/uploads/berita`, so asset requests 404'd there and produced false console errors | `docker inspect ildis-prod-app` vs `testing/acceptance/compose.yaml` | The same binds production uses added to the acceptance compose | `viewport-sweep.mjs` on 18082 (30/30) |
| D6 | The viewport sweep always targeted `/dokumen/view?id=5181`, which correctly 404s on public routes, so the detail page could never render | Sweep output `detail http :: status=404` at every viewport | Detail path is now `JDIH_SWEEP_DETAIL` (default unchanged `5181`) | Sweep passes with a synthetic published document |
| D7 | 938 documents were marked `failed/OllamaError` although the extraction itself was never attempted — an Ollama availability artefact | Read-only DB reconciliation + `jdih_ai_documents` evidence | Embedding is a separate fallible stage; `_record_error()` no longer overwrites `restricted`/`ready`/`metadata_only` | `testing/acceptance/test_ingest_status.py` (6 tests; 4 fail against pre-fix code) |

## Frontend responsive sweep (isolated stack, 2026-12-27)

`node testing/e2e/viewport-sweep.mjs http://localhost:18082 <out>` with one synthetic document
published in the throwaway acceptance database:

**30/30 pass on every check**, across 1920x1080, 1440x900, 1280x720, 768x1024, 390x844,
360x800 (`http`, `splash-dismissed`, `interaction-unblocked`, `no-horizontal-overflow`,
`canonical-at-most-one`, `single-h1`, `float-hides-nothing`, `no-console-errors`, `tap-targets`).

`node testing/e2e/contrast-check.mjs http://localhost:18082`: 201 text nodes sampled,
**0 below WCAG AA**.

`node testing/e2e/splash-states.mjs`: ALL PASS (dismissal, no return after reload, reduced motion
437ms, storage denied, no-JS content rendered and no blocking overlay).

## Dependency security upgrade (2026-12-27)

`composer audit --locked` on the release lock reported **30 advisories across 8 packages**,
11 of them on `yiisoft/yii2` 2.0.55 — including a **high** advisory for a route-alias bypass of
`AccessControl`/`VerbFilter` positive-list filters, which is the exact mechanism this project
uses for authorization.

| Package | Before | After | Result |
|---|---|---|---|
| `yiisoft/yii2` | 2.0.55 (11 advisories) | 2.0.56 | clean |
| `setasign/fpdi` | v2.6.8 (2 DoS) | v2.6.12 | clean |
| `symfony/mailer` | v8.1.1 (4) | v8.1.15 | clean |
| `symfony/mime` | v8.1.0 (6) | v8.2.2 | clean |
| `symfony/yaml` | v8.1.1 (2) | v8.1.15 | clean |
| `symfony/browser-kit` | v8.1.1 (2) | v8.2.2 | clean |
| `symfony/dom-crawler` | v8.1.1 (1) | v8.2.2 | clean |
| `yiisoft/yii2-gii` | 2.0.8 (2) | 2.0.8 (unchanged) | dev-only, excluded by `--no-dev` |

After: **2 advisories on 1 package**, both on the dev-only gii package which the production
image does not install. `composer.json` was not changed; every upgrade fits the existing
constraints (`~2.0.54`, `^2.1`, etc.).

The full isolated Codeception suite was run against the **upgraded** dependency tree:
**OK (127 tests, 571 assertions)**. The run's context vendor reported `BaseYii::getVersion()`
= `2.0.56`, confirming the new tree was the one under test.

Full finding detail, severity reasoning and reachability analysis: `docs/SECURITY_FINDINGS.md`.

## Native LXC drills (2026-12-27, isolated Debian containers)

### Existing-installation update drill

`testing/acceptance/lxc-update-drill.sh` run against a staged repo in a throwaway
`debian:12` container (no LAMP stack; host tools stubbed, the scripts unmodified and run for
real):

**33 pass / 0 fail** — refused without `--yes`, refused with no `.env`, backed up the vhost
and wrote the manifest, preserved `.env` byte-for-byte (sha256 match) and the database,
wrote the new vhost with the hostname and internal-directory denies, then restored the
pre-update vhost with `rollback.sh`, leaving `.env` and the database untouched.

Note: the drill defaults `REPO_DIR=/opt/repo`; pass `-e REPO_DIR=...` or stage a minimal
repo (only `scripts/lxc` + the drill) so the container does not copy the multi-hundred-MB
test context.

### Recovery / rollback drill

New `testing/acceptance/lxc-recovery-drill.sh` run in a `postgres:16-alpine` container
against the throwaway acceptance database (5434), creating its own isolated source and
scratch databases and dropping them afterwards:

**16 pass / 0 fail** — `pg_dump -Fc` of a seeded database, checksum verification, restore
into an empty isolated scratch database with matching table count, row count and content,
scratch database removed, source database untouched, a truncated dump refused by
`pg_restore --exit-on-error`, a missing dump detected, and a wrong checksum rejected.

Verified afterwards that only `jdih_acceptance`, `postgres`, `template0`, `template1` remain
on that server — the drill left no stray databases. This mirrors `finalize.sh`'s own
`backup_database` / `restore_drill` code paths (`pg_dump -Fc`, scratch database, table count
comparison, scratch always dropped); `finalize.sh` itself needs root and a full systemd host
and is not run in a container.

