<?php

namespace common\service\numberMonitor;

use InvalidArgumentException;

class NumberMonitorBetConfig
{
    const MODE_MONITOR = 'monitor';
    const MODE_BET = 'bet';
    const DEFAULT_REAL_PERIOD_CAP = 100000;
    const MAX_REAL_PERIOD_CAP = 1000000000;
    const MAX_LADDER_STEPS = 100;

    public static function hasPlanFilters(array $hzArr): bool
    {
        $filterKeys = [
            'p1', 'p2', 'p3', 'p4', 'arise_in', 'exclude_codes', 'hz',
            'odd_sel', 'even_sel', 'big_sel', 'small_sel',
            'type_2', 'type_3', 'type_4', 'type_22', 'type_2b', 'type_22b',
            'type_3b', 'type_4b', 'type_3n_2b', 'type_4s',
        ];
        foreach ($filterKeys as $key) {
            if (!array_key_exists($key, $hzArr)) {
                continue;
            }
            $value = $hzArr[$key];
            if ($value !== null && $value !== '' && $value !== []) {
                return true;
            }
        }

        $filters = $hzArr['filters'] ?? [];
        return is_array($filters) && !empty($filters['is_filter']);
    }

    public static function normalize($settings, array $schemes): array
    {
        if (!is_array($settings)) {
            throw new InvalidArgumentException('导入设置格式无效');
        }

        $mode = (string)($settings['mode'] ?? self::MODE_MONITOR);
        if ($mode === self::MODE_MONITOR) {
            return ['mode' => self::MODE_MONITOR];
        }
        if ($mode !== self::MODE_BET) {
            throw new InvalidArgumentException('监控类型无效');
        }

        $triggerMisses = self::integerInRange($settings['trigger_misses'] ?? 1, 1, 10000, '连续错期数');
        $soundMissesFollowTrigger = self::integerInRange(
            $settings['sound_misses_follow_trigger'] ?? 1,
            0,
            1,
            '声音提醒跟随启投期数'
        );
        $soundMisses = $soundMissesFollowTrigger
            ? $triggerMisses
            : self::integerInRange($settings['sound_misses'] ?? $triggerMisses, 1, 10000, '投注声音提醒期数');
        $ladder = self::normalizeLadder($settings['ladder'] ?? [], $schemes);
        $isTest = self::integerInRange($settings['is_test'] ?? 1, 0, 1, '执行模式');
        $betDirect = self::integerInRange($settings['bet_direct'] ?? 1, 1, 2, '投注方向');
        $startTime = self::normalizeTime($settings['real_bet_start_time'] ?? '00:00', '真实投注开始时间');
        $endTime = self::normalizeTime($settings['real_bet_end_time'] ?? '23:59', '真实投注结束时间');
        $filters = self::normalizeFilters($settings['filters'] ?? []);
        $stopProfit = self::normalizeLimit($settings['stop_profit'] ?? 0, '单套止盈');
        $stopLoss = self::normalizeLimit($settings['stop_loss'] ?? 0, '单套止损');
        $groupStopProfit = self::normalizeLimit($settings['group_stop_profit'] ?? 0, '整体止盈');
        $groupStopLoss = self::normalizeLimit($settings['group_stop_loss'] ?? 0, '整体止损');
        $realPeriodCap = self::integerInRange(
            $settings['real_period_cap'] ?? self::DEFAULT_REAL_PERIOD_CAP,
            1,
            self::MAX_REAL_PERIOD_CAP,
            '每期真实投注上限'
        );

        return [
            'mode' => self::MODE_BET,
            'trigger_misses' => $triggerMisses,
            'sound_misses_follow_trigger' => $soundMissesFollowTrigger,
            'sound_misses' => $soundMisses,
            'ladder' => $ladder,
            'continue_after_ladder' => !empty($settings['continue_after_ladder']) ? 1 : 0,
            'is_test' => $isTest,
            'bet_direct' => $betDirect,
            'real_bet_start_time' => $startTime,
            'real_bet_end_time' => $endTime,
            'filters' => $filters,
            'stop_profit' => $stopProfit,
            'stop_loss' => $stopLoss,
            'group_stop_profit' => $groupStopProfit,
            'group_stop_loss' => $groupStopLoss,
            'real_period_cap' => $realPeriodCap,
        ];
    }

    private static function normalizeLadder($input, array $schemes): array
    {
        if (is_string($input)) {
            $parts = preg_split('/[-‐‑‒–—−]/u', trim($input), -1, PREG_SPLIT_NO_EMPTY);
        } elseif (is_array($input)) {
            $parts = array_values($input);
        } else {
            $parts = [];
        }
        if (!$parts || count($parts) > self::MAX_LADDER_STEPS) {
            throw new InvalidArgumentException('投注梯度须填写 1 到 100 个金额');
        }

        $hasTwoDigitScheme = false;
        foreach ($schemes as $scheme) {
            if ((int)($scheme['fixed_count'] ?? 0) === 2) {
                $hasTwoDigitScheme = true;
                break;
            }
        }

        $ladder = [];
        foreach ($parts as $amount) {
            if (!is_scalar($amount)) {
                throw new InvalidArgumentException('投注梯度金额格式无效');
            }
            $amountString = trim((string)$amount);
            if (is_float($amount)) {
            } elseif (!preg_match('/^(?:0|[1-9][0-9]*)(?:\.[0-9]+)?$/D', $amountString)) {
                throw new InvalidArgumentException('投注梯度金额格式无效');
            }
            $amountNumber = (float)$amountString;
            $tenths = $amountNumber * 10;
            if (!is_finite($tenths) || abs($tenths - round($tenths)) > 0.00000001) {
                throw new InvalidArgumentException('投注梯度金额格式无效');
            }
            $amountValue = round($tenths) / 10;
            if ($amountValue < 0.1) {
                throw new InvalidArgumentException('三定、四定单注金额须至少 0.1 元');
            }
            if ($hasTwoDigitScheme && ($amountValue < 1 || floor($amountValue) !== $amountValue)) {
                throw new InvalidArgumentException('二定单注金额须为至少 1 元的整数');
            }
            $ladder[] = number_format($amountValue, 2, '.', '');
        }

        return $ladder;
    }

    private static function normalizeFilters($filters): array
    {
        if (!is_array($filters)) {
            throw new InvalidArgumentException('号码筛选设置无效');
        }

        $positionLimits = [];
        $rawPositionValue = $filters['position_limits'] ?? '';
        if ($rawPositionValue === null || $rawPositionValue === false || $rawPositionValue === []) {
            $rawPositionValue = '';
        }
        if (!is_scalar($rawPositionValue)) {
            throw new InvalidArgumentException('位置数字设置无效');
        }
        $rawPositions = trim((string)$rawPositionValue);
        if ($rawPositions !== '') {
            $tokens = preg_split('/\s+/u', $rawPositions, -1, PREG_SPLIT_NO_EMPTY);
            foreach ($tokens as $token) {
                if (!preg_match('/^(千|百|十|个)\s*[:：]\s*([0-9]{1,10})$/u', $token, $matches)) {
                    throw new InvalidArgumentException('位置数字请按“千:012 百:35”格式填写');
                }
                $position = ['千' => '1', '百' => '2', '十' => '3', '个' => '4'][$matches[1]];
                if (isset($positionLimits[$position])) {
                    throw new InvalidArgumentException('每个位置只能设置一次数字限制');
                }
                $positionLimits[$position] = implode('', array_unique(str_split($matches[2])));
            }
        }

        $includeDigits = self::normalizeDigits($filters['include_digits'] ?? '', '包含数字');
        $excludeDigits = self::normalizeDigits($filters['exclude_digits'] ?? '', '排除数字');
        $sumMin = self::optionalInteger($filters['sum_min'] ?? '', 0, 36, '和值下限');
        $sumMax = self::optionalInteger($filters['sum_max'] ?? '', 0, 36, '和值上限');
        if ($sumMin !== null && $sumMax !== null && $sumMin > $sumMax) {
            throw new InvalidArgumentException('和值下限不能大于上限');
        }

        $oddSel = self::optionalFilterValue($filters['odd_sel'] ?? null, '单双筛选');
        $evenSel = self::optionalFilterValue($filters['even_sel'] ?? null, '单双筛选');
        $bigSel = self::optionalFilterValue($filters['big_sel'] ?? null, '大小筛选');
        $smallSel = self::optionalFilterValue($filters['small_sel'] ?? null, '大小筛选');
        $oddPos = self::normalizePositions($filters['odd_pos'] ?? '', $oddSel, '单双筛选');
        $evenPos = self::normalizePositions($filters['even_pos'] ?? '', $evenSel, '单双筛选');
        $bigPos = self::normalizePositions($filters['big_pos'] ?? '', $bigSel, '大小筛选');
        $smallPos = self::normalizePositions($filters['small_pos'] ?? '', $smallSel, '大小筛选');
        $types = [];
        foreach (['type_2', 'type_3', 'type_4', 'type_22', 'type_2b', 'type_22b', 'type_3b', 'type_4b', 'type_3n_2b', 'type_4s'] as $typeKey) {
            $types[$typeKey] = ($filters[$typeKey] ?? '') === '' || ($filters[$typeKey] ?? null) === null
                ? null : self::integerInRange($filters[$typeKey], 0, 1, '号码类型筛选');
        }
        $recentDraws = self::integerInRange($filters['recent_draws'] ?? 0, 0, 3, '最近开奖过滤期数');

        return array_merge([
            'position_limits' => $positionLimits,
            'include_digits' => $includeDigits,
            'exclude_digits' => $excludeDigits,
            'sum_min' => $sumMin,
            'sum_max' => $sumMax,
            'odd_sel' => $oddSel,
            'odd_pos' => $oddPos,
            'even_sel' => $evenSel,
            'even_pos' => $evenPos,
            'big_sel' => $bigSel,
            'big_pos' => $bigPos,
            'small_sel' => $smallSel,
            'small_pos' => $smallPos,
            'recent_draws' => $recentDraws,
        ], $types);
    }

    private static function optionalFilterValue($value, string $label): ?int
    {
        if ($value === '' || $value === null) {
            return null;
        }
        return self::integerInRange($value, 0, 2, $label);
    }

    private static function normalizePositions($positions, ?int $mode, string $label): string
    {
        $positions = trim((string)$positions);
        if ($mode === null) {
            return '';
        }
        if (!preg_match('/^[1-4](?:\s*,\s*[1-4])*$/D', $positions)) {
            throw new InvalidArgumentException($label . '位置须由 1、2、3、4 组成');
        }
        return implode(',', array_values(array_unique(array_map('trim', explode(',', $positions)))));
    }

    private static function normalizeDigits($value, string $label): string
    {
        $value = trim((string)$value);
        if ($value !== '' && !preg_match('/^[0-9]{1,10}$/D', $value)) {
            throw new InvalidArgumentException($label . '只能填写 0 到 9');
        }
        return implode('', array_unique(str_split($value)));
    }

    private static function normalizeLimit($value, string $label): ?string
    {
        if ($value === '' || $value === null || (string)$value === '0') {
            return null;
        }
        if (!is_scalar($value) || !preg_match('/^(?:0|[1-9][0-9]*)(?:\.[0-9]{1,2})?$/D', (string)$value)) {
            throw new InvalidArgumentException($label . '金额格式无效');
        }
        return number_format((float)$value, 2, '.', '');
    }

    private static function normalizeTime($value, string $label): string
    {
        $value = trim((string)$value);
        if (!preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D', $value)) {
            throw new InvalidArgumentException($label . '格式无效');
        }
        return $value;
    }

    private static function optionalInteger($value, int $min, int $max, string $label): ?int
    {
        if ($value === '' || $value === null) {
            return null;
        }
        return self::integerInRange($value, $min, $max, $label);
    }

    private static function integerInRange($value, int $min, int $max, string $label): int
    {
        if (!is_scalar($value) || !preg_match('/^[0-9]+$/D', (string)$value)) {
            throw new InvalidArgumentException($label . '必须为整数');
        }
        $value = (int)$value;
        if ($value < $min || $value > $max) {
            throw new InvalidArgumentException($label . '超出允许范围');
        }
        return $value;
    }
}
