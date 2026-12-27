# SECURITY FINDINGS — final release pass (2026-12-27)

Scope: the release worktree (`integration-2026-12-26`) and the live dev
deployment on `http://127.0.0.1:18080`. This file records what this pass
actually tested, what it found, and what it did not test. It complements
`docs/SECURITY_AUDIT_RUN1.md` (an earlier source-review pass) and does not
replace it.

Severity scale: **critical** = unauthenticated remote code execution or full
data disclosure; **high** = privilege escalation, auth bypass, or disclosure
of restricted personal data; **medium** = limited disclosure, DoS, or a defect
that needs a second bug to become serious; **low** = hardening.

Nothing in this file was produced from a real user's credentials or personal
data. All probes used synthetic accounts (`accept_padmin`, `accept_pustakawan`,
`accept_norole`) on the isolated acceptance stack, or anonymous requests
against the public site. No password, token, or secret value appears here.

---

## 1. Summary

| # | Finding | Severity | Status |
|---|---|---|---|
| S1 | 11 Yii2 advisories on `yiisoft/yii2` 2.0.55, incl. a high-severity `AccessControl`/`VerbFilter` positive-list bypass via route alias | **high** | **FIXED** (2.0.56) |
| S2 | Session fixation: `Session::regenerateID()` is a no-op when the session is not active, so a pre-login session ID survived login | **medium** | **FIXED** (2.0.56) |
| S3 | `setasign/fpdi` 2.6.8 had two DoS advisories reachable through the PDF import path | **medium** | **FIXED** (2.6.12) |
| S4 | `symfony/{mailer,mime,yaml}` advisories: header injection, MIME quadratic time, YAML parser DoS | **medium** (no attacker-reachable path found) | **FIXED** (upgraded) |
| S5 | `yiisoft/yii2-gii` 2.0.8 advisories (CVE-2020-36655 command injection, CVE-2022-34297 XSS) | **low** | **NOT APPLICABLE in production** (dev-only, excluded by `--no-dev`) |
| S6 | Backend error page hardcoded "404" for every status, and `homeUrl` as an array raised a second error on every 403/410 | **low** (information quality, not disclosure) | **FIXED** |
| S7 | Abandoned packages still in the dependency tree (`2amigos/yii2-chartjs-widget`, `himiklab/yii2-recaptcha-widget`, `piwik/device-detector`) | **low** | **OPEN**, documented |
| S8 | Composer binary on the dev host is outdated and reports its own security warning | **low** | **OPEN**, operator action |

Verified-good areas are listed in section 4. Everything not listed there was
either not exercised or not applicable; see section 5.

---

## 2. Findings in detail

### S1 — Yii2 2.0.55: 11 advisories including an access-control bypass (HIGH, FIXED)

Evidence: `composer audit --locked` on the pre-fix lock reported
**30 advisories affecting 8 packages**, of which 11 were `yiisoft/yii2` at
`2.0.55`. The most serious for this application:

| Advisory | Title | Affected |
|---|---|---|
| `PKSA-sfx9-ky39-8gjr` (high) | Route alias bypasses `AccessControl`/`VerbFilter` positive-list filters in `createAction()` / `createControllerByID()` | <= 2.0.55 |
| `PKSA-g7qk-4w65-9474` (high, CVE-2026-63331) | Remote Code Execution via crafted Behavior | <= 2.0.55 |
| `PKSA-nx9m-wsbm-75kp` (high) | Unsafe unserialization | <= 2.0.55 |
| `PKSA-44bw-kvrr-8shx` (high) | Unbounded multipart field-name nesting → memory-exhaustion DoS | >= 2.0.10, <= 2.0.55 |
| `PKSA-w57v-ncth-bz6f` (medium) | Session ID not regenerated on login | <= 2.0.55 |
| `PKSA-5snn-ghzn-54j9` (low) | CSRF bypass via `X-Http-Method-Override` downgrade | <= 2.0.55 |
| plus 5 further medium/low XSS and CSRF items | | <= 2.0.55 |

Why the first one matters here specifically: this release implements
authorization as positive-list `AccessControl` rules on controllers and
`VerbFilter` method lists. A framework bypass of exactly those two filters is
therefore directly on the security boundary this project relies on. That is
the reason it is rated high rather than "a dependency nag".

Mitigation applied: `yiisoft/yii2` **2.0.55 → 2.0.56**. The constraint in
`composer.json` was already `~2.0.54`, so no manifest change was required —
only `composer.lock`. The transitive bumps that came with it
(`ezyang/htmlpurifier` 4.19.0→4.19.1, `bower-asset/inputmask` 5.0.9→5.0.10)
are patch releases.

Verification: `composer audit --locked` after the upgrade reports **no
advisories for `yiisoft/yii2`**. The full isolated Codeception suite was run
against the upgraded dependency tree (see `docs/TEST_REPORT.md`).

Impact if unfixed: an authenticated backend user could reach an action that a
positive-list filter was meant to deny, depending on how the route is spelled.

### S2 — Session fixation (MEDIUM, FIXED)

Evidence: in 2.0.55, `yii\web\Session::regenerateID()` begins with
`if ($this->getIsActive())`, so calling it on a not-yet-started session is
silently a no-op. `yii\web\User::switchIdentity()` called it without opening
the session first, so the pre-login session ID could survive the login.

2.0.56 adds, immediately before the call:

```php
// the session must be active, otherwise `regenerateID()` has no effect and the pre-login session ID is kept
$session->open();
$session->regenerateID(true);
```

Mitigation applied: included in the 2.0.56 upgrade (S1). No application change
was needed.

Impact if unfixed: an attacker who can plant a session ID in a victim's
browser before login could continue using that ID after the victim
authenticates.

### S3 — `setasign/fpdi` 2.6.8 DoS (MEDIUM, FIXED)

Evidence: `composer audit` reported two advisories against `<= 2.6.10`:
memory exhaustion in the decompression path (`PKSA-1fxj-39k4-szvc`) and an
endless loop (`PKSA-f9nt-2wxy-64rf`). FPDI is a runtime dependency of
`mpdf/mpdf` (`^2.1`), which is used by the backend PDF generation path.

Mitigation applied: `setasign/fpdi` **2.6.8 → 2.6.12**, which is inside the
`^2.1` constraint mpdf declares. Verified by `composer audit` (no advisories
for the package).

Residual: the advisories describe attacker-supplied PDFs. The public site does
not accept PDF uploads from anonymous users, so the practical exposure was
already limited to authenticated backend uploads.

### S4 — Symfony mailer/mime/yaml advisories (MEDIUM, FIXED)

Evidence: 12 advisories across `symfony/mailer` (4), `symfony/mime` (6) and
`symfony/yaml` (2) at the 8.1.x versions in the lock. The MIME ones include
header injection, quadratic-time header parsing and memory exhaustion on
invalid UTF-8.

Reachability in this application: the mailer is wired for password-reset mail,
which is disabled in production (`publicRegistrationIsNotExposed` is an
enforced test), and `symfony/yaml` is only used by the dev toolchain, not by
request handling. No attacker-reachable path was found. They are still real
dependency defects, so they were fixed rather than argued away.

Mitigation applied: `symfony/mailer` 8.1.1→8.1.15, `symfony/mime` 8.1.0→8.2.2,
`symfony/yaml` 8.1.1→8.1.15 (plus the browser-kit/dom-crawler dev packages).
Verified by `composer audit` (no advisories for these packages) and by the full
Codeception run.

### S5 — `yiisoft/yii2-gii` advisories (LOW, NOT APPLICABLE in production)

Evidence: CVE-2020-36655 (command injection) and CVE-2022-34297 (XSS), both
fixed in 2.2.2+; the lock pins 2.0.8 because `composer.json` declares
`~2.0.0`.

Why not applicable in production: gii is a **require-dev** package and the
production image installs with `composer install --no-dev`
(`Dockerfile` line 9), so the package is not present in the deployed image.
It is also only enabled in the `environments/dev/*` templates, not in any
production config file. `grep` for gii outside `environments/dev` finds only
documentation and the lock file.

Residual risk: a developer running the dev template locally gets an
exposed gii. It is not a production finding. Recommended follow-up (not done
here, to avoid an unrelated manifest change late in the release): widen the
constraint to `^2.2` and regenerate the lock in a dedicated change.

### S6 — Backend error page reported the wrong status (LOW, FIXED)

Evidence and fix are recorded in `docs/TEST_REPORT.md` (D1-D3) and
`testing/acceptance/backend-route-inventory.md`. Two defects: every status
rendered "404 Oops! Page not found", and `Html::encode(Yii::$app->homeUrl)`
raised "Array to string conversion" because `backend/config/main.php` sets
`homeUrl` to `['site/index']`, turning each 403/410 into a second error page.

Security relevance is low — it disclosed nothing an attacker did not already
know from the HTTP status line — but an error page that mislabels 403 as 404
actively misleads an operator diagnosing an authorization problem.

### S7 — Abandoned packages (LOW, OPEN)

Evidence: `composer install` warns that `2amigos/yii2-chartjs-widget`,
`himiklab/yii2-recaptcha-widget` and `piwik/device-detector` are abandoned.

Impact: no known advisory today, but they receive no security fixes.
`piwik/device-detector` in particular parses the `User-Agent` header.

Recommended follow-up: replace `piwik/device-detector` with
`matomo/device-detector` (its direct successor) and review whether the two
widget packages are still used. Not changed in this pass because it is a
behavioural dependency swap, not a lockfile patch, and this release is a
stabilisation release.

### S8 — Outdated Composer on the dev host (LOW, OPEN)

Evidence: `composer audit` printed "You are using an outdated version of
Composer, which is missing security fixes."

Impact: the build tool itself, not the application. It does not affect the
production image, which uses the official `composer:2` image.

Recommended follow-up: `composer self-update` on the developer workstation.

---

## 3. Dependency result

| | Before | After |
|---|---|---|
| Advisories | **30** | **2** |
| Affected packages | **8** | **1** (`yiisoft/yii2-gii`, dev-only) |
| `yiisoft/yii2` | 2.0.55 (11 advisories) | 2.0.56 (clean) |

Remaining 2 advisories are the dev-only gii package described in S5.

---

## 4. Controls verified as working (not findings)

These were exercised this pass and behaved correctly. They are listed so the
report is not read as "only problems were looked at".

| Control | How it was checked | Result |
|---|---|---|
| Object-level authorization (IDOR) | `/dokumen/view` with `5187abc`, `-1`, `0`, `id[]=1`, `99999999`, URL-encoded SQL metacharacters | all 404, no 500, no data |
| Restricted attachment enforcement | preview/download for 5181/5182/5183 | 404 with no `%PDF` bytes, on both routes |
| Draft exclusion | 5191 preview/download/sitemap/feed/search | absent everywhere |
| Authorized public control | 5187 preview/download | 200 `application/pdf` |
| AI `has_file` honesty | `/api/ai/search` result flags | true only for the document actually served |
| AI scope enforcement | `/api/ai/summary` for 5181, unknown id | 404 both |
| AI admin endpoints | `/api/ai/index/rebuild`, `/api/ai/ocr` without and with a bad token | 403 |
| No public AI service path | `/ai-service/` | 404 (the service is internal on 8010) |
| CSRF on admin mutations | anonymous `POST /backend/peraturan/create` | 302 to login, no write |
| Path traversal | `/.env` and encoded variants | 403 |
| SQL injection | encoded payloads in `id` | 404, no error text |
| Error pages leak nothing | 404 body inspected for `Yii Framework`, `Stack trace`, `#0 ` | none found |
| Server banner | response headers | `Server: nginx` only, no `X-Powered-By`, no PHP version |
| Security headers | response headers | `X-Frame-Options`, `X-Content-Type-Options`, `X-XSS-Protection`, `Referrer-Policy`, `Permissions-Policy`, CSP present |
| Sitemap publish filter | `/sitemap.xml` for 5181/5182/5183/5191 | unpublished and restricted ids absent |
| Feed attachment leak | `/feed/document.json` for 5181 | `urlDownload` is `-`, no restricted filename |
| AI rate limiting | repeated `/api/ai/search` | throttled as designed (see `TEST_REPORT.md`) |
| Session invalidation on password change | `ProfileController` + `ChangePassword` | auth key rotated, other sessions invalidated |
| RBAC matrix | isolated stack, three synthetic roles | admin 16/16, no-role 10/10, pustakawan CRUD 8/8 |
| Retired-route disclosure | 7 ungranted retired controllers | 403 (not 410), so route state is not disclosed to a caller with no grant |

---

## 5. Not tested in this pass (explicit)

| Area | Status | Why |
|---|---|---|
| Penetration testing of the native LXC host (firewall, TLS, OS hardening) | **NOT RUN** | requires the target host; operator step |
| Full six-phase security audit with the skill's official validators | **BLOCKED** | the validators refuse to run on win32 (see `SECURITY_AUDIT_RUN1.md`); a structural substitute was used earlier |
| Upload MIME/extension bypass with a real malicious file | **NOT RUN** | would require writing an executable payload; the upload validator was reviewed by source only |
| Multi-user session isolation under concurrent load | **NOT RUN** | not part of this release's scope |
| AI prompt-injection resistance | **NOT RUN** | no corpus of adversarial prompts was built; a follow-up item |
| Dependency scanning of the AI service (Python) | **PARTIAL** | `pip` audit was not run; the service pins its requirements |

---

## 6. Changes made for this section

- `composer.lock`: `yiisoft/yii2` 2.0.55→2.0.56, `setasign/fpdi` 2.6.8→2.6.12,
  `symfony/mailer` 8.1.1→8.1.15, `symfony/mime` 8.1.0→8.2.2,
  `symfony/yaml` 8.1.1→8.1.15, `symfony/browser-kit` 8.1.1→8.2.2,
  `symfony/dom-crawler` 8.1.1→8.2.2, plus patch-level transitive bumps.
- `composer.json`: unchanged (all upgrades fit the existing constraints).
- No application code was changed for S1-S5; they are pure dependency fixes.
- S6 is the error-page fix described in `TEST_REPORT.md` (D1-D3).

Verification of the upgraded tree: full isolated Codeception suite, see
`docs/TEST_REPORT.md`.
