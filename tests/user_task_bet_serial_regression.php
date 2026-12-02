<?php

require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/vendor/yiisoft/yii2/Yii.php';
require dirname(__DIR__) . '/common/service/jobs/CommonJob.php';
require dirname(__DIR__) . '/backend/service/UserTaskBetQueueService.php';
require dirname(__DIR__) . '/common/models/base/BaseModel.php';
require dirname(__DIR__) . '/backend/models/BetErrorPlansTask.php';
require dirname(__DIR__) . '/common/service/jobs/plan/UserTaskBetDispatchJob.php';

$GLOBALS['userTaskBetQueuePushCalls'] = [];
if (!function_exists('push_queue')) {
    function push_queue($jobClass, array $params, $isRepush = false)
    {
        $GLOBALS['userTaskBetQueuePushCalls'][] = ['class' => $jobClass, 'params' => $params];
        return true;
    }
}

function assertSameValue($expected, $actual, string $message): void
{
    if ($expected !== $actual) {
        fwrite(STDERR, $message . ' expected=' . var_export($expected, true) . ' actual=' . var_export($actual, true) . PHP_EOL);
        exit(1);
    }
}

$redis = new class {
    public $values = [];
    public $lists = [];
    public $sets = [];
    public $hashes = [];

    public function executeCommand(string $command, array $params)
    {
        if ($command === 'GET') {
            return $this->values[$params[0]] ?? null;
        }
        if ($command === 'LINDEX') {
            return $this->lists[$params[0]][(int)$params[1]] ?? null;
        }
        if ($command === 'HGET') {
            return $this->hashes[$params[0]][$params[1]] ?? null;
        }
        if ($command === 'SET') {
            if (in_array('NX', $params, true) && isset($this->values[$params[0]])) {
                return null;
            }
            $this->values[$params[0]] = $params[1];
            return true;
        }
        if ($command === 'DEL') {
            unset($this->values[$params[0]]);
            return 1;
        }
        if ($command !== 'EVAL') {
            throw new RuntimeException('Unexpected Redis command: ' . $command);
        }

        $script = $params[0];
        $keyCount = (int)$params[1];
        $keys = array_slice($params, 2, $keyCount);
        $args = array_slice($params, 2 + $keyCount);
        if (strpos($script, 'local inserted = 0') !== false) {
            $inserted = 0;
            foreach (array_slice($args, 2) as $id) {
                if (!isset($this->sets[$keys[1]][$id])) {
                    $this->sets[$keys[1]][$id] = true;
                    $this->lists[$keys[0]][] = $id;
                    $this->hashes[$keys[2]][$id] = $args[0];
                    $inserted++;
                }
            }
            $scheduled = 0;
            if (!empty($this->lists[$keys[0]]) && !isset($this->values[$keys[3]])) {
                $this->values[$keys[3]] = '1';
                $scheduled = 1;
            }
            return [$inserted, $scheduled];
        }
        if (strpos($script, "redis.call('SREM', KEYS[2], ARGV[1])") !== false) {
            $id = $args[0];
            if (($this->lists[$keys[0]][0] ?? null) === $id) {
                array_shift($this->lists[$keys[0]]);
            } else {
                $this->lists[$keys[0]] = array_values(array_filter($this->lists[$keys[0]] ?? [], static function ($value) use ($id) {
                    return $value !== $id;
                }));
            }
            unset($this->sets[$keys[1]][$id]);
            unset($this->hashes[$keys[2]][$id]);
            return count($this->lists[$keys[0]] ?? []);
        }
        if (strpos($script, "redis.call('LLEN', KEYS[1]) > 0") !== false) {
            if (!empty($this->lists[$keys[0]])) {
                return 1;
            }
            unset($this->values[$keys[1]]);
            if (!empty($this->lists[$keys[0]]) && !isset($this->values[$keys[1]])) {
                $this->values[$keys[1]] = '1';
                return 1;
            }
            return 0;
        }
        throw new RuntimeException('Unrecognized FIFO Lua script');
    }
};
$cache = new class extends \yii\caching\ArrayCache {
    public $redis;

    public function buildKey($key)
    {
        return 'fifo-test:' . $key;
    }
};
$cache->redis = $redis;
\Yii::$app = (object)['cache' => $cache];

$uid = 50;
$keys = \backend\service\UserTaskBetQueueService::redisKeys($uid);
assertSameValue(true, \common\service\jobs\plan\UserTaskBetDispatchJob::isRetryableLoginWait(
    \backend\models\BetErrorPlansTask::STATUS_WAIT,
    '{"retryable_login":1}'
), 'a waiting monitor task with a transient login marker should remain eligible for retry');
assertSameValue(false, \common\service\jobs\plan\UserTaskBetDispatchJob::isRetryableLoginWait(
    \backend\models\BetErrorPlansTask::STATUS_FAIL,
    '{"retryable_login":1}'
), 'a failed task must not be dispatched as a login retry');
assertSameValue(false, \common\service\jobs\plan\UserTaskBetDispatchJob::isRetryableLoginWait(
    \backend\models\BetErrorPlansTask::STATUS_WAIT,
    '{"retryable_login":0}'
), 'ordinary waiting tasks must not enter the login retry path');
assertSameValue(true, \common\service\jobs\plan\UserTaskBetDispatchJob::isExpiredMonitorTask(true, 'expired'), 'expired monitor tasks stop before dispatch');
assertSameValue(false, \common\service\jobs\plan\UserTaskBetDispatchJob::isExpiredMonitorTask(true, 'active'), 'active monitor tasks remain dispatchable');
assertSameValue(false, \common\service\jobs\plan\UserTaskBetDispatchJob::isExpiredMonitorTask(false, 'expired'), 'ordinary plans bypass monitor period guard');
$urlManager = new \yii\web\UrlManager([
    'enablePrettyUrl' => true,
    'showScriptName' => false,
    'baseUrl' => '',
    'cache' => false,
]);
$planFilterUrl = $urlManager->createUrl([
    '/forum/bet-error-plans-task/index',
    'BetErrorPlansTask[plan_ids]' => 23646,
]);
parse_str((string)parse_url($planFilterUrl, PHP_URL_QUERY), $planFilterQuery);
assertSameValue('23646', $planFilterQuery['BetErrorPlansTask']['plan_ids'] ?? null,
    'clicking a plan ID should populate the visible plan_ids search field');
assertSameValue(true, \backend\service\UserTaskBetQueueService::enqueueTaskIds($uid, [101, 102, 103], 5), 'first FIFO batch should enqueue');
assertSameValue(2, count($GLOBALS['userTaskBetQueuePushCalls']), 'the first FIFO batch should schedule one dispatcher and one watchdog');
assertSameValue(\common\service\jobs\plan\UserTaskBetDispatchJob::class, $GLOBALS['userTaskBetQueuePushCalls'][0]['class'], 'FIFO dispatch should use the per-user dispatcher');
assertSameValue(1, (int)($GLOBALS['userTaskBetQueuePushCalls'][1]['params']['watchdog'] ?? 0), 'FIFO should schedule a watchdog for recovery');
assertSameValue(true, \backend\service\UserTaskBetQueueService::enqueueTaskIds($uid, [102, 103, 104]), 'duplicate enqueue should remain idempotent');
assertSameValue(2, count($GLOBALS['userTaskBetQueuePushCalls']), 'duplicate tasks must not create another dispatcher');
assertSameValue(101, \backend\service\UserTaskBetQueueService::queueHead($uid), 'FIFO head should preserve insertion order');
$headDelay = \backend\service\UserTaskBetQueueService::queueHeadDelay($uid);
if ($headDelay < 0 || $headDelay > 5) {
    throw new RuntimeException('the first task should retain its requested delay');
}
assertSameValue(3, \backend\service\UserTaskBetQueueService::finishTask($uid, 101), 'finishing first task should leave three queued tasks');
assertSameValue(102, \backend\service\UserTaskBetQueueService::queueHead($uid), 'second task should move to the FIFO head');
assertSameValue(2, \backend\service\UserTaskBetQueueService::finishTask($uid, 102), 'finishing second task should leave two unique queued tasks');
assertSameValue(103, \backend\service\UserTaskBetQueueService::queueHead($uid), 'a duplicate task must not move ahead of older work');
assertSameValue(1, \backend\service\UserTaskBetQueueService::finishTask($uid, 103), 'finishing third task should leave one queued task');
assertSameValue(0, \backend\service\UserTaskBetQueueService::finishTask($uid, 104), 'finishing the last task should empty the FIFO');
assertSameValue(false, \backend\service\UserTaskBetQueueService::finishDispatchIfEmpty($uid), 'an empty FIFO should atomically release its scheduler');
assertSameValue(null, $redis->values[$keys['scheduled']] ?? null, 'an empty FIFO must not retain a stale scheduler lock');
$otherKeys = \backend\service\UserTaskBetQueueService::redisKeys(51);
if ($keys['queue'] === $otherKeys['queue'] || $keys['scheduled'] === $otherKeys['scheduled']) {
    throw new RuntimeException('Different users must have independent FIFO queues and scheduling locks');
}

echo "user_task_bet_serial_regression: OK\n";
