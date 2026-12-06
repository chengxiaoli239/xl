#!/usr/bin/env bash
set -euo pipefail

# Minimal SSH-only publisher for this Yii2 release tree. It never builds a
# release from the full checkout: callers provide an explicit file manifest.
usage() {
  echo "Usage: $0 --deploy|--rollback MANIFEST RELEASE EXPECTED_CURRENT" >&2
  exit 2
}

[[ $# -eq 4 ]] || usage
MODE="$1"
MANIFEST="$2"
RELEASE_NAME="$3"
EXPECTED_CURRENT="$4"
SSH_HOST="${LOTTERY_XL_SSH_HOST:-cp01}"
REMOTE_ROOT="${LOTTERY_XL_REMOTE_ROOT:-/www/wwwroot/lt/lottery_xl}"
REMOTE_PHP="${LOTTERY_XL_REMOTE_PHP:-/www/server/php/84/bin/php}"
FORWARD_ONLY="${LOTTERY_XL_FORWARD_ONLY:-0}"
ROOT="$(git rev-parse --show-toplevel)"
SOURCE_ROOT="${LOTTERY_XL_SOURCE_ROOT:-$ROOT}"

[[ "$MODE" == "--deploy" || "$MODE" == "--rollback" ]] || usage
[[ "$FORWARD_ONLY" == "0" || "$FORWARD_ONLY" == "1" ]] || { echo "Invalid forward-only setting" >&2; exit 2; }
[[ "$MODE" != "--rollback" || "$FORWARD_ONLY" != "1" ]] || { echo "Rollback is disabled in forward-only mode" >&2; exit 2; }
[[ "$RELEASE_NAME" =~ ^[a-z0-9][a-z0-9-]{2,79}$ ]] || { echo "Invalid release name" >&2; exit 2; }
[[ "$EXPECTED_CURRENT" =~ ^[a-z0-9][a-z0-9-]{2,79}$ ]] || { echo "Invalid expected current release" >&2; exit 2; }
[[ -f "$MANIFEST" ]] || { echo "Manifest not found" >&2; exit 2; }

FILES=()
while IFS= read -r path || [[ -n "$path" ]]; do
  [[ "$path" =~ ^[[:space:]]*(#.*)?$ ]] && continue
  FILES+=("$path")
done < "$MANIFEST"
(( ${#FILES[@]} > 0 )) || { echo "Manifest is empty" >&2; exit 2; }
for path in "${FILES[@]}"; do
  [[ "$path" != /* && "$path" != *..* && "$path" =~ ^[A-Za-z0-9._/-]+$ ]] || {
    echo "Unsafe manifest path: $path" >&2; exit 2;
  }
  [[ -f "$SOURCE_ROOT/$path" && ! -L "$SOURCE_ROOT/$path" ]] || { echo "Missing or linked source file: $path" >&2; exit 2; }
done

if [[ "$MODE" == "--rollback" ]]; then
  [[ "$RELEASE_NAME" != "$EXPECTED_CURRENT" ]] || { echo "Rollback target equals current" >&2; exit 2; }
  ssh -o BatchMode=yes -o ConnectTimeout=10 "$SSH_HOST" bash -s -- "$REMOTE_ROOT" "$RELEASE_NAME" "$EXPECTED_CURRENT" "$REMOTE_PHP" <<'REMOTE'
set -euo pipefail
root="$1"; target="$2"; expected="$3"; php="$4"
current="$(basename "$(readlink -f "$root/current")")"
[[ "$current" == "$expected" ]]
[[ -f "$root/releases/$target/backend/web/index.php" ]]
ln -s "releases/$target" "$root/current.rollback.$$"
sudo mv -Tf "$root/current.rollback.$$" "$root/current"
sudo systemctl reload php-fpm-84.service
"$php" -l "$root/current/backend/web/index.php" >/dev/null
REMOTE
  exit 0
fi

TMP_DIR="$(mktemp -d "${TMPDIR:-/tmp}/xl-release.XXXXXX")"
ARCHIVE="$TMP_DIR/release-files.tar.gz"
trap 'unlink "$ARCHIVE" 2>/dev/null || true; rmdir "$TMP_DIR" 2>/dev/null || true' EXIT
# macOS adds Finder provenance xattrs to tar archives unless disabled; those
# headers are harmless but noisy on the Linux release host.
COPYFILE_DISABLE=1 tar -czf "$ARCHIVE" -C "$SOURCE_ROOT" "${FILES[@]}"
REMOTE_STAGE="/home/ec2-user/xl-release-${RELEASE_NAME}-$$.tar.gz"
scp -o BatchMode=yes -o ConnectTimeout=10 "$ARCHIVE" "$SSH_HOST:$REMOTE_STAGE"

ssh -o BatchMode=yes -o ConnectTimeout=10 "$SSH_HOST" bash -s -- \
  "$MODE" "$REMOTE_ROOT" "$RELEASE_NAME" "$EXPECTED_CURRENT" "$REMOTE_STAGE" "$REMOTE_PHP" "$FORWARD_ONLY" "${FILES[@]}" <<'REMOTE'
set -euo pipefail
mode="$1"; root="$2"; release="$3"; expected="$4"; archive="$5"; php="$6"; forward_only="$7"; shift 7
switched=0
rollback_on_error() {
  code=$?
  if [[ "$switched" == "1" && "$forward_only" == "1" ]]; then
    echo "deployment verification failed; kept $release active for forward repair" >&2
  elif [[ "$switched" == "1" ]]; then
    ln -s "releases/$expected" "$root/current.auto-rollback.$$"
    sudo mv -Tf "$root/current.auto-rollback.$$" "$root/current"
    sudo systemctl reload php-fpm-84.service || true
    echo "deployment verification failed; restored $expected" >&2
  fi
  exit "$code"
}
trap rollback_on_error ERR
current="$(basename "$(readlink -f "$root/current")")"
[[ "$current" == "$expected" ]] || { echo "current changed: $current" >&2; exit 20; }
candidate="$root/releases/$release"
[[ ! -e "$candidate" ]] || { echo "candidate already exists" >&2; exit 21; }
[[ -f "$root/current/backend/web/index.php" && -L "$root/current/backend/runtime" && -L "$root/current/backend/web/assets" ]]

cp -a "$(readlink -f "$root/current")" "$candidate"
tar -tzf "$archive" | while IFS= read -r item; do
  [[ "$item" != /* && "$item" != *..* ]] || { echo "unsafe archive entry" >&2; exit 22; }
done
tar -xzf "$archive" -C "$candidate" --no-same-owner
for path in "$@"; do
  [[ -f "$candidate/$path" && -r "$candidate/$path" ]]
  "$php" -l "$candidate/$path" >/dev/null
  sudo -u www test -r "$candidate/$path"
done
[[ -L "$candidate/backend/runtime" && -L "$candidate/backend/web/assets" && -f "$candidate/backend/web/index.php" ]]

if [[ "$mode" == "--deploy" ]]; then
  ln -s "releases/$release" "$root/current.next.$$"
  sudo mv -Tf "$root/current.next.$$" "$root/current"
  switched=1
  sudo systemctl reload php-fpm-84.service
  systemctl is-active --quiet php-fpm-84.service
  systemctl is-active --quiet nginx
  curl --noproxy '*' -skSf --max-time 10 --resolve xl.ylcaizhan.com:443:127.0.0.1 \
    https://xl.ylcaizhan.com/site/login -o /dev/null
  curl --noproxy '*' -sSf --max-time 10 -H 'Host: xl.ylcaizhan.com' \
    http://127.0.0.1:8090/site/login -o /dev/null
  printf 'current=%s\n' "$(readlink -f "$root/current")"
fi
switched=0
trap - ERR
unlink "$archive"
REMOTE
