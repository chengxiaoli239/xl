<?php

require dirname(__DIR__).'/vendor/autoload.php';
require dirname(__DIR__).'/vendor/yiisoft/yii2/Yii.php';
require dirname(__DIR__).'/common/config/bootstrap.php';
require_once dirname(__DIR__).'/common/common.php';

use backend\service\numbers\DynamicFilterService;
use backend\service\numbers\DynamicType2Service;
use backend\service\BetService;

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

class HistoricalPositionTestCache extends yii\base\Component
{
    public function get($key) { return false; }
    public function setex($key, $ttl, $value) {}
    public function sadd($key, $value) { return 1; }
    public function expire($key, $ttl) {}
}

new yii\console\Application([
    'id' => 'historical-position-regression',
    'basePath' => dirname(__DIR__),
    'params' => ['IMPORT_CODES_TYPES' => [34]],
    'components' => [
        'db' => $db,
        'cache' => yii\caching\DummyCache::class,
        'commonRedis' => HistoricalPositionTestCache::class,
    ],
]);
$db->tablePrefix = 'lt_';
$db->createCommand('CREATE TABLE lt_data_deal_status (id INTEGER, lottery_type INTEGER, qihao TEXT, next_qihao TEXT)')->execute();
$db->createCommand('INSERT INTO lt_data_deal_status VALUES (1, 8, "20261212002", "20261212003")')->execute();
$db->createCommand('CREATE TABLE lt_ssc_kj_data (id INTEGER, index_id INTEGER, lottery_type INTEGER, qihao TEXT, code1 INTEGER, code2 INTEGER, code3 INTEGER, code4 INTEGER)')->execute();
$db->createCommand()->batchInsert('lt_ssc_kj_data', ['id', 'index_id', 'lottery_type', 'qihao', 'code1', 'code2', 'code3', 'code4'], [
    [1, 1, 8, '20261212001', 9, 4, 5, 9],
    [2, 2, 8, '20261212002', 3, 4, 5, 9],
    [3, 3, 8, '20261212003', 3, 2, 5, 9],
    [4, 3, 9, '20261212002', 3, 8, 9, 2],
])->execute();
$codes = ['3,4,5,8', '3,4,8,9', '3,8,5,9', '9,4,5,8', '3,2,5,9', '3,8,9,1', '2,4,5,9', '3,4,1,8'];
$db->createCommand()->batchInsert('lt_num4_type', ['code', 'code_type'], array_map(
    static function ($code) { return [$code, 4]; },
    $codes
))->execute();

$type = DynamicFilterService::MATCH_HISTORICAL_POSITIONS;
$plan = (object)['id' => 1, 'lottery_type' => 8, 'playway' => 3, 'hz_Arr' => '{}'];
foreach ([
    ['123，124、234,123', '1', ['3,8,5,9', '9,4,5,8', '3,2,5,9', '3,8,9,1', '3,4,1,8']],
    ['123,124,234', '2', ['3,8,5,9', '3,2,5,9', '3,8,9,1', '3,4,1,8']],
    ['134', '1', ['3,4,5,8', '3,4,8,9', '9,4,5,8', '3,8,9,1', '2,4,5,9', '3,4,1,8']],
] as [$positions, $periods, $expected]) {
    $actual = DynamicFilterService::getFilterDynamic2($plan, [
        ['type' => (string)$type, 'params' => ['x' => $positions, 'y' => $periods]],
    ]);
    if (array_values($actual) !== $expected) {
        throw new RuntimeException('历史位置过滤结果不正确：'.$positions.' / '.$periods);
    }
}

$db->createCommand()->delete('lt_num4_type', ['not', ['code' => '3,4,5,8']])->execute();
if (DynamicFilterService::getFilterDynamic2($plan, [['type' => $type, 'params' => ['x' => '123', 'y' => 1]]]) !== []) {
    throw new RuntimeException('全部号码被剔除时应返回空结果');
}
$db->createCommand('CREATE TABLE lt_tz_types (id INTEGER PRIMARY KEY, type INTEGER, playway INTEGER)')->execute();
$db->createCommand('INSERT INTO lt_tz_types VALUES (1, 34, 3)')->execute();
$db->createCommand('CREATE TABLE lt_user_sys_plans (id INTEGER PRIMARY KEY, lottery_type INTEGER, playway INTEGER, hz_Arr TEXT, plan_type INTEGER, is_number_monitor INTEGER)')->execute();
$db->createCommand('CREATE TABLE lt_import_plan_codes (id INTEGER PRIMARY KEY, plan_id INTEGER, plan_id_sort_key INTEGER, status INTEGER, codes TEXT)')->execute();
$db->createCommand('INSERT INTO lt_import_plan_codes VALUES (1, 1, 0, 1, "3,4,5,8")')->execute();
$importSettings = ['change_per' => 0, 'turn_key' => 0];
$historicalSettings = $importSettings + ['filter_dynamic_types2' => [
    ['type' => (string)$type, 'params' => ['x' => '123', 'y' => 1]],
]];
$db->createCommand()->insert('lt_user_sys_plans', [
    'id' => 1, 'lottery_type' => 8, 'playway' => 3, 'plan_type' => 1, 'is_number_monitor' => 0,
    'hz_Arr' => json_encode($historicalSettings),
])->execute();
if (BetService::getCodes(34, 1, json_encode($historicalSettings), 1) !== ''
    || BetService::getCodes(34, 1, json_encode($importSettings), 1) !== '3,4,5,8') {
    throw new RuntimeException('标准四定导入号码入口必须按配置保留空结果');
}
foreach ([['125', '100'], ['123', '0'], ['123,', '100'], ['123', '10001']] as [$positions, $periods]) {
    try {
        DynamicType2Service::normalizeHistoricalPositionParams(['x' => $positions, 'y' => $periods]);
        throw new RuntimeException('不应接受无效的位置或期数');
    } catch (InvalidArgumentException $expected) {
    }
}

$fourPositionGroups = DynamicType2Service::normalizeFilter30PositionGroups('1234,1345，2345', 3);
if ($fourPositionGroups !== [[1, 2, 3, 4], [1, 3, 4, 5], [2, 3, 4, 5]]) {
    throw new RuntimeException('最新期数直码应支持多个四定位位置组合');
}
if (DynamicType2Service::normalizeFilter30PositionValue('1345，2345', 3) !== '1345,2345') {
    throw new RuntimeException('中文逗号应在保存时规范为英文逗号');
}
$enumerationCommaMessage = '';
try {
    DynamicType2Service::normalizeFilter30PositionGroups('1345、2345', 3);
} catch (InvalidArgumentException $expected) {
    $enumerationCommaMessage = $expected->getMessage();
}
if (strpos($enumerationCommaMessage, '中文顿号') === false) {
    throw new RuntimeException('中文顿号必须提示并拒绝保存');
}
if (!DynamicFilterService::hasStrictEmptyResultFilter([['type' => '30']])
    || !DynamicFilterService::hasStrictEmptyResultFilter([['type' => 51]])
    || DynamicFilterService::hasStrictEmptyResultFilter([['type' => 49]])) {
    throw new RuntimeException('位置过滤无结果时应阻止计划生成未过滤投注号码');
}
$latestFiveDigitDraw = [
    'code1' => 4, 'code2' => 5, 'code3' => 9, 'code4' => 3, 'code5' => 6,
];
$fourPositionCodes = DynamicType2Service::buildFilter30Codes(
    [$latestFiveDigitDraw],
    DynamicType2Service::normalizeFilter30PositionGroups('1345,2345', 3)
);
if ($fourPositionCodes !== ['4,9,3,6', '5,9,3,6']) {
    throw new RuntimeException('开奖号45936按1345、2345位置提取应为4936、5936');
}
foreach (['', '1345,,2345', '1155', '1234,234'] as $invalidPositionGroups) {
    try {
        DynamicType2Service::normalizeFilter30PositionGroups($invalidPositionGroups, 3);
        throw new RuntimeException('应拒绝重复位置、空组合或长度不匹配的位置组合');
    } catch (InvalidArgumentException $expected) {
    }
}

echo "dynamic_filter_recent_period_and_number_type_regression: OK\n";
