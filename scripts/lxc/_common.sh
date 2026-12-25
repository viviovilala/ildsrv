#!/usr/bin/env bash
# Shared helpers for the native LXC deployment scripts.
#
# Sourced by every script in this directory. Keeps output sanitized:
# PASS/FAIL/CHECK lines only, no secrets, no shell tracing.
#
# This file is not executed directly.

# Never enable tracing: values from .env must not leak into the console.
set +x

# Resolve the repository root from this script's location (scripts/lxc/).
LXC_SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
APP_ROOT="$(cd "${LXC_SCRIPT_DIR}/../.." && pwd)"
export APP_ROOT

# Exit codes shared by the scripts.
EXIT_OK=0
EXIT_FAIL=1
EXIT_USAGE=2
EXIT_PRECHECK=3

FAILURES=0

pass()  { printf 'PASS  %s\n' "$*"; }
fail()  { printf 'FAIL  %s\n' "$*"; FAILURES=$((FAILURES + 1)); }
check() { printf 'CHECK %s\n' "$*"; }
info()  { printf 'INFO  %s\n' "$*"; }
warn()  { printf 'WARN  %s\n' "$*"; }

# Print a section header.
section() { printf '\n== %s ==\n' "$*"; }

# ---------------------------------------------------------------------------
# Modes and OS detection (shared by prepare-environment and the check scripts)
# ---------------------------------------------------------------------------
# Modes: check (default, read-only) | plan | install | verify.
# Only `install` may change the system, and only after explicit approval.
MODE="check"
MODE_SET=0
set_mode() {
    MODE="$1"
    MODE_SET=1
}

# Supported distribution families (Debian/Ubuntu per the deployment target).
os_id() {
    if [ -r /etc/os-release ]; then
        # shellcheck disable=SC1091
        ( . /etc/os-release; printf '%s' "${ID:-unknown}" )
    else
        printf 'unknown'
    fi
}

os_codename() {
    if [ -r /etc/os-release ]; then
        # shellcheck disable=SC1091
        ( . /etc/os-release; printf '%s' "${VERSION_CODENAME:-unknown}" )
    else
        printf 'unknown'
    fi
}

# Print "ok" when the OS is Debian/Ubuntu compatible, "unsupported" otherwise.
os_support() {
    case "$(os_id)" in
        debian|ubuntu) printf 'ok' ;;
        *) printf 'unsupported' ;;
    esac
}

require_supported_os() {
    if [ "$(os_support)" != "ok" ]; then
        fail "Unsupported operating system '$(os_id)' (expected Debian or Ubuntu). Nothing was changed."
        exit "${EXIT_PRECHECK}"
    fi
}

# Run a command only in install mode; in check/plan/verify print what would run.
# The command text never contains secrets.
run_or_print() {
    if [ "${MODE}" = "install" ]; then
        "$@"
    else
        printf 'WOULD %s\n' "$*"
    fi
}

# True when the current mode may modify the system.
is_install() { [ "${MODE}" = "install" ]; }

# Finish a read-only diagnostic: report the number of failed checks and map it
# to a meaningful exit code.
finish() {
    if [ "${FAILURES}" -eq 0 ]; then
        printf '\nRESULT: PASS (0 failed checks)\n'
        exit "${EXIT_OK}"
    fi
    printf '\nRESULT: FAIL (%s failed checks)\n' "${FAILURES}"
    exit "${EXIT_FAIL}"
}

# Return success when a command exists.
have() { command -v "$1" >/dev/null 2>&1; }

# Print the installed version of a command, or "missing".
tool_version() {
    local name="$1"; shift
    if have "${name}"; then
        "${name}" "$@" 2>/dev/null | head -n 1
    else
        printf 'missing'
    fi
}

# Read a single KEY from an env file without printing or sourcing secrets.
# Usage: env_value /path/to/.env KEY
# Prints nothing when the key is absent. Never prints other keys.
# Safe under `set -euo pipefail`: a missing key is not an error.
env_value() {
    local file="$1" key="$2" line=""
    [ -r "${file}" ] || return 0
    line="$(grep -E "^[[:space:]]*${key}=" "${file}" 2>/dev/null | tail -n 1 || true)"
    [ -n "${line}" ] || return 0
    printf '%s\n' "${line}" \
        | sed -E "s/^[[:space:]]*${key}=//" \
        | sed -E 's/^"(.*)"$/\1/' \
        | sed -E "s/^'(.*)'$/\1/"
}

# True when a KEY is present and non-empty in an env file (value not shown).
env_has() {
    local value
    value="$(env_value "$1" "$2")"
    [ -n "${value}" ]
}

# Describe a value without revealing it: SET / EMPTY / DEFAULT.
secret_state() {
    local value="$1"
    if [ -z "${value}" ]; then
        printf 'EMPTY'
    elif [ "${value}" = "changeme" ]; then
        printf 'PLACEHOLDER'
    else
        printf 'SET'
    fi
}

# Resolve the effective AI service URL: explicit JDIH_AI_URL first, otherwise
# the local default derived from AI_PORT (as the application does).
# Prints the URL only (never a secret) or nothing when neither is configured.
ai_service_url() {
    local file="$1" url port
    url="$(env_value "${file}" JDIH_AI_URL)"
    if [ -n "${url}" ]; then
        printf '%s' "${url%/}"
        return 0
    fi
    port="$(env_value "${file}" AI_PORT)"
    if [ -n "${port}" ]; then
        printf 'http://127.0.0.1:%s' "${port}"
    fi
}

# Confirm we are on the intended Linux host before making any change.
require_linux() {
    if [ "$(uname -s)" != "Linux" ]; then
        fail "This script must run on the Linux LXC container (found $(uname -s))."
        exit "${EXIT_PRECHECK}"
    fi
}

# Refuse to run as an unexpected user when root is required.
require_root() {
    if [ "$(id -u)" -ne 0 ]; then
        fail "Run this script as root (sudo bash $0)."
        exit "${EXIT_PRECHECK}"
    fi
}
