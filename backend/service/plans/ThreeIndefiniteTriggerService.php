<?php

namespace backend\service\plans;

use backend\service\statics\yl\ThreeIndefiniteYlService;

/** 三不定合单期入选规则。未勾选动态2类型53的计划不进入此逻辑。 */
class ThreeIndefiniteTriggerService
{
    public const FILTER_TYPE = 53;
    public const STATE_KEY = 'three_indefinite_trigger';

    public static function config(array $hz): ?array
    {
        $found = null;
        foreach ((array)($hz['filter_dynamic_types2'] ?? []) as $filter) {
            if ((int)($filter['type'] ?? 0) !== self::FILTER_TYPE) {
                continue;
            }
            if ($found !== null) {
                throw new \InvalidArgumentException('三不定合单期入选不能重复勾选');
            }
            $found = self::normalizeParams((array)($filter['params'] ?? []));
        }
        return $found;
    }

    public static function normalizeParams(array $params): array
    {
        $result = [];
        foreach (['x' => [0, 120], 'y' => [1, 1000]] as $key => [$min, $max]) {
            $value = $params[$key] ?? '';
            if (!is_scalar($value) || !preg_match('/^(0|[1-9][0-9]*)$/D', trim((string)$value))) {
                throw new \InvalidArgumentException('三不定合单期入选：x填排名0–120，y填遗漏期数1–1000，均须为整数');
            }
            $value = filter_var(trim((string)$value), FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
            if ($value === false) {
                throw new \InvalidArgumentException('三不定合单期入选：x填排名0–120（0表示任意排名），y填遗漏期数1–1000');
            }
            $result[$key] = $value;
        }
        return $result;
    }

    public static function validatePlan(array $attributes): void
    {
        if ((int)($attributes['playway'] ?? 0) !== 3 || !in_array((int)($attributes['tz_type'] ?? 0), [25, 34], true)
            || !in_array((int)($attributes['plan_type'] ?? -1), [0, 9], true)
            || (int)($attributes['is_number_monitor'] ?? 0) !== 0
            || (int)($attributes['is_batch_simulate'] ?? 0) !== 0
            || (int)($attributes['buy_type'] ?? 1) !== 1
            || (int)($attributes['bet_op_to_wp'] ?? 1) !== 1) {
            throw new \InvalidArgumentException('三不定合单期入选仅支持四定快选或四定导入的正买正常/遗漏倍投计划，不支持反买、反向盘口、号码监控或批量模拟');
        }
    }

    /** 与遗漏页一致，遗漏降序，号码升序。同遗漏不合并名次。 */
    public static function select(array $ranking, array $config): ?array
    {
        usort($ranking, static fn(array $a, array $b): int => ((int)$b['current_miss'] <=> (int)$a['current_miss']) ?: strcmp((string)$a['code'], (string)$b['code']));
        $rows = $config['x'] === 0 ? $ranking : array_slice($ranking, $config['x'] - 1, 1);
        foreach ($rows as $row) {
            $code = (string)($row['code'] ?? '');
            if (preg_match('/^[0-9]{3}$/D', $code) && count(array_unique(str_split($code))) === 3
                && empty($row['is_window_limit']) && (int)$row['current_miss'] === $config['y']) {
                return ['code' => $code, 'current_miss' => $config['y']];
            }
        }
        return null;
    }

    /** 只筛选现有候选，不扩大号码池，不改变前导零或原格式。 */
    public static function filterCodes(array $codes, ?array $selection): array
    {
        if ($selection === null) {
            return [];
        }
        return array_values(array_filter($codes, static function ($code) use ($selection): bool {
            $digits = str_replace(',', '', (string)$code);
            return preg_match('/^[0-9]{4}$/D', $digits)
                && ThreeIndefiniteYlService::isHit($selection['code'], str_split($digits));
        }));
    }

    public static function signature(array $hz, array $attributes): string
    {
        return hash('sha256', json_encode([
            self::config($hz), (int)$attributes['plan_type'], (int)$attributes['lottery_type'],
            (int)($attributes['is_test'] ?? 0), PlanSinglesService::normalize((string)($attributes['singles'] ?? '')),
            (int)($attributes['buy_type'] ?? 1), (int)$attributes['tz_type'],
        ]));
    }

    public static function savedState(array $hz, array $attributes, array $oldHz = []): array
    {
        $signature = self::signature($hz, $attributes);
        $state = $oldHz[self::STATE_KEY] ?? [];
        if (($state['signature'] ?? '') === $signature && !empty($state['generation'])) {
            return $state;
        }
        $fresh = ['signature' => $signature, 'generation' => bin2hex(random_bytes(12)), 'next_index' => 0, 'last_record_id' => 0];
        if (isset($state['last_trigger_qihao'])) {
            $fresh['last_trigger_qihao'] = (string)$state['last_trigger_qihao'];
        }
        return $fresh;
    }

    public static function singles(string $raw, $fallback): array
    {
        $parts = explode('-', PlanSinglesService::normalize(trim($raw) !== '' ? $raw : (string)$fallback));
        foreach ($parts as $part) {
            if (!is_numeric($part) || !is_finite((float)$part) || (float)$part <= 0) {
                throw new \InvalidArgumentException('三不定合单期入选的每档倍数必须大于0');
            }
        }
        return $parts;
    }

    /** 一次有效记录只推进一次。中奖按结算状态判断，不用盈亏正负代替中奖。 */
    public static function settle(array $state, array $record, int $count): array
    {
        if ($count < 1 || (int)($record['id'] ?? 0) <= (int)($state['last_record_id'] ?? 0)
            || (int)($record['status'] ?? 0) !== 1
            || (int)($record['cancel_status'] ?? 0) !== 0) {
            return $state;
        }
        $state['next_index'] = (float)($record['bonus'] ?? 0) > 0 ? (((int)($state['next_index'] ?? 0) + 1) % $count) : 0;
        $state['last_record_id'] = (int)$record['id'];
        $state['last_qihao'] = (string)$record['qihao'];
        return $state;
    }
}
