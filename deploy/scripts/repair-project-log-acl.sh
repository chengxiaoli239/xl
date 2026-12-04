#!/usr/bin/env bash
set -euo pipefail

LOG_ROOT=/www/log/lottery_xl
BACKUP_ROOT=/home/ec2-user/backups

if [[ "${1:-}" == "--restore" ]]; then
  [[ $# -eq 2 && "$2" == "$BACKUP_ROOT"/lottery-xl-log-acl-*.getfacl.gz ]] || {
    echo "Usage: sudo $0 --restore /home/ec2-user/backups/lottery-xl-log-acl-TIMESTAMP.getfacl.gz" >&2
    exit 2
  }
  [[ -r "$2" ]] || { echo "ACL backup is not readable" >&2; exit 2; }
  gzip -dc "$2" | setfacl --restore=-
  exit 0
fi

[[ $# -eq 0 && $EUID -eq 0 ]] || {
  echo "Usage: sudo $0" >&2
  exit 2
}
id www >/dev/null
id ec2-user >/dev/null
command -v setfacl >/dev/null
command -v getfacl >/dev/null
[[ -d "$LOG_ROOT" ]]
if [[ ! -d "$BACKUP_ROOT" ]]; then
  install -d -o ec2-user -g ec2-user -m 0700 "$BACKUP_ROOT"
fi
BACKUP="$BACKUP_ROOT/lottery-xl-log-acl-$(date +%Y%m%d-%H%M%S).getfacl.gz"
getfacl -Rp "$LOG_ROOT" | gzip -c > "$BACKUP"
chmod 0600 "$BACKUP"
changed=0
restore_on_error() {
  code=$?
  if [[ "$changed" == "1" ]]; then
    gzip -dc "$BACKUP" | setfacl --restore=- || echo "ACL restore failed; backup=$BACKUP" >&2
  fi
  exit "$code"
}
trap restore_on_error ERR

# Grant only the PHP worker and web accounts access to this project's log tree.
# The project root default ACL propagates to future date/category directories.
changed=1
setfacl -R -m u:www:rwX,u:ec2-user:rwX "$LOG_ROOT"
setfacl -m d:u:www:rwx,d:u:ec2-user:rwx "$LOG_ROOT"
find "$LOG_ROOT" -type d -exec setfacl -m d:u:www:rwx,d:u:ec2-user:rwx {} +

SMOKE="$(sudo -u ec2-user mktemp -d "$LOG_ROOT/.acl-smoke.XXXXXX")"
trap 'unlink "$SMOKE/by-ec2.log" 2>/dev/null || true; unlink "$SMOKE/by-www.log" 2>/dev/null || true; unlink "$SMOKE/by-ec2/app.log" 2>/dev/null || true; unlink "$SMOKE/by-www/app.log" 2>/dev/null || true; rmdir "$SMOKE/by-ec2" 2>/dev/null || true; rmdir "$SMOKE/by-www" 2>/dev/null || true; rmdir "$SMOKE" 2>/dev/null || true' EXIT
# mktemp creates mode 0700 and masks inherited default ACLs; grant the same
# narrow shared access on this disposable test directory before testing children.
setfacl -m u:www:rwx,u:ec2-user:rwx,d:u:www:rwx,d:u:ec2-user:rwx "$SMOKE"
sudo -u ec2-user mkdir "$SMOKE/by-ec2"
sudo -u www sh -c 'printf "web\n" > "$1/by-ec2.log"; printf "web\n" >> "$1/by-ec2/app.log"' sh "$SMOKE/by-ec2"
sudo -u ec2-user sh -c 'printf "worker\n" >> "$1/by-ec2.log"; printf "worker\n" >> "$1/by-ec2/app.log"' sh "$SMOKE"
sudo -u www test "$(wc -l < "$SMOKE/by-ec2.log")" -eq 2
sudo -u ec2-user mkdir "$SMOKE/by-www"
sudo -u ec2-user sh -c 'printf "worker\n" > "$1/by-www.log"; printf "worker\n" >> "$1/by-www/app.log"' sh "$SMOKE/by-www"
sudo -u www sh -c 'printf "web\n" >> "$1/by-www.log"; printf "web\n" >> "$1/by-www/app.log"' sh "$SMOKE"
sudo -u ec2-user test "$(wc -l < "$SMOKE/by-www.log")" -eq 2
echo "ACL shared-write smoke test passed; backup=$BACKUP"
changed=0
trap - ERR
