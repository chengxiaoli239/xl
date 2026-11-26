<?php

namespace common\service\jobs\number_monitor;

use backend\service\BetService;
use backend\service\NumberMonitorService;
use common\helpers\LotteryType;
use common\service\jobs\CommonJob;

class PlaceNumberMonitorBetJob extends CommonJob
{
    const MAX_DATA_RETRIES = 30;
    const DATA_RETRY_SECONDS = 5;

    public $retryCount = 3;

    public function getTtr(): int
    {
        return 90;
    }

    public static function getName($params)
    {
        self::$name = '号码监控投注任务';
        return self::$name;
    }

    public function exec($params)
    {
        $schemeId = (int)($params['scheme_id'] ?? 0);
        $qihao = (string)($params['qihao'] ?? '');
        if ($schemeId <= 0 || $qihao === '') {
            return '号码监控投注参数无效';
        }

        $status = BetService::getDataDealStatus(LotteryType::LUCKY_5, $qihao, 'opProfitsPlans_status');
        $retry = (int)($params['data_retry'] ?? 0);
        if ((int)$status !== 2) {
            if ($retry < self::MAX_DATA_RETRIES) {
                $params['data_retry'] = $retry + 1;
                $params['queue_delay_time'] = self::DATA_RETRY_SECONDS;
                $params['business_id'] = 'number-monitor-bet-' . $schemeId . '-' . $qihao . '-wait-' . ($retry + 1);
                if (!push_queue_monitor(self::class, $params)) {
                    throw new \RuntimeException('号码监控投注等待数据完成时再次入列失败');
                }
                return '投注数据未处理完成，延后检查';
            }
            NumberMonitorService::pauseBetPlan($schemeId, $qihao, '投注数据处理超时，本次投注已暂停');
            return '投注数据处理超时';
        }

        $result = NumberMonitorService::placeBet(
            $schemeId,
            $qihao,
            (int)($params['step'] ?? 0),
            (string)($params['amount'] ?? ''),
            (int)($params['is_test'] ?? 1)
        );
        if (($result['status'] ?? '') === 'busy') {
            $params['queue_delay_time'] = 2;
            $params['business_id'] = 'number-monitor-bet-' . $schemeId . '-' . $qihao . '-budget-retry-' . mt_rand(1000, 9999);
            if (!push_queue_monitor(self::class, $params)) {
                throw new \RuntimeException('号码监控投注预算排队失败');
            }
        }
        return $result['status'] ?? 'unknown';
    }
}
