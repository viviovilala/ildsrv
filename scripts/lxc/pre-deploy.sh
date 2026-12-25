#!/usr/bin/env bash
# pre-deploy.sh - read-only pre-flight checks before deploying.
#
# Runs the requirement checks plus deployment-specific checks: an existing .env
# and database are preserved, the AI endpoint is configurable, and no Docker
# hostname leaked into the native configuration. Exits non-zero when the
# deployment must not proceed.
#
# Usage: bash scripts/lxc/pre-deploy.sh
set -euo pipefail

# shellcheck source=_common.sh
. "$(dirname "$0")/_common.sh"

section "Pre-flight"
require_linux

if [ -r "${APP_ROOT}/.env" ]; then
    pass ".env exists and will be preserved"
else
    fail ".env is missing: copy .env.example to .env and fill it in (this script never creates secrets)"
fi

# The AI endpoint must be configurable; warn when it still points at a Docker
# hostname, which cannot resolve on a native host.
ai_url="$(ai_service_url "${APP_ROOT}/.env")"
if [ -z "${ai_url}" ]; then
    warn "No AI endpoint (JDIH_AI_URL/AI_PORT): Tanya AI will show the unavailable state"
elif printf '%s' "${ai_url}" | grep -Eq 'ai-service|host\.docker\.internal'; then
    fail "AI endpoint still points at a Docker hostname - set JDIH_AI_URL=http://127.0.0.1:8010"
elif printf '%s' "${ai_url}" | grep -Eq '^https?://(127\.0\.0\.1|localhost)'; then
    pass "AI endpoint points to a local native endpoint"
else
    info "AI endpoint points to a remote host (allowed, not shown)"
fi

db_host="$(env_value "${APP_ROOT}/.env" DB_HOST)"
if [ -z "${db_host}" ]; then
    warn "DB_HOST is empty: the application will fall back to its default"
elif printf '%s' "${db_host}" | grep -Eq '^(postgres|db|database)$'; then
    fail "DB_HOST points at the Docker service name '${db_host}' - set it to 127.0.0.1 for native PostgreSQL"
else
    pass "DB_HOST is not a Docker service name"
fi

ollama_url="$(env_value "${APP_ROOT}/.env" OLLAMA_BASE_URL)"
if [ -z "${ollama_url}" ]; then
    warn "OLLAMA_BASE_URL is empty: Tanya AI will show the unavailable state"
elif printf '%s' "${ollama_url}" | grep -q 'host\.docker\.internal'; then
    fail "OLLAMA_BASE_URL still points at host.docker.internal - set it to http://127.0.0.1:11434"
else
    pass "OLLAMA_BASE_URL does not use a Docker hostname"
fi

# Existing database and storage must be preserved.
if have psql && pg_isready -q 2>/dev/null; then
    pass "PostgreSQL is running: the existing database will be preserved"
else
    warn "PostgreSQL is not reachable yet (deploy.sh starts it)"
fi

if [ -d "${APP_ROOT}/common/dokumen" ] || [ -d "${APP_ROOT}/frontend/web/uploads" ]; then
    pass "Existing document storage detected and preserved"
else
    info "No pre-existing document storage (a fresh deployment)"
fi

section "Runtime requirements"
bash "${LXC_SCRIPT_DIR}/check-requirements.sh" || true

finish
