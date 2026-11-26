<?php

require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/vendor/yiisoft/yii2/Yii.php';
require dirname(__DIR__) . '/common/config/bootstrap.php';

use common\service\numberMonitor\NumberMonitorBetConfig;

function checkNumberMonitorBetConfig(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$monitor = NumberMonitorBetConfig::normalize([], [
    ['fixed_count' => 4],
]);
checkNumberMonitorBetConfig($monitor['mode'] === NumberMonitorBetConfig::MODE_MONITOR,
    'an omitted mode must remain monitor-only');

$bet = NumberMonitorBetConfig::normalize([
    'mode' => 'bet',
    'trigger_misses' => 3,
    'ladder' => ['0.1', '0.2', '0.3'],
    'bet_direct' => 2,
    'is_test' => 1,
    'real_period_cap' => 75000,
    'filters' => ['position_limits' => '千:012 百:35'],
], [
    ['fixed_count' => 3],
]);
checkNumberMonitorBetConfig($bet['ladder'] === ['0.10', '0.20', '0.30'],
    'decimal ladder values must be normalized to cents');
$typedLadder = NumberMonitorBetConfig::normalize([
    'mode' => 'bet',
    'ladder' => '0.1-0.2-0.3',
], [['fixed_count' => 4]]);
checkNumberMonitorBetConfig($typedLadder['ladder'] === ['0.10', '0.20', '0.30'],
    'the ladder format shown in the import dialog must be accepted');
$optionalFilters = NumberMonitorBetConfig::normalize([
    'mode' => 'bet',
    'ladder' => ['0.1'],
    'filters' => [
        'position_limits' => [],
        'odd_sel' => null,
        'odd_pos' => '1,2,3,4',
        'even_sel' => null,
        'even_pos' => '1,2,3,4',
        'big_sel' => null,
        'big_pos' => '1,2,3,4',
        'small_sel' => null,
        'small_pos' => '1,2,3,4',
    ],
], [['fixed_count' => 4]]);
checkNumberMonitorBetConfig($optionalFilters['filters']['position_limits'] === []
    && $optionalFilters['filters']['odd_sel'] === null
    && $optionalFilters['filters']['odd_pos'] === '',
    'opening optional filters without selecting a mode or position limit must not require extra input');
$jsonFloatLadder = NumberMonitorBetConfig::normalize([
    'mode' => 'bet',
    'ladder' => [0.1, 0.2, 0.1 + 0.2],
], [['fixed_count' => 4]]);
checkNumberMonitorBetConfig($jsonFloatLadder['ladder'] === ['0.10', '0.20', '0.30'],
    'JSON float serialization noise must normalize to the intended tenth');
$decimalStringLadder = NumberMonitorBetConfig::normalize([
    'mode' => 'bet',
    'ladder' => ['0.10', '0.20', '0.30000000000000004'],
], [['fixed_count' => 4]]);
checkNumberMonitorBetConfig($decimalStringLadder['ladder'] === ['0.10', '0.20', '0.30'],
    'decimal strings equivalent to tenths must normalize despite extra zeroes or float serialization tails');
$floatPrecisionRejected = false;
try {
    NumberMonitorBetConfig::normalize([
        'mode' => 'bet',
        'ladder' => [0.15],
    ], [['fixed_count' => 4]]);
} catch (InvalidArgumentException $exception) {
    $floatPrecisionRejected = strpos($exception->getMessage(), '格式无效') !== false;
}
checkNumberMonitorBetConfig($floatPrecisionRejected,
    'float normalization must not round invalid hundredth precision');
checkNumberMonitorBetConfig($bet['filters']['position_limits'] === ['1' => '012', '2' => '35'],
    'position limits must normalize by digit position');
checkNumberMonitorBetConfig($bet['real_period_cap'] === 75000,
    'the configured per-period real bet limit was not retained');
checkNumberMonitorBetConfig(NumberMonitorBetConfig::hasPlanFilters(['even_sel' => 0]),
    'an exclude filter with value zero must still be applied');
checkNumberMonitorBetConfig(NumberMonitorBetConfig::hasPlanFilters(['p1' => '0']),
    'a position filter containing only zero must still be applied');
checkNumberMonitorBetConfig(NumberMonitorBetConfig::hasPlanFilters(['type_4s' => 0]),
    'a four-single exclude filter must still be applied');
checkNumberMonitorBetConfig(!NumberMonitorBetConfig::hasPlanFilters(['filters' => ['is_filter' => 0]]),
    'an inactive recent-draw filter must remain disabled');

$twoDigitRejected = false;
try {
    NumberMonitorBetConfig::normalize([
        'mode' => 'bet',
        'ladder' => ['0.1'],
    ], [['fixed_count' => 2]]);
} catch (InvalidArgumentException $exception) {
    $twoDigitRejected = strpos($exception->getMessage(), '二定') !== false;
}
checkNumberMonitorBetConfig($twoDigitRejected, 'two-digit ladders below one whole unit must be rejected');

$invalidPositionRejected = false;
try {
    NumberMonitorBetConfig::normalize([
        'mode' => 'bet',
        'filters' => ['position_limits' => '千:01; DROP TABLE'],
    ], [['fixed_count' => 4]]);
} catch (InvalidArgumentException $exception) {
    $invalidPositionRejected = true;
}
checkNumberMonitorBetConfig($invalidPositionRejected, 'malformed position filter data must be rejected');

$invalidPrecisionRejected = false;
try {
    NumberMonitorBetConfig::normalize([
        'mode' => 'bet',
        'ladder' => ['0.15'],
    ], [['fixed_count' => 4]]);
} catch (InvalidArgumentException $exception) {
    $invalidPrecisionRejected = true;
}
checkNumberMonitorBetConfig($invalidPrecisionRejected, 'ladder precision must match the platform one-decimal increment');

$invalidCapRejected = false;
try {
    NumberMonitorBetConfig::normalize([
        'mode' => 'bet',
        'real_period_cap' => 1000000001,
    ], [['fixed_count' => 4]]);
} catch (InvalidArgumentException $exception) {
    $invalidCapRejected = true;
}
checkNumberMonitorBetConfig($invalidCapRejected, 'real bet cap above the hard safety ceiling must be rejected');

echo "Number monitor bet config regression checks passed\n";
