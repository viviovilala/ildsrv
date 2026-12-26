#!/usr/bin/env bash
# install-dependencies.sh - install the native LXC stack with apt.
#
# Idempotent: apt/dpkg skip packages that are already installed. Requires root
# and an explicit --yes confirmation because it changes the system.
#
# Installs: Apache2 + PHP-FPM, PostgreSQL, Composer, Python3 venv.
# Does NOT install Ollama (the AI backend is separate and optional).
#
# Usage: sudo bash scripts/lxc/install-dependencies.sh --yes
set -euo pipefail

# shellcheck source=_common.sh
. "$(dirname "$0")/_common.sh"

if [ "${1:-}" != "--yes" ]; then
    info "This script installs system packages and changes the container."
    info "Re-run with --yes to confirm: sudo bash $0 --yes"
    exit "${EXIT_USAGE}"
fi

require_linux
require_root

section "Installing packages (already-installed ones are skipped)"
export DEBIAN_FRONTEND=noninteractive
apt-get update -qq
apt-get install -y --no-install-recommends \
    apache2 libapache2-mod-fcgid \
    php php-cli php-fpm php-pgsql php-mbstring php-intl php-gd php-zip \
    php-curl php-xml php-opcache \
    postgresql postgresql-client \
    composer curl git unzip ca-certificates \
    python3 python3-venv python3-pip \
    poppler-utils tesseract-ocr tesseract-ocr-ind tesseract-ocr-eng

pass "Package installation finished"

section "Enabling Apache modules (idempotent)"
a2enmod -q rewrite headers proxy proxy_fcgi env
pass "Apache modules enabled"

section "Verifying"
if php -m | grep -qx pdo_pgsql; then
    pass "PHP pdo_pgsql available"
else
    fail "PHP pdo_pgsql still missing"
fi

if have composer; then
    pass "Composer available"
else
    fail "Composer is not on PATH"
fi

finish
