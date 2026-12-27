# Backend route inventory — view-less controllers

Generated from the repository at `beb7f3f` and read-only production database
evidence (`ildis-prod-postgres`, db `siridum`). This file is the authoritative
record for the 11 backend controllers that have **no view directory**, and it
is the source of truth for `testing/acceptance/check-routes.php`.

## Why this inventory exists

`testing/acceptance/check-views.php` reports:

```
controllers with views: 49
controllers WITHOUT a view dir: 11
```

Every one of those 11 controllers calls `$this->render(...)` on a view that has
never existed in this repository (`git log --all -- backend/views/<dir>` returns
0 commits for all 11 directories). Before this inventory they were reachable
backend routes that could only ever produce a 500, because Yii resolves the
missing view file at render time, after `actionIndex()` has already loaded
data. An HTTP 200 was never possible for them, so "the route answers" is not
evidence that it works.

## How each route was classified

- **active** — the feature exists, is reachable from the admin UI or RBAC, and
  has a working implementation elsewhere in the codebase. Canonical
  replacement = the controller/action that already implements it correctly.
- **legacy alias** — the route name is still granted in RBAC and/or linked from
  a view, so a real user or bookmark can hit it, but the implementation lives
  under a canonical route. The alias must redirect to the canonical route and
  preserve query parameters and authorization.
- **obsolete** — nothing references the route: no view link, no RBAC grant, no
  canonical model, no database table. Returning a controlled 404/410 is the
  correct behaviour; silently serving a placeholder would be worse.

## Classification

All 11 controllers share the same scaffolding shape: `Index`, `View`,
`Create`, `Update`, `Delete`, `Parent` (`MasukanMasyarakat`, `Penyusunan`,
`Perencanaan`, `StatusRancangan`, `JenisRancangan`, `Pembahasan`, `Program`
additionally declare `Download` and/or `Publish`/`Unpublish`).

`actionParent()` in every one of them is byte-identical duplicated boilerplate
that returns a JSON institution list for a `Kementerian`/`Lembaga` autocomplete;
it reads `backend\models\peraturan\Institutions` and renders nothing.

| Controller | Route prefix | RBAC grants | Linked from UI | Model class | Table | Classification | Canonical replacement |
|---|---|---|---|---|---|---|---|
| `DokumenController` | `/dokumen/*` | `pustakawan`: `/dokumen/*`, `/dokumen/index`, `/dokumen/view`, `/dokumen/create`, `/dokumen/update`, `/dokumen/delete`, `/dokumen/parent` | no admin view links to it (the 35 `/dokumen/` hits in backend views are `@imageurl . '/common/dokumen/'` asset paths) | `frontend\models\Dokumen` → table `document` | **active** | `/peraturan/index` (canonical document management, 1,323 lines, full views) |
| `KategoriController` | `/kategori/*` | `pustakawan`: 7 grants | no | `backend\models\Kategori` → table `kategori` (0 rows) | **obsolete** | master data lives in `/tipe-dokumen/*` (`document_type`) |
| `StatusController` | `/status/*` | `pustakawan`: 7 grants | no | `backend\models\Status` → table `status` (8 rows) | **obsolete** | status values are consumed inline by dead `data-subjek`/`artikel` views; no live consumer |
| `JenisRancanganController` | `/jenis-rancangan/*` | `pustakawan`: 7 grants | no | `backend\models\JenisRancangan` — **class does not exist** | **obsolete** | none (drafting-feature remnant) |
| `MasukanMasyarakatController` | `/masukan-masyarakat/*` | none | no | `backend\models\MasukanMasyarakat` → table `masukan_masyarakat` — **table does not exist** | **obsolete** | public feedback is `/saran/*` (table `saran`, full views) |
| `PembahasanController` | `/pembahasan/*` | none | no | `backend\models\Rancangan` → table `rancangan` — **table does not exist** | **obsolete** | none |
| `PemrakarsaController` | `/pemrakarsa/*` | none | no | `backend\models\Pemrakarsa` → table `pemrakarsa` — **table does not exist** | **obsolete** | none |
| `PenyusunanController` | `/penyusunan/*` | none | no | model missing / table missing | **obsolete** | none |
| `PerencanaanController` | `/perencanaan/*` | none | no | `backend\models\Perencanaan` — **class does not exist** | **obsolete** | none |
| `ProgramController` | `/program/*` | none | no | `backend\models\Program` — **class does not exist** | **obsolete** | none |
| `StatusRancanganController` | `/status-rancangan/*` | none | no | `backend\models\StatusRancangan` → table `status_rancangan` — **table does not exist** | **obsolete** | none |

## Evidence behind the classifications

- No backend view links to any of the 11 route prefixes
  (`Select-String -Pattern "\['/(status|kategori|program|...)/"` over
  `backend/views` returns nothing).
- No frontend feature references them; the only frontend hits are in the dead
  layouts/views `layouts/mainold.php` and `site/_item.php`, which nothing
  renders (`grep _item` in `frontend/views/site` = 0).
- Only 4 of 11 have RBAC grants, all to `pustakawan`, and all 4 are the ones
  with a canonical replacement or an unused lookup table.
- `DokumenPembentukanPuuController` (523 lines) and `PeraturanController`
  (1,323 lines) both map to table `document`; `CatatanVerifikasiController`
  redirects to `peraturan/index`, and `DokumenPembentukanPuuController` is
  granted to `superadmin`. Both are complete with views — neither is one of
  the 11.
- No migration ever dropped these tables; they were never created.

## Required behaviour after the fix

Measured on the isolated acceptance stack and asserted by
`testing/e2e/acceptance-routes.mjs` (28 checks, all passing).

| Route | Required response |
|---|---|
| `/backend/dokumen/index` and the rest of `/dokumen/*` | `302` redirect to `/backend/peraturan/<action>` preserving query string, **only** when the caller already holds the `/dokumen/<action>` grant; otherwise the normal authorization failure (guest → login, logged-in → `403`) |
| `/backend/kategori/*`, `/status/*`, `/jenis-rancangan/*` | `410 Gone` for a caller who holds the grant (controller known, feature removed, nothing to show) |
| `/backend/program/*`, `/pemrakarsa/*`, `/perencanaan/*`, `/pembahasan/*`, `/penyusunan/*`, `/status-rancangan/*`, `/masukan-masyarakat/*` | `403` for every role, because no role holds a grant for these routes at all; the authorization filter runs before the retirement is revealed |
| Unknown action on any of the 11 | `404` (Yii default) |
| Unknown controller (e.g. `/backend/totally-not-a-controller/index`) | `404` — never `410` |

Note on the two obsolete groups: `pustakawan` is granted `/kategori/*`,
`/status/*` and `/jenis-rancangan/*` (verified in `auth_item_child`), so those
three answer `410`. The other seven obsolete controllers have **no** grant for
any role, so an authenticated caller gets `403` and a guest is redirected to
login before the controller is resolved. Answering `410` without a grant would
disclose that the route is retired to someone not allowed to use it at all, so
`403` is the correct and safe response there. The `410` pages themselves are
only reachable by an authorized caller, which is why they are tested as
`pustakawan`.

`410` is used rather than `404` for the obsolete ones because the route is
known and deliberately retired, which is exactly what `410 Gone` means; a
`404` would imply the route was never valid.

The error page rendered for `403`, `404`, `410` and `500` reports the real
status code and message. Before this fix `backend/views/site/error.php`
hardcoded "404 Oops! Page not found" for every status, so a `410 Gone` page
told the reader the page was not found and a `500` looked like a `404`. Two
further defects were found and fixed while testing that page:

- `Yii::$app->homeUrl` is configured as a route array (`['site/index']`) in
  `backend/config/main.php`, so `Html::encode(Yii::$app->homeUrl)` raised
  "Array to string conversion" and turned every 403/410 into a second error.
  The view now resolves the array through the URL manager.
- `frontend/views/site/error.php` had the same hardcoded-404 styling; it now
  shows the real status too.

## Frontend regression defects found and fixed in this pass

These were found by the six-viewport sweep and the blackbox suite, not by the
route work, and each is fixed on the release branch with a test that fails
against the previous behaviour.

| # | Defect | Evidence | Fix |
|---|---|---|---|
| F1 | The fixed "Tanya AI" launcher covered footer text at `390x844` and `360x800` on short pages (the error page), and the 127px pill covered the third homepage statistic tile at `768x1024` | `testing/e2e/viewport-sweep.mjs` check `float-hides-nothing`, measured `float` box vs footer `.jdih-footer__desc` box | The launcher now collapses to a 44x44 circle from 900px down (already in `footer.php`) and a small script raises it above the footer via a `--jdih-ai-float-lift` custom property whenever the footer is on screen. It is lifted, never hidden, because it is the only public entry point to Tanya AI |
| F2 | The acceptance stack never bound the image and news-upload directories that production binds, so every `/images/...` and `/uploads/berita/...` request 404'd there and the browser sweep reported console errors that do not exist in production | `docker inspect ildis-prod-app` shows `frontend/web/images/{campus,patterns}` and `frontend/web/uploads/berita` mounted at `/var/www/images` and `/var/www/uploads`; `testing/acceptance/compose.yaml` mounted neither | The same binds were added to `testing/acceptance/compose.yaml`, so the isolated stack now renders the real assets |
| F3 | The sweep always requested `/dokumen/view?id=5181`, an attachment-restricted document that correctly answers 404 on public routes, so the check could never pass on any stack | sweep output `detail http :: status=404` for every viewport | The detail path is now `JDIH_SWEEP_DETAIL` with the original `5181` as the default, so production keeps its privacy case and the synthetic stack can point at a document it actually holds |

Six-viewport sweep on the isolated stack after F1-F3, with one synthetic
document published in that throwaway database: **30/30 pass on every check**
(`http`, `splash-dismissed`, `interaction-unblocked`,
`no-horizontal-overflow`, `canonical-at-most-one`, `single-h1`,
`float-hides-nothing`, `no-console-errors`, `tap-targets`), across
1920x1080, 1440x900, 1280x720, 768x1024, 390x844 and 360x800.

Contrast check on the same stack: 201 text nodes sampled, **0 below WCAG AA**.

## Non-negotiable rules applied

- No empty placeholder views are generated.
- No blanket redirect: each alias redirects to the specific canonical action.
- No catch-all route handler and no change to `urlManager`.
- No functionality is removed: every grant that existed still authorizes a
  reachable, working page after the redirect.
- No RBAC bypass: an alias never grants access the canonical route would deny,
  because authorization is evaluated by the global `as access` filter against
  the *requested* route before the alias action runs.
