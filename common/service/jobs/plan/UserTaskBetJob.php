<?php
namespace common\service\jobs\plan;

use backend\service\UserTaskBetQueueService;
use common\service\jobs\CommonJob;

/** Compatibility ingress for queue messages created by older releases. */
class UserTaskBetJob extends CommonJob
{
    public $retryCount = 1;

    public function getTtr(): int
    {
        return 30;
    }

    public static function getName($params)
    {
        self::$name = '30-下注任务并入用户 FIFO';
        return self::$name;
    }

    public function exec($params)
    {
        $taskId = (int)($params['task_id'] ?? 0);
        if ($taskId <= 0) {
            return '下注任务id无效';
        }
        $delay = max(0, (int)($params['queue_delay_time'] ?? 0));
        return UserTaskBetQueueService::enqueueTask($taskId, $delay)
            ? '已并入用户 FIFO 下注队列'
            : '下注任务并入用户 FIFO 失败';
    }
}
