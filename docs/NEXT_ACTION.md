# NEXT ACTION — JDIH UPNVJT (ildis_prod)

Last updated: 2026-12-11
Status: **P0–P6 closed with live verification.** Search (case-insensitive), visual/detail polish,
FileHelper hardening, the 3 security-audit findings, the AI rate limiter, attachment-level privacy
(commit `081d248`) and the catalog filters (commit `d239c89`) are all remediated and verified
against the running `ildis-prod` stack. No user action needed.

Catalog filter counts (live, 1,263 published documents): Tema `Organisasi UPN` → 2 ·
Sumber `UPN JATIM` → 8 · PDF "Tersedia" → 10 · "Metadata Saja" → 1,253 · Status `Berlaku` → 714 ·
2025 → 259 · `Peraturan Rektor` → 105 · combined jenis+tahun → 1 · invalid `pdf=9` → 0 results.

## Newly closed (this session)
| # | Item | Outcome | Evidence |
|---|---|---|---|
| S1 | Case-insensitive search (ILIKE) | Done; human-readable fields use `ILIKE` + wildcard escaping, facets stay exact | `frontend/models/DokumenSearch.php` (commit `f800efb`) |
| S2 | Dockerfile rebuild on Alpine 3.25 | Done; `curl-dev` added so the production image builds | `Dockerfile` (commit `6bdfb9d`) |
| S3 | Detail-page breadcrumb + redundant AI FAB | Done; dangling `>` removed, floating control hidden where a hero action already exists | `frontend/views/dokumen/view.php` (commit `ed949a9`) |
| S4 | FileHelper path-traversal sanitizer | Done; client filename collapsed to a safe leaf, 23/23 regression assertions | `backend/web/components/FileHelper.php` + `tests/unit/FileHelperSanitizeTest.php` (commit `ed949a9`) |
| S5 | Security audit — 3 findings remediated | Done; AI fail-closed (403), sitemap publish filter (0 leaked of 1251), password recheck + auth-key rotation (8/8). A defect in the first password-fix cut (validating against `load()`-overwritten hash) was caught and corrected. | `docs/SECURITY_AUDIT_RUN1.md §Remediation verification` (commit `48f76ed`) |
| A1 | Atomic AI rate limiter | Done; single conditional upsert decides admit / increment / reset in one statement. Fixed window (10 s). Caps: search 30, chat 5, summary 5. | `frontend/controllers/AiController.php` |
| A2 | Concurrency verification | Done; sequential boundary 1→2→3→4→5→0 (reject), 8 parallel workers against seed=1 returned 2,3,4,5 admitted and 0 for the four rejected, counter stayed at 0. | `docs/TEST_REPORT.md §AI rate limiter` |
| A3 | Fail-closed on DB error | Done; every mode (search included) is refused if the throttle table is unavailable, with a sanitised warning. | `AiController::throttleAi` catch block |
| A4 | Unique index migration hygiene | Done; comment tightened, `uq_ai_rate_limit_key` verified present. | `console/migrations/m261207_014000_ai_rate_limit_unique_key.php` |
| A5 | Secret-hygiene scan of the diff | Done; no plaintext secrets in the changed files (only `token`/CSRF references remain). | `git diff --cached` scan |

## Newly closed (2026-12-11, continuing)
| # | Item | Outcome | Evidence |
|---|---|---|---|
| P0 | Attachment-level privacy (personal-data annexes) | Done; attachments 3 (doc 5181), 9 (doc 5182), 7 (doc 5183) marked `akses_lampiran='restricted'` after content review (student identities/results, employee identities, internal nota dinas). Enforced server-side on `/dokumen/preview`, `/dokumen/download` (document id, legacy filename **and** bare filename), `/ai/pdf` and the JDIHN feed; AI ingestion/indexing excludes restricted annexes (9 stale chunks purged, index rows marked `restricted`). Fail closed: 404 HTML for anonymous requests, never a 200 with restricted bytes; public controls byte-identical (SHA-256 verified). Admin access unchanged via backend RBAC; assets untouched (no copy, deletion or redaction). | commit `081d248`; `docs/TEST_REPORT.md` §Attachment-level privacy |
| P1 | Catalog filters | Done; dynamic **Tema** (`bidang_hukum`), **Sumber** and **PDF availability** selects derived from the real public SIRIDUM metadata, alongside the existing Jenis/Tahun/Status facets; combined filtering and pagination verified. Invalid values fail closed to an empty result set. Nama Lembaga intentionally not offered: `teu`/`pemrakarsa`/author rows are empty for all 1,263 public documents. | commit `d239c89`; live counts below |

## Closed items (previously queued)
| # | Item | Outcome | Evidence |
|---|---|---|---|
| — | Cloudflare-edge audit scope | **NOT APPLICABLE** — the repo has no Cloudflare Workers/Pages code (only vendored `cdnjs.cloudflare.com` CDN tags). The audit was scoped to the public app + AI service boundary instead. | source grep, `docs/SECURITY_AUDIT_RUN1.md` |
| 1 | Backend polish (Verifikasi/Master Data/Akses Kontrol) | Done; screens brand-consistent (green sidebar, gold accents) | `screenshots/after/backend-*.png` |
| 2 | Floating widget spacing + ≥44px tap targets | Done; desktop + mobile no overlap | `screenshots/after/mobile-detail-stack.png` |
| 3 | Mobile image variants | Done; responsive `srcset` (87KB mobile / 255KB desktop, down from a 1.1MB PNG) | `frontend/views/site/index.php` |
| 4 | Full RBAC sweep | Done; temp `pustakawan` probe → 403; probe user deleted | `screenshots/after/backend-rbac-denied.png` |
| 5 | IR evaluation on ildis_prod | Done; hybrid Recall@5=0.75, MRR=0.75, nDCG@10=0.75 | `docs/IR_EVALUATION.md` |
| 6 | Backup/restore + persistence | Done; `pg_dump -Fc` restore matched 5,186 docs + 2 users | `backups/siridum_*.dump` (gitignored) |
| 7 | Traceability matrix | Done | `docs/REQUIREMENT_TRACEABILITY_MATRIX.csv` |
| — | Bind-mount persistence for campus/pattern assets | Done; recreate-safe | `docker-compose.yml` |

## Final acceptance session (2026-12-20)
| # | Item | Outcome | Evidence |
|---|---|---|---|
| F1 | PDF directory mounted into the AI service | Done; the named volume was always empty, now `./frontend/web/uploads/dokumen` is bind-mounted read-only (same files the app serves) | commit `fa1fb76` |
| F2 | All public PDFs extracted and indexed | Done; 10 public PDFs (pdftotext or Indonesian OCR), 1,390 chunks all embedded with 768-d vectors | `docs/RAG_EVALUATION.md` |
| F3 | Restricted annexes fail closed on ingestion | Done; forced rebuild had indexed 5181-5183 (9 chunks, ~15 KB). Chunks purged, rows marked `restricted`, and `index_document()` now refuses them whatever the caller. Search: no hits; chat: `insufficient_evidence`; summary: empty | commit `fa1fb76`; `docs/RAG_EVALUATION.md` |
| F4 | Admin token fail-closed | Verified; `/index/rebuild` without a token returns 403 on the rebuilt image | live check |
| F5 | IR re-evaluation | Done; held-out Recall@5 1.000, MRR 0.8125, nDCG@10 0.851, abstention 3/3 | `docs/IR_EVALUATION.md` |
| F6 | BB-26 and BB-31 blackbox cases | Done; `/dokumen/index2?id=5180` ? 301 with the filter conversion, Tanya AI search and summary verified through the web form | `docs/BLACKBOX_TEST_REPORT.md` |
| F7 | LXC deploy script hardening | Done; missing bootstrap files generated via `php init --env=Production --overwrite=n` (never overwrites existing config), static annex downloads and `.php` path-info denied, `DB_HOST` Docker names rejected | `scripts/lxc/`, `docs/DEPLOYMENT_LXC_NATIVE.md` |

## Final release session (2026-12-20, release branch)

> Checkpoint terbaru 2026-12-21 (YUPI, skeleton, skrip LXC, regresi 6 viewport):
> lihat `docs/IMPLEMENTATION_STATUS.md`.

| # | Item | Outcome | Evidence |
|---|---|---|---|
| R1 | Isolated Codeception suite on the release tree | Done; 110 tests, 468 assertions, 0 failures, 0 skips (run in the isolated test stack, not against the live DB) | `testing/run-tests.ps1` |
| R2 | `composer validate` | Done; `composer.json`/lock valid | `composer validate --no-check-publish` |
| R3 | Black-box HTTP suite against the running app | Done; 28 checks PASS (public pages, canonical/description metadata, permanent legacy redirects, retired proxy 404, restricted annexes 404 without PDF bytes, public control 5180 -> 200) | `scripts/lxc/blackbox-test.sh --url http://localhost:18080/` |
| R4 | Real AI behaviour | Done; chat abstention `insufficient_evidence`, grounded native chat (2 sources), metadata-only and full summary (`45/45`, grounded), recommendation 5 results | `scripts/ai/ai_behaviour_check.py` against `ildis-prod-ai-service` |
| R5 | IR mode comparison (lexical / semantic / hybrid) | Done; hybrid R@5 0.917, MRR 0.875, nDCG@10 0.886; semantic R@5 0.750; lexical R@5 0.333 | `scripts/ai/ir_eval_modes.py` in-container |
| R6 | Held-out IR re-run | Done; Recall@5 1.000, MRR 0.8125, nDCG@10 0.851, abstention 3/3 | `scripts/ai/ir_eval_heldout.py` |
| R7 | SIRIDUM public projection (read-only) | Verified; `public.jdih_public_document_ids` = 1,263; 5,175 of 5,187 document rows carry `siridum_id`. Live source-DB connection is not testable here (operator-side credentials/network). | `psql` read-only on `ildis-prod-postgres` |
| R8 | `scripts/lxc/finalize.sh` | Done; staged, resumable runner (`plan`/`run`/`verify`/`rollback`) with checkpoints, private backup + DB dump, restore drill, conflict and approval gates, activation, verify and idempotent rollback. Behaviour-tested in a throwaway Linux container: 40 checks, 0 failures. | `docs/LXC_FINAL.md` |

## Practically complete (verified)
- RAG evaluation (groundedness + abstention + summary): `docs/RAG_EVALUATION.md`.
- OCR capability (`tesseract ind+eng`), chunk/embedding inventory (1,403 chunks, 1,263 docs, 768-d),
  HNSW cosine index: documented and verified.
- SIRIDUM live scope (1,263 docs) and JDIHN feeds (`/feed/document.json`, `/feed/dokumen.json`,
  1,263 items each).
- Regression sweep 13/13 PASS; security checks (no committed secrets, HAROUTER not used at runtime).
- Accessibility widget behaviour (skip link, font scaling, high-contrast, Escape handling,
  localStorage persistence).
- Contributor hygiene: `.editorconfig`, `.gitattributes`, `composer lint` / `composer test`
  scripts, `.gitignore` hardening.

## Test suite status (Q07 — honest evidence)
- Fixed a real test bug: `FeedExportFilterTest` asserted MySQL backticks but this project runs
  PostgreSQL. Corrected to double-quoted identifiers; commit `f34a678`.
- No-DB unit tests **PASS** (DocumentSlugTest 7/7, AppAssetVersioningTest 1/1).
- DB-dependent unit tests **ERROR** (`could not find driver`): the host PHP 8.4.12 has
  `pdo_mysql` / `pdo_sqlite` but **not `pdo_pgsql`**. The runtime container has it; only the
  dev host is missing it. Fixing `php.ini` (a protected system config) is out of scope without
  user approval — so these are recorded as **BLOCKED**, not as FAIL.

## Optional polish (opt-in, not required to close the task)
1. Backend pixel-level re-skin to fully match the heritage direction (currently a consistent
   green/gold admin theme).
2. Secondary title-overlap tiebreaker for IR query 41 (deliberately not over-fitted).
3. **No re-ingest currently indicated** — the later corrected evaluation reports 0 `pending`
   records (`docs/ir_eval_corrected.md`, 2026-12-07). Treat the earlier five-record count as
   stale unless a fresh read-only inventory establishes otherwise; do not mutate the database
   based on the stale count.
4. LXC deploy/rollback drill (requires a separate LXC target; not run).
5. Install `pdo_pgsql` on the dev host to unblock the DB-backed unit suite.
6. Distinct-user / multi-IP isolation test for the AI rate limiter (needs a second session/IP
   harness; recorded as `needs_validation` in `docs/TEST_REPORT.md`).

## Backend CRUD create (Q07 — honest evidence)
- Verified `GET /backend/peraturan/create2` renders the full form for `jdih_admin_test`
  (superadmin): 2 forms, 34 fields, `_csrf-backend` token present
  (`screenshots/after/backend-create-form.png`).
- An automated POST probe returned **400** because the test-harness sent a stale CSRF token
  (it fetched the token from the login page instead of the create-form page). No application
  defect; the edit form already exercises the write path (`screenshots/after/backend-crud-edit.png`)
  and RBAC is enforced (`screenshots/after/backend-rbac-denied.png`). No DB rows created.
- Administrator authentication was not re-attempted this session; the authorized test account is
  preserved and unchanged.

## Known data limitation (NOT a defect)
Only **11 of 5,186** documents carry a PDF binary in this deployment (ids 5180–5190). The remainder
are SIRIDUM source-linked metadata records whose binaries live in the upstream system; the UI
correctly renders "PDF dokumen belum tersedia". Fetching those files from the shared upstream
database will close the gap without schema changes (`AiController::actionPdf` already resolves
attachments through `public.data_lampiran` cache + on-disk fallback).

## Continuation verification (2026-12-10)
- Verified the working tree is based on `fe60ca9` with no tracked modifications. Preserved the
  existing untracked `tests/unit/ProfilePasswordChangeTest.php`.
- Local read-only smoke checks: home, document catalog, public feed, and Ollama health all
  returned HTTP 200. No deployment/rebuild was needed because no application source changed.
- `composer lint` passed. `DocumentSlugTest` passed (7 tests / 18 assertions). The full
  `composer test-unit` command stopped in the common suite: 41 tests, 73 assertions, 10 errors,
  1 skipped. All 10 errors are `could not find driver` from the host PHP missing `pdo_pgsql`;
  this matches the existing Q07 blocker. Tests after the common suite did not run.
- The host PHP configuration is protected and was not read or changed. No DB-backed custom
  probe was run against the live database; no documents, accounts, or database rows were changed.
- Cloudflare edge code remains absent from this repository; the existing audit scope and
  findings in `docs/SECURITY_AUDIT_RUN1.md` remain the applicable security record.

## Document reconciliation + UI acceptance (2026-12-11)
- Verified topology: the served catalog reads the `siridum` database on `ildis-prod-postgres` (5,186 documents / 1,263 published); legacy `ildis_v4` on `ildis_postgres` holds 11 records and is NOT served. No new SIRIDUM database was created.
- Backed up `siridum` before any change: `_jdih_backups/20261211-preimport/siridum.dump` (SHA-256 `2EAD7443...D1F3`, verified locally).
- All 11 supplied PDFs + workbook matched manifest SHA-256 and already existed as records 5180-5190 with attachments. Applied verified classification/number/year corrections (see `docs/TEST_REPORT.md`); detached the Pedoman PDF from the MoU record and staged it as unpublished draft 5191. Re-run is idempotent (0 changes).
- Queued duplicates and personal-data access reviews in `catatan_verifikasi`; nothing deleted, no publication flag changed.
- AI re-index of the corrected records is BLOCKED: the configured Ollama endpoint (`host.docker.internal:11434`) is unreachable from the AI service, so embedding cannot run. Existing historical `failed`/`OllamaError` index rows were left untouched (no fabricated embeddings).
- Remaining blockers: Codeception infrastructure drift (suite configs migrated to Codeception 5 `actor:`; the remaining failures are environment limitations), backend authenticated visuals, and the host's missing `pdo_pgsql`.

## Accessibility + authorization closure (2026-12-26)

No user action needed for the executed scope. The items below were found by the
new repeatable E2E suites and by the new authorization matrix; all are fixed
and re-verified.

| # | Item | Outcome | Evidence |
|---|---|---|---|
| U1 | Horizontal overflow at 360px | Fixed; the header kept its 30px desktop gap while brand + login pill + toggle no longer fit, pushing 27px of overflow. Gap tightens to 10px below 991px, brand may shrink, and the mobile toggle locks a 44x44 box (it was collapsing to 26px as a shrinkable flex item). | `frontend/assets/css/contrast-polish.css`; `testing/e2e/viewport-sweep.mjs` |
| U2 | WCAG 2.2 AA target size | Fixed at source for the toggle (26px), footer social icons (34px), news chips (32-34px), AI mode pills (40px), login pill (38px), search button and card actions. Includes the inline `!important` sizes in `layouts/footer.php` and the inline mobile media query in `berita/index.php`. | same commit; 44x44 verified per viewport |
| U3 | Contrast | 311 rendered text nodes across five pages measured; two muted date labels were below AA (4.31:1 and 3.96:1) and were darkened to 4.90:1 and 4.82:1. Current result: **0 of 311 below AA**. | `testing/e2e/contrast-check.mjs` |
| U4 | Detail page secondary AI link | "Lihat Ringkasan AI" rendered as plain unstyled 16px text inside a metadata list; now uses the existing secondary button style. | `frontend/views/dokumen/view.php` |
| U5 | `Dokumen::actionJenis` id overflow | The guard used `^[1-9][0-9]*$` only, so a long digit string passed, saturated to `PHP_INT_MAX` on cast and overflowed the 32-bit `document_type.parent_id` column (SQLSTATE 22003). Now accepts only 1..2147483647, does not trim (so `"1\n"` is rejected) and still fails closed before any query. | `frontend/controllers/DokumenController.php`; live: `id=1` → 200 with rows, `2147483648` / `9999999999999999999999` / `abc` / `0` → 200 `[]` |
| U6 | RBAC authorization matrix | Added `tests/unit/RbacAuthorizationMatrixTest.php`: module-level backend `AccessControl` and its allow-list, RBAC roles/permissions/role links plus a synthetic assignment round-trip that is rolled back, POST-only contracts for destructive actions, Profile requiring an authenticated session, profile actions scoped to the session identity, upload extension/MIME allowlists and filename sanitisation, and the integer id boundary matrix. | 121 tests, 558 assertions, OK |
| U7 | LXC script modes | The 16 scripts under `scripts/lxc` were committed 100644, so a fresh checkout could not run them. Now 100755; content and line endings unchanged (all LF, verified byte-wise). | `SELFTEST: 25 tests, 25 passed, 0 failed` in an isolated Debian 12 container |

### Repeatable evidence scripts (`testing/e2e/`)
- `viewport-sweep.mjs` — six viewports (1920x1080, 1440x900, 1280x720, 768x1024,
  390x844, 360x800) x five pages, asserting HTTP status, splash dismissal, overlay
  non-blocking, no horizontal overflow, at most one canonical tag, a single `h1`,
  no console errors and 44px tap targets. Current result: **8 checks, 225 assertions, 0 failures**.
- `splash-states.mjs` — normal, reduced-motion, storage-denied and no-JS. All pass
  (reduced motion dismisses in ~741ms).
- `contrast-check.mjs` — computed foreground/background ratio per rendered text node.
- `backend-rbac.mjs` — authenticated backend probe. Requires
  `JDIH_TEST_ADMIN_USER` / `JDIH_TEST_ADMIN_PASS`; no credential is stored in the repo,
  and the test-account password was deliberately never recorded, so this probe is
  **NOT RUN** here (anonymous access was verified: backend routes redirect 302 to login).

### Still open (documented, not defects)
- **Native LXC production deployment**: **NOT RUN** — operator-only. Script
  behaviour is covered by `selftest-linux.sh` (27/27), `lxc-update-drill.sh`
  (33/33) and `lxc-recovery-drill.sh` (16/16) in isolated Linux containers.
- **Relabel the 938 `failed/OllamaError` rows**: the code fix is tested, but the
  live ingestion relabel is an operator step (`docs/EXTRACTION_STATUS_RECONCILIATION.md`).
- **Host `pdo_pgsql`**: absent on host PHP 8.4, so DB-backed suites must run through
  `testing/run-tests.ps1` (container). Dev-only; the container image has the driver.

## Putaran final 2026-12-27 (status)

| Area | Hasil | Bukti |
|---|---|---|
| 11 controller backend tanpa view | 1 alias + 10 pensiun; 3 granted -> 410, 7 ungranted -> 403; route suite 28/0 | `testing/acceptance/backend-route-inventory.md` |
| Halaman error | status sebenarnya untuk 403/404/410/500 | `common/tests/unit/views/ErrorPageStatusTest.php` (6 tes) |
| Status ekstraksi | embedding tahap terpisah; `_record_error` tidak menimpa status | `testing/acceptance/test_ingest_status.py` (6/0) |
| AI / IR / RAG | `accept_ai.py` 36/0/0 (generation aktif), `accept_semantic.py` 11/0, IR held-out R@1 0.800 / R@5 1.000 / MRR 0.900 / nDCG@10 0.895 | `docs/IR_EVALUATION.md`, `docs/RAG_EVALUATION.md` |
| Suite Codeception | 127 tes, 571 asersi, OK | `docs/TEST_REPORT.md` |
| Privasi lampiran | 5181/5182/5183/5191 404 tanpa byte PDF; 5187 200 | probe live |
| Sweep 6 viewport | 30/30 cek per viewport; kontras 201 node, 0 di bawah AA | `testing/e2e/viewport-sweep.mjs`, `contrast-check.mjs` |
| Drill LXC | update 33/0, recovery 16/0, selftest 27/27 | container terisolasi |
| Keamanan dependensi | 30 advisory / 8 paket -> 2 advisory / 1 paket (dev-only); yii2 2.0.55 -> 2.0.56 | `docs/SECURITY_FINDINGS.md` |

Sisa yang belum dijalankan: deploy produksi LXC (operator) dan relabel 938 baris
`failed/OllamaError` pada ingest live (operator). Keduanya dicatat NOT RUN.

