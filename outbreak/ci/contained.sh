#!/usr/bin/env bash
# Usage: contained.sh <command> [<arg>...]
#
# Runs a command on a hosted Linux runner in a cgroup of its own, as the gate
# holds what it starts (ADR-0158): at most MEMORY percent of the machine's
# memory with no swap, and at most PIDS processes. A mutant whose tests take
# more is killed alone, and the runner that hosts the job lives on to report
# it. Once the command ends, it prints the most memory the cgroup held and how
# often it met each cap, and exits as the command did. It needs systemd on
# cgroup v2 and `sudo` without a password, as GitHub's hosted runners have.
set -euo pipefail

MEMORY=85
PIDS=8192
GROUP=/sys/fs/cgroup/outbreak-mutants

[[ $# -gt 0 ]] || { echo "usage: contained.sh <command> [<arg>...]" >&2; exit 2; }

cap="$(awk -v share="${MEMORY}" '/^MemTotal:/ { printf "%d", $2 * 1024 * share / 100 }' /proc/meminfo)"
sudo -n mkdir -p "${GROUP}"
echo '+memory +pids' | sudo -n tee /sys/fs/cgroup/cgroup.subtree_control > /dev/null
echo "${cap}" | sudo -n tee "${GROUP}/memory.max" > /dev/null
echo 0 | sudo -n tee "${GROUP}/memory.swap.max" > /dev/null
echo "${PIDS}" | sudo -n tee "${GROUP}/pids.max" > /dev/null
echo "$$" | sudo -n tee "${GROUP}/cgroup.procs" > /dev/null

status=0
"$@" || status=$?

held="$(cat "${GROUP}/memory.peak" 2> /dev/null || echo unknown)"
memory="$(tr '\n' ' ' < "${GROUP}/memory.events")"
pids="$(tr '\n' ' ' < "${GROUP}/pids.events")"
echo "contained: ${held} bytes held at most of ${cap}; memory.events: ${memory}; pids.events: ${pids}"
exit "${status}"
