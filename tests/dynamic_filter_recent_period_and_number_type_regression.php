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
$formModel = new yii\base\DynamicModel(['filter_dynamic_types2']);
foreach ([[], [51], [52], [52, 51], [54], [54, 51]] as $selected) {
    $formModel->filter_dynamic_types2 = DynamicFilterService::getDynamicTypesForForm(
        array_map(static fn ($type) => ['type' => (string)$type, 'params' => []], $selected)
    );
    foreach (DynamicFilterService::DYNAMIC_FILTER_TYPES as $index => $definition) {
        $html = yii\helpers\Html::activeCheckbox($formModel, "filter_dynamic_types2[$index][type]",
            ['value' => $definition['type'], 'label' => false]);
        if ((strpos($html, ' checked') !== false) !== in_array($definition['type'], $selected, true)) {
            throw new RuntimeException('新建和编辑计划只能勾选已保存的动态过滤项');
        }
    }
}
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
$db->createCommand('ALTER TABLE lt_ssc_kj_data ADD COLUMN code5 INTEGER DEFAULT 8')->execute();
$reverse = static fn ($x, $y = 1) => ['type' => '54', 'params' => ['x' => $x, 'y' => $y]];
if (($types[54]['params'] ?? null) !== ['x' => '', 'y' => '']) {
    throw new RuntimeException('全倒新建表单应留空位置和期数，不得预填示例');
}
if (!isset($types[54]) || $types[54]['playway'] !== [3]
    || !DynamicFilterService::hasStrictEmptyResultFilter([$reverse('2345')])
    || DynamicType2Service::normalizePermutationParams(['x' => '2345， 135,531', 'y' => '30']) !== ['x' => '2345,135', 'y' => 30, 'mode' => 'exclude']) {
    throw new RuntimeException('全倒选项、中文逗号或位置去重不正确');
}
foreach ([['',''],['',1],['2345',''],['12345',1],['112',1],['0',1],['6',1],['12、45',1],['1,,3',1],['1',0],['1',10001],['1','1.5'],[[],1]] as [$x,$y]) {
    try {
        DynamicType2Service::normalizePermutationParams(compact('x', 'y'));
        throw new RuntimeException('不应接受无效的全倒条件');
    } catch (InvalidArgumentException $expected) {
    }
}
foreach (['', 'wrong', null, [], 1] as $mode) {
    try {
        DynamicType2Service::normalizePermutationParams(['x'=>'2345', 'y'=>1, 'mode'=>$mode]);
        throw new RuntimeException('全倒非法取舍方式不应默认执行过滤');
    } catch (InvalidArgumentException $expected) {
    }
}
// 当前期 34598，前一期 94598。按数字次数做独立穷举，验证位置不固定且不跨期拼接。
foreach ([['2345',1,['4598']], ['135',1,['358']], ['15',1,['38']], ['5',1,['8']],
    ['1234,2345',1,['3459','4598']], ['2345,135',1,['4598','358']], ['1234',2,['3459','9459']]] as [$x,$y,$patterns]) {
    $actual = DynamicType2Service::filterRecentPermutations($plan, compact('x','y'), $allFourDigitCodes, '20261212002', '20261212003');
    $taken = DynamicType2Service::filterRecentPermutations($plan, compact('x','y') + ['mode'=>'include'], $allFourDigitCodes, '20261212002', '20261212003');
    if ($actual !== DynamicType2Service::filterRecentPermutations($plan, compact('x','y') + ['mode'=>'exclude'], $allFourDigitCodes, '20261212002', '20261212003')) {
        throw new RuntimeException('全倒旧计划与显式过滤结果不一致');
    }
    foreach ($allFourDigitCodes as $index => $code) {
        $exclude = false;
        foreach ($patterns as $pattern) {
            $matches = true;
            foreach (array_count_values(str_split($pattern)) as $digit => $count) {
                $matches = $matches && substr_count($code, (string)$digit) >= $count;
            }
            $exclude = $exclude || $matches;
        }
        if (isset($actual[$index]) === $exclude || isset($taken[$index]) !== $exclude) {
            throw new RuntimeException('全倒匹配错误：'.$x.' / '.$code);
        }
    }
}
$db->createCommand('UPDATE lt_ssc_kj_data SET code1=4, code2=5, code3=9, code4=3, code5=6 WHERE id=2')->execute();
$frontFour = ['4,5,9,3', '5,9,3,6', '6,3,9,5', '6,9,5,0'];
if (array_values(DynamicType2Service::filterRecentPermutations($plan, ['x'=>'2345','y'=>1], $frontFour, '20261212002', '20261212003')) !== ['4,5,9,3', '6,9,5,0']
    || array_values(DynamicType2Service::filterRecentPermutations($plan, ['x'=>'235','y'=>1], $frontFour, '20261212002', '20261212003')) !== ['4,5,9,3']) {
    throw new RuntimeException('开奖来源可以用第5位，最终候选必须保持前四位的原始格式和顺序');
}
$db->createCommand('UPDATE lt_ssc_kj_data SET code1=3, code2=4, code3=5, code4=9, code5=0 WHERE id=2')->execute();
if (array_values(DynamicType2Service::filterRecentPermutations($plan, ['x'=>'15','y'=>1], ['0,0,3,1','1230','0033','0034','3000','0000','3333'], '20261212002', '20261212003')) !== ['0000','3333']) {
    throw new RuntimeException('含零的全倒未正确剔除');
}
$db->createCommand('UPDATE lt_ssc_kj_data SET code5=8 WHERE id=2')->execute();
if (array_values(DynamicFilterService::getFilterDynamic2($plan, [$reverse('2345')])) !== array_values(array_diff($codes, ['9,4,5,8']))
    || DynamicFilterService::getFilterDynamic2($plan, [$reverse('11')]) !== []
    || DynamicFilterService::getFilterDynamic2($plan, [$reverse('235', 3)]) !== []) {
    throw new RuntimeException('全倒应取第五位，配置异常时应仅返回空结果');
}
$pairFilter = [['type' => '52', 'params' => []]];
if (($types[52]['playway'] ?? []) !== [3] || !DynamicFilterService::hasStrictEmptyResultFilter($pairFilter)
    || array_values(DynamicFilterService::getFilterDynamic2($plan, $pairFilter)) !== ['3,4,5,8','3,8,5,9','3,2,5,9','3,8,9,1','3,4,1,8']) {
    throw new RuntimeException('四定对数应只取本彩种当前已处理期的前四位，不能读取未来期');
}
foreach (['05', '16', '27', '38', '49'] as $pair) {
    $remaining = DynamicType2Service::excludePreviousPairs($allFourDigitCodes, strrev($pair).$pair);
    foreach ($allFourDigitCodes as $i => $code) {
        $a = substr_count($code, $pair[0]);
        $b = substr_count($code, $pair[1]);
        if (isset($remaining[$i]) !== ($a * $b === 0 && max($a, $b) < 3)) {
            throw new RuntimeException('对数'.$pair.'错误处理'.$code);
        }
    }
}
$examples = ['4491','9943','4936','4492','3999','3444','4499','9444','9142','4411','9900','1234'];
if (array_values(DynamicType2Service::excludePreviousPairs($examples, '3491')) !== ['4411','9900','1234']
    || DynamicType2Service::excludePreviousPairs($examples, '1234') !== $examples
    || DynamicType2Service::excludePreviousPairs(['5,1,2,0','4447','9199','4095'], '0549') !== []) {
    throw new RuntimeException('上期无对数、两组对数、非相邻对数或三重处理错误');
}
$combined = [$pairFilter[0], ['type' => 51, 'params' => ['x' => '123', 'y' => 1]]];
foreach ([$combined, array_reverse($combined)] as $filters) {
    if (array_values(DynamicFilterService::getFilterDynamic2($plan, $filters)) !== ['3,8,5,9','3,2,5,9','3,8,9,1','3,4,1,8']) {
        throw new RuntimeException('对数与历史位置过滤交换顺序后应保留相同号码');
    }
}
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
$db->createCommand('INSERT INTO lt_tz_types VALUES (2, 25, 3)')->execute();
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
$pairSettings = $importSettings + ['filter_dynamic_types2' => [['type' => '52', 'params' => []]]];
$db->createCommand()->update('lt_user_sys_plans', ['hz_Arr' => json_encode($pairSettings)], ['id' => 1])->execute();
$db->createCommand()->update('lt_num4_type', [
    'code_1' => '3', 'code_2' => '4', 'code_3' => '5', 'code_4' => '8',
], ['code' => '3,4,5,8', 'code_type' => 4])->execute();
$db->createCommand()->batchInsert('lt_num4_type',
    ['code', 'code_type', 'code_1', 'code_2', 'code_3', 'code_4'], [
        ['3,8,5,9', 4, '3', '8', '5', '9'],
        ['3,4,8,9', 4, '3', '4', '8', '9'],
        ['4,9,9,1', 4, '4', '9', '9', '1'],
        ['3,2,5,9', 4, '3', '2', '5', '9'],
    ])->execute();
if (BetService::getCodes(34, 1, json_encode($pairSettings), 1) !== '3,4,5,8') {
    throw new RuntimeException('四定导入正买应按上期对数过滤候选号码');
}
$inverseCodes = array_filter(explode('@', BetService::getCodes(34, 0, json_encode($pairSettings), 1)), 'strlen');
if (in_array('3,4,5,8', $inverseCodes, true)
    || in_array('3,4,8,9', $inverseCodes, true)
    || in_array('4,9,9,1', $inverseCodes, true)
    || !in_array('3,8,5,9', $inverseCodes, true)
    || !in_array('3,2,5,9', $inverseCodes, true)) {
    throw new RuntimeException('四定反买的对数排除必须作用于最终号码，不能遗漏或恢复已排除号码');
}
if (BetService::getCodes(25, 1, json_encode($pairSettings), 1) !== '3,2,5,9@3,4,5,8@3,8,5,9') {
    throw new RuntimeException('四定快选应排除对数并保留其余号码');
}
$reverseSettings = $importSettings + ['filter_dynamic_types2' => [$reverse('35')]];
$takeSettings = $reverseSettings;
$takeSettings['filter_dynamic_types2'][0]['params']['mode'] = 'include';
if (BetService::getCodes(34, 1, json_encode($takeSettings), 1) !== '3,4,5,8'
    || BetService::getCodes(25, 1, json_encode($takeSettings), 1) !== '3,4,5,8@3,8,5,9'
    || BetService::getCodes(34, 0, json_encode($takeSettings), 1) !== '3,8,5,9') {
    throw new RuntimeException('全倒取模式应仅保留最终候选中的匹配项');
}
$takeSettings['filter_dynamic_types2'][0]['params']['x'] = '2345';
if (BetService::getCodes(34, 1, json_encode($takeSettings), 1) !== '') {
    throw new RuntimeException('全倒取模式无匹配时不能恢复原号码');
}
if (!BetService::skipPermutationTask(json_encode($reverseSettings), '')
    || !BetService::skipPermutationTask($reverseSettings + ['bet_op_to_wp'=>'2'], '3,4,5,8')
    || BetService::skipPermutationTask($reverseSettings + ['bet_op_to_wp'=>1], '0,0,0,0')
    || BetService::skipPermutationTask($pairSettings + ['bet_op_to_wp'=>2], '')
    || BetService::skipPermutationTask('not-json', '')) {
    throw new RuntimeException('只对全倒计划阻止空号码或下游盘口再次取补集');
}
if (BetService::getCodes(34, 1, json_encode($reverseSettings), 1) !== ''
    || BetService::getCodes(25, 1, json_encode($reverseSettings), 1) !== '3,2,5,9@3,4,8,9@4,9,9,1'
    || BetService::getCodes(34, 0, json_encode($reverseSettings), 1) !== '3,4,8,9@4,9,9,1@3,2,5,9') {
    throw new RuntimeException('全倒必须过滤四定快选、导入和反买后的最终候选');
}
foreach ([[$reverse('35'), $pairFilter[0]], [$pairFilter[0], $reverse('35')]] as $filters) {
    $settings = $importSettings + ['filter_dynamic_types2' => $filters];
    if (BetService::getCodes(25, 1, json_encode($settings), 1) !== '3,2,5,9') {
        throw new RuntimeException('对数和全倒组合只剔除现有候选，不能因顺序不同恢复号码');
    }
}
$combinedSettings = $importSettings + ['filter_dynamic_types2' => $combined];
$db->createCommand()->update('lt_user_sys_plans', ['hz_Arr' => json_encode($combinedSettings)], ['id' => 1])->execute();
if (BetService::getCodes(34, 0, json_encode($combinedSettings), 1) !== '') {
    throw new RuntimeException('对数与其他条件组合后候选为空时不能反买全量号码');
}
$db->createCommand()->update('lt_user_sys_plans', ['hz_Arr' => json_encode($pairSettings)], ['id' => 1])->execute();
$db->createCommand()->update('lt_import_plan_codes', ['codes' => '3,4,8,9@4,9,9,1'], ['id' => 1])->execute();
if (BetService::getCodes(34, 1, json_encode($pairSettings), 1) !== '') {
    throw new RuntimeException('导入号码全部包含对数时不应保留原号码');
}
$db->createCommand()->update('lt_import_plan_codes', ['codes' => '3,4,5,8'], ['id' => 1])->execute();
$db->createCommand()->delete('lt_ssc_kj_data', ['lottery_type' => 8, 'qihao' => '20261212002'])->execute();
if (BetService::getCodes(34, 0, json_encode($reverseSettings), 1) !== '') {
    throw new RuntimeException('当前期缺失不得按更早期全倒或反买全量号码');
}
if (BetService::getCodes(34, 1, json_encode($pairSettings), 1) !== ''
    || BetService::getCodes(34, 0, json_encode($pairSettings), 1) !== '') {
    throw new RuntimeException('上期开奖记录缺失时必须阻止号码过滤失败后继续下注');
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
    || !DynamicFilterService::hasStrictEmptyResultFilter([['type' => 52]])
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
