#!/usr/bin/env bash
# check-environment.sh - read-only report of the native LXC environment.
#
# A thin, always read-only entry point over prepare-environment.sh --check.
# Never installs, starts or stops anything.
#
# Usage: bash scripts/lxc/check-environment.sh
set +x
set -euo pipefail
umask 077

# shellcheck source=_common.sh
. "$(dirname "$0")/_common.sh"

exec bash "${LXC_SCRIPT_DIR}/prepare-environment.sh" --check
