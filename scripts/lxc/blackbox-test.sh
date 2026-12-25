#!/usr/bin/env bash
# blackbox-test.sh - read-only black-box checks against a running deployment.
#
# Verifies public behaviour over HTTP: status codes, permanent redirects,
# single canonical/description tags, restricted documents staying private,
# and Tanya AI degrading gracefully. Needs no database access.
#
# Usage: bash scripts/lxc/blackbox-test.sh [--url http://127.0.0.1/]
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

WORK="$(mktemp -d)"
trap 'rm -rf "${WORK}"' EXIT

fetch() { curl -sS -L --max-time 20 -o "${WORK}/body.html" -w '%{http_code}' "$1" 2>/dev/null || echo 000; }
status_no_follow() { curl -sS -o /dev/null -w '%{http_code}' --max-time 20 "$1" 2>/dev/null || echo 000; }
redirect_target() { curl -sS -o /dev/null -w '%{redirect_url}' --max-time 20 "$1" 2>/dev/null || true; }

# Tags may span several lines in the rendered HTML, so flatten whitespace
# before matching.
count_tag() { tr '\n\r' '  ' < "${WORK}/body.html" 2>/dev/null | grep -o -E "$1" | wc -l | tr -d ' '; }

section "Public pages"
for path in / /dokumen /kontak /tanya-ai /dokumen-pembentukan-puu /berita/index; do
    code="$(fetch "${BASE_URL}${path}")"
    if [ "${code}" = "200" ]; then
        pass "GET ${path} -> 200"
    else
        fail "GET ${path} -> ${code}"
    fi
done

section "Metadata (single canonical and description per page)"
for path in / /dokumen /kontak /tanya-ai; do
    fetch "${BASE_URL}${path}" >/dev/null
    canonical="$(count_tag '<link[^>]*rel="canonical"')"
    description="$(count_tag '<meta[^>]*name="description"')"
    if [ "${canonical}" -eq 1 ]; then
        pass "${path}: exactly one canonical"
    else
        fail "${path}: canonical count ${canonical}"
    fi
    if [ "${description}" -eq 1 ]; then
        pass "${path}: exactly one description"
    else
        fail "${path}: description count ${description}"
    fi
done

section "Legacy catalog redirects (permanent)"
for action in peraturan monografi artikel putusan uu buku majalah ma inggris berlaku tberlaku; do
    code="$(status_no_follow "${BASE_URL}/dokumen/${action}")"
    target="$(redirect_target "${BASE_URL}/dokumen/${action}")"
    if [ "${code}" = "301" ] && printf '%s' "${target}" | grep -q '/dokumen/index'; then
        pass "/dokumen/${action} -> 301 /dokumen/index"
    else
        fail "/dokumen/${action} -> ${code} (${target})"
    fi
done

section "Retired legacy proxy"
if [ "$(status_no_follow "${BASE_URL}/berita/index.php")" = "404" ]; then
    pass "/berita/index.php is a harmless 404"
else
    fail "/berita/index.php is not 404"
fi

section "Restricted documents stay private"
for doc in 5181 5182 5183; do
    code="$(curl -s -o "${WORK}/restricted.bin" -w '%{http_code}' --max-time 20 "${BASE_URL}/dokumen/preview?id=${doc}" 2>/dev/null || echo 000)"
    if [ "${code}" = "404" ] && ! grep -q '%PDF' "${WORK}/restricted.bin" 2>/dev/null; then
        pass "preview?id=${doc} -> 404 without PDF bytes"
    else
        fail "preview?id=${doc} -> ${code}"
    fi
done
if [ "$(curl -s -o /dev/null -w '%{http_code}' --max-time 20 "${BASE_URL}/dokumen/preview?id=5180" 2>/dev/null || echo 000)" = "200" ]; then
    pass "public control preview?id=5180 -> 200"
else
    fail "public control preview?id=5180 did not return 200"
fi

section "Tanya AI graceful state"
fetch "${BASE_URL}/tanya-ai" >/dev/null
if grep -qiE '<form|textarea|name="q"' "${WORK}/body.html"; then
    pass "Tanya AI renders its input form"
else
    fail "Tanya AI page has no input form"
fi
ai_url="$(ai_service_url "${APP_ROOT}/.env")"
ai_up=0
if [ -n "${ai_url}" ] && curl -fsS --max-time 5 "${ai_url}/health" >/dev/null 2>&1; then
    ai_up=1
fi
if grep -qiE 'tidak tersedia|unavailable|sedang dimuat' "${WORK}/body.html" || [ "${ai_up}" -eq 1 ]; then
    pass "Tanya AI shows a readable state (available or unavailable)"
else
    check "Tanya AI page rendered, but no explicit unavailable text was found"
fi

finish
