#!/usr/bin/env pwsh
<#
.SYNOPSIS
    Runs the AI / IR / RAG acceptance (Phase 4).

.DESCRIPTION
    Two suites:

    1. testing/acceptance/accept_ai.py        - black-box HTTP acceptance against
                                                the running AI service.
    2. testing/acceptance/accept_semantic.py  - semantic retrieval and RRF fusion,
                                                executed inside the AI container
                                                against the real corpus.

    The second suite exists because semantic retrieval needs a query vector. Every
    chunk already carries a persisted embedding, so a stored vector stands in for
    a freshly embedded query and the real SQL and fusion maths are still exercised
    when Ollama is unavailable.

.PARAMETER Base
    AI service base URL. Default http://localhost:18010.

.PARAMETER Container
    AI service container name. Default ildis-prod-ai-service.

.PARAMETER SkipSemantic
    Run only the black-box suite.
#>
param(
    [string] $Base = 'http://localhost:18010',
    [string] $Container = 'ildis-prod-ai-service',
    [switch] $SkipSemantic
)

$ErrorActionPreference = 'Stop'
$here = $PSScriptRoot
$failures = 0

Write-Host "`n== AI acceptance (black box) ==" -ForegroundColor Cyan
& python (Join-Path $here 'accept_ai.py') $Base
if ($LASTEXITCODE -ne 0) { $failures++ }

Write-Host "`n== Ingest status semantics (fake DB, no production writes) ==" -ForegroundColor Cyan
# Runs the AI service code against a fake connection: proves an embedding
# outage no longer relabels an extractable document as `failed`.
$ingestSrc = (Resolve-Path (Join-Path $here '..\..\ai-service\app\ingest.py')).Path
$ingestTest = (Resolve-Path (Join-Path $here 'test_ingest_status.py')).Path
$ingestOut = & docker run --rm -w /app -e PYTHONPATH=/app `
    -v "${ingestSrc}:/app/app/ingest.py:ro" `
    -v "${ingestTest}:/tmp/t.py:ro" `
    $Container python /tmp/t.py 2>&1
$ingestOut | ForEach-Object { Write-Host $_ }
if ($LASTEXITCODE -ne 0) { $failures++ }

if (-not $SkipSemantic) {
    Write-Host "`n== Semantic retrieval and RRF fusion (in container) ==" -ForegroundColor Cyan
    $remote = '/tmp/jdih_accept_semantic.py'
    & docker cp (Join-Path $here 'accept_semantic.py') "${Container}:$remote" | Out-Null
    if ($LASTEXITCODE -ne 0) { throw "Could not copy the semantic suite into $Container." }
    & docker exec $Container python $remote
    if ($LASTEXITCODE -ne 0) { $failures++ }
}

if ($failures -gt 0) {
    throw "$failures AI acceptance suite(s) reported failures."
}
Write-Host "`nAI acceptance suites all passed." -ForegroundColor Green
