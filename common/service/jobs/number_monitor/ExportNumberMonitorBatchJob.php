<?php

namespace common\service\jobs\number_monitor;

use common\service\jobs\CommonJob;
use common\service\numberMonitor\NumberMonitorBatchExportService;

class ExportNumberMonitorBatchJob extends CommonJob
{
    public $retryCount = 2;

    public function getTtr(): int
    {
        return 300;
    }

    public static function getName($params)
    {
        self::$name = '号码批量过滤与 ZIP 导出';
        return self::$name;
    }

    public function exec($params)
    {
        $uid = (int)($params['uid'] ?? 0);
        $jobId = (string)($params['job_id'] ?? '');
        if ($uid !== 1 || !preg_match('/^[a-f0-9]{32}$/D', $jobId)) {
            throw new \InvalidArgumentException('号码批量导出任务参数无效');
        }
        return NumberMonitorBatchExportService::processQueuedJob($uid, $jobId);
    }
}
