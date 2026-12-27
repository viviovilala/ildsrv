<#
.SYNOPSIS
    Runs the authenticated backend acceptance (Phase 3) against a throwaway stack.

.DESCRIPTION
    Builds an isolated installation on port 18082 with its own database, creates
    synthetic accounts, copies the production RBAC role structure (names only),
    and runs the browser suites. The production database on port 5433 is never
    contacted for writes and the live application on 18080 is never touched.

.PARAMETER Down
    Remove the stack and its volume after the run instead of leaving it up.

.PARAMETER SkipBuild
    Do not recreate containers that are already running.
#>
param(
    [switch] $Down,
    [switch] $SkipBuild
)

$ErrorActionPreference = 'Stop'
$here = $PSScriptRoot
$repo = Split-Path -Parent (Split-Path -Parent $here)
$compose = @('compose', '-p', 'jdih-acceptance', '-f', (Join-Path $here 'compose.yaml'))
$base = 'http://localhost:18082'

function Step($text) { Write-Host "`n== $text ==" -ForegroundColor Cyan }

Step 'Bringing up the isolated acceptance stack'
if (-not $SkipBuild) {
    & docker @compose up -d
    if ($LASTEXITCODE -ne 0) { throw 'Failed to start the acceptance stack.' }
}

Step 'Waiting for the database'
$dbReady = $false
foreach ($attempt in 1..40) {
    $saved = $ErrorActionPreference; $ErrorActionPreference = 'Continue'
    & docker @compose exec -T db pg_isready -U jdih_acceptance -d jdih_acceptance 2>&1 | Out-Null
    $rc = $LASTEXITCODE
    $ErrorActionPreference = $saved
    if ($rc -eq 0) { $dbReady = $true; break }
    Start-Sleep -Seconds 3
}
if (-not $dbReady) { throw 'Acceptance database did not become ready.' }

# Migrations must run BEFORE any HTTP request. The application bootstraps a
# VisitorCounter component that queries visitor_log, so a fresh empty database
# makes every request fail during bootstrap. Waiting for a 200 first (as this
# script previously did) can never succeed on a brand new volume.
Step 'Applying migrations to the throwaway database'
& docker @compose exec -T app sh -lc 'cd /var/www && php yii migrate/up --interactive=0' | Out-Null
if ($LASTEXITCODE -ne 0) { throw 'Migrations failed on the acceptance database.' }

Step 'Waiting for the application'
$ready = $false
foreach ($attempt in 1..40) {
    try {
        $r = Invoke-WebRequest -Uri "$base/site/login" -UseBasicParsing -TimeoutSec 10
        if ($r.StatusCode -eq 200) { $ready = $true; break }
    } catch { Start-Sleep -Seconds 3 }
}
if (-not $ready) { throw "Application did not become ready on $base." }

Step 'Replicating the production RBAC role structure (no users, no documents)'
$roleSql = & docker exec -i ildis-prod-postgres pg_dump -U ildis -d siridum `
    --data-only --inserts -t auth_item -t auth_item_child 2>$null | Out-String
if ([string]::IsNullOrWhiteSpace($roleSql)) { throw 'Could not read the production role structure.' }
$roleFile = Join-Path $env:TEMP 'jdih-acceptance-roles.sql'
[System.IO.File]::WriteAllText($roleFile, $roleSql, (New-Object System.Text.UTF8Encoding $false))
& docker cp $roleFile jdih-acceptance-db-1:/tmp/roles.sql | Out-Null
# Duplicate grants already seeded by migrations are expected; ignore them.
$saved = $ErrorActionPreference
$ErrorActionPreference = 'Continue'
& docker exec jdih-acceptance-db-1 psql -U jdih_acceptance -d jdih_acceptance -f /tmp/roles.sql 2>&1 | Out-Null
$ErrorActionPreference = $saved
& docker exec jdih-acceptance-db-1 psql -U jdih_acceptance -d jdih_acceptance -c `
    'DELETE FROM auth_item a USING auth_item b WHERE a.name=b.name AND a.type=b.type AND a.ctid > b.ctid;' | Out-Null

Step 'Creating synthetic accounts'
$accounts = @(
    @{ user = 'accept_admin';      pass = 'Acceptance-Test-Only-1'; role = 'admin' },
    @{ user = 'accept_pustakawan'; pass = 'Acceptance-Test-Only-3'; role = 'pustakawan' },
    @{ user = 'accept_norole';     pass = 'Acceptance-Test-Only-2'; role = 'none' }
)
foreach ($a in $accounts) {
    # Idempotent: an earlier run may already have created this account, which
    # the console command reports as a duplicate-key error.
    $saved = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    & docker @compose exec -T app sh -lc "cd /var/www && php yii user/create --username $($a.user) --email $($a.user)@test.local --password $($a.pass) --role $($a.role) --nonInteractive" 2>&1 | Out-Null
    $ErrorActionPreference = $saved
}

$failures = 0

# Playwright is resolved relative to the script, so Node must be able to walk
# up from testing/e2e/. The integration worktree has no node_modules; link the
# dev checkout's copy so the suites run from this tree. Remove the link first
# if it is stale.
$nodeModules = Join-Path $repo 'node_modules'
if (-not (Test-Path (Join-Path $nodeModules 'playwright'))) {
    $devModules = Join-Path (Split-Path -Parent $repo) 'ildis_prod\node_modules'
    if (-not (Test-Path $devModules)) {
        $devModules = 'C:\laragon\www\ildis_prod\node_modules'
    }
    if (-not (Test-Path (Join-Path $devModules 'playwright'))) {
        throw 'Playwright is not installed. Run npm install in the repository root.'
    }
    if (Test-Path $nodeModules) { Remove-Item $nodeModules -Force -Recurse }
    New-Item -ItemType Junction -Path $nodeModules -Target $devModules | Out-Null
    Write-Host "Linked node_modules -> $devModules"
}

Step 'Authorization matrix (admin)'
$env:JDIH_ACC_USER = 'accept_admin'; $env:JDIH_ACC_PASS = 'Acceptance-Test-Only-1'; $env:JDIH_ACC_EXPECT = 'admin'
& node (Join-Path $repo 'testing/e2e/acceptance-auth.mjs') $base
if ($LASTEXITCODE -ne 0) { $failures++ }

Step 'Authorization matrix (no role)'
$env:JDIH_ACC_USER = 'accept_norole'; $env:JDIH_ACC_PASS = 'Acceptance-Test-Only-2'; $env:JDIH_ACC_EXPECT = 'norole'
& node (Join-Path $repo 'testing/e2e/acceptance-auth.mjs') $base
if ($LASTEXITCODE -ne 0) { $failures++ }

Step 'Document CRUD and upload validation (pustakawan)'
$env:JDIH_ACC_USER = 'accept_pustakawan'; $env:JDIH_ACC_PASS = 'Acceptance-Test-Only-3'
& node (Join-Path $repo 'testing/e2e/acceptance-crud.mjs') $base
if ($LASTEXITCODE -ne 0) { $failures++ }

Step 'Backend route inventory: aliases and retired routes'
# guest checks first (no credentials), then as pustakawan who holds /dokumen/*
$env:JDIH_ACC_USER = ''; $env:JDIH_ACC_PASS = ''
& node (Join-Path $repo 'testing/e2e/acceptance-routes.mjs') $base
if ($LASTEXITCODE -ne 0) { $failures++ }

$env:JDIH_ACC_USER = 'accept_pustakawan'; $env:JDIH_ACC_PASS = 'Acceptance-Test-Only-3'; $env:JDIH_ACC_EXPECT = 'pustakawan'
& node (Join-Path $repo 'testing/e2e/acceptance-routes.mjs') $base
if ($LASTEXITCODE -ne 0) { $failures++ }

$env:JDIH_ACC_USER = 'accept_admin'; $env:JDIH_ACC_PASS = 'Acceptance-Test-Only-1'; $env:JDIH_ACC_EXPECT = 'admin'
& node (Join-Path $repo 'testing/e2e/acceptance-routes.mjs') $base
if ($LASTEXITCODE -ne 0) { $failures++ }

Step 'Controllers without a view directory'
& php (Join-Path $here 'check-views.php')
if ($LASTEXITCODE -ne 0) { $failures++ }

Remove-Item Env:JDIH_ACC_USER, Env:JDIH_ACC_PASS, Env:JDIH_ACC_EXPECT -ErrorAction SilentlyContinue

if ($Down) {
    Step 'Removing the acceptance stack'
    & docker @compose down -v
}

if ($failures -gt 0) {
    throw "$failures acceptance suite(s) reported failures."
}
Write-Host "`nAcceptance suites all passed." -ForegroundColor Green
