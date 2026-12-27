param(
    [string] $Repository = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path,
    # Optional vendor directory with the Composer development dependencies
    # (used when the checked-out tree only has a production install).
    [string] $Vendor = ''
)

$ErrorActionPreference = 'Stop'
$Context = Join-Path $PSScriptRoot 'context'
$Dockerfile = Join-Path $PSScriptRoot 'Dockerfile'
$Marker = Join-Path $Context '.jdih-isolated-test-context'

if (Test-Path $Context) {
    if (-not (Test-Path -LiteralPath $Marker -PathType Leaf) -or
        (Get-Content -LiteralPath $Marker -Raw).Trim() -ne 'generated-by-testing-prepare-context-v1') {
        throw "Refusing to overwrite an unverified existing test context: $Context"
    }
    Remove-Item -LiteralPath $Context -Recurse -Force
}

New-Item -ItemType Directory -Path $Context | Out-Null

$blocked = @(
    '^\.env($|\.)',
    '(^|/)[^/]*-local\.php$',
    '(^|/)\.git(/|$)',
    '(^|/)(backups?|uploads?|runtime|node_modules|screenshots|\.agents|\.opencode)(/|$)',
    '(^|/)(database|_jdih_backups)(/|$)',
    '\.(dump|sql|sql\.gz|pem|key|crt|p12|pfx)$'
)

$files = & git -C $Repository ls-files --cached --others --exclude-standard
if ($LASTEXITCODE -ne 0) { throw 'Could not enumerate repository files.' }

foreach ($relative in $files) {
    $normalized = $relative.Replace('\', '/')
    if ($normalized -match ($blocked -join '|')) { continue }
    if ($normalized -eq 'testing/context') { continue }

    $source = Join-Path $Repository $relative
    if (-not (Test-Path -LiteralPath $source -PathType Leaf)) { continue }
    $destination = Join-Path $Context $relative
    $parent = Split-Path -Parent $destination
    if ($parent) { New-Item -ItemType Directory -Force -Path $parent | Out-Null }
    Copy-Item -LiteralPath $source -Destination $destination
}

$vendorSource = if ($Vendor) { $Vendor } else { Join-Path $Repository 'vendor' }
if (-not (Test-Path (Join-Path $vendorSource 'bin/codecept'))) {
    throw 'Composer development dependencies are not installed in vendor/.'
}
# Replace, don't merge: Copy-Item would nest the source inside an existing
# directory (some repositories track files under vendor/).
$vendorDestination = Join-Path $Context 'vendor'
if (Test-Path $vendorDestination) { Remove-Item -LiteralPath $vendorDestination -Recurse -Force }
Copy-Item -Recurse -Force $vendorSource $vendorDestination
Copy-Item -Force $Dockerfile (Join-Path $Context 'Dockerfile')
Copy-Item -Force (Join-Path $PSScriptRoot 'Dockerfile.dockerignore') `
    (Join-Path $Context 'Dockerfile.dockerignore')

if (Test-Path (Join-Path $Context '.env.example')) {
    throw 'Refusing a staging context containing .env.example.'
}
if (Get-ChildItem -Path $Context -Recurse -File -Filter '*-local.php') {
    throw 'Refusing a staging context containing local configuration.'
}

Set-Content -LiteralPath $Marker -Value 'generated-by-testing-prepare-context-v1' -NoNewline
Write-Output "Prepared filtered test context at $Context"
