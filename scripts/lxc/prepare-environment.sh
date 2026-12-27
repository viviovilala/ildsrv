#!/usr/bin/env bash
# prepare-environment.sh - ONE command to prepare the native LXC environment.
#
# Modes (default: --check, read-only):
#   --check     diagnose only; never changes anything
#   --plan      show exactly which actions --install would take
#   --install   install only missing packages after an explicit approval
#   --verify    re-run the checks after an installation
#
# Safety:
#   - never upgrades the OS, never removes packages, never replaces an existing
#     PHP/Apache/PostgreSQL installation, never restarts unrelated services;
#   - the package list is simulated with apt first and only approved packages
#     are installed;
#   - output is sanitized: no .env values, no secrets.
#
# Usage: sudo bash scripts/lxc/prepare-environment.sh [--check|--plan|--install|--verify]
set +x
set -euo pipefail
umask 077

# shellcheck source=_common.sh
. "$(dirname "$0")/_common.sh"

# Required runtime packages (Debian/Ubuntu names).
REQUIRED_PACKAGES="
apache2
libapache2-mod-fcgid
php
php-cli
php-fpm
php-pgsql
php-mbstring
php-intl
php-gd
php-zip
php-curl
php-xml
php-opcache
postgresql
postgresql-client
composer
curl
git
unzip
ca-certificates
python3
python3-venv
python3-pip
poppler-utils
tesseract-ocr
tesseract-ocr-ind
tesseract-ocr-eng
"

MIN_RAM_MB=2048
MIN_DISK_MB=4096

for arg in "$@"; do
    case "${arg}" in
        --check) set_mode check ;;
        --plan) set_mode plan ;;
        --install) set_mode install ;;
        --verify) set_mode verify ;;
        -h|--help)
            sed -n '2,20p' "$0" | sed -E 's/^# ?//'
            exit "${EXIT_OK}"
            ;;
        *) fail "Unknown argument: ${arg}"; exit "${EXIT_USAGE}" ;;
    esac
done

require_linux
info "Mode: ${MODE}"

# ---------------------------------------------------------------------------
section "1. Operating system"
# ---------------------------------------------------------------------------
os_name="$(os_id) $(os_codename)"
if [ "$(os_support)" = "ok" ]; then
    pass "Compatible OS family: ${os_name}"
else
    fail "Unsupported OS '${os_name}' (expected Debian or Ubuntu)"
    info "No changes were made. Use a supported LXC template."
    finish
fi
info "Kernel: $(uname -r) · Architecture: $(uname -m)"

# ---------------------------------------------------------------------------
section "2. Repository identity"
# ---------------------------------------------------------------------------
if [ -f "${APP_ROOT}/composer.json" ] && [ -d "${APP_ROOT}/frontend" ] && [ -d "${APP_ROOT}/ai-service" ]; then
    pass "Repository root detected: JDIH Yii2 application + ai-service"
else
    fail "This does not look like the JDIH repository (${APP_ROOT})"
    finish
fi

# ---------------------------------------------------------------------------
section "3. Privileges"
# ---------------------------------------------------------------------------
if [ "$(id -u)" -eq 0 ]; then
    pass "Running as root (apt and systemctl are possible)"
else
    if is_install; then
        fail "Install mode needs root: sudo bash $0 --install"
        exit "${EXIT_PRECHECK}"
    fi
    info "Not root: read-only checks still work; installation would need sudo"
fi

# ---------------------------------------------------------------------------
section "4. Resources"
# ---------------------------------------------------------------------------
ram_mb="$(awk '/^MemTotal:/ {printf "%d", $2 / 1024}' /proc/meminfo 2>/dev/null || echo 0)"
disk_mb="$(df -Pm / 2>/dev/null | awk 'NR == 2 {print $4}' || echo 0)"
if [ "${ram_mb:-0}" -ge "${MIN_RAM_MB}" ]; then
    pass "RAM: ${ram_mb} MB (>= ${MIN_RAM_MB} MB)"
else
    warn "RAM: ${ram_mb} MB (< ${MIN_RAM_MB} MB recommended)"
fi
if [ "${disk_mb:-0}" -ge "${MIN_DISK_MB}" ]; then
    pass "Free disk: ${disk_mb} MB (>= ${MIN_DISK_MB} MB)"
else
    warn "Free disk: ${disk_mb} MB (< ${MIN_DISK_MB} MB recommended)"
fi

# ---------------------------------------------------------------------------
section "5. Existing application services (reported, never restarted)"
# ---------------------------------------------------------------------------
for svc in apache2 postgresql; do
    if have systemctl; then
        state="$(systemctl is-active "${svc}" 2>/dev/null || true)"
        if [ "${state}" = "active" ]; then
            pass "${svc} is active (left running)"
        else
            info "${svc}: ${state:-unknown}"
        fi
    else
        info "systemctl unavailable; cannot query ${svc}"
    fi
done

# ---------------------------------------------------------------------------
section "6. PHP and extensions"
# ---------------------------------------------------------------------------
REQUIRED_EXT="pdo pdo_pgsql pgsql mbstring curl intl gd zip xml openssl fileinfo opcache"
if have php; then
    php_version="$(php -r 'echo PHP_VERSION;' 2>/dev/null || echo unknown)"
    info "PHP CLI: ${php_version}"
    if php -r 'exit(version_compare(PHP_VERSION, "8.1", ">=") ? 0 : 1);' 2>/dev/null; then
        pass "PHP CLI >= 8.1"
    else
        fail "PHP CLI < 8.1"
    fi
    installed_ext="$(php -m 2>/dev/null || true)"
    for ext in ${REQUIRED_EXT}; do
        if printf '%s\n' "${installed_ext}" | grep -qx "${ext}"; then
            pass "php ext ${ext}"
        else
            fail "php ext ${ext} missing"
        fi
    done
else
    fail "php is not installed"
fi
# Apache may use mod_php or PHP-FPM; both runtimes are checked when present.
if have apache2 && have apache2ctl; then
    apache_php="$(apache2ctl -M 2>/dev/null | grep -Eo 'php[0-9._]*_module' | head -n 1 || true)"
    if [ -n "${apache_php}" ]; then
        pass "Apache PHP handler: ${apache_php}"
    elif apache2ctl -M 2>/dev/null | grep -q proxy_fcgi_module && ls /run/php/php*-fpm.sock >/dev/null 2>&1; then
        pass "Apache PHP handler: proxy_fcgi + PHP-FPM socket"
    else
        fail "Apache has no usable PHP handler (mod_php or proxy_fcgi + php-fpm)"
    fi
fi

# ---------------------------------------------------------------------------
section "7. Apache modules"
# ---------------------------------------------------------------------------
if have apache2ctl; then
    loaded="$(apache2ctl -M 2>/dev/null || true)"
    for mod in rewrite headers proxy proxy_fcgi env; do
        if printf '%s\n' "${loaded}" | grep -qw "${mod}_module"; then
            pass "Apache module ${mod}"
        else
            warn "Apache module ${mod} not enabled"
        fi
    done
else
    warn "apache2ctl unavailable"
fi

# ---------------------------------------------------------------------------
section "8. PostgreSQL server"
# ---------------------------------------------------------------------------
if have psql; then
    pass "PostgreSQL client: $(psql --version 2>/dev/null | sed -E 's/^psql \(PostgreSQL\) //')"
else
    fail "psql is not installed"
fi
if have pg_isready && pg_isready -q 2>/dev/null; then
    pass "PostgreSQL is accepting connections"
else
    info "PostgreSQL is not accepting connections right now"
fi
if have pg_config 2>/dev/null; then
    info "Server version: $(pg_config --version 2>/dev/null | head -n 1)"
fi
info "pgvector and database compatibility: see scripts/lxc/check-database.sh"

# ---------------------------------------------------------------------------
section "9-10. Missing packages and simulation"
# ---------------------------------------------------------------------------
missing=""
if have dpkg-query; then
    for pkg in ${REQUIRED_PACKAGES}; do
        if dpkg-query -W -f='${Status}' "${pkg}" 2>/dev/null | grep -q "install ok installed"; then
            :
        else
            missing="${missing} ${pkg}"
        fi
    done
fi
if [ -z "${missing}" ]; then
    pass "All required packages are installed"
else
    info "Missing packages:${missing}"
    if have apt-get; then
        # Dry run: apt prints what it would install and changes nothing.
        # shellcheck disable=SC2086
        if apt-get -s install --no-install-recommends ${missing} >/dev/null 2>&1; then
            pass "apt simulation succeeded for the missing packages"
        else
            warn "apt simulation failed (check sources.list / apt update)"
        fi
    else
        warn "apt-get unavailable"
    fi
fi

# ---------------------------------------------------------------------------
section "11-13. Installation (only with --install)"
# ---------------------------------------------------------------------------
if [ "${MODE}" != "install" ]; then
    info "Nothing was installed in ${MODE} mode."
    if [ -n "${missing}" ]; then
        info "To install the missing packages after review: sudo bash $0 --install"
    fi
elif [ -z "${missing}" ]; then
    info "Nothing to install."
else
    require_root
    # Explicit local approval: --install is the approval, and apt shows the
    # exact list. Existing packages are never upgraded or removed.
    export DEBIAN_FRONTEND=noninteractive
    missing_flagged=""
    for pkg in ${missing}; do missing_flagged="${missing_flagged} ${pkg}+"; done
    info "Installing only:${missing}"
    # shellcheck disable=SC2086
    if apt-get install -y --no-install-recommends --no-upgrade ${missing_flagged}; then
        pass "Package installation finished"
    else
        fail "Package installation failed (no existing package was removed)"
        finish
    fi
        if have apt-mark 2>/dev/null; then
        info "Existing package versions were kept (--no-upgrade)."
    fi
fi

# ---------------------------------------------------------------------------
section "14. Sanitized readiness report"
# ---------------------------------------------------------------------------
if have php; then
    php -r 'exit(version_compare(PHP_VERSION, "8.1", ">=") ? 0 : 1);' 2>/dev/null \
        && pass "PHP runtime ready" || fail "PHP runtime not ready"
fi
have composer && pass "Composer ready" || fail "Composer missing"
have python3 && pass "Python3 ready" || fail "Python3 missing"
have psql && pass "PostgreSQL client ready" || fail "PostgreSQL client missing"
have tesseract && pass "OCR (tesseract) ready" || warn "OCR (tesseract) missing: AI PDF extraction limited"
have pdftotext && pass "PDF text extraction (poppler) ready" || warn "poppler-utils missing: AI PDF extraction limited"

info "Separate steps after this script:"
info "  AI service  : bash scripts/lxc/setup-ai-service.sh --yes"
info "  Database    : bash scripts/lxc/check-database.sh (read-only)"
info "  Deployment  : bash scripts/lxc/finalize.sh plan /opt/ildsrv <SHA40>"

finish
