#!/usr/bin/env bash
# healthcheck.sh - read-only health checks for the native deployment.
#
# Checks Apache, the homepage, the canonical catalog, the AI service and
# PostgreSQL. Exits non-zero when a required check fails.
#
# Usage: bash scripts/lxc/healthcheck.sh [--url http://127.0.0.1/]
set -euo pipefail

# shellcheck source=_common.sh
. "$(dirname "$0")/_common.sh"

BASE_URL="http://127.0.0.1/"
while [ $# -gt 0 ]; do
    case "$1" in
        --url) BASE_URL="$2"; shift 2 ;;
        *) fail "Unknown argument: $1"; exit "${EXIT_USAGE}" ;;
    esac
done
BASE_URL="${BASE_URL%/}"

section "Services"
if have systemctl; then
    for svc in apache2 postgresql; do
        if [ "$(systemctl is-active "$svc" 2>/dev/null || true)" = "active" ]; then
            pass "${svc} is active"
        else
            fail "${svc} is not active"
        fi
    done
    optional="$(systemctl is-active jdih-ai 2>/dev/null || true)"
    if [ "${optional}" = "active" ]; then
        pass "jdih-ai is active"
    else
        check "jdih-ai is ${optional:-not-installed} (optional; Tanya AI shows the unavailable state)"
    fi
fi

section "HTTP endpoints"
http_code() { curl -s -o /dev/null -w '%{http_code}' --max-time 10 "$1" 2>/dev/null || echo 000; }
for path in / /dokumen /kontak /tanya-ai; do
    code="$(http_code "${BASE_URL}${path}")"
    if [ "${code}" = "200" ]; then
        pass "GET ${path} -> 200"
    else
        fail "GET ${path} -> ${code}"
    fi
done

section "Database"
if have pg_isready; then
    if pg_isready -q 2>/dev/null; then
        pass "PostgreSQL accepts connections"
    else
        fail "PostgreSQL is not accepting connections"
    fi
fi

section "AI service"
ai_url="$(ai_service_url "${APP_ROOT}/.env")"
if [ -z "${ai_url}" ]; then
    check "No AI endpoint configured; skipping AI health check"
elif curl -fsS --max-time 5 "${ai_url}/health" >/dev/null 2>&1; then
    pass "AI service /health responds"
else
    fail "AI service /health did not respond at the configured URL"
fi

section "Ollama (optional)"
ollama_url="$(env_value "${APP_ROOT}/.env" OLLAMA_BASE_URL)"
if [ -z "${ollama_url}" ]; then
    check "OLLAMA_BASE_URL is empty; Tanya AI will show the unavailable state"
elif curl -fsS --max-time 3 "${ollama_url%/}/api/tags" >/dev/null 2>&1; then
    pass "Ollama is reachable"
else
    check "Ollama is unreachable; Tanya AI must still render the unavailable state"
fi

finish
