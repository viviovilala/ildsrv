#!/usr/bin/env bash
# check-database.sh - read-only PostgreSQL + pgvector compatibility report.
#
# Never drops, recreates, restores or migrates a database. It only reads
# catalog metadata (versions, extension availability) and prints sanitized
# values: no rows, no .env values, no connection strings.
#
# Usage: bash scripts/lxc/check-database.sh
# Exit:  0 when the core checks pass, 1 otherwise (see the RESULT line).

# shellcheck source=_common.sh
. "$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/_common.sh"

EMBED_DIM=768

section "PostgreSQL server"
if have psql; then
    pass "Client: $(psql --version 2>/dev/null | sed -E 's/^psql \(PostgreSQL\) //')"
else
    fail "psql is not installed"
    finish
fi

# Administrative access: run psql as the postgres system user (peer auth) so
# the SQL goes through stdin and never needs shell quoting.
pg_query() {
    local sql="$1"
    if [ "$(id -u)" -eq 0 ]; then
        su postgres -s /bin/bash -c 'psql -wAtq -f -' 2>/dev/null <<< "${sql}" || true
    elif have sudo; then
        sudo -n -u postgres psql -wAtq -f - 2>/dev/null <<< "${sql}" || true
    else
        psql -wAtq -f - 2>/dev/null <<< "${sql}" || true
    fi
}

if have pg_isready && pg_isready -q 2>/dev/null; then
    pass "Server is accepting connections"
else
    fail "PostgreSQL is not accepting connections"
    finish
fi

server_version="$(pg_query 'show server_version' | head -n 1)"
if [ -n "${server_version}" ]; then
    pass "Server version: ${server_version} (existing cluster preserved)"
else
    warn "Could not read server_version (no administrative role?)"
fi
PG_MAJOR="${server_version%%.*}"
[ -n "${PG_MAJOR}" ] || PG_MAJOR="?"

section "pgvector package and extension"
if [ "${PG_MAJOR}" != "?" ] && [ -d "/usr/share/postgresql/${PG_MAJOR}/extension" ] \
   && ls "/usr/share/postgresql/${PG_MAJOR}/extension"/vector.control >/dev/null 2>&1; then
    pass "pgvector extension files are installed"
else
    check "pgvector extension files not found for PostgreSQL ${PG_MAJOR} (install postgresql-${PG_MAJOR}-pgvector matching the existing cluster)"
fi
available="$(pg_query "select count(*) from pg_available_extensions where name = 'vector'")"
if [ "${available:-0}" -gt 0 ] 2>/dev/null; then
    pass "vector extension is available to this cluster"
else
    warn "vector extension is not available (AI semantic search degrades gracefully)"
fi
installed="$(pg_query "select count(*) from pg_extension where extname = 'vector'")"
if [ "${installed:-0}" -gt 0 ] 2>/dev/null; then
    pass "vector extension is active in a database"
else
    info "vector extension is not created yet (no database was modified)"
fi

section "Application database (read-only, name only)"
db_name="$(env_value "${APP_ROOT}/.env" DB_DATABASE)"
if [ -z "${db_name}" ]; then
    warn "DB_DATABASE is not set in .env (value not shown anyway)"
else
    info "Configured database: ${db_name}"
    if [ -n "$(pg_query "select 1 from pg_database where datname = '${db_name//\'/\'\'}'")" ]; then
        pass "Configured database exists (preserved, never recreated)"
    else
        warn "Configured database not found on this server"
    fi
fi

section "Schema compatibility (read-only)"
if [ -f "${APP_ROOT}/yii" ]; then
    if new="$( cd "${APP_ROOT}" && php yii migrate/new --interactive=0 2>&1 )"; then
        if [ -z "$(printf '%s' "${new}" | grep -v '^[[:space:]]*$')" ]; then
            pass "Migration history readable; no pending migrations"
        else
            check "Pending migrations exist (apply only after a verified backup and approval):"
            printf '%s\n' "${new}" | grep -v '^[[:space:]]*$' | sed -E 's/^/      /' | head -n 20
        fi
    else
        reason="$(printf '%s' "${new}" | grep -v '^[[:space:]]*$' | tail -n 1 | cut -c1-160)"
        fail "Could not read migration history: ${reason}"
    fi
else
    warn "Console entry point 'yii' missing (run php init first); schema check skipped"
fi

section "Embedding compatibility (expected)"
info "Embedding dimension expected by the application: ${EMBED_DIM}"
info "Verification requires the vector extension and the indexed table (run after deployment):"
info "  SELECT extversion FROM pg_extension WHERE extname = 'vector';"
info "  -- column dimension and HNSW cosine index are checked by the AI service tests"

info "Never restore a dump over the existing database; back up and test migrations in isolation first."
finish
