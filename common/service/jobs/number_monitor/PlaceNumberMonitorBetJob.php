<?php

namespace common\service\jobs\number_monitor;

use backend\service\NumberMonitorService;
use common\service\jobs\CommonJob;

class PlaceNumberMonitorBetJob extends CommonJob
{
    const MAX_DATA_RETRIES = 30;
    const DATA_RETRY_SECONDS = 5;
    const MAX_LOCK_RETRIES = 3;
    const LOCK_RETRY_SECONDS = 2;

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

    public static function buildBusinessId(int $schemeId, string $qihao, string $phase = '', int $retry = 0): string
    {
        $businessId = 'nm-' . substr(hash('sha256', $schemeId . ':' . trim($qihao)), 0, 20);
        if ($phase !== '') {
            $businessId .= '-' . substr($phase, 0, 1) . max(0, $retry);
        }

        return $businessId;
    }

    public function exec($params)
    {
        $schemeId = (int)($params['scheme_id'] ?? 0);
        $qihao = (string)($params['qihao'] ?? '');
        if ($schemeId <= 0 || $qihao === '') {
            return '号码监控投注参数无效';
        }

        $retry = (int)($params['data_retry'] ?? 0);
        $periodState = NumberMonitorService::betPeriodState(8, $qihao);
        if ($periodState === 'expired') {
            NumberMonitorService::skipBetPeriod(
                $schemeId,
                $qihao,
                (int)($params['step'] ?? 0),
                (int)($params['is_test'] ?? 1),
                '目标期号已开奖，按 5 分钟期规则跳过，不补投'
            );
            return '目标期号已过期，本期不补投';
        }
        if ($periodState !== 'active') {
            if ($retry < self::MAX_DATA_RETRIES) {
                $params['data_retry'] = $retry + 1;
                $params['queue_delay_time'] = self::DATA_RETRY_SECONDS;
                $params['business_id'] = self::buildBusinessId($schemeId, $qihao, 'period', $retry + 1);
                if (!push_queue_monitor(self::class, $params)) {
                    throw new \RuntimeException('号码监控投注等待开放期再次入列失败');
                }
                return '目标期号尚未开放，延后确认';
            }
            NumberMonitorService::skipBetPeriod(
                $schemeId,
                $qihao,
                (int)($params['step'] ?? 0),
                (int)($params['is_test'] ?? 1),
                '未能在开放窗口确认目标期号，按 5 分钟期规则跳过，不补投'
            );
            return '未确认目标期号开放状态，本期跳过';
        }

        try {
            $result = NumberMonitorService::placeBet(
                $schemeId,
                $qihao,
                (int)($params['step'] ?? 0),
                (string)($params['amount'] ?? ''),
                (int)($params['is_test'] ?? 1)
            );
        } catch (\Throwable $exception) {
            if (!self::isLockWaitTimeout($exception)) {
                throw $exception;
            }
            $lockRetry = (int)($params['lock_retry'] ?? 0);
            if ($lockRetry >= self::MAX_LOCK_RETRIES) {
                throw $exception;
            }
            $params['lock_retry'] = $lockRetry + 1;
            $params['queue_delay_time'] = self::LOCK_RETRY_SECONDS;
            $params['business_id'] = self::buildBusinessId($schemeId, $qihao, 'lock', $lockRetry + 1);
            if (!push_queue_monitor(self::class, $params)) {
                throw new \RuntimeException('号码监控投注遇到数据库锁等待超时，延迟重试入列失败', 0, $exception);
            }
            return '数据库锁等待超时，已延迟重试';
        }
        if (($result['status'] ?? '') === 'busy') {
            if (($result['busy_reason'] ?? '') === 'period_budget_lock') {
                $budgetRetry = (int)($params['budget_retry'] ?? 0);
                if ($budgetRetry < 3) {
                    $params['budget_retry'] = $budgetRetry + 1;
                    $params['queue_delay_time'] = 1;
                    $params['business_id'] = self::buildBusinessId($schemeId, $qihao, 'budget', $budgetRetry + 1);
                    if (!push_queue_monitor(self::class, $params)) {
                        throw new \RuntimeException('号码监控投注预算锁重试入列失败');
                    }
                    return '投注预算锁短暂占用，延后快速重试';
                }
            }
            // The scheduler retries waiting attempts after its enqueue lock expires.
            // Re-enqueuing every two seconds while the 120-second placement lock is
            // held only churns the shared queue and competes with monitor updates.
            return '同方案投注锁仍在处理，稍后由调度器再次检查';
        }
        if (($result['status'] ?? '') === 'expired') {
            NumberMonitorService::skipBetPeriod(
                $schemeId,
                $qihao,
                (int)($params['step'] ?? 0),
                (int)($params['is_test'] ?? 1),
                '目标期号已开奖，按 5 分钟期规则跳过，不补投'
            );
        } elseif (($result['status'] ?? '') === 'not_open') {
            $retry = (int)($params['data_retry'] ?? 0);
            if ($retry < self::MAX_DATA_RETRIES) {
                $params['data_retry'] = $retry + 1;
                $params['queue_delay_time'] = self::DATA_RETRY_SECONDS;
                $params['business_id'] = self::buildBusinessId($schemeId, $qihao, 'confirm', $retry + 1);
                if (!push_queue_monitor(self::class, $params)) {
                    throw new \RuntimeException('号码监控投注开放期确认再次入列失败');
                }
            } else {
                NumberMonitorService::skipBetPeriod(
                    $schemeId,
                    $qihao,
                    (int)($params['step'] ?? 0),
                    (int)($params['is_test'] ?? 1),
                    '开放期确认期间目标期号已变化，按 5 分钟期规则跳过，不补投'
                );
            }
        }
        return $result['status'] ?? 'unknown';
    }

    public static function isLockWaitTimeout(\Throwable $exception): bool
    {
        for ($current = $exception; $current; $current = $current->getPrevious()) {
            if (stripos($current->getMessage(), 'Lock wait timeout exceeded') !== false) {
                return true;
            }
            if ($current instanceof \yii\db\Exception
                && is_array($current->errorInfo)
                && (int)($current->errorInfo[1] ?? 0) === 1205) {
                return true;
            }
        }

        return false;
    }
}
