<?php
namespace common\service\jobs\datas;

use backend\service\datas\DatasClearService;
use common\service\jobs\CommonJob;

class ClearExpiredBetDataJob extends CommonJob
{
    public function getTtr(): int
    {
        return 900;
    }

    public static function getName($params): string
    {
        self::$name = !empty($params['queue_log_only']) ? '清理过期队列日志批次' : '清理过期投注数据';
        return self::$name;
    }

    public function exec($params): array
    {
        if (!empty($params['queue_log_only'])) {
            $result = DatasClearService::clearExpiredQueueLogBatch(
                (string)($params['cutoff_time'] ?? ''),
                (int)($params['batch_size'] ?? 500)
            );
        } else {
            $result = DatasClearService::clearExpiredBetData();
        }

        $lockBusy = (int)($result['status'] ?? 0) === 409;
        $hasMoreQueueLogs = !empty($result['queue_log_has_more']);
        if ($lockBusy || $hasMoreQueueLogs) {
            $queueLogOnly = $lockBusy
                ? !empty($params['queue_log_only'])
                : true;
            $queued = push_queue(self::class, [
                'queue_log_only' => (int)$queueLogOnly,
                'cutoff_time' => $result['cutoff_time'],
                'batch_size' => 500,
                'business_id' => 'queue-log-cleanup-' . date('Ymd'),
                'queue_delay_time' => 60,
            ]);

            if (!$queued) {
                throw new \RuntimeException('队列日志清理后续任务入列失败');
            }
        }

        return $result;
    }
}
