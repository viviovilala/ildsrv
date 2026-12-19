#!/usr/bin/env bash
# check-repository.sh - read-only inspection of the deployed repository.
#
# Verifies the checkout layout, key files and runtime directories. It does NOT
# run git commands that touch the network, does not print file contents, and
# never prints values from .env.
#
# Usage: bash scripts/lxc/check-repository.sh [path-to-app]
set -euo pipefail

# shellcheck source=_common.sh
. "$(dirname "$0")/_common.sh"

APP_DIR="${1:-${APP_ROOT}}"
section "Repository layout: ${APP_DIR}"

if [ ! -d "${APP_DIR}" ]; then
    fail "Directory not found: ${APP_DIR}"
    finish
fi

for entry in frontend backend common console vendor composer.json composer.lock VERSION; do
    if [ -e "${APP_DIR}/${entry}" ]; then
        pass "Found ${entry}"
    else
        fail "Missing ${entry}"
    fi
done

for entry in frontend/web/index.php backend/web/index.php frontend/web/.htaccess .htaccess; do
    if [ -f "${APP_DIR}/${entry}" ]; then
        pass "Found ${entry}"
    else
        warn "Missing ${entry}"
    fi
done

section "Environment files (values are never shown)"
for env_file in "${APP_DIR}/.env"; do
    if [ -r "${env_file}" ]; then
        pass "Found ${env_file}"
        for key in DB_HOST DB_DATABASE DB_USER DB_PASSWORD PUBLIC_DOMAIN \
                   COOKIE_VALIDATION_KEY_FE COOKIE_VALIDATION_KEY_BE \
                   JDIH_AI_URL JDIH_AI_ENABLED OLLAMA_BASE_URL OLLAMA_MODEL; do
            if env_has "${env_file}" "${key}"; then
                info "${key}: SET"
            else
                info "${key}: EMPTY"
            fi
        done
    else
        fail "Missing ${env_file} (copy .env.example and fill it in)"
    fi
done

section "Runtime directories"
for runtime in frontend/runtime backend/runtime console/runtime; do
    if [ -d "${APP_DIR}/${runtime}" ]; then
        if [ -w "${APP_DIR}/${runtime}" ]; then
            pass "${runtime} exists and is writable"
        else
            fail "${runtime} exists but is not writable by $(id -un)"
        fi
    else
        fail "${runtime} is missing (created by the deploy script)"
    fi
done

section "Writable asset and upload paths"
for path in frontend/web/assets frontend/web/uploads backend/web/assets; do
    if [ -d "${APP_DIR}/${path}" ]; then
        if [ -w "${APP_DIR}/${path}" ]; then
            pass "${path} exists and is writable"
        else
            fail "${path} exists but is not writable by $(id -un)"
        fi
    else
        warn "${path} does not exist yet (created at runtime)"
    fi
done

section "Git state (local only)"
if [ -d "${APP_DIR}/.git" ] && have git; then
    info "Branch: $(git -C "${APP_DIR}" rev-parse --abbrev-ref HEAD 2>/dev/null || echo unknown)"
    info "Commit: $(git -C "${APP_DIR}" rev-parse --short HEAD 2>/dev/null || echo unknown)"
    dirty="$(git -C "${APP_DIR}" status --porcelain 2>/dev/null | wc -l | tr -d ' ')"
    if [ "${dirty}" -eq 0 ]; then
        pass "Working tree is clean"
    else
        warn "Working tree has ${dirty} changed entries"
    fi
else
    info "Not a git checkout (deployed from an archive?)"
fi

section "Version"
if [ -r "${APP_DIR}/VERSION" ]; then
    info "VERSION: $(head -n 1 "${APP_DIR}/VERSION")"
fi

finish
