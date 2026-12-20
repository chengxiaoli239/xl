#!/usr/bin/env bash
set -euo pipefail

usage() {
  echo "Usage: $0 check|roll ROOT RELEASE PHP SUPERVISORCTL SUPERVISOR_CONFIG [TIMEOUT_SECONDS]" >&2
  exit 2
}

[[ $# -ge 6 && $# -le 7 ]] || usage
MODE="$1"
ROOT="$(readlink -f "$2")"
RELEASE="$3"
PHP="$4"
SUPERVISORCTL="$5"
SUPERVISOR_CONFIG="$6"
TIMEOUT_SECONDS="${7:-300}"
SUDO_BIN="${LOTTERY_XL_SUDO_BIN:-sudo}"
PROC_ROOT="${LOTTERY_XL_PROC_ROOT:-/proc}"

[[ "$MODE" == "check" || "$MODE" == "roll" ]] || usage
[[ "$RELEASE" =~ ^[a-z0-9][a-z0-9-]{2,79}$ ]] || usage
[[ "$TIMEOUT_SECONDS" =~ ^[0-9]+$ ]] || usage
(( TIMEOUT_SECONDS >= 10 && TIMEOUT_SECONDS <= 1800 )) || usage

TARGET="$(readlink -f "$ROOT/releases/$RELEASE")"
CURRENT="$(readlink -f "$ROOT/current")"
PHP_REAL="$(readlink -f "$PHP")"
[[ -d "$TARGET" && "$CURRENT" == "$TARGET" ]] || {
  echo "current does not point to requested release $RELEASE" >&2
  exit 10
}
[[ -x "$PHP_REAL" ]] && \
  "$SUDO_BIN" -n test -x "$SUPERVISORCTL" && \
  "$SUDO_BIN" -n test -f "$SUPERVISOR_CONFIG" || {
  echo "PHP or Supervisor control path is unavailable" >&2
  exit 11
}

supervisor() {
  "$SUDO_BIN" -n "$SUPERVISORCTL" -c "$SUPERVISOR_CONFIG" "$@"
}

process_link() {
  local pid="$1" link="$2"
  "$SUDO_BIN" -n readlink -f "$PROC_ROOT/$pid/$link"
}

status_all() {
  supervisor status | awk '$1 ~ /^xl_queue/ { pid = $4; sub(/,/, "", pid); print $1 "|" $2 "|" pid }'
}

status_one() {
  local name="$1"
  supervisor status "$name" | awk 'NR == 1 { pid = $4; sub(/,/, "", pid); print $1 "|" $2 "|" pid; exit }'
}

verify_pid() {
  local name="$1" pid="$2" cwd exe
  [[ "$pid" =~ ^[0-9]+$ ]] || {
    echo "invalid PID for $name" >&2
    return 1
  }
  cwd="$(process_link "$pid" cwd)"
  exe="$(process_link "$pid" exe)"
  [[ "$cwd" == "$TARGET" && "$exe" == "$PHP_REAL" ]] || {
    echo "$name PID $pid is not on $RELEASE with $PHP_REAL: cwd=$cwd exe=$exe" >&2
    return 1
  }
}

BEFORE=()
while IFS= read -r record; do
  [[ -n "$record" ]] && BEFORE+=("$record")
done < <(status_all)
(( ${#BEFORE[@]} > 0 )) || {
  echo "Supervisor reported no lottery queue consumers" >&2
  exit 12
}

for record in "${BEFORE[@]}"; do
  IFS='|' read -r name state pid <<< "$record"
  [[ "$state" == "RUNNING" ]] || {
    echo "queue consumer is not running: $name ($state)" >&2
    exit 13
  }
  cwd="$(process_link "$pid" cwd)"
  exe="$(process_link "$pid" exe)"
  [[ "$cwd" == "$ROOT/releases/"* && "$exe" == "$PHP_REAL" ]] || {
    echo "queue consumer is outside release tree or uses another PHP: $name PID $pid cwd=$cwd exe=$exe" >&2
    exit 14
  }
  printf 'queue %s PID %s release=%s PHP=%s\n' "$name" "$pid" "${cwd##*/}" "$exe"
done

[[ "$MODE" == "roll" ]] || exit 0

rotate() {
  local name="$1" old_pid state line new_pid deadline
  line="$(status_one "$name")"
  IFS='|' read -r _ state old_pid <<< "$line"
  [[ "$state" == "RUNNING" && "$old_pid" =~ ^[0-9]+$ ]] || {
    echo "queue consumer is not running before rotation: $name ($state)" >&2
    return 1
  }
  if [[ "$(process_link "$old_pid" cwd)" == "$TARGET" ]]; then
    printf 'queue %s already uses %s\n' "$name" "$RELEASE"
    return 0
  fi
  printf 'sending SIGTERM to %s PID %s after current job\n' "$name" "$old_pid"
  "$SUDO_BIN" -n kill -TERM "$old_pid"
  deadline=$((SECONDS + TIMEOUT_SECONDS))
  while (( SECONDS < deadline )); do
    line="$(status_one "$name" || true)"
    IFS='|' read -r _ state new_pid <<< "$line"
    if [[ "$state" == "RUNNING" && "$new_pid" =~ ^[0-9]+$ && "$new_pid" != "$old_pid" ]]; then
      verify_pid "$name" "$new_pid"
      printf 'queue %s ready with PID %s\n' "$name" "$new_pid"
      return 0
    fi
    if [[ "$state" == "FATAL" || "$state" == "STOPPED" ]]; then
      echo "Supervisor failed to restart $name ($state)" >&2
      return 1
    fi
    sleep 1
  done
  echo "timed out waiting for $name to finish and restart" >&2
  return 1
}

for scheduler_pass in 0 1; do
  for record in "${BEFORE[@]}"; do
    IFS='|' read -r name state pid <<< "$record"
    is_scheduler=0
    [[ "${name%%:*}" == "xl_queue_monitor_scheduler" ]] && is_scheduler=1
    [[ "$is_scheduler" == "$scheduler_pass" ]] || continue
    rotate "$name" "$pid"
  done
done

AFTER=()
while IFS= read -r record; do
  [[ -n "$record" ]] && AFTER+=("$record")
done < <(status_all)
(( ${#AFTER[@]} == ${#BEFORE[@]} )) || {
  echo "queue consumer count changed during rotation" >&2
  exit 15
}
for record in "${AFTER[@]}"; do
  IFS='|' read -r name state pid <<< "$record"
  [[ "$state" == "RUNNING" ]] || {
    echo "queue consumer is not healthy after rotation: $name ($state)" >&2
    exit 16
  }
  verify_pid "$name" "$pid"
done
printf 'all %s queue consumers now use %s\n' "${#AFTER[@]}" "$RELEASE"
