<?php

namespace common\service\jobs\number_monitor;

use backend\service\NumberMonitorService;
use common\service\jobs\CommonJob;

class ProcessNumberMonitorBetDrawJob extends CommonJob
{
    public $retryCount = 3;

    public function getTtr(): int
    {
        return 90;
    }

    public static function getName($params)
    {
        self::$name = '号码监控投注状态推进';
        return self::$name;
    }

    public function exec($params)
    {
        $eventId = (int)($params['event_id'] ?? 0);
        if ($eventId <= 0) {
            return '开奖事件ID无效';
        }
        $lockKey = 'number-monitor-bet-draw-event:' . $eventId;
        if (!\Yii::$app->cache->add($lockKey, 1, 120)) {
            return '开奖投注状态正在处理';
        }
        try {
            $processedSchemes = NumberMonitorService::processBetDrawEvent($eventId);
            $queuedDrawEvents = NumberMonitorService::queuePendingBetDrawEvents();
            $queuedBetPlacements = NumberMonitorService::queuePendingBetPlacements();
        } catch (\Throwable $exception) {
            NumberMonitorService::retryBetDrawEvent($eventId);
            throw $exception;
        } finally {
            \Yii::$app->cache->delete($lockKey);
        }
        return [
            'processed_schemes' => $processedSchemes,
            'queued_draw_events' => $queuedDrawEvents,
            'queued_bet_placements' => $queuedBetPlacements,
        ];
    }
}
