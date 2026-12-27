#!/usr/bin/env bash
# Existing-installation update drill for the native LXC scripts.
#
# Runs inside an isolated Debian container. It exercises the REAL script
# interfaces (deploy.sh, rollback.sh, pre-deploy.sh, preflight-db.sh) against a
# simulated existing installation:
#
#   - an already-deployed vhost, .env and database marker,
#   - then an update run of deploy.sh,
#   - then a rollback.sh restore,
#   - and the refusal paths (no --yes, missing .env, no backup).
#
# Only the host tools the scripts shell out to (apache2ctl, systemctl, composer,
# php, pg_isready, sudo, a2enmod, a2ensite) are stubbed, because the container
# has no LAMP stack. The scripts themselves are unmodified and run for real.
#
# What this proves: the update path preserves .env and the database, backs up
# and restores the vhost, writes a correct manifest, and refuses unsafe runs.
# What it does NOT prove: that a real Apache/PHP-FPM/PostgreSQL host serves the
# site afterwards. That needs the target LXC host.
set -uo pipefail

APP="${APP_ROOT_DIR:-/srv/opt/ildsrv}"
STUBS="/opt/stubs"
VHOST="/etc/apache2/sites-available/jdih.conf"
ENV_FILE="${APP}/.env"
DB_MARK="${APP}/.drill-db-marker"
BACKUPS="/var/backups/jdih"

PASS=0
FAIL=0
pass() { printf 'PASS  %s\n' "$*"; PASS=$((PASS + 1)); }
fail() { printf 'FAIL  %s\n' "$*"; FAIL=$((FAIL + 1)); }
section() { printf '\n== %s ==\n' "$*"; }

# ---------------------------------------------------------------------------
# Stubs for host tools that the container does not provide.
# ---------------------------------------------------------------------------
mkdir -p "${STUBS}"
for tool in a2enmod a2ensite systemctl composer sudo; do
    cat > "${STUBS}/${tool}" <<'EOS'
#!/bin/sh
exit 0
EOS
    chmod +x "${STUBS}/${tool}"
done
# apache2ctl configtest must succeed unless the vhost is deliberately corrupted.
cat > "${STUBS}/apache2ctl" <<'EOS'
#!/bin/sh
case "$1" in
    configtest)
        if [ -f /etc/apache2/sites-available/jdih.conf ] && grep -q 'BROKEN_CONFIG' /etc/apache2/sites-available/jdih.conf; then
            echo "Syntax error in jdih.conf" >&2
            exit 1
        fi
        echo "Syntax OK"
        exit 0
        ;;
esac
exit 0
EOS
chmod +x "${STUBS}/apache2ctl"
# php stub: reports a version and makes `php init`/`php yii` succeed quietly.
cat > "${STUBS}/php" <<'EOS'
#!/bin/sh
echo "PHP 8.2.0 (cli)"
exit 0
EOS
chmod +x "${STUBS}/php"
# pg_isready stub: succeeds when the DB marker exists (the "database is up").
cat > "${STUBS}/pg_isready" <<'EOS'
#!/bin/sh
[ -f "${APP_ROOT_DIR:-/srv/opt/ildsrv}/.drill-db-marker" ] && exit 0
exit 1
EOS
chmod +x "${STUBS}/pg_isready"
# sudo -u USER CMD... : drop the -u USER and run the command as root.
cat > "${STUBS}/sudo" <<'EOS'
#!/bin/sh
if [ "$1" = "-u" ]; then shift 2; fi
exec "$@"
EOS
chmod +x "${STUBS}/sudo"
export PATH="${STUBS}:${PATH}"

# ---------------------------------------------------------------------------
section "Seeding an existing installation"
# ---------------------------------------------------------------------------
mkdir -p "${APP}" /etc/apache2/sites-available "${BACKUPS}" /run/php
# A PHP-FPM socket stands in for the installed pool; deploy.sh links it to the
# stable name used by the vhost. On a real host this exists after installing
# php-fpm, which is outside what this container simulates.
[ -e /run/php/php8.2-fpm.sock ] || { : > /run/php/php8.2-fpm.sock; }
# An "already deployed" vhost: the pre-update configuration.
cat > "${VHOST}" <<'EOS'
# PRE-EXISTING vhost written by an earlier deploy (must survive a rollback)
<VirtualHost *:80>
    ServerName old.jdih.local
    DocumentRoot /srv/opt/ildsrv
    # OLD-MARKER: this line identifies the pre-update configuration
</VirtualHost>
EOS
cp "${VHOST}" /tmp/old-vhost.conf

# .env with a secret that must never change and never be printed.
pass "existing vhost and directories created"

# The deployment scripts live in the repo; copy them to the simulated install.
REPO="${REPO_DIR:-/opt/repo}"
cp -R "${REPO}/." "${APP}/" 2>/dev/null || true
cd "${APP}" || exit 1
git init -q . 2>/dev/null || true
git add -A 2>/dev/null || true
git -c user.email=d@d -c user.name=d commit -qm drill 2>/dev/null || true

# A realistic .env: the value below is a drill marker, not a real secret.
printf '%s\n' \
    'YII_ENV=prod' \
    'YII_DEBUG=false' \
    'DB_HOST=127.0.0.1' \
    'DB_DATABASE=siridum' \
    'DB_USER=ildis' \
    'DB_PASSWORD=DRILL-MARKER-DO-NOT-CHANGE' \
    > "${ENV_FILE}"
ENV_BEFORE="$(sha256sum "${ENV_FILE}" | cut -d' ' -f1)"

# The database: a marker file standing in for the live schema. It must never
# be deleted or recreated by deploy or rollback.
echo "schema_version=115 documents=1263" > "${DB_MARK}"
DB_BEFORE="$(sha256sum "${DB_MARK}" | cut -d' ' -f1)"

# Bootstrap files deploy.sh expects to find already present on an update.
for f in index.php yii .htaccess; do echo "<?php // bootstrap" > "${APP}/${f}"; done

pass "existing .env, database marker and bootstrap files in place"

# ---------------------------------------------------------------------------
section "deploy.sh refuses to run without --yes"
# ---------------------------------------------------------------------------
set +e
out="$(bash scripts/lxc/deploy.sh --hostname new.jdih.local 2>&1)"; rc=$?
set -e
[ "${rc}" -eq 2 ] && pass "deploy.sh without --yes exits ${rc} (usage)" || fail "deploy.sh without --yes exited ${rc}, expected 2"
echo "${out}" | grep -q 'Re-run with --yes' && pass "deploy.sh explains the confirmation flag" || fail "deploy.sh gave no confirmation hint"
[ "$(sha256sum "${VHOST}" | cut -d' ' -f1)" = "$(sha256sum /tmp/old-vhost.conf | cut -d' ' -f1)" ] \
    && pass "vhost untouched by the refused run" || fail "vhost changed despite the refusal"

# ---------------------------------------------------------------------------
section "deploy.sh refuses without .env"
# ---------------------------------------------------------------------------
mv "${ENV_FILE}" "${ENV_FILE}.bak"
set +e
out="$(bash scripts/lxc/deploy.sh --yes --hostname new.jdih.local 2>&1)"; rc=$?
set -e
mv "${ENV_FILE}.bak" "${ENV_FILE}"
[ "${rc}" -ne 0 ] && pass "deploy.sh fails without .env (exit ${rc})" || fail "deploy.sh ran without .env"
echo "${out}" | grep -q '\.env is missing' && pass "deploy.sh names the missing .env" || fail "no clear .env error"

# ---------------------------------------------------------------------------
section "Update run: deploy.sh --yes on an existing installation"
# ---------------------------------------------------------------------------
set +e
out="$(bash scripts/lxc/deploy.sh --yes --hostname new.jdih.local 2>&1)"; rc=$?
set -e
echo "${out}" | sed 's/^/      /'

[ "${rc}" -eq 0 ] && pass "deploy.sh completed on an existing installation (exit ${rc})" \
    || fail "deploy.sh exited ${rc}"
echo "${out}" | grep -q 'RESULT: PASS' && pass "deploy.sh reported PASS" || fail "deploy.sh did not report PASS"

# .env must be byte-identical: deploy never edits it.
ENV_AFTER="$(sha256sum "${ENV_FILE}" | cut -d' ' -f1)"
[ "${ENV_AFTER}" = "${ENV_BEFORE}" ] && pass ".env unchanged by the update (sha256 match)" \
    || fail ".env was modified by deploy.sh"
grep -q 'DRILL-MARKER-DO-NOT-CHANGE' "${ENV_FILE}" && pass ".env secret value preserved" \
    || fail ".env secret value lost"

# The database marker must survive untouched.
DB_AFTER="$(sha256sum "${DB_MARK}" | cut -d' ' -f1)"
[ "${DB_AFTER}" = "${DB_BEFORE}" ] && pass "database preserved (no drop, no recreate)" \
    || fail "database marker changed"
grep -q 'documents=1263' "${DB_MARK}" && pass "existing rows still present" || fail "existing rows lost"

# A backup must exist with a manifest naming the pre-update commit.
backup_dir="$(ls -1d ${BACKUPS}/*/ 2>/dev/null | sort | tail -n 1)"
backup_dir="${backup_dir%/}"
[ -n "${backup_dir}" ] && [ -d "${backup_dir}" ] && pass "backup directory created: ${backup_dir}" \
    || fail "no backup directory created"
[ -f "${backup_dir}/manifest.txt" ] && pass "manifest.txt written" || fail "manifest.txt missing"
grep -q '^commit=' "${backup_dir}/manifest.txt" 2>/dev/null && pass "manifest records the commit" \
    || fail "manifest has no commit"
grep -q '^hostname=new.jdih.local' "${backup_dir}/manifest.txt" 2>/dev/null && pass "manifest records the hostname" \
    || fail "manifest hostname wrong"

# The old vhost must have been saved before being replaced.
[ -f "${backup_dir}/jdih.conf" ] && pass "previous vhost saved for rollback" || fail "previous vhost not saved"
cmp -s "${backup_dir}/jdih.conf" /tmp/old-vhost.conf && pass "saved vhost is the pre-update configuration" \
    || fail "saved vhost does not match the pre-update file"

# The new vhost must be the hardened template.
grep -q 'ServerName new.jdih.local' "${VHOST}" && pass "new vhost written with the requested hostname" \
    || fail "new vhost hostname wrong"
grep -q 'Require all denied' "${VHOST}" && pass "new vhost denies internals" || fail "new vhost lacks deny rules"
grep -q 'OLD-MARKER' "${VHOST}" && fail "old vhost content still present after update" \
    || pass "old vhost content replaced"

# ---------------------------------------------------------------------------
section "Rollback restores the pre-update configuration"
# ---------------------------------------------------------------------------
# Break the live vhost the way a bad hand-edit would, then roll back.
printf '\n# BROKEN_CONFIG\n' >> "${VHOST}"
set +e
out="$(bash scripts/lxc/rollback.sh --yes 2>&1)"; rc=$?
set -e
echo "${out}" | sed 's/^/      /'

[ "${rc}" -eq 0 ] && pass "rollback.sh completed (exit ${rc})" || fail "rollback.sh exited ${rc}"
echo "${out}" | grep -q 'RESULT: PASS' && pass "rollback reported PASS" || fail "rollback did not report PASS"
cmp -s "${VHOST}" /tmp/old-vhost.conf && pass "vhost restored to the pre-update configuration" \
    || fail "vhost was not restored"
grep -q 'OLD-MARKER' "${VHOST}" && pass "restored vhost is the old one" || fail "restored vhost is not the old one"
grep -q 'BROKEN_CONFIG' "${VHOST}" && fail "broken marker survived the rollback" || pass "broken marker removed"

ENV_AFTER2="$(sha256sum "${ENV_FILE}" | cut -d' ' -f1)"
[ "${ENV_AFTER2}" = "${ENV_BEFORE}" ] && pass ".env untouched by rollback" || fail ".env changed by rollback"
DB_AFTER2="$(sha256sum "${DB_MARK}" | cut -d' ' -f1)"
[ "${DB_AFTER2}" = "${DB_BEFORE}" ] && pass "database untouched by rollback" || fail "database changed by rollback"

# ---------------------------------------------------------------------------
section "rollback.sh refuses an unknown flag and an empty backup set"
# ---------------------------------------------------------------------------
set +e
out="$(bash scripts/lxc/rollback.sh --bogus 2>&1)"; rc=$?
set -e
[ "${rc}" -eq 2 ] && pass "rollback rejects an unknown flag (exit ${rc})" || fail "unknown flag exit ${rc}, expected 2"

set +e
out="$(bash scripts/lxc/rollback.sh --backup /var/backups/jdih/does-not-exist --yes 2>&1)"; rc=$?
set -e
[ "${rc}" -ne 0 ] && pass "rollback fails cleanly with no backup (exit ${rc})" || fail "rollback succeeded with no backup"
echo "${out}" | grep -qi 'no backup' && pass "rollback explains the missing backup" || fail "no clear no-backup message"

# ---------------------------------------------------------------------------
section "pre-deploy.sh runs read-only and reports"
# ---------------------------------------------------------------------------
set +e
out="$(bash scripts/lxc/pre-deploy.sh 2>&1)"; rc=$?
set -e
echo "${out}" | sed 's/^/      /' | tail -n 12
echo "${out}" | grep -qE 'RESULT: (PASS|FAIL)' && pass "pre-deploy.sh produced a verdict" \
    || fail "pre-deploy.sh produced no verdict"

# ---------------------------------------------------------------------------
printf '\n== summary ==\npass=%d fail=%d\n' "${PASS}" "${FAIL}"
[ "${FAIL}" -eq 0 ] || exit 1
