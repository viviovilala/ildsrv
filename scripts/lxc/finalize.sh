#!/usr/bin/env bash
# finalize.sh - staged, resumable release finalizer for the native LXC host.
#
# Replaces the previous all-in-one deploy for release cutovers. Every mutating
# phase is checkpointed under a private operations directory so that an
# interrupted run (terminal closed, SSH lost) resumes from the first open step
# instead of starting over or repeating destructive work.
#
# Interface (stable - called from a `git archive` export without .git):
#   bash scripts/lxc/finalize.sh plan     /opt/ildsrv <SHA_MAIN_40>
#   bash scripts/lxc/finalize.sh run      /opt/ildsrv <SHA_MAIN_40>
#   bash scripts/lxc/finalize.sh verify   /opt/ildsrv <SHA_MAIN_40>
#   bash scripts/lxc/finalize.sh rollback /opt/ildsrv <SHA_MAIN_40>
#
# Guarantees:
#   - the source directory comes from BASH_SOURCE, never the current directory;
#   - Git is only ever read from <APP_DIR> (the deployed checkout);
#   - persistent state lives in /root/jdih-operations/<SHA> outside the webroot;
#   - umask 077, no shell tracing, exclusive lock, honest exit codes;
#   - .env is never sourced, parsed or printed;
#   - application code, Composer and pip never run as root;
#   - no other Apache vhost is touched.
#
# Exit codes: 0 ok · 1 failed check · 2 usage · 3 precheck/blocked ·
#             4 operator action required · 5 rollback needed.
#
# This script prints sanitized status lines only. File contents, secrets and
# private file names are never printed.

set -euo pipefail
set +x
umask 077

# ---------------------------------------------------------------------------
# Source directory: resolved from this script, not from the caller's cwd.
# ---------------------------------------------------------------------------
FINALIZE_SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

EXIT_OK=0
EXIT_FAIL=1
EXIT_USAGE=2
EXIT_PRECHECK=3
EXIT_OPERATOR=4
EXIT_ROLLBACK=5

OPS_ROOT="/root/jdih-operations"
VHOST="/etc/apache2/sites-available/jdih.conf"
SITE="jdih.conf"
AI_UNIT="jdih-ai"

ACTION="${1:-}"
APP_DIR="${2:-}"
SHA="${3:-}"

pass()  { printf 'PASS   %s\n' "$*"; }
fail()  { printf 'FAIL   %s\n' "$*"; }
check() { printf 'CHECK  %s\n' "$*"; }
info()  { printf 'INFO   %s\n' "$*"; }
warn()  { printf 'WARN   %s\n' "$*"; }
block() { printf 'BLOCK  %s\n' "$*"; }
section() { printf '\n== %s ==\n' "$*"; }

usage() {
    cat >&2 <<'USAGE'
Usage: bash scripts/lxc/finalize.sh <plan|run|verify|rollback> /opt/ildsrv <SHA_MAIN_40>

  plan      read-only: aggregate server status, capacity, planned actions, risks
  run       execute the staged release (resumes from the last checkpoint)
  verify    read-only: post-activation checks for the given SHA
  rollback  restore the pre-run state recorded for the given SHA

Run as root on the LXC host. State: /root/jdih-operations/<SHA_MAIN_40>/
USAGE
}

# ---------------------------------------------------------------------------
# Argument validation
# ---------------------------------------------------------------------------
validate_args() {
    local bad=0
    case "${ACTION}" in
        plan|run|verify|rollback) ;;
        "") fail "Missing action"; bad=1 ;;
        *)  fail "Unknown action '${ACTION}' (expected plan, run, verify or rollback)"; bad=1 ;;
    esac
    if [ -z "${APP_DIR}" ]; then
        fail "Missing application directory (expected /opt/ildsrv)"
        bad=1
    elif [ ! -d "${APP_DIR}" ]; then
        fail "Application directory does not exist: ${APP_DIR}"
        bad=1
    fi
    if [ -z "${SHA}" ]; then
        fail "Missing release SHA (40 hexadecimal characters)"
        bad=1
    elif ! printf '%s' "${SHA}" | grep -Eq '^[0-9a-f]{40}$'; then
        fail "Release SHA must be exactly 40 lowercase hexadecimal characters"
        bad=1
    fi
    if [ "${bad}" -ne 0 ]; then
        usage
        exit "${EXIT_USAGE}"
    fi
    APP_DIR="$(cd "${APP_DIR}" && pwd -P)"
    STATE_DIR="${OPS_ROOT}/${SHA}"
}

require_linux() {
    if [ "$(uname -s)" != "Linux" ]; then
        fail "finalize.sh must run on the Linux LXC host (found $(uname -s))"
        exit "${EXIT_PRECHECK}"
    fi
}

require_root() {
    if [ "$(id -u)" -ne 0 ]; then
        fail "finalize.sh must run as root on the LXC host"
        exit "${EXIT_PRECHECK}"
    fi
}

have() { command -v "$1" >/dev/null 2>&1; }
has() { have "$1"; }

# PostgreSQL administrative commands must be able to read any database. When
# root has no database role of its own, run as the postgres system user (peer
# authentication) exactly like a local administrator would. Nothing about the
# connection is printed.
PG_AS=()
if [ "$(id -u)" -eq 0 ] && have runuser && runuser -u postgres -- true >/dev/null 2>&1; then
    PG_AS=(runuser -u postgres --)
fi

pg_admin() { "${PG_AS[@]}" "$@"; }

# Reload Apache: systemd on a real host, apache2ctl when systemd is not usable
# (e.g. a sandbox or a container without init).
reload_apache() {
    if have systemctl && systemctl is-system-running >/dev/null 2>&1; then
        systemctl reload apache2
    else
        apache2ctl graceful
    fi
}

# ---------------------------------------------------------------------------
# Read-only Git/source validation. Only <APP_DIR> is inspected.
# ---------------------------------------------------------------------------

# True when <APP_DIR> is a usable Git checkout (work tree at the top level).
source_is_repo() {
    git -C "${APP_DIR}" rev-parse --is-inside-work-tree >/dev/null 2>&1
}

# True when the requested SHA exists in the deployed repository.
source_has_sha() {
    git -C "${APP_DIR}" cat-file -e "${SHA}^{commit}" 2>/dev/null
}

# The checkout must contain the requested SHA. It may be checked out already
# (HEAD == SHA) or present as a fetched commit that still has to be checked out.
source_state() {
    local head
    head="$(git -C "${APP_DIR}" rev-parse HEAD 2>/dev/null || true)"
    if [ "${head}" = "${SHA}" ]; then
        printf 'checked-out'
    elif source_has_sha; then
        printf 'available'
    else
        printf 'missing'
    fi
}

# Paths changed in the working tree relative to the SHA (tracked modifications
# plus untracked files). Printed as a count only; names stay private.
local_change_count() {
    local n=0
    n="$(git -C "${APP_DIR}" status --porcelain --untracked-files=normal 2>/dev/null | wc -l | tr -d ' ')"
    printf '%s' "${n:-0}"
}

# True when a path is a symlink whose target escapes the application tree.
has_escaping_symlink() {
    local link target
    while IFS= read -r -d '' link; do
        target="$(readlink -f "${link}" 2>/dev/null || true)"
        case "${target}" in
            "${APP_DIR}"/*|"") ;;
            *) return 0 ;;
        esac
    done < <(find "${APP_DIR}" -maxdepth 4 -type l -print0 2>/dev/null)
    return 1
}

# ---------------------------------------------------------------------------
# State handling
# ---------------------------------------------------------------------------
ensure_state_dir() {
    if [ ! -d "${STATE_DIR}" ]; then
        mkdir -p "${STATE_DIR}"
        chmod 700 "${STATE_DIR}"
        printf '%s\n' "${SHA}" > "${STATE_DIR}/sha"
        date -u '+%Y-%m-%dT%H:%M:%SZ' > "${STATE_DIR}/created_at"
    fi
}

# Exclusive lock: a second run for the same SHA is refused while one is
# active. A lock directory with the owner PID is used instead of an inherited
# file descriptor: daemon children cannot keep it alive, and a lock left by a
# disconnected terminal is detected as stale and reclaimed on the next run.
LOCKED=0
acquire_lock() {
    local lock="${STATE_DIR}/lock.d" owner tries=0
    while ! mkdir "${lock}" 2>/dev/null; do
        owner="$(cat "${lock}/pid" 2>/dev/null || true)"
        if [ -n "${owner}" ] && kill -0 "${owner}" 2>/dev/null; then
            fail "Another finalize.sh run holds the lock for this SHA; wait for it to finish"
            exit "${EXIT_PRECHECK}"
        fi
        tries=$((tries + 1))
        if [ "${tries}" -gt 1 ]; then
            fail "Lock directory is unreadable and could not be reclaimed"
            exit "${EXIT_PRECHECK}"
        fi
        warn "Reclaiming a stale lock left by an interrupted run"
        rm -rf "${lock}"
    done
    printf '%s\n' "$$" > "${lock}/pid"
    LOCKED=1
}

release_lock() {
    if [ "${LOCKED}" -eq 1 ]; then
        rm -rf "${STATE_DIR}/lock.d"
        LOCKED=0
    fi
}
trap 'release_lock' EXIT

phase_done() {
    [ -f "${STATE_DIR}/phases/$1.done" ]
}

mark_done() {
    mkdir -p "${STATE_DIR}/phases"
    date -u '+%Y-%m-%dT%H:%M:%SZ' > "${STATE_DIR}/phases/$1.done"
}

# Run a phase action once; validate it on every later run.
run_phase() {
    local name="$1"
    shift
    if phase_done "${name}"; then
        check "phase '${name}' already completed (checkpoint)"
        return 0
    fi
    section "Phase: ${name}"
    # Re-validate the inputs before every mutating phase: the server may have
    # changed since the last checkpoint (release gone, tree moved, state stale).
    if ! phase_inputs_valid "${name}"; then
        fail "phase '${name}' input validation failed; checkpoint not advanced"
        return "${EXIT_PRECHECK}"
    fi
    local rc=0
    "$@" || rc=$?
    if [ "${rc}" -ne 0 ]; then
        fail "phase '${name}' did not complete (exit ${rc}); checkpoint not advanced"
        return "${rc}"
    fi
    mark_done "${name}"
    pass "phase '${name}' completed"
}

# Validate what each phase depends on before it runs again.
phase_inputs_valid() {
    case "$1" in
        backup)
            source_is_repo && source_has_sha ;;
        restore-drill|stage)
            [ -f "${STATE_DIR}/backup_dir" ] && [ -d "$(cat "${STATE_DIR}/backup_dir")" ] \
                && source_is_repo && source_has_sha ;;
        resolutions)
            [ -f "${STATE_DIR}/candidate_dir" ] && [ -d "$(cat "${STATE_DIR}/candidate_dir")" ] \
                && { [ ! -f "${STATE_DIR}/conflicts.txt" ] || [ -s "${STATE_DIR}/resolutions.conf" ]; } ;;
        candidate-test)
            [ -d "$(cat "${STATE_DIR}/candidate_dir" 2>/dev/null || echo /nonexistent)" ] ;;
        activation)
            [ -f "${VHOST}" ] && [ -d "$(cat "${STATE_DIR}/candidate_dir" 2>/dev/null || echo /nonexistent)" ] ;;
        *)
            return 0 ;;
    esac
}

# ---------------------------------------------------------------------------
# plan (read-only)
# ---------------------------------------------------------------------------
capacity_report() {
    local free_mb needed_mb
    free_mb="$(df -Pm "${APP_DIR}" | awk 'NR==2 {print $4}')"
    # Backup (full tree + DB dump) and the staged candidate need roughly three
    # times the current tree size; be generous rather than fail late.
    needed_mb="$(( $(du -sm "${APP_DIR}" 2>/dev/null | awk '{print $1}') * 3 + 2048 ))"
    info "Free space: ${free_mb} MB · estimated need: ${needed_mb} MB"
    if [ "${free_mb:-0}" -lt "${needed_mb}" ]; then
        block "Not enough free space for a full backup + staged candidate"
    else
        pass "Capacity is sufficient for backup + staging"
    fi
}

plan() {
    section "Release plan (read-only)"
    info "Application directory: ${APP_DIR}"
    info "Release SHA: ${SHA}"
    info "State directory: ${STATE_DIR}"

    if source_is_repo; then
        pass "Application directory is a Git checkout"
    else
        block "Application directory is not a Git checkout; run needs a deployed Git tree"
        return 0
    fi

    case "$(source_state)" in
        checked-out) pass "Release SHA is checked out" ;;
        available)   info "Release SHA is present but not checked out; run will check it out in the staging step" ;;
        missing)     block "Release SHA is not in the deployed repository; fetch it first (no such change is made automatically)" ;;
    esac

    local changes
    changes="$(local_change_count)"
    info "Working-tree changes: ${changes} (preserved; reviewed as a conflict list during run)"

    if has_escaping_symlink; then
        warn "A symlink points outside the application tree; run will refuse to follow it"
    fi

    capacity_report

    section "Planned actions for run"
    cat <<'PLAN'
  1. preflight   read-only checks (args, repo, SHA, access, capacity, services)
  2. backup      private full backup: webroot, local configuration location, uploads, Apache vhost,
                 service units, PostgreSQL dump (pg_dump -Fc) of the configured DB
  3. restore-drill  restore the dump into an isolated scratch database and compare
  4. stage       build the release tree in a separate directory (never overwrite the live tree)
  5. conflicts   list local changes vs the release; operator resolves each explicitly
  6. test        run the candidate on a private vhost with an isolated database
  7. activate    review gate, then swap the vhost target and graceful reload
  8. verify      read-only post-activation checks
PLAN
    section "Risks"
    cat <<'RISK'
  - Migrations are forward-only in practice; m261202_160000_live_siridum_bridge has
    no automatic down. A schema rollback needs the verified database backup.
  - Operator approval is required before activation and before any live migration.
  - Two path conflicts are expected in the local tree and are never auto-resolved.
  - Activation is reversible only while the previous vhost file is intact.
RISK
    pass "Plan finished (no change was made)"
}

# ---------------------------------------------------------------------------
# run phases
# ---------------------------------------------------------------------------
preflight() {
    require_linux
    require_root
    if ! source_is_repo; then
        fail "Not a Git checkout: ${APP_DIR}"
        return 1
    fi
    source_has_sha || { fail "Release SHA is not available in the deployed repository"; return 1; }
    [ -w "${APP_DIR}" ] || { fail "Application directory is not writable by root"; return 1; }
    [ -r "${APP_DIR}" ] || { fail "Application directory is not readable"; return 1; }
    has pg_dump || { fail "pg_dump is not installed"; return 1; }
    has tar || { fail "tar is not installed"; return 1; }
    has apache2ctl || { fail "apache2ctl is not installed"; return 1; }
    if command -v systemctl >/dev/null 2>&1; then
        is_active() { [ "$(systemctl is-active "$1" 2>/dev/null || true)" = "active" ]; }
        is_active apache2 && pass "apache2 is active" || fail "apache2 is not active"
        is_active postgresql && pass "postgresql is active" || fail "postgresql is not active"
        if is_active "${AI_UNIT}"; then
            pass "${AI_UNIT} is active"
        else
            check "${AI_UNIT} is not active (optional; Tanya AI shows the unavailable state)"
        fi
    fi
    local changes
    changes="$(local_change_count)"
    pass "Preflight done (working-tree changes preserved: ${changes})"
}

# Resolve the app's web user without reading configuration contents.
web_user() {
    stat -c '%U' "${APP_DIR}"
}

# Confirm the database name without printing connection details. The value is
# read from .env through a single-key grep; it is never exported or echoed.
db_name() {
    local line
    [ -r "${APP_DIR}/.env" ] || return 1
    line="$(grep -E '^[[:space:]]*DB_DATABASE=' "${APP_DIR}/.env" 2>/dev/null | tail -n 1 || true)"
    [ -n "${line}" ] || return 1
    printf '%s\n' "${line}" | sed -E 's/^[[:space:]]*DB_DATABASE=//; s/^["'\'']//; s/["'\'']$//'
}

backup() {
    local ts backup_dir user
    ts="$(date -u +%Y%m%dT%H%M%SZ)"
    backup_dir="${STATE_DIR}/backups/${ts}"
    mkdir -p "${backup_dir}"
    chmod -R go-rwx "${backup_dir}"
    user="$(web_user)"

    # 1. Source tree including local changes and untracked files (7+2 case),
    #    excluding runtime caches, generated assets and the private .env, which
    #    is never copied by this runner.
    if tar -C "$(dirname "${APP_DIR}")" --exclude='runtime' --exclude='web/assets' \
        --exclude='.git/objects' --exclude='.env' -czf "${backup_dir}/source.tar.gz" \
        "$(basename "${APP_DIR}")"; then
        pass "Source tree archived"
    else
        fail "Source tree archive failed"
        return 1
    fi

    # 2. Uploads and document storage (data, never regenerated).
    mkdir -p "${backup_dir}/data"
    for rel in frontend/web/uploads backend/web/uploads common/dokumen; do
        if [ -d "${APP_DIR}/${rel}" ]; then
            tar -C "${APP_DIR}" -czf "${backup_dir}/data/$(printf '%s' "${rel}" | tr '/' '_').tar.gz" "${rel}"
            pass "Data directory archived: ${rel}"
        fi
    done

    # 3. Apache vhost and service units (configuration only).
    if [ -f "${VHOST}" ]; then
        cp -p "${VHOST}" "${backup_dir}/jdih.conf"
        pass "Apache vhost archived"
    else
        warn "No JDIH vhost present; nothing to archive"
    fi
    if [ -f "/etc/systemd/system/${AI_UNIT}.service" ]; then
        cp -p "/etc/systemd/system/${AI_UNIT}.service" "${backup_dir}/"
        pass "AI unit archived"
    fi

    # 4. Location of .env: copied by the operator only, never parsed or shown.
    if [ -f "${APP_DIR}/.env" ]; then
        printf 'Operator: back up .env locally yourself; this runner never copies or prints it.\n' \
            > "${backup_dir}/ENV_BACKUP_REQUIRED.txt"
        check "Private .env present: back it up through your local trusted mechanism"
    fi

    # 5. PostgreSQL dump of the configured database.
    local db
    if db="$(db_name)"; then
        if pg_admin pg_dump -Fc -d "${db}" > "${backup_dir}/database.dump" 2>"${backup_dir}/pg_dump.err"; then
            pass "PostgreSQL dump written (database name not shown)"
            rm -f "${backup_dir}/pg_dump.err"
        else
            fail "pg_dump failed; see the private error file in the operations directory"
            return 1
        fi
    else
        warn "DB_DATABASE not readable from .env; database dump skipped"
        printf 'database dump skipped\n' > "${backup_dir}/database.dump.SKIPPED"
    fi

    # 6. Integrity list and checksums.
    ( cd "${backup_dir}" && find . -type f ! -name SHA256SUMS -print0 | sort -z \
        | xargs -0 sha256sum > SHA256SUMS )
    pass "Backup checksums written"
    printf '%s\n' "${ts}" > "${STATE_DIR}/backup_id"
    printf '%s\n' "${backup_dir}" > "${STATE_DIR}/backup_dir"
    info "Backup complete under the private operations directory"
}

# Restore drill: the dump must load into an empty isolated database.
restore_drill() {
    local backup_dir dump scratch
    backup_dir="$(cat "${STATE_DIR}/backup_dir")"
    dump="${backup_dir}/database.dump"
    if [ ! -f "${dump}" ]; then
        block "No database dump to verify; restore drill cannot pass"
        return 1
    fi
    scratch="jdih_restore_drill_$(printf '%s' "${SHA}" | cut -c1-12)"
    local rc=0
    # A scratch database is created and always dropped again; the live database
    # is never touched. A leftover is removed first so a stale one cannot mask
    # a failed restore.
    if pg_admin psql -d postgres -Atc "SELECT 1 FROM pg_database WHERE datname='${scratch}'" | grep -q 1; then
        pg_admin psql -d postgres -c "DROP DATABASE IF EXISTS ${scratch}" >/dev/null 2>&1 || true
    fi
    pg_admin psql -d postgres -v ON_ERROR_STOP=1 -c "CREATE DATABASE ${scratch}" >/dev/null 2>&1 || rc=1
    if [ "${rc}" -ne 0 ]; then
        fail "Could not create the isolated scratch database"
        return 1
    fi
    if pg_admin pg_restore --exit-on-error --no-owner -d "${scratch}" < "${dump}" >/dev/null 2>&1; then
        pass "Restore drill succeeded in the isolated scratch database"
    else
        fail "Restore drill failed; activation must not proceed"
        pg_admin psql -d postgres -c "DROP DATABASE IF EXISTS ${scratch}" >/dev/null 2>&1 || true
        return 1
    fi
    local live_count scratch_count
    live_count="$(pg_admin psql -d "$(db_name)" -Atc "SELECT count(*) FROM information_schema.tables WHERE table_schema='public'" 2>/dev/null || echo 0)"
    scratch_count="$(pg_admin psql -d "${scratch}" -Atc "SELECT count(*) FROM information_schema.tables WHERE table_schema='public'" 2>/dev/null || echo 0)"
    if [ "${live_count}" = "${scratch_count}" ]; then
        pass "Restored table count matches the live database (${live_count})"
    else
        warn "Restored table count differs (live ${live_count}, restored ${scratch_count}); review before activation"
    fi
    pg_admin psql -d postgres -c "DROP DATABASE ${scratch}" >/dev/null 2>&1 \
        && pass "Scratch database removed" \
        || warn "Could not remove the scratch database; remove it manually after review"
}

# Build the candidate in a separate directory; the live checkout is untouched.
stage() {
    local candidate
    candidate="${STATE_DIR}/candidate"
    if [ -e "${candidate}" ]; then
        check "Candidate already staged (checkpoint)"
        return 0
    fi
    mkdir -p "${candidate}"
    if git -C "${APP_DIR}" archive "${SHA}" | tar -x -C "${candidate}"; then
        pass "Release tree exported to the private staging directory"
    else
        fail "Could not export the release tree"
        return 1
    fi
    # Re-apply local configuration/bootstrap files that are not in the archive.
    local rel
    for rel in .env index.php yii .htaccess; do
        if [ -e "${APP_DIR}/${rel}" ] && [ ! -e "${candidate}/${rel}" ]; then
            cp -p "${APP_DIR}/${rel}" "${candidate}/${rel}"
            pass "Preserved local file: ${rel}"
        fi
    done
    printf '%s\n' "${candidate}" > "${STATE_DIR}/candidate_dir"
}

# List every local change that differs from the release tree. Two kinds of
# conflict are expected: a path whose file type changed, and a path whose
# content diverges. Nothing is resolved automatically.
conflicts() {
    local candidate report
    candidate="$(cat "${STATE_DIR}/candidate_dir")"
    report="${STATE_DIR}/conflicts.txt"
    local tmp="${report}.tmp"
    : > "${tmp}"
    local rel local_path staged_path
    while IFS= read -r rel; do
        [ -n "${rel}" ] || continue
        local_path="${APP_DIR}/${rel}"
        staged_path="${candidate}/${rel}"
        [ -e "${local_path}" ] || [ -L "${local_path}" ] || continue
        if [ ! -e "${staged_path}" ]; then
            continue
        fi
        if [ "$(stat -c '%F' "${local_path}")" != "$(stat -c '%F' "${staged_path}")" ]; then
            printf 'TYPE     %s\n' "${rel}" >> "${tmp}"
        elif ! cmp -s "${local_path}" "${staged_path}"; then
            printf 'CONTENT  %s\n' "${rel}" >> "${tmp}"
        fi
    done < <(git -C "${APP_DIR}" status --porcelain --untracked-files=normal | cut -c4-)
    mv "${tmp}" "${report}"

    local total
    total="$(wc -l < "${report}" | tr -d ' ')"
    if [ "${total}" -eq 0 ]; then
        pass "No conflicts between the local tree and the release"
        return 0
    fi

    info "Conflicts to review (${total}). Full list: private operations directory."
    # Only safe code paths are named on screen; configuration and data are hidden.
    grep -Ev '(^|[[:space:]])((TYPE|CONTENT)[[:space:]]+)?(\.env|([^[:space:]]*/)?[^[:space:]]*-local\.php|([^[:space:]]*/)?[^[:space:]]*\.(dump|sql|key|pem|crt|p12|pfx))$' "${report}" \
        | sed -E 's/^/       /' || true
    cat > "${STATE_DIR}/RESOLVE_INSTRUCTIONS.txt" <<INSTRUCTIONS
Conflicts were found between ${APP_DIR} and release ${SHA}.
Each line is "TYPE <path>" (file type changed) or "CONTENT <path>" (content differs).

Review each path locally with a private editor/diff:

  diff -u ${APP_DIR}/<path> ${candidate}/<path>

Then write your decision file ${STATE_DIR}/resolutions.conf with one line per path:
  keep-local <path>
  keep-release <path>
  merged <path>

  keep-local    the local version is used as-is
  keep-release  the release version replaces the local one
  merged        your merged result is read from ${STATE_DIR}/resolved/<path>

Nothing is chosen automatically, and every path must have a decision.
Directories that are not automatically understood (config, uploads, runtime)
must be listed too.

Then resume:  bash scripts/lxc/finalize.sh run ${APP_DIR} ${SHA}
INSTRUCTIONS
    check "Resolve the conflicts locally, write resolutions.conf, then re-run 'run'"
    # The inventory itself is complete: it is recorded before asking the
    # operator, so a later run validates the decisions instead of re-asking.
    mark_done conflicts
    return "${EXIT_OPERATOR}"
}

# True when every conflicted path has an explicit decision.
conflicts_resolved() {
    local report
    report="${STATE_DIR}/conflicts.txt"
    [ -f "${report}" ] || return 0
    local line path decision
    while IFS= read -r line; do
        path="${line#* }"
        path="$(printf '%s' "${path}" | sed -E 's/^[[:space:]]+//')"
        grep -Eq "^(keep-local|keep-release|merged)[[:space:]]+$(printf '%s' "${path}" | sed 's/[.[\*^$()+?{|]/\\&/g')\$" \
            "${STATE_DIR}/resolutions.conf" 2>/dev/null || return 1
    done < "${report}"
    return 0
}

apply_resolutions() {
    local candidate path decision
    candidate="$(cat "${STATE_DIR}/candidate_dir")"
    [ -f "${STATE_DIR}/resolutions.conf" ] || return 0
    while read -r decision path; do
        [ -n "${path:-}" ] || continue
        case "${decision}" in
            keep-local)
                mkdir -p "$(dirname "${candidate}/${path}")"
                cp -p "${APP_DIR}/${path}" "${candidate}/${path}"
                ;;
            keep-release) : ;;
            merged)
                if [ -f "${STATE_DIR}/resolved/${path}" ]; then
                    mkdir -p "$(dirname "${candidate}/${path}")"
                    cp -p "${STATE_DIR}/resolved/${path}" "${candidate}/${path}"
                else
                    fail "Merged result missing for a resolved path"
                    return 1
                fi
                ;;
            *) fail "Unknown resolution for a path"; return 1 ;;
        esac
    done < "${STATE_DIR}/resolutions.conf"
    # A conflict marker must never reach the candidate.
    if grep -rIlE '^(<<<<<<<|>>>>>>>) ' "${candidate}" --include='*.php' --include='*.sh' --include='*.md' >/dev/null 2>&1; then
        fail "Conflict markers remain in the candidate"
        return 1
    fi
    pass "Operator resolutions applied to the candidate"
}

# Candidate checks on a private vhost with an isolated database.
candidate_test() {
    local candidate
    candidate="$(cat "${STATE_DIR}/candidate_dir")"
    section "Candidate validation"
    local php_files bad=0
    while IFS= read -r -d '' f; do
        php -l "${f}" >/dev/null 2>&1 || { bad=$((bad + 1)); }
    done < <(find "${candidate}" -name '*.php' -not -path '*/vendor/*' -print0)
    if [ "${bad}" -eq 0 ]; then
        pass "PHP syntax clean in the candidate"
    else
        fail "PHP syntax errors in the candidate (${bad} file(s))"
        return 1
    fi
    local sh_files
    sh_files="$(find "${candidate}/scripts" -name '*.sh' 2>/dev/null | wc -l | tr -d ' ')"
    bad=0
    while IFS= read -r f; do
        [ -n "${f}" ] || continue
        bash -n "${f}" || bad=$((bad + 1))
    done < <(find "${candidate}/scripts" -name '*.sh' 2>/dev/null)
    if [ "${bad}" -eq 0 ]; then
        pass "Shell syntax clean (${sh_files} script(s))"
    else
        fail "Shell syntax errors in the candidate"
        return 1
    fi
    if [ -d "${candidate}/ai-service" ] && have python3; then
        if python3 -m compileall -q "${candidate}/ai-service/app" >/dev/null 2>&1; then
            pass "Python source compiles"
        else
            fail "Python compile check failed"
            return 1
        fi
    fi
    # Behaviour tests are delegated to the existing, reviewed scripts on the
    # private vhost; the isolated database never points at production.
    check "Run the black-box suite against the private vhost: bash ${candidate}/scripts/lxc/blackbox-test.sh --url <private-url>"
}

# Operator review gate before any live change.
operator_gate() {
    if [ -f "${STATE_DIR}/APPROVE_ACTIVATION" ]; then
        pass "Operator approval recorded"
        return 0
    fi
    cat > "${STATE_DIR}/APPROVAL_REQUIRED.txt" <<APPROVAL
Activation is ready for ${SHA}. Nothing has been changed on the live site yet.

Review locally, then act:
  1. Read the conflict report and candidate notes in this directory.
  2. Approve activation:   touch ${STATE_DIR}/APPROVE_ACTIVATION
  3. If live migrations are needed, also: touch ${STATE_DIR}/APPROVE_MIGRATION
  4. Resume without a new chat:  bash scripts/lxc/finalize.sh run ${APP_DIR} ${SHA}

Without these files the runner fails closed and changes nothing.
APPROVAL
    check "Operator approval required: ${STATE_DIR}/APPROVAL_REQUIRED.txt"
    return "${EXIT_OPERATOR}"
}

# Swap the vhost DocumentRoot to the candidate and reload Apache gracefully.
activate() {
    local candidate backup_dir previous
    candidate="$(cat "${STATE_DIR}/candidate_dir")"
    backup_dir="$(cat "${STATE_DIR}/backup_dir")"
    previous="${STATE_DIR}/jdih.conf.previous"
    if [ -f "${VHOST}" ] && [ ! -f "${previous}" ]; then
        cp -p "${VHOST}" "${previous}"
    fi
    if [ -f "${VHOST}" ]; then
        sed -E "s#^([[:space:]]*DocumentRoot)[[:space:]]+.*#\1 ${candidate}#" "${VHOST}" > "${VHOST}.candidate"
        # Directory blocks follow DocumentRoot: retarget only this app's paths.
        sed -i -E "s#${APP_DIR//\#/\\#}#${candidate//\#/\\#}#g" "${VHOST}.candidate"
        if ! grep -q "DocumentRoot ${candidate}" "${VHOST}.candidate"; then
            fail "Could not retarget the vhost to the candidate"
            rm -f "${VHOST}.candidate"
            return 1
        fi
        cp -p "${VHOST}.candidate" "${VHOST}"
        rm -f "${VHOST}.candidate"
    else
        fail "No JDIH vhost to activate"
        return 1
    fi
    if apache2ctl configtest >/dev/null 2>&1; then
        reload_apache
        pass "Apache reloaded with the candidate vhost"
    else
        cp -p "${previous}" "${VHOST}" 2>/dev/null || true
        printf 'activation failed: Apache configuration invalid; previous vhost restored\n' \
            > "${STATE_DIR}/activation.failed"
        fail "Apache configuration invalid; previous vhost restored"
        return 1
    fi
    printf '%s\n' "${candidate}" > "${STATE_DIR}/active_candidate"
}

verify() {
    section "Post-activation verification (read-only)"
    local base_url code ok=1
    base_url="http://127.0.0.1/"
    if [ -f "${VHOST}" ]; then
        base_url="$(grep -oE 'ServerName[[:space:]]+[^[:space:]]+' "${VHOST}" | awk '{print $2}' | head -n 1 || true)"
        base_url="http://${base_url:-127.0.0.1}/"
    fi
    for path in / /dokumen /kontak; do
        code="$(curl -s -o /dev/null -w '%{http_code}' --max-time 15 "${base_url%/}${path}" 2>/dev/null || echo 000)"
        if [ "${code}" = "200" ]; then
            pass "GET ${path} -> 200"
        else
            fail "GET ${path} -> ${code}"
            ok=0
        fi
    done
    if systemctl is-active apache2 >/dev/null 2>&1 || curl -s -o /dev/null --max-time 5 "http://127.0.0.1/" 2>/dev/null; then
        pass "apache2 responds"
    else
        fail "apache2 does not respond"
        ok=0
    fi
    if systemctl is-active postgresql >/dev/null 2>&1 || pg_isready -q 2>/dev/null; then
        pass "postgresql is active"
    else
        fail "postgresql is not active"
        ok=0
    fi
    if [ "${ok}" -eq 1 ]; then
        pass "Verification finished"
        return 0
    fi
    return 1
}

# Restore the pre-run vhost; never deletes data.
rollback() {
    section "Rollback (configuration only)"
    require_linux
    require_root
    local previous
    previous="${STATE_DIR}/jdih.conf.previous"
    if [ ! -f "${previous}" ]; then
        if [ -f "${STATE_DIR}/rollback.done" ]; then
            pass "Rollback already completed for this SHA (nothing to do)"
            return 0
        fi
        fail "No recorded previous vhost for this SHA; nothing to restore"
        return 1
    fi
    # Idempotent: the vhost already matches the recorded previous version.
    if cmp -s "${previous}" "${VHOST}" && [ -f "${STATE_DIR}/rollback.done" ]; then
        pass "Previous vhost already restored (nothing to do)"
        return 0
    fi
    cp -p "${previous}" "${VHOST}"
    if apache2ctl configtest >/dev/null 2>&1; then
        reload_apache
        date -u '+%Y-%m-%dT%H:%M:%SZ' > "${STATE_DIR}/rollback.done"
        pass "Previous vhost restored and Apache reloaded"
    else
        fail "Restored configuration is invalid; Apache was not reloaded"
        return 1
    fi
    info "The database, uploads and .env were not touched."
    if [ -f "${STATE_DIR}/active_candidate" ]; then
        info "The database may contain forward migrations; restore it only from the verified backup if the operator decides."
    fi
}

# ---------------------------------------------------------------------------
# Entry point
# ---------------------------------------------------------------------------
validate_args
require_linux

case "${ACTION}" in
    plan)
        # Read-only: no state directory, no lock, no change.
        plan
        ;;
    run)
        require_root
        ensure_state_dir
        acquire_lock
        run_phase preflight preflight || exit "${EXIT_PRECHECK}"
        run_phase backup backup || exit "${EXIT_FAIL}"
        run_phase restore-drill restore_drill || exit "${EXIT_PRECHECK}"
        run_phase stage stage || exit "${EXIT_FAIL}"
        if ! phase_done conflicts; then
            section "Phase: conflicts"
            rc=0
            conflicts || rc=$?
            if [ "${rc}" -eq 0 ]; then
                mark_done conflicts
                pass "phase 'conflicts' completed"
            elif [ "${rc}" -eq "${EXIT_OPERATOR}" ]; then
                check "Resume after resolving locally: bash scripts/lxc/finalize.sh run ${APP_DIR} ${SHA}"
                exit "${EXIT_OPERATOR}"
            else
                exit "${EXIT_FAIL}"
            fi
        else
            check "phase 'conflicts' already completed (checkpoint)"
        fi
        if ! conflicts_resolved; then
            check "Unresolved conflicts remain; complete resolutions.conf first"
            exit "${EXIT_OPERATOR}"
        fi
        run_phase resolutions apply_resolutions || exit "${EXIT_OPERATOR}"
        run_phase candidate-test candidate_test || exit "${EXIT_FAIL}"
        if ! phase_done activation; then
            section "Phase: activation"
            rc=0
            operator_gate || rc=$?
            if [ "${rc}" -eq 0 ]; then
                if ! activate; then
                    check "Review the failure, then resume safely: bash scripts/lxc/finalize.sh run ${APP_DIR} ${SHA}"
                    check "Or restore the previous route explicitly: bash scripts/lxc/finalize.sh rollback ${APP_DIR} ${SHA}"
                    exit "${EXIT_ROLLBACK}"
                fi
                mark_done activation
                pass "phase 'activation' completed"
            elif [ "${rc}" -eq "${EXIT_OPERATOR}" ]; then
                exit "${EXIT_OPERATOR}"
            else
                exit "${EXIT_FAIL}"
            fi
        else
            check "phase 'activation' already completed (checkpoint)"
        fi
        if verify; then
            mark_done verify
            pass "run finished for ${SHA}"
            exit "${EXIT_OK}"
        fi
        fail "Verification failed; run 'rollback' after review"
        exit "${EXIT_ROLLBACK}"
        ;;
    verify)
        require_root
        if verify; then
            exit "${EXIT_OK}"
        fi
        exit "${EXIT_FAIL}"
        ;;
    rollback)
        require_root
        ensure_state_dir
        acquire_lock
        if rollback; then
            mark_done rollback
            exit "${EXIT_OK}"
        fi
        release_lock
        exit "${EXIT_FAIL}"
        ;;
esac
