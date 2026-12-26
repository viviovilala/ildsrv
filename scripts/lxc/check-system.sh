#!/usr/bin/env bash
# check-system.sh - read-only host diagnostics for the native LXC deployment.
#
# Reports OS, resources, running services and ports. Changes nothing, prints no
# secrets, and never starts or stops a service.
#
# Usage: bash scripts/lxc/check-system.sh
set -euo pipefail

# shellcheck source=_common.sh
. "$(dirname "$0")/_common.sh"

section "Operating system"
if [ -r /etc/os-release ]; then
    # shellcheck disable=SC1091
    . /etc/os-release
    info "Distribution: ${PRETTY_NAME:-unknown}"
else
    warn "/etc/os-release not found"
fi
info "Kernel: $(uname -r)"
info "Architecture: $(uname -m)"
info "Hostname: $(hostname)"
info "Container hint: $([ -f /.dockerenv ] && echo docker || (grep -qa container=lxc /proc/1/environ 2>/dev/null && echo lxc || echo none-detected))"

section "Resources"
info "CPU cores: $(nproc)"
if have free; then
    free -h 2>/dev/null | awk '/^Mem:/ {print "INFO  Memory: " $3 " used / " $2 " total"}'
    free -h 2>/dev/null | awk '/^Swap:/ {print "INFO  Swap:   " $3 " used / " $2 " total"}'
else
    warn "free command missing"
fi
if have df; then
    df -h / 2>/dev/null | awk 'NR == 2 {print "INFO  Disk (/): " $3 " used / " $2 " total (" $5 ")"}'
    # Warn when the filesystem is more than 90% full.
    df -P / 2>/dev/null | awk 'NR == 2 {gsub("%", "", $5); if ($5 + 0 >= 90) print "FAIL  Disk usage is " $5 "% (>= 90%)"}'
fi
info "Uptime: $(uptime -p 2>/dev/null || cut -d. -f1 /proc/uptime)"

section "Time"
info "Timezone: $(cat /etc/timezone 2>/dev/null || timedatectl show -p Timezone --value 2>/dev/null || echo unknown)"
info "UTC now: $(date -u '+%Y-%m-%d %H:%M:%S')"
if have timedatectl; then
    if timedatectl show -p NTPSynchronized --value 2>/dev/null | grep -q yes; then
        pass "Clock is NTP-synchronized"
    else
        warn "Clock is not reported as NTP-synchronized"
    fi
fi

section "Required services"
for svc in apache2 postgresql; do
    if have systemctl; then
        state="$(systemctl is-active "$svc" 2>/dev/null || true)"
        if [ "$state" = "active" ]; then
            pass "${svc} is active"
        else
            warn "${svc} is ${state:-unknown}"
        fi
    else
        warn "systemctl not available; cannot query ${svc}"
    fi
done
# The AI service is optional at this layer: report its state, do not fail.
if have systemctl; then
    ai_state="$(systemctl is-active jdih-ai 2>/dev/null || true)"
    info "jdih-ai service: ${ai_state:-not-installed}"
fi

section "Listening ports (local sockets only)"
if have ss; then
    ss -ltnp 2>/dev/null | awk 'NR == 1 || $4 ~ /:(80|443|5432|8010|8080|18010)$/' || true
elif have netstat; then
    netstat -ltnp 2>/dev/null | awk 'NR <= 2 || $4 ~ /:(80|443|5432|8010|8080|18010)$/' || true
else
    warn "Neither ss nor netstat is available"
fi

section "Ollama (optional local AI backend)"
if have curl; then
    if curl -fsS --max-time 3 http://127.0.0.1:11434/api/tags >/dev/null 2>&1; then
        pass "Ollama is reachable on 127.0.0.1:11434"
    else
        info "Ollama is not reachable on 127.0.0.1:11434 (Tanya AI will show the unavailable state)"
    fi
else
    warn "curl is missing"
fi

finish
