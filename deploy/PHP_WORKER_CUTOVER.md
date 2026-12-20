# PHP worker version cutover and release acceptance

This runbook covers PHP CLI changes for Yii workers. It is separate from web PHP-FPM and does not authorize a production release. The current deployment templates use PHP 8.4 for Yii workers; PHP 7.4 remains part of compatibility CI and may still be used by separately managed cron tasks.

## Before changing worker PHP

1. Record the stable `current` release, all Supervisor services and duplicate consumers, each process PID, PHP executable, working directory, and every cron/systemd command that runs Yii. Do not infer the active release from `RUNNING` alone.
2. Confirm the candidate release preserves local config, vendor dependencies, runtime and asset links, and application log paths. Test log writes as the actual worker account. A logging failure must not abort queue insertion or job error handling.
3. Check database limits used by queue insertion, especially `queue_log.business_id`; every initial and retry identifier must fit the live column width.
4. Run the PHP compatibility CI matrix on PHP 7.4, 8.4, and 8.5 with MySQL 8.4. The matrix runs every `tests/*_regression.php`, including the isolated MySQL monitor and task-persistence integrations. Do not use a production database, Redis, credentials, or real bookmaker calls for these tests.

## Required business-chain evidence

- `number_monitor_mysql_regression.php`: imported patterns, hit/miss streak progression, latest-draw cursor, bet draw events, ladder progression, expired-period recovery, queue insertion, and single/file profit limits.
- `number_monitor_task_atomic_regression.php`: game record and abnormal task are persisted atomically for both local and server execution modes; missing bookmaker URL does not suppress either record; failures roll back partial writes.
- `post_draw_profit_mysql_regression.php`: ordinary winning and losing game records are settled after a draw, including bonus, profit, draw result, and final record status.
- `post_draw_dispatch_regression.php`: runs the actual Lucky5 post-draw coordinator with isolated queue stubs and confirms it enqueues plan processing, omission updates, and profit jobs.
- `user_task_bet_serial_regression.php`: existing plan filters, user queue serialization and abnormal task references remain intact.
- `post_draw_worker_chain_regression.php`: the Lucky5 post-draw route retains omission jobs, profit jobs, plan record processing, betting-record result updates, and the isolated monitor event path.
- Queue/runtime checks: all relevant worker templates point to PHP 8.4, worker user can write required logs, queue logs are written, and each queue drains without duplicate processing. A passing source check or PHP lint alone is not business-chain evidence.

## Controlled cutover and recovery

1. Build a complete candidate beside the current release. Keep the current release untouched and prepare an atomic symlink rollback command before switching.
2. During a quiet window, pause only the scheduler that can add work to the affected queue. Wait for its reserved jobs to finish; do not clear or delete waiting jobs. If reserved jobs do not finish within the approved window, postpone the cutover rather than killing in-flight plan or bet work.
3. Switch the symlink atomically. Because `Tool_Common.php` is shared, run `deploy/scripts/roll-supervisor-workers.sh` so every Yii queue consumer that can load it (`xl_queue`, `xl_queue_fast`, `xl_queue_open`, `xl_queue_monitor`, and `xl_queue_batch_export`) receives a graceful `SIGTERM` and is restarted one process at a time. Rotate `xl_queue_monitor_scheduler` last. Verify each new PID's PHP executable and `/proc/<pid>/cwd`. Use the installed Supervisor control path discovered at preflight; do not assume a service name from a template.
4. Check queue waiting/reserved/failed counts, a natural test-safe draw processing cycle, omission state, profit settlement, plan records, game records, and abnormal tasks. Login outcome must not gate local game-record or abnormal-task persistence.
5. If any health or business check fails, atomically restore the previous symlink and roll the affected consumers back in the same one-process-at-a-time manner. The five-minute target applies to restoring the previous code and consumers, not to waiting indefinitely for active jobs; preserve queue data and record actual elapsed time. A rollback is complete only after the old workers consume successfully and the affected business chain is healthy. Measure this once with a production-safe rehearsal before treating the target as guaranteed.

No step in this runbook performs a deployment. Production cutover still requires the user's explicit go-live instruction.
