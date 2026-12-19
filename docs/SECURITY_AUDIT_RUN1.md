# ildis_prod — security audit run-1 report (profile: quick)

**Scope:** static source review of `ai-service/app`, `frontend/controllers`,
`backend/controllers`, `common/components`, `bridge`, `docker-compose*.yml`.
**Source ref:** master @ `35352e1` plus the IR-fix commit landed during the
broader engineering programme.
**Run status:** partial. This is a source-and-local-only pass, not a full
six-phase Cloudflare security-audit. Read `Coverage and limitations` first.

## Coverage and limitations (READ FIRST)

- **Validator BLOCKED.** The skill's `validate-coverage-ledger.cjs` and
  `validate-findings.cjs` throw `SafeInputError('OS no-follow and nonblocking
  input protection is unavailable')` on Windows (Node on win32 does not expose
  `fs.constants.O_NOFOLLOW`). A python structural substitute
  (`validate_json_shape.py`) checks required fields, sorted/unique coverage ids,
  and canonical-ref consistency; it is **not** a substitute for the official
  validators. **No `PASS: N units valid` line can be produced on this host.**
- **Dynamic validation BLOCKED.** The host (Windows PowerShell 5.1) does not
  satisfy the skill's ten sandbox controls: no empty allowlisted environment, no
  external-network isolation for target-controlled processes, no read-only
  target/toolchain mounts, no scratch-only write policy, no explicit CPU/memory/
  process/file-size/disk/wall-clock caps. Per skill policy, dynamic probes are
  recorded as `needs_validation` rather than executed.
- **Coverage is partial.** `coverage-ledger.json` seeds 30 `planned` units.
  They were **not** run through the formal Phase-2 hunter-assignment flow; the
  findings below come from reconnaissance subagents plus direct source review.
  Do not read this report as "the rest of the 30 units are fine."
- **Browser automation unavailable.** No Playwright/Chromium/headless browser is
  installed on the host, so no dynamic UI probes were performed.

## Confirmed findings

| # | Fingerprint | Title | Overall severity |
|---|---|---|---|
| 1 | `ai-service-admin-endpoint-fail-open-when-token-empty` | AI-service `/ocr` and `/index/rebuild` accept unauthenticated callers when `JDIH_AI_ADMIN_TOKEN` is unset | medium |
| 2 | `frontend-sitemap-lists-unpublished-document-ids` | Sitemap enumerates unpublished document ids (publish filter missing) | low |
| 3 | `frontend-member-password-change-no-current-password-or-session-invalidation` | Member password change skips current-password check and auth-key rotation | medium |

Full details (trace, evidence, execution, remediation) are in `findings.json`.

### Finding 1 — ai-service admin fail-open

- `_require_admin` returns 403 only when `settings.admin_token` is truthy AND
  the header mismatches (`ai-service/app/main.py:177`).
- `admin_token` defaults to empty (`ai-service/app/config.py:35`).
- `docker-compose.prod.yml:24` substitutes empty when the deploy-time env var is
  unset — the same default.
- Smallest fix: invert the guard to fail closed.

### Finding 2 — Sitemap publish filter

- `SitemapController.php:41` filters on `sembunyikan_di_opac` only.
- `DokumenController.php:326` (`findModel`) enforces `is_publish = 1`.
- Unpublished ids therefore appear in `/sitemap.xml` even though detail routes
  404 them. Smallest fix: add `is_publish = 1` to the sitemap query.

### Finding 3 — Member password change

- `ProfileController.php:92-100` loads, hashes, and saves without ever checking
  the current password and without rotating the auth key.
- Smallest fix: require `validatePassword($current)` and call
  `Yii::$app->user->getIdentity()->rotateAuthKey()` after save.

## Remediation verification (this session)

All three confirmed findings are remediated in the working tree and verified
against the live `ildis-prod` stack:

| # | Fix | Live verification | Result |
|---|---|---|---|
| 1 | `ai-service/app/main.py` `_require_admin` inverted to fail closed | POST `/api/ai/ocr` and `/index/rebuild` with no token, from inside the container | both **403 `forbidden`**; `JDIH_AI_ADMIN_TOKEN` confirmed `set` in prod (boolean check only, value not read) |
| 2 | `frontend/controllers/SitemapController.php` adds `is_publish = 1` + OPAC-hidden filter | `/sitemap.xml` full ID set (1251 distinct) intersected with the `document` table | **0 unpublished leaked**, 1251 published_ok |
| 3 | `frontend/controllers/ProfileController.php` current-password recheck + auth-key rotation | `scripts/security/verify_password_change.php` drives the real controller against a synthetic row | **8/8 PASS** (A, D, A2 x2, B, B2, B3, C) |

### Finding 3 — remediation defect caught during verification

The first cut of the Finding 3 fix was **itself broken**. It validated the
current password against `$model->password_hash` on line 102, but that
attribute is the *binding target* for the submitted new plaintext — so
`$model->load(post())` on line 96 overwrote it **before** the check ran. The
effect was that `validatePassword($current, $model->password_hash)` compared
the current password against attacker-controlled plaintext (never a valid
bcrypt string), throwing `InvalidArgumentException: Hash is invalid.` on every
attempt. The password change could never succeed, and the security check was
checking the wrong value.

Fix: snapshot the stored hash into `$currentHash` **before** `load()` runs, and
validate against that snapshot. Verified by the 8/8 PASS run above, which now
confirms the correct password proceeds to save + auth-key rotation while a
wrong / missing current password is rejected with hash and auth_key untouched.

## Needs validation

| Fingerprint | Missing fact | Owner-observed check |
|---|---|---|
| `ai-service-admin-token-live-value-unknown` | Whether the running prod container has `JDIH_AI_ADMIN_TOKEN` set (source shows empty default) | `docker exec ildis-prod-ai-service sh -lc 'test -n "$JDIH_AI_ADMIN_TOKEN" && echo set \|\| echo empty'` — boolean only, do not print the value |
| `reverse-proxy-tls-termination-unobserved` | Whether the production host runs TLS termination in front of the published 8090/8011 ports | `docker ps` + reverse-proxy config listing on the production host |

Resolved this session: `ai-service-admin-token-live-value-unknown` is now
`set` (verified boolean-only, no value printed), and the fail-closed guard
makes the empty-token case safe regardless. `reverse-proxy-tls-termination-
unobserved` remains **needs_validation** — it depends on host-level proxy
config outside this container stack. Observed published ports: app `8090`
and `18080`, postgres `5433`, ai-service `127.0.0.1:18010`; TLS termination
would sit in front of these and is not visible from inside the stack.

## Related engineering change in this session

Outside the audit, the IR retrieval defect surfaced by reconnaissance was fixed
and committed:

- `ai-service/app/retrieval.py` — the query number is parsed down to its leading
  integer so PDF-bearing native copies whose DB stores a bare number (`741`,
  `48`) now outrank their metadata-only SIRIDUM twins. Year-mismatched
  same-number rows are injected at near-zero strength instead of the generic
  `0.025` fallback.
- Held-out IR evaluation (`scripts/ai/ir_eval_heldout.py`, raw evidence in
  `docs/ir_eval_heldout_raw.json`) reports held-out recall@5 1.0, MRR 0.79,
  nDCG@10 0.83, abstention 3/3 on 8 answerable + 3 unanswerable probes. These are
  **not** production-security metrics.

## Recommendations (priority order)

1. **Ship the Finding 1 fix.** One line in `ai-service/app/main.py`. Also set a
   strong `JDIH_AI_ADMIN_TOKEN` in the prod environment — the code fix does not
   remove the need for a real token.
2. **Ship the Finding 3 fix** (current-password re-check + auth-key rotation).
3. **Ship the Finding 2 fix** (sitemap publish filter).
4. **Re-run the audit on a host that can execute the official validators** (Linux
   or macOS) to lift the `BLOCKED` status and to walk the remaining 27 ledger
   units.
5. **Resolve the two `needs_validation` records** with the owner-observed checks
   in the table above.
