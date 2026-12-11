<?php

require dirname(__DIR__).'/vendor/autoload.php';
require dirname(__DIR__).'/vendor/yiisoft/yii2/Yii.php';
require dirname(__DIR__).'/common/config/bootstrap.php';

use backend\service\numbers\DynamicFilterService;
use backend\service\numbers\DynamicType2Service;

$types = array_column(DynamicFilterService::DYNAMIC_FILTER_TYPES, null, 'type');
if (!isset($types[48], $types[49], $types[50]) || $types[48]['params'] !== ['x' => '']
    || $types[48]['playway'] !== [2, 3] || $types[49]['params'] !== []
    || $types[49]['playway'] !== [1, 2, 3] || $types[50]['params'] !== []
    || $types[50]['playway'] !== [1, 2, 3]) {
    throw new RuntimeException('新增动态过滤类型定义错误');
}

$threePositionCodes = DynamicType2Service::buildFilter48Codes([
    ['code1' => 3, 'code2' => 4, 'code3' => 5, 'code4' => 9],
    ['code1' => 1, 'code2' => 2, 'code3' => 3, 'code4' => 4],
], 2);
if (count($threePositionCodes) !== 8
    || !in_array('3,4,5,X', $threePositionCodes, true)
    || !in_array('X,2,3,4', $threePositionCodes, true)) {
    throw new RuntimeException('最近期数的三定直码展开错误');
}
$fourPositionCodes = DynamicType2Service::buildFilter48Codes([
    ['code_4n_str' => '3,4,5,9'],
    ['code_4n_str' => '1,2,3,4'],
], 3);
if ($fourPositionCodes !== ['3,4,5,9', '1,2,3,4']) {
    throw new RuntimeException('最近期数的四定直码读取错误');
}

$pools = DynamicType2Service::getFilter49PositionPools(['3', '4', '5', '9']);
if ($pools !== [
    1 => ['3', '6', '9'],
    2 => ['1', '4', '7'],
    3 => ['2', '5', '8'],
    4 => ['3', '6', '9'],
]) {
    throw new RuntimeException('上期3459号码类型映射不正确');
}
$zeroPools = DynamicType2Service::getFilter49PositionPools(['0', '4', '5', '9']);
if ($zeroPools[1] !== ['0', '2', '5', '8']) {
    throw new RuntimeException('上期为0时必须使用0258号码池');
}
$rangePools = DynamicType2Service::getFilter50PositionPools(['3', '4', '5', '9']);
if ($rangePools !== [
    1 => ['1', '2', '3'],
    2 => ['4', '5', '6'],
    3 => ['4', '5', '6'],
    4 => ['7', '8', '9'],
]) {
    throw new RuntimeException('上期3459号码区间映射不正确');
}
$rangeZeroPools = DynamicType2Service::getFilter50PositionPools(['0', '4', '5', '9']);
if ($rangeZeroPools[1] !== ['0', '1', '2', '3']) {
    throw new RuntimeException('上期为0时必须使用0123号码池');
}

$draw = ['4', '1', '5', '1'];
$typePools = DynamicType2Service::getFilter49PositionPools($draw);
$rangePoolsForDraw = DynamicType2Service::getFilter50PositionPools($draw);
$allFourDigitCodes = [];
$matchedTypeCodes = [];
$matchedRangeCodes = [];
for ($number = 0; $number < 10000; $number++) {
    $code = str_pad((string)$number, 4, '0', STR_PAD_LEFT);
    $digits = str_split($code);
    $allFourDigitCodes[] = $code;

    $matchesType = true;
    $matchesRange = true;
    foreach ($digits as $index => $digit) {
        $position = $index + 1;
        $matchesType = $matchesType && in_array($digit, $typePools[$position], true);
        $matchesRange = $matchesRange && in_array($digit, $rangePoolsForDraw[$position], true);
    }
    if ($matchesType) {
        $matchedTypeCodes[] = $code;
    }
    if ($matchesRange) {
        $matchedRangeCodes[] = $code;
    }
}

$afterTypeExclusion = DynamicType2Service::excludeMatchedFilterCodes($allFourDigitCodes, $matchedTypeCodes);
$afterRangeExclusion = DynamicType2Service::excludeMatchedFilterCodes($allFourDigitCodes, $matchedRangeCodes);
$afterBothExclusions = array_values(array_intersect($afterTypeExclusion, $afterRangeExclusion));
if (count($matchedTypeCodes) !== 81 || count($matchedRangeCodes) !== 81
    || count($afterBothExclusions) !== 9839 || in_array('1151', $afterBothExclusions, true)) {
    throw new RuntimeException('类型49和50应分别排除命中组，组合后不能只保留号码池交集');
}

$db = new yii\db\Connection(['dsn' => 'sqlite::memory:']);
$db->open();
$db->createCommand('CREATE TABLE lt_num4_type (code TEXT, code_type INTEGER, code_1 TEXT, code_2 TEXT, code_3 TEXT, code_4 TEXT)')->execute();

foreach ([
    [3, [], $pools, 81],
    [2, ['4'], $pools, 27],
    [1, ['3', '4'], $pools, 9],
    [3, [], $zeroPools, 108],
] as [$playway, $fixed, $positionPools, $expectedCount]) {
    $rows = [];
    for ($a = 0; $a <= 10; $a++) {
        for ($b = 0; $b <= 10; $b++) {
            for ($c = 0; $c <= 10; $c++) {
                for ($d = 0; $d <= 10; $d++) {
                    $digits = [
                        $a === 10 ? 'X' : (string)$a,
                        $b === 10 ? 'X' : (string)$b,
                        $c === 10 ? 'X' : (string)$c,
                        $d === 10 ? 'X' : (string)$d,
                    ];
                    if (count(array_filter($digits, static function ($digit): bool { return $digit === 'X'; })) !== 3 - $playway) {
                        continue;
                    }
                    $code = implode('', $digits);
                    $rows[$code] = array_merge([$code, $playway + 1], $digits);
                }
            }
        }
    }
    $db->createCommand()->batchInsert('lt_num4_type',
        ['code', 'code_type', 'code_1', 'code_2', 'code_3', 'code_4'], array_values($rows))->execute();

    $applicablePools = $positionPools;
    foreach ($fixed as $position) {
        unset($applicablePools[(int)$position]);
    }
    $query = (new yii\db\Query())->select(['code'])->from('lt_num4_type')
        ->where(['code_type' => $playway + 1]);
    foreach (DynamicType2Service::filter44PositionWhere($playway, $applicablePools, $fixed) as $condition) {
        $query->andWhere($condition);
    }
    $codes = $query->column($db);
    if (count($codes) !== $expectedCount) {
        throw new RuntimeException('号码类型筛选组数错误，playway='.$playway.' count='.count($codes));
    }
    foreach ($codes as $code) {
        foreach (str_split($code) as $index => $digit) {
            if ($digit !== 'X' && !in_array($digit, $positionPools[$index + 1], true)) {
                throw new RuntimeException('号码类型筛选结果包含池外数字');
            }
        }
    }
    $db->createCommand()->delete('lt_num4_type')->execute();
}

foreach ([
    [3, [], $rangePools, 81],
    [2, ['4'], $rangePools, 27],
    [1, ['3', '4'], $rangePools, 9],
    [3, [], $rangeZeroPools, 108],
] as [$playway, $fixed, $positionPools, $expectedCount]) {
    $rows = [];
    for ($a = 0; $a <= 10; $a++) {
        for ($b = 0; $b <= 10; $b++) {
            for ($c = 0; $c <= 10; $c++) {
                for ($d = 0; $d <= 10; $d++) {
                    $digits = [
                        $a === 10 ? 'X' : (string)$a,
                        $b === 10 ? 'X' : (string)$b,
                        $c === 10 ? 'X' : (string)$c,
                        $d === 10 ? 'X' : (string)$d,
                    ];
                    if (count(array_filter($digits, static function ($digit): bool { return $digit === 'X'; })) !== 3 - $playway) {
                        continue;
                    }
                    $code = implode('', $digits);
                    $rows[$code] = array_merge([$code, $playway + 1], $digits);
                }
            }
        }
    }
    $db->createCommand()->batchInsert('lt_num4_type',
        ['code', 'code_type', 'code_1', 'code_2', 'code_3', 'code_4'], array_values($rows))->execute();

    $applicablePools = $positionPools;
    foreach ($fixed as $position) {
        unset($applicablePools[(int)$position]);
    }
    $query = (new yii\db\Query())->select(['code'])->from('lt_num4_type')
        ->where(['code_type' => $playway + 1]);
    foreach (DynamicType2Service::filter44PositionWhere($playway, $applicablePools, $fixed) as $condition) {
        $query->andWhere($condition);
    }
    $codes = $query->column($db);
    if (count($codes) !== $expectedCount) {
        throw new RuntimeException('号码区间筛选组数错误，playway='.$playway.' count='.count($codes));
    }
    foreach ($codes as $code) {
        foreach (str_split($code) as $index => $digit) {
            if ($digit !== 'X' && !in_array($digit, $positionPools[$index + 1], true)) {
                throw new RuntimeException('号码区间筛选结果包含区间外数字');
            }
        }
    }
    $db->createCommand()->delete('lt_num4_type')->execute();
}

echo "dynamic_filter_recent_period_and_number_type_regression: OK (recent direct codes, number-type and range pools, 2/3/4-fixed)\n";
