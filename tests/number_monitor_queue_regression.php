<?php

error_reporting(E_ERROR | E_PARSE);
require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/vendor/yiisoft/yii2/Yii.php';
require dirname(__DIR__) . '/common/config/bootstrap.php';

$common = require dirname(__DIR__) . '/common/config/main.php';
$consoleConfig = file_get_contents(dirname(__DIR__) . '/console/config/main.php');
if (strpos($consoleConfig, "'queue_monitor', 'queue_batch_export'") === false) {
    throw new RuntimeException('monitor and isolated batch export queues are not bootstrapped for console workers');
}
if (in_array('queue_monitor', $common['bootstrap'], true) || in_array('queue_batch_export', $common['bootstrap'], true)) {
    throw new RuntimeException('background queues should not bootstrap for web requests');
}
if (($common['components']['queue_batch_export']['channel'] ?? '') !== 'lottery:queue_batch_export') {
    throw new RuntimeException('batch export must use an isolated Redis channel');
}
if (strpos(file_get_contents(dirname(__DIR__) . '/deploy/supervisor/xl-lottery-batch-export.ini'), 'queue-batch-export/listen') === false) {
    throw new RuntimeException('isolated batch export worker config is missing');
}
$monitorSupervisor = file_get_contents(dirname(__DIR__) . '/deploy/supervisor/xl-lottery-monitor.ini');
if (!preg_match('/\[program:xl_queue_monitor\][^\[]*numprocs=2/s', $monitorSupervisor)
    || strpos($monitorSupervisor, '备注：号码监控专用队列') === false
    || strpos($monitorSupervisor, '备注：号码监控调度器') === false
    || strpos($monitorSupervisor, '/www/server/php/84/bin/php') === false
    || strpos($monitorSupervisor, 'php74-yii') !== false) {
    throw new RuntimeException('monitor consumers, Supervisor purpose comments, or PHP 8.4 commands are invalid');
}
$supervisorReadme = file_get_contents(dirname(__DIR__) . '/deploy/supervisor/README.md');
foreach (['xl_queue_fast', 'xl_queue_open', 'xl_queue_monitor', 'xl_queue_monitor_scheduler', 'xl_queue_batch_export'] as $program) {
    if (strpos($supervisorReadme, '`' . $program . '`') === false) {
        throw new RuntimeException('Supervisor purpose guide is missing ' . $program);
    }
}
foreach (['xl-lottery-queues.ini', 'xl-lottery-batch-export.ini'] as $configName) {
    $config = file_get_contents(dirname(__DIR__) . '/deploy/supervisor/' . $configName);
    if (strpos($config, '/www/server/php/84/bin/php') === false || strpos($config, 'php74-yii') !== false) {
        throw new RuntimeException($configName . ' must run the PHP 8.4 CLI without the PHP 7.4 wrapper');
    }
}
$placementJob = file_get_contents(dirname(__DIR__) . '/common/service/jobs/number_monitor/PlaceNumberMonitorBetJob.php');
$monitorService = file_get_contents(dirname(__DIR__) . '/backend/service/NumberMonitorService.php');
if (strpos($placementJob, "busy_reason'] ?? '') === 'period_budget_lock'") === false
    || strpos($placementJob, "'budget_retry'] ?? 0") === false
    || strpos($placementJob, "buildBusinessId(\$schemeId, \$qihao, 'budget'") === false
    || strpos($monitorService, 'const PLACE_BET_QUEUE_LOCK_SECONDS = 125;') === false
    || strpos($monitorService, 'const PLACE_BET_LOCK_SECONDS = 120;') === false) {
    throw new RuntimeException('monitor bet lock contention must use bounded budget retries and scheduler recovery');
}
$lockRetryJob = new ReflectionClass(\common\service\jobs\number_monitor\PlaceNumberMonitorBetJob::class);
$lockRetryCheck = $lockRetryJob->getMethod('isLockWaitTimeout');
if (!$lockRetryCheck->invoke(null, new RuntimeException('SQLSTATE[HY000]: General error: 1205 Lock wait timeout exceeded; try restarting transaction'))
    || $lockRetryCheck->invoke(null, new RuntimeException('connection lost'))
    || strpos($placementJob, "LOCK_RETRY_SECONDS = 2") === false
    || strpos($placementJob, "MAX_LOCK_RETRIES = 3") === false) {
    throw new RuntimeException('only database lock-wait timeouts should use bounded delayed monitor-job retries');
}
$businessIdBuilder = new ReflectionMethod(
    \common\service\jobs\number_monitor\PlaceNumberMonitorBetJob::class,
    'buildBusinessId'
);
foreach (['', 'period', 'budget', 'confirm'] as $phase) {
    $businessId = $businessIdBuilder->invoke(null, PHP_INT_MAX, str_repeat('9', 24), $phase, 30);
    if (strlen($businessId) > 32) {
        throw new RuntimeException('monitor queue business identifiers must fit queue_log.business_id');
    }
}
$busyBranchOffset = strpos($placementJob, "if ((\$result['status'] ?? '') === 'busy')");
$schemeLockBranch = $busyBranchOffset === false ? '' : substr($placementJob, $busyBranchOffset);
if (strpos($schemeLockBranch, '稍后由调度器再次检查') === false
    || strpos($schemeLockBranch, 'mt_rand(') !== false) {
    throw new RuntimeException('same-scheme lock conflicts must not create an unbounded fast-retry loop');
}

$app = new yii\console\Application([
    'id' => 'number-monitor-queue-test',
    'basePath' => dirname(__DIR__) . '/console',
    'runtimePath' => sys_get_temp_dir(),
    'bootstrap' => ['queue_monitor', 'queue_batch_export'],
    'components' => [
        'redis' => $common['components']['redis'],
        'queue_monitor' => $common['components']['queue_monitor'],
        'queue_batch_export' => $common['components']['queue_batch_export'],
    ],
]);
if (!isset($app->controllerMap['queue-monitor'])) {
    throw new RuntimeException('queue-monitor/listen command is unavailable');
}
if (!isset($app->controllerMap['queue-batch-export'])) {
    throw new RuntimeException('queue-batch-export/listen command is unavailable');
}

echo "number_monitor_queue_regression: OK\n";
