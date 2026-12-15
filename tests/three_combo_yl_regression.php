<?php

require dirname(__DIR__).'/backend/service/statics/yl/ThreeComboYlService.php';
require dirname(__DIR__).'/backend/service/statics/yl/FiveComboYlService.php';
require dirname(__DIR__).'/backend/service/statics/yl/ThreeDistinctYlService.php';
require dirname(__DIR__).'/backend/service/statics/yl/ThreeIndefiniteYlService.php';
require dirname(__DIR__).'/backend/service/statics/yl/ThreeBrothersYlService.php';

use backend\service\statics\yl\ThreeComboYlService;
use backend\service\statics\yl\FiveComboYlService;
use backend\service\statics\yl\ThreeDistinctYlService;
use backend\service\statics\yl\ThreeIndefiniteYlService;
use backend\service\statics\yl\ThreeBrothersYlService;

function assertSameValue($expected, $actual, string $message): void
{
    if ($expected !== $actual) {
        fwrite(STDERR, $message.' expected='.var_export($expected, true).' actual='.var_export($actual, true).PHP_EOL);
        exit(1);
    }
}

$codes = ThreeComboYlService::getCombinations();
assertSameValue(120, count($codes), '组合总数错误');
assertSameValue('012', $codes[0], '首个组合错误');
assertSameValue('789', $codes[119], '最后组合错误');
assertSameValue(true, ThreeComboYlService::isHit('012', [0, 0, 1, 2]), '0012应命中012');
assertSameValue(true, ThreeComboYlService::isHit('012', [1, 1, 1, 1]), '1111应命中012');
assertSameValue(false, ThreeComboYlService::isHit('012', [0, 1, 2, 3]), '出现3不应命中012');
assertSameValue(['012', '789'], ThreeComboYlService::normalizeCodeFilter('210, 987'), '号码标准化错误');
assertSameValue(10000, ThreeComboYlService::normalizePeriods(20000), '期数上限错误');

$draws = [
    ['qihao' => '003', 'code1' => 0, 'code2' => 1, 'code3' => 2, 'code4' => 3],
    ['qihao' => '002', 'code1' => 2, 'code2' => 2, 'code3' => 0, 'code4' => 1],
    ['qihao' => '001', 'code1' => 1, 'code2' => 1, 'code3' => 1, 'code4' => 1],
];
$stats = ThreeComboYlService::calculate($draws, ['012']);
assertSameValue(1, $stats[0]['current_miss'], '当前遗漏错误');
assertSameValue(0, $stats[0]['last_time_miss'], '上次遗漏错误');
assertSameValue(2, $stats[0]['hit_count'], '命中次数错误');

assertSameValue(true, ThreeComboYlService::isHit('238', [3, 3, 8, 8]), '3388应命中238');
assertSameValue(true, ThreeComboYlService::isHit('368', [3, 3, 8, 8]), '3388应命中368');
assertSameValue(true, ThreeComboYlService::isHit('378', [3, 3, 8, 8]), '3388应命中378');
assertSameValue(true, ThreeComboYlService::isHit('389', [3, 3, 8, 8]), '3388应命中389');

$sharedMissDraws = [];
for ($position = 0; $position < 46; $position++) {
    $sharedMissDraws[] = ['qihao' => (string)(100 - $position), 'code1' => 0, 'code2' => 0, 'code3' => 0, 'code4' => 0];
}
$sharedMissDraws[] = ['qihao' => '054', 'code1' => 3, 'code2' => 3, 'code3' => 8, 'code4' => 8];
$sharedMissStats = ThreeComboYlService::calculate($sharedMissDraws, ['238', '368', '378', '389']);
foreach ($sharedMissStats as $row) {
    assertSameValue(46, $row['current_miss'], $row['code'].'应可与其他复式号码同时遗漏46期');
}

$fiveCodes = FiveComboYlService::getCombinations();
assertSameValue(252, count($fiveCodes), '五字复式组合总数错误');
assertSameValue('01234', $fiveCodes[0], '五字复式首个组合错误');
assertSameValue('56789', $fiveCodes[251], '五字复式最后组合错误');
assertSameValue(true, FiveComboYlService::isHit('01234', [0, 0, 1, 2]), '0012应命中01234');
assertSameValue(false, FiveComboYlService::isHit('01234', [0, 1, 2, 5]), '出现5不应命中01234');
assertSameValue(['01234', '56789'], FiveComboYlService::normalizeCodeFilter('43210, 98765'), '五字复式号码标准化错误');

$distinctCodes = ThreeDistinctYlService::getCombinations();
assertSameValue(120, count($distinctCodes), '三字不重复组合总数错误');
assertSameValue('012', $distinctCodes[0], '三字不重复首个组合错误');
assertSameValue('789', $distinctCodes[119], '三字不重复最后组合错误');
assertSameValue(true, ThreeDistinctYlService::isHit('012', [0, 0, 1, 2]), '0012应命中不重复012');
assertSameValue(true, ThreeDistinctYlService::isHit('012', [0, 1, 2, 3]), '0123应命中不重复012');
assertSameValue(false, ThreeDistinctYlService::isHit('012', [0, 0, 1, 1]), '0011不应命中不重复012');
$distinctStats = ThreeDistinctYlService::calculate([
    ['qihao' => '003', 'code1' => 0, 'code2' => 0, 'code3' => 1, 'code4' => 2],
    ['qihao' => '002', 'code1' => 0, 'code2' => 1, 'code3' => 2, 'code4' => 3],
], ['012', '013', '123']);
assertSameValue(0, $distinctStats[0]['current_miss'], '不重复012当前遗漏错误');
assertSameValue(1, $distinctStats[1]['current_miss'], '不重复013当前遗漏错误');
assertSameValue(1, $distinctStats[2]['current_miss'], '不重复123当前遗漏错误');

$indefiniteCodes = ThreeIndefiniteYlService::getCombinations();
assertSameValue(20, ThreeIndefiniteYlService::TYPE, '三不定合类型编号错误');
assertSameValue(120, count($indefiniteCodes), '三不定合组合总数错误');
assertSameValue('012', $indefiniteCodes[0], '三不定合首个组合错误');
assertSameValue('789', $indefiniteCodes[119], '三不定合最后组合错误');
assertSameValue(true, ThreeIndefiniteYlService::isHit('012', [0, 0, 1, 2]), '三不定合允许前四位任意位置命中');
assertSameValue(true, ThreeIndefiniteYlService::isHit('012', [0, 1, 2, 3]), '三不定合不限制第四位额外号码');
assertSameValue(false, ThreeIndefiniteYlService::isHit('012', [0, 0, 1, 1]), '三不定合缺少一个选定号码时不应命中');
$indefiniteStats = ThreeIndefiniteYlService::calculate([
    ['qihao' => '003', 'code1' => 0, 'code2' => 0, 'code3' => 1, 'code4' => 2],
    ['qihao' => '002', 'code1' => 0, 'code2' => 1, 'code3' => 2, 'code4' => 3],
], ['012', '013', '123']);
assertSameValue($distinctStats, $indefiniteStats, '三不定合应与三字不重复遵循同一命中口径');

$brotherCodes = ThreeBrothersYlService::getCombinations();
assertSameValue(10, count($brotherCodes), '三兄弟组合数量错误');
assertSameValue(['012', '123', '234', '345', '456', '567', '678', '789', '019', '089'], $brotherCodes, '三兄弟组合内容错误');
assertSameValue(true, ThreeBrothersYlService::isHit('012', [0, 1, 2, 9]), '012三兄弟命中错误');
assertSameValue(true, ThreeBrothersYlService::isHit('019', [0, 1, 9, 9]), '019首尾三兄弟命中错误');
assertSameValue(false, ThreeBrothersYlService::isHit('012', [0, 1, 3, 9]), '012三兄弟误命中');
assertSameValue(['019', '012'], ThreeBrothersYlService::normalizeCodeFilter('910, 210, 013'), '只能筛选三兄弟号码');
$brotherStats = ThreeBrothersYlService::calculate([
    ['qihao' => '003', 'code1' => 0, 'code2' => 1, 'code3' => 2, 'code4' => 9],
    ['qihao' => '002', 'code1' => 0, 'code2' => 8, 'code3' => 9, 'code4' => 9],
    ['qihao' => '001', 'code1' => 1, 'code2' => 1, 'code3' => 1, 'code4' => 1],
]);
assertSameValue(10, count($brotherStats), '三兄弟应只统计十组');
assertSameValue(0, $brotherStats[0]['current_miss'], '012当前遗漏错误');
assertSameValue(0, $brotherStats[8]['current_miss'], '019当前遗漏错误');
assertSameValue(1, $brotherStats[9]['current_miss'], '089当前遗漏错误');

echo "three_combo_yl_regression: OK\n";
