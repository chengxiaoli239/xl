<?php

namespace backend\service\statics\yl;

/**
 * 三不定位合分遗漏：从 0-9 选择 3 个不同和值尾数，共 120 组。
 * 开奖前四位任取三个位置求和，和值尾数命中所选任一尾数即命中。
 */
class ThreeIndefiniteYlService extends ThreeDistinctYlService
{
    public const TYPE = 20;
    public const DEFAULT_PERIODS = 3000;
    // Keep the new hit rule isolated from summaries cached with the former
    // three-distinct-digit interpretation.
    public const ROW_VAL = 'three_indefinite_hefen_15x';

    public static function getHistoryPeriods(int $periods): int
    {
        $periods = static::normalizePeriods($periods);
        return intdiv($periods * 3 + 1, 2);
    }

    protected static function getHistoryMissRecordLimit(): int
    {
        return intdiv(parent::getHistoryMissRecordLimit() * 3 + 1, 2);
    }

    public static function isHit(string $combination, array $drawCodes): bool
    {
        if (count($drawCodes) < 4 || strlen($combination) !== 3) {
            return false;
        }

        $selectedTails = array_fill_keys(str_split($combination), true);
        $drawCodes = array_map('intval', array_slice($drawCodes, 0, 4));
        $sums = [
            $drawCodes[0] + $drawCodes[1] + $drawCodes[2],
            $drawCodes[0] + $drawCodes[1] + $drawCodes[3],
            $drawCodes[0] + $drawCodes[2] + $drawCodes[3],
            $drawCodes[1] + $drawCodes[2] + $drawCodes[3],
        ];

        foreach ($sums as $sum) {
            if (isset($selectedTails[(string)($sum % 10)])) {
                return true;
            }
        }

        return false;
    }

    protected static function matchingCombinations(array $drawCodes, array $hits): array
    {
        $matches = [];
        foreach ($hits as $combination => $positions) {
            if (static::isHit((string)$combination, $drawCodes)) {
                $matches[] = $combination;
            }
        }

        return $matches;
    }
}
