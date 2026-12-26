#!/usr/bin/env bash
# preflight-db.sh - read-only migration/DB compatibility preflight.
#
# Read-only: it never writes to the database, never restores a dump, never
# drops or truncates anything. It reports only sanitized metadata (migration
# names, presence flags) - never rows, secrets or .env values.
#
# Usage: bash scripts/lxc/preflight-db.sh
# Run on the LXC host, from the application root.
#
# The administrator decides whether to deploy code, migrate the schema, sync
# data, sync uploads or re-index AI - these are separate operations.

# shellcheck source=_common.sh
. "$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/_common.sh"

section "Database preflight (read-only)"
info "Repository root: ${APP_ROOT}"

if ! have php; then
    fail "php is not installed"
    finish
fi

if [ ! -f "${APP_ROOT}/yii" ]; then
    fail "console entry point 'yii' is missing (run php init first)"
    finish
fi

# PostgreSQL reachability (no credentials are printed).
if have psql && pg_isready -q 2>/dev/null; then
    pass "PostgreSQL is running: the existing database will be preserved"
else
    warn "PostgreSQL is not reachable from here (deploy.sh starts it on the LXC host)"
fi

# Pending migrations: read-only Yii command, prints migration names only.
section "Pending migrations (php yii migrate/new)"
if new_migrations="$( cd "${APP_ROOT}" && php yii migrate/new --interactive=0 2>&1 )"; then
    if [ -n "${new_migrations}" ]; then
        printf '%s\n' "${new_migrations}" | sed -E 's/^/  /'
        pass "Migration history readable; pending migrations listed above"
    else
        pass "Migration history readable; no pending migrations"
    fi
else
    # Sanitize: keep only the last non-empty line, which Yii uses for the error.
    reason="$(printf '%s\n' "${new_migrations}" | grep -v '^[[:space:]]*$' | tail -n 1 | cut -c1-160)"
    fail "Could not read the migration history: ${reason}"
    info "Check .env DB settings on the host (values are never printed)"
fi

# Migrations in this release that cannot be rolled back automatically.
section "Rollback notes"
info "m261202_160000_live_siridum_bridge: safeDown refuses; restore from a reviewed database backup"
info "m261205_030000_configurable_freshness: recreates the public view; forward-only in practice"

# Document storage is preserved, never modified.
section "Document storage"
if [ -d "${APP_ROOT}/common/dokumen" ] || [ -d "${APP_ROOT}/frontend/web/uploads" ]; then
    pass "Existing document storage detected (preserved, not modified by this check)"
else
    info "No pre-existing document storage in this checkout"
fi

info "Separate operations: code deploy / schema migration / data sync / upload sync / AI indexing"
info "Never restore a local dump over the production database and never drop or truncate it"
finish
