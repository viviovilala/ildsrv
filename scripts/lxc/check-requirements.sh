#!/usr/bin/env bash
# check-requirements.sh - read-only verification of the native LXC stack.
#
# Checks the required PHP extensions, PostgreSQL client and Python version
# without installing anything. Exit code is 0 only when every required item is
# present.
#
# Usage: bash scripts/lxc/check-requirements.sh
set -euo pipefail

# shellcheck source=_common.sh
. "$(dirname "$0")/_common.sh"

PHP_MIN="8.1"
PYTHON_MIN="3.10"
PG_MIN="13"

section "PHP"
if have php; then
    php_version="$(php -r 'echo PHP_VERSION;' 2>/dev/null)"
    info "PHP ${php_version}"
    if php -r "exit(version_compare(PHP_VERSION, '${PHP_MIN}', '>=') ? 0 : 1);" 2>/dev/null; then
        pass "PHP >= ${PHP_MIN}"
    else
        fail "PHP < ${PHP_MIN} (found ${php_version})"
    fi
    for ext in pdo pdo_pgsql pgsql mbstring intl gd zip curl openssl json session dom; do
        if php -m 2>/dev/null | grep -qx "${ext}"; then
            pass "PHP extension ${ext}"
        else
            fail "PHP extension ${ext} missing"
        fi
    done
else
    fail "php is not installed"
fi

section "Composer"
if have composer; then
    pass "composer $(composer --version 2>/dev/null | sed -E 's/^Composer version ([^ ]+).*/\1/')"
else
    fail "composer is not installed"
fi

section "PostgreSQL client"
if have psql; then
    pg_version="$(psql --version 2>/dev/null | sed -E 's/^psql \(PostgreSQL\) ([0-9]+).*/\1/')"
    info "psql major ${pg_version}"
    if [ "${pg_version:-0}" -ge "${PG_MIN}" ] 2>/dev/null; then
        pass "PostgreSQL client >= ${PG_MIN}"
    else
        warn "PostgreSQL client older than ${PG_MIN}"
    fi
    if have pg_isready; then
        if pg_isready -q 2>/dev/null; then
            pass "Local PostgreSQL accepts connections"
        else
            check "Local PostgreSQL is not accepting connections yet"
        fi
    fi
else
    fail "psql is not installed"
fi

section "Python (AI service)"
if have python3; then
    py_version="$(python3 -c 'import sys; print(".".join(map(str, sys.version_info[:3])))')"
    info "python3 ${py_version}"
    if python3 -c "import sys; sys.exit(0 if sys.version_info >= (3, 10) else 1)"; then
        pass "Python >= ${PYTHON_MIN}"
    else
        fail "Python < ${PYTHON_MIN}"
    fi
    if python3 -c 'import venv' 2>/dev/null; then
        pass "python3-venv module available"
    else
        fail "python3-venv module missing (apt install python3-venv)"
    fi
else
    fail "python3 is not installed"
fi

section "Web server"
if have apache2; then
    pass "apache2 $(apache2 -v 2>/dev/null | head -n 1 | sed -E 's/^Server version: //')"
    if have apache2ctl; then
        if apache2ctl -M 2>/dev/null | grep -qw rewrite_module; then
            pass "Apache mod_rewrite enabled"
        else
            fail "Apache mod_rewrite is not enabled (a2enmod rewrite)"
        fi
        if apache2ctl -M 2>/dev/null | grep -qw headers_module; then
            pass "Apache mod_headers enabled"
        else
            warn "Apache mod_headers is not enabled (recommended)"
        fi
        # mod_proxy_fcgi or mod_php: at least one PHP handler is needed.
        if apache2ctl -M 2>/dev/null | grep -Eq 'proxy_fcgi_module|php[0-9._]*_module'; then
            pass "Apache has a PHP handler module"
        else
            fail "Apache has no PHP handler (php-fpm + proxy_fcgi, or mod_php)"
        fi
    fi
else
    fail "apache2 is not installed"
fi

section "Docker (must not be required)"
if have docker; then
    info "docker is present but is NOT used by the native deployment"
else
    pass "docker is absent, as expected for the native deployment"
fi

finish
