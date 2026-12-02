<?php
namespace common\service\jobs\plan;

use backend\models\BetErrorPlansTask;
use backend\service\BetService;
use backend\service\NumberMonitorService;
use backend\service\UserTaskBetQueueService;
use common\service\jobs\CommonJob;
use yii\helpers\Json;

/** Runs one server-side bet task per user FIFO turn. Different users remain parallel. */
class UserTaskBetDispatchJob extends CommonJob
{
    const DATA_RETRY_SECONDS = 5;
    const MAX_DATA_RETRIES = 24;
    const LOGIN_RETRY_SECONDS = 8;
    const MAX_LOGIN_RETRIES = 32;
    const RUNNER_TTL = 900;

    public $retryCount = 1;

    public function getTtr(): int
    {
        return 600;
    }

    public static function getName($params)
    {
        self::$name = !empty($params['watchdog']) ? '30-用户下注 FIFO 恢复检查' : '30-执行用户 FIFO 下注';
        return self::$name;
    }

    public function exec($params)
    {
        $uid = (int)($params['uid'] ?? 0);
        if ($uid <= 0) {
            return '用户 FIFO 参数无效';
        }
        if (!empty($params['watchdog'])) {
            return $this->runWatchdog($uid);
        }

        $cache = \Yii::$app->cache;
        $runnerKey = UserTaskBetQueueService::runnerLockKey($uid);
        $runnerRedisKey = $cache->buildKey($runnerKey);
        $owner = getmypid() . ':' . $uid . ':' . uniqid('', true);
        if (!$cache->redis->executeCommand('SET', [$runnerRedisKey, $owner, 'NX', 'EX', self::RUNNER_TTL])) {
            return '该用户已有下注任务正在执行';
        }

        $continue = false;
        $delay = 0;
        $continuation = [];
        $result = 'FIFO 已空';
        try {
            $taskId = UserTaskBetQueueService::queueHead($uid);
            if ($taskId <= 0) {
                UserTaskBetQueueService::finishDispatchIfEmpty($uid);
                return $result;
            }
            $task = BetErrorPlansTask::findOne(['id' => $taskId, 'uid' => $uid, 'is_local_bet' => 0]);
            if (!$task || (int)$task->status !== BetErrorPlansTask::STATUS_WAIT) {
                UserTaskBetQueueService::finishTask($uid, $taskId);
                $continue = UserTaskBetQueueService::finishDispatchIfEmpty($uid);
                $result = $task ? '已跳过非等待下注任务' : '已清理不存在的下注任务';
            } elseif (UserTaskBetQueueService::queueHeadDelay($uid) > 0) {
                $continue = true;
                $delay = UserTaskBetQueueService::queueHeadDelay($uid);
                $result = '任务仍在盘口间隔时间内，FIFO 延后执行';
            } elseif (self::isUncertainWaitState((int)$task->status, (int)$task->bet_started_at)) {
                $message = '下注执行器中断，远端结果不确定；为避免重复注单，已停止自动重试';
                $this->markInterruptedTask($task, $message);
                NumberMonitorService::syncBetTaskResult((int)$task->id);
                UserTaskBetQueueService::finishTask($uid, $taskId);
                $continue = UserTaskBetQueueService::finishDispatchIfEmpty($uid);
                $result = '执行结果不确定，已停止自动重试';
            } else {
                $dataStatus = BetService::getDataDealStatus((int)$task->lottery_type, (string)$task->qihao, 'opProfitsPlans_status');
                $retryCount = (int)($params['retry_task_id'] ?? 0) === $taskId ? (int)($params['data_retry'] ?? 0) : 0;
                $monitorPlan = \backend\models\UserSysPlans::findOne([
                    'id' => (int)$task->plan_id,
                    'uid' => $uid,
                    'is_number_monitor' => 1,
                ]);
                $monitorPeriodState = $monitorPlan
                    ? NumberMonitorService::betPeriodState((int)$task->lottery_type, (string)$task->qihao)
                    : 'ordinary';
                if (self::isExpiredMonitorTask($monitorPlan !== null, $monitorPeriodState)) {
                    $message = '号码监控任务期号已开奖，已停止发送，不补投';
                    $task->status = BetErrorPlansTask::STATUS_CAN_NOT_RE_PUSH;
                    $task->post_desc = Json::encode([
                        'Status' => 0,
                        'task_status' => BetErrorPlansTask::STATUS_CAN_NOT_RE_PUSH,
                        'msg' => $message,
                        'bet_time' => date('Y-m-d H:i:s'),
                    ]);
                    $task->bet_finished_at = time();
                    $task->updated_at = time();
                    $task->updated_time = date('Y-m-d H:i:s');
                    $task->save(false);
                    NumberMonitorService::markBetTaskNotSent((int)$task->plan_id, (string)$task->qihao, $taskId, $message);
                    UserTaskBetQueueService::finishTask($uid, $taskId);
                    $continue = UserTaskBetQueueService::finishDispatchIfEmpty($uid);
                    $result = '号码监控目标期已过期，未发送且不补投';
                } elseif ($monitorPlan && $monitorPeriodState !== 'active') {
                    if ($retryCount >= self::MAX_DATA_RETRIES) {
                        $message = '未能在目标期开放窗口确认投注，本任务未发送盘口请求';
                        $task->status = BetErrorPlansTask::STATUS_FAIL;
                        $task->post_desc = Json::encode([
                            'Status' => 0,
                            'task_status' => BetErrorPlansTask::STATUS_FAIL,
                            'msg' => $message,
                            'bet_time' => date('Y-m-d H:i:s'),
                        ]);
                        $task->bet_finished_at = time();
                        $task->updated_at = time();
                        $task->updated_time = date('Y-m-d H:i:s');
                        $task->save(false);
                        NumberMonitorService::markBetTaskNotSent((int)$task->plan_id, (string)$task->qihao, $taskId, $message);
                        UserTaskBetQueueService::finishTask($uid, $taskId);
                        $continue = UserTaskBetQueueService::finishDispatchIfEmpty($uid);
                        $result = '目标期开放状态未确认，任务已跳过';
                    } else {
                        $continue = true;
                        $delay = self::DATA_RETRY_SECONDS;
                        $continuation = ['retry_task_id' => $taskId, 'data_retry' => $retryCount + 1];
                        $result = '号码监控目标期尚未开放，FIFO 延后确认';
                    }
                } elseif ((int)$dataStatus !== 2) {
                    if ($retryCount >= self::MAX_DATA_RETRIES) {
                        $task->status = BetErrorPlansTask::STATUS_FAIL;
                        $task->post_desc = Json::encode([
                            'Status' => 0,
                            'task_status' => BetErrorPlansTask::STATUS_FAIL,
                            'msg' => '投注数据处理超时，本任务未发送盘口请求',
                            'bet_time' => date('Y-m-d H:i:s'),
                        ]);
                        $task->bet_finished_at = time();
                        $task->save(false);
                        NumberMonitorService::syncBetTaskResult((int)$task->id);
                        UserTaskBetQueueService::finishTask($uid, $taskId);
                        $continue = UserTaskBetQueueService::finishDispatchIfEmpty($uid);
                        $result = '投注数据等待超时，已跳过该任务';
                    } else {
                        $continue = true;
                        $delay = self::DATA_RETRY_SECONDS;
                        $continuation = ['retry_task_id' => $taskId, 'data_retry' => $retryCount + 1];
                        $result = '投注数据尚未处理完成，FIFO 延后检查';
                    }
                } else {
                    // Resolve the live period at execution time so a backed-up FIFO
                    // cannot submit an order for a period that has already closed.
                    $betStartedAt = microtime(true);
                    BetService::betUserOneTask($taskId);
                    $betDurationMs = (int)round((microtime(true) - $betStartedAt) * 1000);
                    $task->refresh();
                    if ((int)$task->status === BetErrorPlansTask::STATUS_WAIT) {
                        if (self::isRetryableLoginWait((int)$task->status, (string)$task->post_desc)) {
                            $loginState = Json::decode((string)$task->post_desc, true);
                            $paramLoginRetryCount = (int)($params['login_retry_task_id'] ?? 0) === $taskId
                                ? (int)($params['login_retry_count'] ?? 0) : 0;
                            $loginRetryCount = max($paramLoginRetryCount, (int)($loginState['login_retry_count'] ?? 0));
                            if ($loginRetryCount >= self::MAX_LOGIN_RETRIES) {
                                $task->status = BetErrorPlansTask::STATUS_FAIL;
                                $task->post_desc = Json::encode([
                                    'Status' => 0,
                                    'task_status' => BetErrorPlansTask::STATUS_FAIL,
                                    'msg' => '盘口登录在本期期限内未恢复，任务已停止；游戏记录和异常监控记录仍保留',
                                    'bet_time' => date('Y-m-d H:i:s'),
                                ]);
                                $task->bet_finished_at = time();
                                $task->updated_at = time();
                                $task->updated_time = date('Y-m-d H:i:s');
                                $task->save(false);
                                NumberMonitorService::syncBetTaskResult((int)$task->id);
                                UserTaskBetQueueService::finishTask($uid, $taskId);
                                $continue = UserTaskBetQueueService::finishDispatchIfEmpty($uid);
                                $result = '盘口登录在本期期限内未恢复，已停止该下注任务';
                            } else {
                                $loginState['login_retry_count'] = $loginRetryCount + 1;
                                $task->post_desc = Json::encode($loginState);
                                $task->updated_at = time();
                                $task->updated_time = date('Y-m-d H:i:s');
                                $task->save(false);
                                $continue = true;
                                $delay = self::LOGIN_RETRY_SECONDS;
                                $continuation = [
                                    'retry_task_id' => $taskId,
                                    'login_retry_task_id' => $taskId,
                                    'login_retry_count' => $loginRetryCount + 1,
                                ];
                                $result = '盘口暂未登录，保留本期任务并延迟重试';
                            }
                        } elseif (self::isUncertainWaitState((int)$task->status, (int)$task->bet_started_at)) {
                            $message = '下注执行异常且结果不确定；为避免重复注单，已停止自动重试';
                            $this->markInterruptedTask($task, $message);
                            NumberMonitorService::syncBetTaskResult((int)$task->id, $betDurationMs);
                            UserTaskBetQueueService::finishTask($uid, $taskId);
                            $continue = UserTaskBetQueueService::finishDispatchIfEmpty($uid);
                            $result = '执行异常且结果不确定，已停止自动重试';
                        } else {
                            $continue = true;
                            $delay = self::DATA_RETRY_SECONDS;
                            $continuation = ['retry_task_id' => $taskId, 'data_retry' => $retryCount + 1];
                            $result = '下注任务尚未开始，延后检查';
                        }
                    } else {
                        NumberMonitorService::syncBetTaskResult((int)$task->id, $betDurationMs);
                        UserTaskBetQueueService::finishTask($uid, $taskId);
                        $continue = UserTaskBetQueueService::finishDispatchIfEmpty($uid);
                        $result = '已处理 FIFO 下注任务';
                    }
                }
            }
        } finally {
            $this->releaseRunner($runnerRedisKey, $owner);
        }

        if ($continue && !UserTaskBetQueueService::enqueueContinuation($uid, $delay, $continuation)) {
            UserTaskBetQueueService::releaseScheduler($uid);
            \Yii::error('用户下注 FIFO 后续任务入列失败，等待新任务或看门狗恢复。UID=' . $uid, 'user-task-bet-fifo');
        }
        return $result;
    }

    private function runWatchdog(int $uid): string
    {
        if (UserTaskBetQueueService::queueHead($uid) <= 0) {
            UserTaskBetQueueService::releaseScheduler($uid);
            return '用户下注 FIFO 已空';
        }
        if (!UserTaskBetQueueService::runnerActive($uid)) {
            UserTaskBetQueueService::ensureScheduled($uid);
            if (!UserTaskBetQueueService::enqueueContinuation($uid)) {
                UserTaskBetQueueService::releaseScheduler($uid);
                throw new \RuntimeException('用户下注 FIFO 看门狗无法恢复调度');
            }
        }
        if (!UserTaskBetQueueService::pushWatchdog($uid)) {
            throw new \RuntimeException('用户下注 FIFO 看门狗续期失败');
        }
        return '已检查用户下注 FIFO';
    }

    private function markInterruptedTask(BetErrorPlansTask $task, string $message): void
    {
        $task->status = BetErrorPlansTask::STATUS_CAN_NOT_RE_PUSH;
        $task->post_desc = Json::encode([
            'Status' => 0,
            'task_status' => BetErrorPlansTask::STATUS_CAN_NOT_RE_PUSH,
            'msg' => $message,
            'bet_time' => date('Y-m-d H:i:s'),
        ]);
        $task->bet_finished_at = time();
        $task->save(false);
    }

    public static function isExpiredMonitorTask(bool $isMonitorPlan, string $periodState): bool
    {
        return $isMonitorPlan && $periodState === 'expired';
    }

    public static function isUncertainWaitState(int $taskStatus, int $betStartedAt): bool
    {
        return $taskStatus === BetErrorPlansTask::STATUS_WAIT && $betStartedAt > 0;
    }

    public static function isRetryableLoginWait(int $taskStatus, string $postDesc): bool
    {
        if ($taskStatus !== BetErrorPlansTask::STATUS_WAIT) {
            return false;
        }
        $state = json_decode($postDesc, true);
        return is_array($state) && !empty($state['retryable_login']);
    }

    private function releaseRunner(string $key, string $owner): void
    {
        static $script = <<<'LUA'
if redis.call('GET', KEYS[1]) == ARGV[1] then
    return redis.call('DEL', KEYS[1])
end
return 0
LUA;
        \Yii::$app->cache->redis->executeCommand('EVAL', [$script, 1, $key, $owner]);
    }
}
