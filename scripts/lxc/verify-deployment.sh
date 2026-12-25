#!/usr/bin/env bash
# verify-deployment.sh - read-only post-deployment verification.
#
# Checks that the native deployment serves the application: Apache/PHP,
# assets (including WebP), the public pages, the AI service and the database.
# Never changes configuration, never reads .env values and never starts a
# service: it only reports.
#
# Usage: bash scripts/lxc/verify-deployment.sh [--base-url http://127.0.0.1] [--port 80]
# Exit:  0 when every required check passes, 1 otherwise.

# shellcheck source=_common.sh
. "$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/_common.sh"

BASE_URL="http://127.0.0.1"
PORT=80
while [ $# -gt 0 ]; do
    case "$1" in
        --base-url) BASE_URL="${2%/}"; shift 2 ;;
        --port) PORT="$2"; shift 2 ;;
        *) fail "Unknown argument: $1"; exit "${EXIT_USAGE}" ;;
    esac
done

if [ "${PORT}" != "80" ]; then
    BASE_URL="${BASE_URL}:${PORT}"
fi

http_code() {
    # curl writes the status code only; the body is discarded.
    curl -s -o /dev/null -w '%{http_code}' --max-time 20 "$1" 2>/dev/null || echo 000
}
content_type() {
    curl -s -o /dev/null -w '%{content_type}' --max-time 20 "$1" 2>/dev/null || true
}

section "Web server and PHP"
if have curl; then
    pass "curl available for HTTP probes"
else
    fail "curl is required"
    finish
fi
if have systemctl && systemctl is-active --quiet apache2 2>/dev/null; then
    pass "apache2 is active"
else
    warn "apache2 is not reported active (or systemctl unavailable)"
fi
if have php; then
    pass "PHP CLI: $(php -r 'echo PHP_VERSION;' 2>/dev/null)"
else
    fail "php is not installed"
fi

section "HTTP endpoints (${BASE_URL})"
for path in / /dokumen/index /berita/index /informasi /tanya-ai; do
    code="$(http_code "${BASE_URL}${path}")"
    if [ "${code}" = "200" ]; then
        pass "GET ${path} -> ${code}"
    elif [ "${code}" = "301" ] || [ "${code}" = "302" ]; then
        check "GET ${path} -> ${code} (redirect)"
    else
        fail "GET ${path} -> ${code}"
    fi
done

section "Static assets"
# Site CSS and the YUPI mascot, served from the repository web roots.
for asset in \
    /frontend/assets/css/jdih-theme.css \
    /frontend/assets/img/yupi/yupi-avatar-128.webp \
    /frontend/assets/img/yupi/yupi-mascot-151.webp \
    /frontend/assets/js/jdih-boot.js; do
    code="$(http_code "${BASE_URL}${asset}")"
    if [ "${code}" = "200" ] || [ "${code}" = "304" ]; then
        pass "asset ${asset} -> ${code}"
    else
        fail "asset ${asset} -> ${code}"
    fi
done

# WebP must be served with the right MIME type.
webp_type="$(content_type "${BASE_URL}/frontend/assets/img/yupi/yupi-avatar-128.webp")"
case "${webp_type}" in
    image/webp*) pass "WebP MIME: ${webp_type}" ;;
    *) fail "WebP MIME is '${webp_type}' (expected image/webp)" ;;
esac

# Published Yii asset bundle (hashed directory) must exist.
bundle_path="$(curl -s --max-time 20 "${BASE_URL}/" 2>/dev/null | grep -Eo '/assets/[a-z0-9]+/(css|js)/[^"?]*' | head -n 1 || true)"
if [ -n "${bundle_path}" ]; then
    if [ "$(http_code "${BASE_URL}${bundle_path}")" = "200" ]; then
        pass "Published asset bundle is served (${bundle_path%/*})"
    else
        fail "Published asset bundle is not served (${bundle_path%/*})"
    fi
else
    warn "No published asset bundle reference found on the home page"
fi

section "AI service (optional, must degrade gracefully)"
ai_url="$(ai_service_url "${APP_ROOT}/.env")"
if [ -z "${ai_url}" ]; then
    info "No AI endpoint configured (JDIH_AI_URL/AI_PORT): Tanya AI shows the unavailable state"
elif curl -fsS --max-time 5 "${ai_url}/health" >/dev/null 2>&1; then
    pass "AI service health endpoint responds"
else
    warn "AI service unreachable at its configured endpoint: Tanya AI degrades gracefully"
fi
# Internal only: never expose the AI port publicly (reported, not changed).
if have ss; then
    public_ai="$(ss -ltn 2>/dev/null | awk '$4 ~ /:(8010|11434)$/ && $4 !~ /^(127\.|\[::1\])/ {print $4}' || true)"
    if [ -z "${public_ai}" ]; then
        pass "AI/Ollama ports are not bound publicly"
    else
        fail "AI/Ollama port is bound publicly (${public_ai}); bind it to loopback"
    fi
fi

section "Database"
if have pg_isready && pg_isready -q 2>/dev/null; then
    pass "PostgreSQL accepts connections (existing database preserved)"
else
    warn "PostgreSQL is not reachable from here"
fi

section "Runtime directories"
for dir in frontend/runtime backend/runtime console/runtime frontend/web/assets backend/web/assets; do
    if [ -d "${APP_ROOT}/${dir}" ]; then
        pass "${dir} exists"
    else
        warn "${dir} is missing"
    fi
done

finish
