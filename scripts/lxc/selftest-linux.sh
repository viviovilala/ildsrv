#!/usr/bin/env bash
# selftest-linux.sh - behaviour tests for the deployment scripts on any Linux.
#
# Runs the read-only modes for real and the mutating modes against stubs, so
# the logic is exercised without touching the host. Used in an isolated
# container/CI; it never installs packages and never changes the system.
#
# Usage: bash scripts/lxc/selftest-linux.sh

# shellcheck source=_common.sh
. "$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/_common.sh"

TESTS=0
PASSED=0
FAILED=0

expect() {
    local name="$1" expected="$2" actual="$3"
    TESTS=$((TESTS + 1))
    if [ "${expected}" = "${actual}" ]; then
        PASSED=$((PASSED + 1))
        pass "selftest: ${name}"
    else
        FAILED=$((FAILED + 1))
        fail "selftest: ${name} (expected '${expected}', got '${actual}')"
    fi
}

expect_contains() {
    local name="$1" needle="$2" haystack="$3"
    TESTS=$((TESTS + 1))
    case "${haystack}" in
        *"${needle}"*) PASSED=$((PASSED + 1)); pass "selftest: ${name}" ;;
        *) FAILED=$((FAILED + 1)); fail "selftest: ${name} (missing '${needle}')" ;;
    esac
}

section "Syntax"
for f in "${LXC_SCRIPT_DIR}"/*.sh; do
    if bash -n "$f" 2>/dev/null; then
        expect "bash -n $(basename "$f")" 0 0
    else
        expect "bash -n $(basename "$f")" 0 1
    fi
done

section "Usage handling"
out="$(bash "${LXC_SCRIPT_DIR}/prepare-environment.sh" --bogus 2>&1 || true)"
set +e
bash "${LXC_SCRIPT_DIR}/prepare-environment.sh" --bogus >/dev/null 2>&1
code=$?
set -e
expect "prepare-environment --bogus exit" 2 "${code}"
expect_contains "prepare-environment --bogus message" "Unknown argument" "${out}"

section "check-environment is read-only"
out="$(bash "${LXC_SCRIPT_DIR}/check-environment.sh" 2>&1 || true)"
expect_contains "check mode makes no change" "Nothing was installed in check mode" "${out}"
case "${out}" in
    *"apt-get install -y"*) expect "check mode never runs apt install" "absent" "present" ;;
    *) expect "check mode never runs apt install" "absent" "absent" ;;
esac

section "plan mode never installs"
set +e
out="$(bash "${LXC_SCRIPT_DIR}/prepare-environment.sh" --plan 2>&1)"
plan_code=$?
set -e
case "${out}" in
    *"apt-get install -y"*) expect "plan mode never runs apt install" "absent" "present" ;;
    *) expect "plan mode never runs apt install" "absent" "absent" ;;
esac
expect_contains "plan mode reports its mode" "Mode: plan" "${out}"
# On a supported OS the plan must run to the end; its exit code is 0 only when
# every dependency is already present (a clean container honestly reports 1).
if [ "$(os_id)" = "ubuntu" ] || [ "$(os_id)" = "debian" ]; then
    expect_contains "plan mode reaches the readiness report" "Sanitized readiness report" "${out}"
    case "${plan_code}" in
        0|1) expect "plan mode exit code is honest (0 ready / 1 missing deps)" "ok" "ok" ;;
        *) expect "plan mode exit code is honest (0 ready / 1 missing deps)" "ok" "${plan_code}" ;;
    esac
else
    expect "unsupported OS exits 3" 3 "${plan_code}"
fi

section "check-database never mutates"
out="$(bash "${LXC_SCRIPT_DIR}/check-database.sh" 2>&1 || true)"
case "${out}" in
    *"DROP"*|*"TRUNCATE"*|*"pg_restore"*) expect "check-database has no destructive SQL" "absent" "present" ;;
    *) expect "check-database has no destructive SQL" "absent" "absent" ;;
esac

section "install requires root"
if [ "$(id -u)" -eq 0 ]; then
    info "Running as root: the non-root guard cannot be exercised here"
else
    set +e
    bash "${LXC_SCRIPT_DIR}/prepare-environment.sh" --install >/dev/null 2>&1
    code=$?
    set -e
    expect "prepare-environment --install without root" 3 "${code}"
fi

section "Result"
printf '\nSELFTEST: %s tests, %s passed, %s failed\n' "${TESTS}" "${PASSED}" "${FAILED}"
[ "${FAILED}" -eq 0 ]
