<?php

require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/vendor/yiisoft/yii2/Yii.php';
require dirname(__DIR__) . '/common/config/bootstrap.php';

use backend\components\AdminRequestLogPolicy;

if (!AdminRequestLogPolicy::shouldCaptureNumberMonitorAction('index')
    || !AdminRequestLogPolicy::shouldCaptureNumberMonitorAction('data')
    || !AdminRequestLogPolicy::shouldCaptureNumberMonitorAction('scheme')
    || AdminRequestLogPolicy::shouldCaptureNumberMonitorAction('unknown')) {
    throw new RuntimeException('号码监控访问日志动作范围异常');
}

$periodStart = 1794960000;
$periodEnd = $periodStart + AdminRequestLogPolicy::ASYNC_SAMPLE_SECONDS - 1;
$nextPeriod = $periodStart + AdminRequestLogPolicy::ASYNC_SAMPLE_SECONDS;
$firstKey = AdminRequestLogPolicy::sampleCacheKey(15, 'data', $periodStart);
if ($firstKey === null
    || $firstKey !== AdminRequestLogPolicy::sampleCacheKey(15, 'data', $periodEnd)
    || $firstKey === AdminRequestLogPolicy::sampleCacheKey(16, 'data', $periodStart)
    || $firstKey === AdminRequestLogPolicy::sampleCacheKey(15, 'data', $nextPeriod)
    || AdminRequestLogPolicy::sampleCacheKey(15, 'index', $periodStart) !== null) {
    throw new RuntimeException('号码监控异步访问日志采样策略异常');
}

$controller = file_get_contents(dirname(__DIR__) . '/backend/modules/forum/controllers/NumberMonitorController.php');
$view = file_get_contents(dirname(__DIR__) . '/backend/views/admin-log/index.php');
$config = file_get_contents(dirname(__DIR__) . '/backend/config/main.php');
$logController = file_get_contents(dirname(__DIR__) . '/backend/controllers/AdminLogController.php');
if (strpos($controller, 'AdminRequestLog::addLog($action)') === false
    || strpos($controller, 'parent::afterAction($action, $result)') === false
    || strpos($config, 'backend\controllers\AdminLogController') === false
    || strpos($logController, 'public function actionParams') === false
    || strpos($logController, '/admin/log/view') === false) {
    throw new RuntimeException('号码监控日志采集或操作日志控制器未接入');
}
if (strpos($view, "'class' => 'admin-log-url'") === false
    || strpos($view, "'data-url' => Url::to(['/admin/log/params'") === false
    || strpos($view, 'admin-log-params-modal') === false
    || strpos($view, "fetch(button.getAttribute('data-url')") === false) {
    throw new RuntimeException('操作日志 URL 截断或参数弹框展示异常');
}

echo "admin_request_log_policy_regression: OK\n";
