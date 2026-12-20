<?php

namespace backend\service\statics\yl;

use backend\models\SscKjData;
use backend\models\SscStaticYl;
use yii\helpers\Json;

class ThreeComboYlService
{
    public const TYPE = 6;
    public const ROW_VAL = 'three_combo_fs';
    public const COMBINATION_LENGTH = 3;
    public const DEFAULT_PERIODS = 2000;
    public const MAX_PERIODS = 10000;

    public static function normalizePeriods($periods): int
    {
        $periods = (int)$periods;
        if ($periods <= 0) {
            return static::DEFAULT_PERIODS;
        }

        return min($periods, static::MAX_PERIODS);
    }

    public static function getHistoryPeriods(int $periods): int
    {
        return static::normalizePeriods($periods);
    }

    protected static function getHistoryMissRecordLimit(): int
    {
        return 30;
    }

    public static function getCombinations(): array
    {
        $codes = [];
        self::appendCombinations($codes, '', 0, static::COMBINATION_LENGTH);
        return $codes;
    }

    private static function appendCombinations(array &$codes, string $prefix, int $nextDigit, int $remaining): void
    {
        if ($remaining === 0) {
            $codes[] = $prefix;
            return;
        }

        for ($digit = $nextDigit; $digit <= 10 - $remaining; $digit++) {
            self::appendCombinations($codes, $prefix.$digit, $digit + 1, $remaining - 1);
        }
    }

    public static function normalizeCodeFilter(string $value): array
    {
        $codes = [];
        foreach (preg_split('/[\s,，]+/', trim($value), -1, PREG_SPLIT_NO_EMPTY) as $code) {
            if (!preg_match('/^\d{'.static::COMBINATION_LENGTH.'}$/', $code)) {
                continue;
            }
            $digits = str_split($code);
            $digits = array_values(array_unique($digits));
            sort($digits, SORT_NUMERIC);
            if (count($digits) === static::COMBINATION_LENGTH) {
                $codes[] = implode('', $digits);
            }
        }

        return array_values(array_unique($codes, SORT_STRING));
    }

    public static function isHit(string $combination, array $drawCodes): bool
    {
        // 复式号码表示允许出现的数字集合，不要求集合中的每个数字都在本期出现。
        if (count($drawCodes) < 4) {
            return false;
        }
        $allowed = array_fill_keys(str_split($combination), true);
        foreach (array_slice($drawCodes, 0, 4) as $drawCode) {
            $drawCode = (string)$drawCode;
            if (!isset($allowed[$drawCode])) {
                return false;
            }
        }

        return true;
    }

    public static function calculate(array $draws, ?array $onlyCodes = null, ?array $historyDraws = null): array
    {
        $combinations = $onlyCodes ?: static::getCombinations();
        $historyDraws = $historyDraws ?? $draws;
        $hits = array_fill_keys($combinations, []);
        $historyHits = $historyDraws === $draws ? null : array_fill_keys($combinations, []);
        $scanned = 0;

        foreach ($draws as $position => $draw) {
            $drawCodes = static::getDrawCodes($draw);
            foreach (static::matchingCombinations($drawCodes, $hits) as $combination) {
                $hits[$combination][] = [
                    'position' => (int)$position,
                    'qihao' => (string)$draw['qihao'],
                ];
            }
            $scanned++;
        }

        if ($historyHits !== null) {
            foreach ($historyDraws as $position => $draw) {
                $drawCodes = static::getDrawCodes($draw);
                foreach (static::matchingCombinations($drawCodes, $historyHits) as $combination) {
                    $historyHits[$combination][] = (int)$position;
                }
            }
        }

        $statistics = [];
        foreach ($combinations as $combination) {
            $comboHits = $hits[$combination];
            $currentMiss = isset($comboHits[0]) ? $comboHits[0]['position'] : $scanned;
            $lastMiss = 0;
            $lastRange = '';
            $maxMiss = 0;
            $maxRange = '';

            for ($index = 1, $count = count($comboHits); $index < $count; $index++) {
                $miss = $comboHits[$index]['position'] - $comboHits[$index - 1]['position'] - 1;
                $range = $comboHits[$index - 1]['qihao'].'-'.$comboHits[$index]['qihao'];
                if ($index === 1) {
                    $lastMiss = $miss;
                    $lastRange = $range;
                }
                if ($miss >= $maxMiss) {
                    $maxMiss = $miss;
                    $maxRange = $range;
                }
            }

            $historyMissRecords = [];
            $comboHistoryHits = $historyHits === null
                ? array_column($comboHits, 'position')
                : $historyHits[$combination];
            for ($index = 1, $count = count($comboHistoryHits); $index < $count; $index++) {
                $historyMissRecords[] = $comboHistoryHits[$index] - $comboHistoryHits[$index - 1] - 1;
            }
            $historyRecordLimit = static::getHistoryMissRecordLimit();
            if ($historyRecordLimit > 0) {
                $historyMissRecords = array_slice($historyMissRecords, 0, $historyRecordLimit);
            }

            $statistics[$combination] = [
                'code' => $combination,
                'current_miss' => $currentMiss,
                'last_time_miss' => $lastMiss,
                'last_time_miss_range' => $lastRange,
                'max_miss' => $maxMiss,
                'max_range' => $maxRange,
                'history_max_miss' => max($currentMiss, $maxMiss),
                'hit_count' => count($comboHits),
                'yl_records' => implode('-', $historyMissRecords),
                'is_window_limit' => empty($comboHits) && $scanned > 0,
            ];
        }

        return array_values($statistics);
    }

    protected static function getDrawCodes(array $draw): array
    {
        return [$draw['code1'], $draw['code2'], $draw['code3'], $draw['code4']];
    }

    protected static function matchingCombinations(array $drawCodes, array $hits): array
    {
        $matches = [];
        foreach ($hits as $combination => $positions) {
            if (static::isHit($combination, $drawCodes)) {
                $matches[] = $combination;
            }
        }
        return $matches;
    }

    public static function getStatistics(int $lotteryType, $periods, string $codeFilter = ''): array
    {
        $periods = static::normalizePeriods($periods);
        $onlyCodes = static::normalizeCodeFilter($codeFilter);
        $lastIndexId = (int)SscKjData::find()
            ->where(['lottery_type' => $lotteryType])
            ->max('index_id');

        if ($periods === static::DEFAULT_PERIODS && empty($onlyCodes)) {
            $row = static::findSummaryRow($lotteryType);
            if ($row && (int)$row->stat_last_index_id === $lastIndexId && (int)$row->static_nums === $periods) {
                $statistics = static::decodeSummary($row->yl_records ?: '[]');
                if (is_array($statistics)) {
                    return self::buildResult($statistics, $periods, $lastIndexId, false);
                }
            }
        }

        $historyPeriods = static::getHistoryPeriods($periods);
        $cacheKey = static::ROW_VAL.'_yl_'.$lotteryType.'_'.$lastIndexId.'_'.$periods.'_'.$historyPeriods.'_'.md5(implode(',', $onlyCodes));
        $cache = \Yii::$app->cache;
        $statistics = $cache->get($cacheKey);
        if (!is_array($statistics)) {
            $draws = static::fetchDraws($lotteryType, $periods);
            $historyDraws = $historyPeriods === $periods ? $draws : static::fetchDraws($lotteryType, $historyPeriods);
            $statistics = static::calculate($draws, $onlyCodes ?: null, $historyDraws);
            $cache->set($cacheKey, $statistics, 300);
        }

        return self::buildResult($statistics, $periods, $lastIndexId, true);
    }

    public static function refreshSummary(int $lotteryType, int $periods = 0): array
    {
        $periods = static::normalizePeriods($periods);
        $draws = static::fetchDraws($lotteryType, $periods);
        $historyPeriods = static::getHistoryPeriods($periods);
        $historyDraws = $historyPeriods === $periods ? $draws : static::fetchDraws($lotteryType, $historyPeriods);
        $statistics = static::calculate($draws, null, $historyDraws);
        $lastIndexId = empty($historyDraws) ? 0 : (int)$historyDraws[0]['index_id'];
        $row = static::findSummaryRow($lotteryType) ?: new SscStaticYl();
        $isNew = $row->isNewRecord;

        $row->val = static::ROW_VAL;
        // The legacy table keeps several non-null scalar columns alongside the JSON summary.
        $row->codes_hz = 0;
        $row->current_miss = 0;
        $row->last_time_miss = 0;
        $row->last_time_miss_range = '';
        $row->max_miss = 0;
        $row->max_range = '';
        $row->history_max_miss = 0;
        $row->today_nums = 0;
        $row->ytd_nums = 0;
        $row->theory_nums_perdate = '0';
        $row->codes = implode(',', static::getCombinations());
        $row->yl_records = static::encodeSummary($statistics);
        $row->stat_last_index_id = $lastIndexId;
        $row->static_nums = $periods;
        $row->count = count($statistics);
        $row->lottery_type = $lotteryType;
        $row->type = static::TYPE;
        $row->status = 1;
        $row->update_time = date('Y-m-d H:i:s');
        $row->updated_at = time();
        if ($isNew) {
            $row->created_at = time();
        }
        if (!$row->save()) {
            throw new \RuntimeException(Json::encode($row->getErrors()));
        }

        return self::buildResult($statistics, $periods, $lastIndexId, false);
    }

    public static function encodeSummary(array $statistics): string
    {
        $json = Json::encode($statistics);
        if (strlen($json) <= 60000) {
            return $json;
        }

        $encoded = 'gz:'.base64_encode(gzdeflate($json, 6));
        if (strlen($encoded) > 65535) {
            throw new \RuntimeException('Omission summary exceeds yl_records TEXT capacity');
        }
        return $encoded;
    }

    public static function decodeSummary(string $stored): array
    {
        if (strncmp($stored, 'gz:', 3) === 0) {
            $compressed = base64_decode(substr($stored, 3), true);
            $stored = $compressed === false ? false : gzinflate($compressed, 1048576);
            if ($stored === false) {
                throw new \RuntimeException('Invalid compressed omission summary');
            }
        }
        return Json::decode($stored);
    }

    private static function fetchDraws(int $lotteryType, int $periods): array
    {
        return SscKjData::find()
            ->select(['index_id', 'qihao', 'code1', 'code2', 'code3', 'code4'])
            ->where(['lottery_type' => $lotteryType])
            ->orderBy(['index_id' => SORT_DESC])
            ->limit($periods)
            ->asArray()
            ->all();
    }

    private static function findSummaryRow(int $lotteryType): ?SscStaticYl
    {
        return SscStaticYl::findOne([
            'lottery_type' => $lotteryType,
            'type' => static::TYPE,
            'val' => static::ROW_VAL,
        ]);
    }

    private static function buildResult(array $statistics, int $periods, int $lastIndexId, bool $calculated): array
    {
        return [
            'statistics' => $statistics,
            'periods' => $periods,
            'last_index_id' => $lastIndexId,
            'calculated' => $calculated,
        ];
    }
}
