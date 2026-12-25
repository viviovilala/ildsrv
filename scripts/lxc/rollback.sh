#!/usr/bin/env bash
# rollback.sh - restore the previous Apache configuration after a failed deploy.
#
# Reads the manifest written by deploy.sh. It restores only configuration
# files; it never deletes the database, uploaded documents or .env.
#
# Usage: sudo bash scripts/lxc/rollback.sh [--backup DIR] [--yes]
set -euo pipefail

# shellcheck source=_common.sh
. "$(dirname "$0")/_common.sh"

BACKUP_DIR=""
CONFIRM=0
while [ $# -gt 0 ]; do
    case "$1" in
        --backup) BACKUP_DIR="$2"; shift 2 ;;
        --yes) CONFIRM=1; shift ;;
        *) fail "Unknown argument: $1"; exit "${EXIT_USAGE}" ;;
    esac
done

require_linux
require_root

if [ -z "${BACKUP_DIR}" ]; then
    # Latest backup directory written by deploy.sh.
    BACKUP_DIR="$(ls -1d /var/backups/jdih/*/ 2>/dev/null | sort | tail -n 1 || true)"
    BACKUP_DIR="${BACKUP_DIR%/}"
fi

if [ -z "${BACKUP_DIR}" ] || [ ! -d "${BACKUP_DIR}" ]; then
    fail "No backup directory found; nothing to roll back"
    finish
fi

section "Rollback from ${BACKUP_DIR}"
if [ -r "${BACKUP_DIR}/manifest.txt" ]; then
    info "Manifest:"
    sed -E 's/^/      /' "${BACKUP_DIR}/manifest.txt"
else
    warn "Manifest missing; only the vhost will be restored"
fi

if [ "${CONFIRM}" -ne 1 ]; then
    info "Re-run with --yes to restore this configuration."
    exit "${EXIT_USAGE}"
fi

VHOST="/etc/apache2/sites-available/jdih.conf"
if [ -f "${BACKUP_DIR}/jdih.conf" ]; then
    cp "${BACKUP_DIR}/jdih.conf" "${VHOST}"
    pass "Restored ${VHOST}"
else
    warn "No saved vhost; leaving ${VHOST} unchanged"
fi

if apache2ctl configtest 2>/dev/null; then
    systemctl reload apache2
    pass "Apache reloaded with the restored configuration"
else
    fail "Restored configuration is invalid; Apache was not reloaded"
fi

info "The database, uploaded documents and .env were left untouched."
finish
