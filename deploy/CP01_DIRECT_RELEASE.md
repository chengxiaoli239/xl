# cp01 direct SSH release

The release path uses the existing `cp01` SSH alias and `BatchMode=yes`; it does not use GitHub or browser OAuth. It deploys only files listed in an explicit manifest, copies the currently serving release first, checks PHP 8.4 syntax and `www` readability, then atomically switches `current`, reloads PHP-FPM 8.4, and gracefully rotates each Yii queue consumer through Supervisor. A worker receives `SIGTERM`, finishes its current isolated job, exits, and is restarted from the new `current` directory. The number-monitor scheduler is rotated last so it cannot enqueue new draw work while consumers are changing.

For the current PHP 8.4 production release, use `LOTTERY_XL_FORWARD_ONLY=1`: a failed smoke check reports failure and keeps the new release active for forward repair. Explicit rollback is also refused in this mode. Without this option, the script retains its original automatic rollback behavior; do not omit it when the release must only move forward.

Example from the project checkout (source files should live in a reviewed overlay directory, not an unrelated dirty working tree):

```bash
LOTTERY_XL_FORWARD_ONLY=1 \
LOTTERY_XL_SOURCE_ROOT="$HOME/.codex/preprod/lottery-xl-YYYYMMDD/overlay" \
  deploy/scripts/publish-cp01-release.sh --deploy \
  "$HOME/.codex/preprod/lottery-xl-YYYYMMDD/manifest.txt" \
  lottery-xl-reviewed-YYYYMMDD-safe \
  number-monitor-upload-import-fix-20261204-safe
```

Rollback is an atomic switch to a named existing release and a PHP-FPM 8.4 reload:

```bash
deploy/scripts/publish-cp01-release.sh --rollback \
  "$HOME/.codex/preprod/lottery-xl-YYYYMMDD/manifest.txt" \
  number-monitor-upload-import-fix-20261204-safe \
  lottery-xl-reviewed-YYYYMMDD-safe
```

The queue cutover helper validates every `xl_queue*` PID, its PHP executable, and `/proc/<pid>/cwd` before and after rotation. It uses the installed Supervisor control path `/www/server/panel/pyenv/bin/supervisorctl` and `/etc/supervisor/supervisord.conf` by default, with environment overrides for another verified host layout. A rotation timeout leaves the current release unchanged before the switch or reports the exact consumer that needs attention after the switch.

The log ACL helper is separate. It saves the existing ACL first, grants access only to `/www/log/lottery_xl` for `www` and `ec2-user`, sets defaults for future dated directories, and tests create/append in both directions. It restores the saved ACL automatically if a smoke check fails. It does not change system group memberships.
