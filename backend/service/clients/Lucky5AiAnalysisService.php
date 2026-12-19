<?php

namespace backend\service\clients;

use backend\models\BettingRecords;
use backend\models\SscKjData;
use backend\models\UserSysPlans;
use backend\service\BetService;
use Yii;

/** User-scoped, deterministic data coverage preview; never calls an AI provider. */
class Lucky5AiAnalysisService
{
    public static function preview(
        string $accessToken,
        int $lotteryType,
        string $dateFrom,
        string $dateTo,
        bool $includeDraws,
        bool $includeAccountData
    ): array {
        $entitlement = Lucky5AiAccessService::getEntitlementForToken($accessToken);
        if (($entitlement['status'] ?? 0) !== 200) {
            return $entitlement;
        }
        if (empty($entitlement['data']['available'])) {
            return ['status' => 403, 'msg' => $entitlement['data']['reason'] ?: 'AI分析服务不可用'];
        }
        $validated = ClientAuthService::validateToken($accessToken);
        if (($validated['status'] ?? 0) !== 200) {
            return $validated;
        }
        if ($lotteryType !== 8) {
            return ['status' => 422, 'msg' => '当前版本仅支持幸运五'];
        }
        if (!$includeDraws && !$includeAccountData) {
            return ['status' => 422, 'msg' => '请至少选择一种数据来源'];
        }
        if (!self::isValidDate($dateFrom) || !self::isValidDate($dateTo) || $dateFrom > $dateTo) {
            return ['status' => 422, 'msg' => '请选择有效的起止日期'];
        }
        $start = new \DateTimeImmutable($dateFrom . ' 00:00:00');
        $end = new \DateTimeImmutable($dateTo . ' 00:00:00');
        if ($start->diff($end)->days > 365) {
            return ['status' => 422, 'msg' => '单次分析范围不能超过366天'];
        }

        $drawSummary = null;
        if ($includeDraws) {
            $drawQuery = SscKjData::find()
                ->where(['lottery_type' => $lotteryType])
                ->andWhere(['between', 'date', $dateFrom, $dateTo]);
            $drawCount = (int)(clone $drawQuery)->count();
            $drawBoundary = (clone $drawQuery)
                ->select(['first_qihao' => 'MIN([[qihao]])', 'last_qihao' => 'MAX([[qihao]])', 'last_update' => 'MAX([[update_time]])'])
                ->asArray()
                ->one();
            $recentDrawIds = (clone $drawQuery)
                ->select('id')
                ->orderBy(['index_id' => SORT_DESC])
                ->limit(100);
            $drawSummary = [
                'count' => $drawCount,
                'first_period' => (string)($drawBoundary['first_qihao'] ?? ''),
                'last_period' => (string)($drawBoundary['last_qihao'] ?? ''),
                'last_update' => (string)($drawBoundary['last_update'] ?? ''),
                'position_frequency' => self::buildPositionFrequency($drawQuery),
                'recent_100_position_frequency' => self::buildPositionFrequency(
                    SscKjData::find()->where(['id' => $recentDrawIds])
                ),
            ];
        }

        $data = [
            'lottery_type' => $lotteryType,
            'range' => ['date_from' => $dateFrom, 'date_to' => $dateTo],
            'draws_included' => $includeDraws,
            'draws' => $drawSummary,
            'account_data_included' => $includeAccountData,
            'account_data' => null,
            'third_party_transfer' => false,
            'provider_configured' => Lucky5AiPredictionService::providerConfigured(),
            'generation_ready' => Lucky5AiPredictionService::providerConfigured(),
            'generation_reason' => Lucky5AiPredictionService::providerConfigured()
                ? '已配置AI模型，可在模拟实验中生成候选'
                : '尚未配置AI模型供应商，当前仅可预览数据范围',
        ];

        if ($includeAccountData) {
            $uid = (int)$validated['data']['account']['uid'];
            $planCount = (int)UserSysPlans::find()
                ->where(['uid' => $uid, 'lottery_type' => $lotteryType])
                ->andWhere(['or', ['<>', 'is_number_monitor', 1], ['is_number_monitor' => null]])
                ->count();
            $betQuery = BettingRecords::find()
                ->where(['uid' => $uid, 'lottery_type' => $lotteryType, 'is_profits_record' => 1])
                ->andWhere(['between', 'create_time', $dateFrom . ' 00:00:00', $dateTo . ' 23:59:59'])
                ->andWhere(['or',
                    ['is_simulate' => 0],
                    ['and', ['is_simulate' => 1], ['sn' => BetService::$test_true_sn]],
                ]);
            $accountSummary = (clone $betQuery)->select([
                'record_count' => new \yii\db\Expression('COUNT(*)'),
                'bet_amount' => new \yii\db\Expression('COALESCE(SUM([[betting_money]]), 0)'),
                'bonus_amount' => new \yii\db\Expression('COALESCE(SUM([[bonus]]), 0)'),
                'net_profit' => new \yii\db\Expression('COALESCE(SUM([[profits]]), 0)'),
            ])->asArray()->one();
            $data['account_data'] = [
                'plan_count' => $planCount,
                'record_count' => (int)($accountSummary['record_count'] ?? 0),
                'bet_amount' => number_format((float)($accountSummary['bet_amount'] ?? 0), 2, '.', ''),
                'bonus_amount' => number_format((float)($accountSummary['bonus_amount'] ?? 0), 2, '.', ''),
                'net_profit' => number_format((float)($accountSummary['net_profit'] ?? 0), 2, '.', ''),
            ];
        }

        return ['status' => 200, 'msg' => '数据范围已预览', 'data' => $data];
    }

    private static function isValidDate(string $value): bool
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date !== false && $date->format('Y-m-d') === $value;
    }

    private static function buildPositionFrequency($query): array
    {
        $positions = [];
        for ($position = 1; $position <= 5; $position++) {
            $column = 'code' . $position;
            $counts = array_fill(0, 10, 0);
            $rows = (clone $query)
                ->select([
                    'digit' => $column,
                    'draw_count' => new \yii\db\Expression('COUNT(*)'),
                ])
                ->groupBy([$column])
                ->asArray()
                ->all();
            foreach ($rows as $row) {
                $digit = (int)($row['digit'] ?? -1);
                if ($digit >= 0 && $digit <= 9) {
                    $counts[$digit] = (int)$row['draw_count'];
                }
            }
            $positions[$position] = $counts;
        }
        return $positions;
    }
}
