<?php

namespace backend\service;

use backend\models\BetErrorPlansTask;
use common\service\jobs\plan\UserTaskBetDispatchJob;
use Yii;

/**
 * Per-user FIFO scheduler for server-side Lucky5 bet tasks.
 * Redis stores task ids only; the task table remains the source of truth.
 */
class UserTaskBetQueueService
{
    private const SCHEDULE_TTL = 900;
    private const WATCHDOG_DELAY = 660;

    public static function enqueuePlan(int $uid, int $planId, string $qihao, int $lotteryType, int $queueDelay = 0): bool
    {
        $taskIds = BetErrorPlansTask::find()->select('id')->where([
            'uid' => $uid,
            'plan_id' => $planId,
            'qihao' => $qihao,
            'lottery_type' => $lotteryType,
            'is_local_bet' => 0,
            'status' => BetErrorPlansTask::STATUS_WAIT,
        ])->orderBy(['bet_sort_key' => SORT_ASC, 'id' => SORT_ASC])->column();

        return self::enqueueTaskIds($uid, $taskIds, $queueDelay);
    }

    public static function enqueueTask(int $taskId, int $queueDelay = 0): bool
    {
        $task = BetErrorPlansTask::findOne(['id' => $taskId, 'status' => BetErrorPlansTask::STATUS_WAIT]);
        if (!$task || (int)$task->is_local_bet !== 0) {
            return false;
        }

        return self::enqueueTaskIds((int)$task->uid, [$taskId], $queueDelay);
    }

    public static function enqueueTaskIds(int $uid, array $taskIds, int $queueDelay = 0): bool
    {
        $taskIds = array_values(array_unique(array_filter(array_map('intval', $taskIds), static function ($id) {
            return $id > 0;
        })));
        if ($uid <= 0 || !$taskIds) {
            return true;
        }

        $redis = Yii::$app->cache->redis;
        $keys = self::redisKeys($uid);
        $readyAt = time() + max(0, $queueDelay);
        $script = <<<'LUA'
local inserted = 0
for i = 3, #ARGV do
    if redis.call('SADD', KEYS[2], ARGV[i]) == 1 then
        redis.call('RPUSH', KEYS[1], ARGV[i])
        redis.call('HSET', KEYS[3], ARGV[i], ARGV[1])
        inserted = inserted + 1
    end
end
local schedule = 0
if redis.call('LLEN', KEYS[1]) > 0 and redis.call('SET', KEYS[4], '1', 'NX', 'EX', tonumber(ARGV[2])) then
    schedule = 1
end
return {inserted, schedule}
LUA;
        $arguments = [$script, 4, $keys['queue'], $keys['dedupe'], $keys['ready_at'], $keys['scheduled'], $readyAt, self::SCHEDULE_TTL];
        foreach ($taskIds as $taskId) {
            $arguments[] = (string)$taskId;
        }
        $result = $redis->executeCommand('EVAL', $arguments);
        $shouldSchedule = is_array($result) && (int)($result[1] ?? 0) === 1;
        if (!$shouldSchedule) {
            return true;
        }

        if (!self::pushDispatch($uid, $queueDelay)) {
            $redis->executeCommand('DEL', [$keys['scheduled']]);
            self::pushWatchdog($uid);
            return false;
        }
        if (!self::pushWatchdog($uid)) {
            Yii::warning('用户下注 FIFO 看门狗入列失败，后续任务到达时会重新调度。UID=' . $uid, 'user-task-bet-fifo');
        }
        return true;
    }

    public static function queueHead(int $uid): int
    {
        $value = Yii::$app->cache->redis->executeCommand('LINDEX', [self::redisKeys($uid)['queue'], 0]);
        return (int)$value;
    }

    public static function queueHeadDelay(int $uid): int
    {
        $keys = self::redisKeys($uid);
        $taskId = self::queueHead($uid);
        if ($taskId <= 0) {
            return 0;
        }
        $readyAt = (int)Yii::$app->cache->redis->executeCommand('HGET', [$keys['ready_at'], (string)$taskId]);
        return max(0, $readyAt - time());
    }

    public static function finishTask(int $uid, int $taskId): int
    {
        $keys = self::redisKeys($uid);
        $script = <<<'LUA'
if redis.call('LINDEX', KEYS[1], 0) == ARGV[1] then
    redis.call('LPOP', KEYS[1])
else
    redis.call('LREM', KEYS[1], 0, ARGV[1])
end
redis.call('SREM', KEYS[2], ARGV[1])
redis.call('HDEL', KEYS[3], ARGV[1])
return redis.call('LLEN', KEYS[1])
LUA;

        return (int)Yii::$app->cache->redis->executeCommand('EVAL', [
            $script, 3, $keys['queue'], $keys['dedupe'], $keys['ready_at'], (string)$taskId,
        ]);
    }

    /** Atomically release the scheduler when empty, or keep it claimed for the next dispatch. */
    public static function finishDispatchIfEmpty(int $uid): bool
    {
        $keys = self::redisKeys($uid);
        $script = <<<'LUA'
if redis.call('LLEN', KEYS[1]) > 0 then
    return 1
end
redis.call('DEL', KEYS[2])
if redis.call('LLEN', KEYS[1]) > 0 and redis.call('SET', KEYS[2], '1', 'NX', 'EX', tonumber(ARGV[1])) then
    return 1
end
return 0
LUA;

        return (int)Yii::$app->cache->redis->executeCommand('EVAL', [
            $script, 2, $keys['queue'], $keys['scheduled'], self::SCHEDULE_TTL,
        ]) === 1;
    }

    public static function releaseScheduler(int $uid): void
    {
        $keys = self::redisKeys($uid);
        Yii::$app->cache->redis->executeCommand('DEL', [$keys['scheduled']]);
    }

    public static function runnerLockKey(int $uid): string
    {
        return 'user-task-bet-fifo-running:' . $uid;
    }

    public static function enqueueContinuation(int $uid, int $delay = 0, array $extra = []): bool
    {
        return self::pushDispatch($uid, $delay, $extra);
    }

    public static function pushWatchdog(int $uid): bool
    {
        return push_queue(UserTaskBetDispatchJob::class, [
            'uid' => $uid,
            'watchdog' => 1,
            'queue_fast' => true,
            'queue_delay_time' => self::WATCHDOG_DELAY,
            'business_id' => 'user-task-bet-fifo-watchdog-' . $uid,
        ]);
    }

    public static function redisKeys(int $uid): array
    {
        $cache = Yii::$app->cache;
        $prefix = 'user-task-bet-fifo:' . $uid;
        return [
            'queue' => $cache->buildKey($prefix . ':queue'),
            'dedupe' => $cache->buildKey($prefix . ':dedupe'),
            'ready_at' => $cache->buildKey($prefix . ':ready-at'),
            'scheduled' => $cache->buildKey($prefix . ':scheduled'),
        ];
    }

    public static function runnerActive(int $uid): bool
    {
        $key = Yii::$app->cache->buildKey(self::runnerLockKey($uid));
        return (bool)Yii::$app->cache->redis->executeCommand('GET', [$key]);
    }

    public static function ensureScheduled(int $uid): bool
    {
        return (bool)Yii::$app->cache->redis->executeCommand('SET', [
            self::redisKeys($uid)['scheduled'], '1', 'NX', 'EX', self::SCHEDULE_TTL,
        ]);
    }

    private static function pushDispatch(int $uid, int $delay = 0, array $extra = []): bool
    {
        $params = array_merge($extra, [
            'uid' => $uid,
            'queue_fast' => true,
            'business_id' => 'user-task-bet-fifo-dispatch-' . $uid,
        ]);
        if ($delay > 0) {
            $params['queue_delay_time'] = $delay;
        }
        if (push_queue(UserTaskBetDispatchJob::class, $params)) {
            return true;
        }
        Yii::$app->cache->delete(self::redisKeys($uid)['scheduled']);
        return false;
    }
}
