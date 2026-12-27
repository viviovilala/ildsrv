#!/usr/bin/env bash
# setup-ai-service.sh - install the Python AI service as a systemd unit.
#
# Idempotent. Creates a virtualenv under ai-service/.venv, installs its pinned
# requirements and (re)writes /etc/systemd/system/jdih-ai.service with
# EnvironmentFile pointing at the repository .env (which is never printed).
#
# Does NOT install or start Ollama. If Ollama is unreachable, the Yii app still
# renders Tanya AI with a readable unavailable state.
#
# Usage: sudo bash scripts/lxc/setup-ai-service.sh [--port 8010] [--yes]
set -euo pipefail

# shellcheck source=_common.sh
. "$(dirname "$0")/_common.sh"

PORT=8010
CONFIRM=0
while [ $# -gt 0 ]; do
    case "$1" in
        --port) PORT="$2"; shift 2 ;;
        --yes) CONFIRM=1; shift ;;
        *) fail "Unknown argument: $1"; exit "${EXIT_USAGE}" ;;
    esac
done

require_linux
require_root

AI_DIR="${APP_ROOT}/ai-service"
VENV="${AI_DIR}/.venv"
SERVICE_FILE="/etc/systemd/system/jdih-ai.service"

if [ ! -f "${AI_DIR}/requirements.txt" ]; then
    fail "Missing ${AI_DIR}/requirements.txt"
    finish
fi

if [ "${CONFIRM}" -ne 1 ]; then
    info "This script creates a virtualenv and a systemd unit (port ${PORT})."
    info "Re-run with --yes to confirm."
    exit "${EXIT_USAGE}"
fi

section "Python virtualenv"
if [ ! -x "${VENV}/bin/python" ]; then
    python3 -m venv "${VENV}"
    pass "Created ${VENV}"
else
    pass "Reusing existing ${VENV}"
fi
"${VENV}/bin/pip" install --quiet --upgrade pip
"${VENV}/bin/pip" install --quiet -r "${AI_DIR}/requirements.txt"
pass "Installed pinned requirements"

section "systemd unit"
if [ -f "${SERVICE_FILE}" ]; then
    cp "${SERVICE_FILE}" "${SERVICE_FILE}.bak.$(date +%Y%m%d%H%M%S)"
    info "Backed up the previous unit"
fi

# Runtime user: run as the owner of the repository when that is not root.
RUN_USER="root"
[ -d "${APP_ROOT}" ] && RUN_USER="$(stat -c '%U' "${APP_ROOT}")"

cat > "${SERVICE_FILE}" <<EOF
[Unit]
Description=JDIH AI service (FastAPI)
After=network.target postgresql.service

[Service]
Type=simple
User=${RUN_USER}
WorkingDirectory=${AI_DIR}
EnvironmentFile=-${APP_ROOT}/.env
ExecStart=${VENV}/bin/python -m uvicorn app.main:app --host 127.0.0.1 --port ${PORT}
Restart=on-failure
RestartSec=5
NoNewPrivileges=true
PrivateTmp=true

[Install]
WantedBy=multi-user.target
EOF
chmod 0644 "${SERVICE_FILE}"
pass "Wrote ${SERVICE_FILE} (user ${RUN_USER}, port ${PORT})"

systemctl daemon-reload
systemctl enable --now jdih-ai.service

section "Health"
for _ in $(seq 1 15); do
    if curl -fsS --max-time 2 "http://127.0.0.1:${PORT}/health" >/dev/null 2>&1; then
        pass "AI service health endpoint responds on 127.0.0.1:${PORT}"
        finish
    fi
    sleep 1
done
fail "AI service did not become healthy; see: journalctl -u jdih-ai -n 50"
finish
