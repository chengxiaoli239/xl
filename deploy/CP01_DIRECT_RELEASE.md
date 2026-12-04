# cp01 direct SSH release

The release path uses the existing `cp01` SSH alias and `BatchMode=yes`; it does not use GitHub or browser OAuth. It deploys only files listed in an explicit manifest, copies the currently serving release first, checks PHP 8.4 syntax and `www` readability, then atomically switches `current` and reloads only PHP-FPM 8.4. A failed local login-page smoke test switches `current` back automatically. Queue consumers are left untouched.

Example from the project checkout (source files should live in a reviewed overlay directory, not an unrelated dirty working tree):

```bash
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

The log ACL helper is separate. It saves the existing ACL first, grants access only to `/www/log/lottery_xl` for `www` and `ec2-user`, sets defaults for future dated directories, and tests create/append in both directions. It restores the saved ACL automatically if a smoke check fails. It does not change system group memberships.
