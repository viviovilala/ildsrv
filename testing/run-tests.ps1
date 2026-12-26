param(
    [switch] $SkipMigrations,
    # Optional vendor directory holding the Composer development dependencies.
    # Needed when the checked-out tree has no vendor/ (fresh clone, release
    # worktree or a production install), so the suite can still be run.
    [string] $Vendor = ''
)

$ErrorActionPreference = 'Stop'
$compose = @('compose', '-f', 'testing/compose.yaml')
$context = Join-Path $PSScriptRoot 'context'

$prepare = @{ }
if ($Vendor) { $prepare['Vendor'] = $Vendor }
& (Join-Path $PSScriptRoot 'prepare-context.ps1') @prepare

& docker @compose config --quiet
if ($LASTEXITCODE -ne 0) { throw 'Invalid isolated test Compose configuration.' }

& docker @compose build test
if ($LASTEXITCODE -ne 0) { throw 'Failed to build the isolated PHP test image.' }

& docker @compose up -d postgres
if ($LASTEXITCODE -ne 0) { throw 'Failed to start isolated PostgreSQL.' }

$network = & docker network inspect jdih-isolated-tests_test-only --format '{{.Internal}}'
if ($LASTEXITCODE -ne 0 -or $network.Trim() -ne 'true') {
    throw 'The test network is not Docker-internal; refusing to run tests.'
}

$mount = & docker inspect jdih-isolated-tests-postgres-1 --format '{{range .Mounts}}{{.Name}}{{end}}'
if ($LASTEXITCODE -ne 0 -or $mount.Trim() -ne 'jdih-isolated-tests_test-pgdata') {
    throw 'Unexpected PostgreSQL volume; refusing to run tests.'
}

$health = & docker inspect jdih-isolated-tests-postgres-1 --format '{{.State.Health.Status}}'
if ($LASTEXITCODE -ne 0 -or $health.Trim() -ne 'healthy') {
    throw 'The isolated test database is not healthy.'
}

if (-not $SkipMigrations) {
    & docker @compose run --rm --no-deps test php testing/console.php migrate/up --interactive=0
    if ($LASTEXITCODE -ne 0) { throw 'Isolated schema migration failed.' }
}

& docker @compose run --rm --no-deps test sh -lc 'php -d output_buffering=4096 vendor/bin/codecept build && php -d output_buffering=4096 vendor/bin/codecept run'
if ($LASTEXITCODE -ne 0) { throw 'One or more isolated Codeception suites failed.' }
