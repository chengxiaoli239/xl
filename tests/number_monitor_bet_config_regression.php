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
checkNumberMonitorBetConfig($bet['sound_misses_follow_trigger'] === 1
    && $bet['sound_misses'] === 3,
    'bet sound reminders must follow the trigger threshold by default');
$independentSoundThreshold = NumberMonitorBetConfig::normalize([
    'mode' => 'bet',
    'trigger_misses' => 3,
    'sound_misses_follow_trigger' => 0,
    'sound_misses' => 5,
    'ladder' => ['0.1'],
], [['fixed_count' => 4]]);
checkNumberMonitorBetConfig($independentSoundThreshold['trigger_misses'] === 3
    && $independentSoundThreshold['sound_misses_follow_trigger'] === 0
    && $independentSoundThreshold['sound_misses'] === 5,
    'bet sound reminder threshold must be independently configurable');
$invalidSoundThresholdRejected = false;
try {
    NumberMonitorBetConfig::normalize([
        'mode' => 'bet',
        'trigger_misses' => 3,
        'sound_misses_follow_trigger' => 0,
        'sound_misses' => 0,
        'ladder' => ['0.1'],
    ], [['fixed_count' => 4]]);
} catch (InvalidArgumentException $exception) {
    $invalidSoundThresholdRejected = strpos($exception->getMessage(), '声音提醒期数') !== false;
}
checkNumberMonitorBetConfig($invalidSoundThresholdRejected,
    'an independent bet sound threshold outside the allowed range must be rejected');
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

$realBet = NumberMonitorBetConfig::normalize([
    'mode' => 'bet',
    'ladder' => ['0.1', '0.2'],
    'is_test' => 0,
    'real_bet_start_time' => '08:00',
    'real_bet_end_time' => '23:59',
], [['fixed_count' => 4]]);
checkNumberMonitorBetConfig($realBet['is_test'] === 0
    && $realBet['real_bet_start_time'] === '08:00'
    && $realBet['real_bet_end_time'] === '23:59',
    'real execution mode and its time window must survive normalization');

$hiddenPlanHzBuilder = new ReflectionMethod(\backend\service\NumberMonitorService::class, 'buildHiddenBetPlanHz');
$hiddenPlanHzBuilder->setAccessible(true);
$hiddenHz = $hiddenPlanHzBuilder->invoke(null, NumberMonitorBetConfig::normalize([
    'mode' => 'bet',
    'ladder' => ['0.1'],
    'filters' => [
        'position_limits' => '千:012',
        'include_digits' => '35',
        'exclude_digits' => '8',
        'sum_min' => 4,
        'sum_max' => 20,
        'odd_sel' => 2,
        'odd_pos' => '1,2,3,4',
        'type_3' => 0,
        'recent_draws' => 2,
    ],
], [['fixed_count' => 4]]), '12X4', 3, 8);
checkNumberMonitorBetConfig(($hiddenHz['p1'] ?? '') === '012'
    && ($hiddenHz['arise_in'] ?? '') === '35'
    && ($hiddenHz['exclude_codes'] ?? '') === '8'
    && ($hiddenHz['odd_sel'] ?? null) === 2
    && ($hiddenHz['odd_pos'] ?? '') === '1,2,4'
    && ($hiddenHz['type_3'] ?? null) === 0
    && ($hiddenHz['filters']['filter_xQ_before'] ?? '') === '1~2',
    'the edited filters must be translated into the same hidden plan fields as import filters');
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

checkNumberMonitorBetConfig(\backend\service\NumberMonitorService::isRealBetLoginSuccessful(['status' => 200]),
    'a successful automatic login response must be accepted');
checkNumberMonitorBetConfig(\backend\service\plans\BetErrorPlansTaskService::canRecordMonitorTaskWithoutBetUrl(
        (object)['is_number_monitor' => 1])
    && !\backend\service\plans\BetErrorPlansTaskService::canRecordMonitorTaskWithoutBetUrl(
        (object)['is_number_monitor' => 0]),
    'only number-monitor plans may persist a task with a missing bookmaker URL');
checkNumberMonitorBetConfig(\backend\service\NumberMonitorService::isRealBetLoginSuccessful(['status' => 301, 'msg' => '已经是登录状态']),
    'the positive already-logged-in response wrapped by BaseService must not pause real betting');
checkNumberMonitorBetConfig(!\backend\service\NumberMonitorService::isRealBetLoginSuccessful(['status' => 301, 'msg' => '301 Moved Permanently']),
    'an actual redirect response must remain a login failure');
checkNumberMonitorBetConfig(\backend\service\Lucky5\Lucky5Service::isBetRedirectHttpStatus(301)
    && \backend\service\Lucky5\Lucky5Service::isBetRedirectHttpStatus(308)
    && !\backend\service\Lucky5\Lucky5Service::isBetRedirectHttpStatus(200),
    'bookmaker HTTP redirects must be surfaced without forwarding bet payloads');
checkNumberMonitorBetConfig(\backend\service\NumberMonitorService::shouldEnsureRealBetLoginAtExecution(true, \backend\models\thirdD\BetsBackend::BET_TYPE_SERVER_API)
    && !\backend\service\NumberMonitorService::shouldEnsureRealBetLoginAtExecution(true, \backend\models\thirdD\BetsBackend::BET_TYPE_LOCAL_API)
    && !\backend\service\NumberMonitorService::shouldEnsureRealBetLoginAtExecution(false, \backend\models\thirdD\BetsBackend::BET_TYPE_SERVER_API),
    'only real server-side number-monitor execution should run the login preflight after records are created');
checkNumberMonitorBetConfig(\backend\service\NumberMonitorService::isPendingRealBetAttemptStatus(0, \backend\models\NumberMonitorBetAttempt::STATUS_WAITING)
    && \backend\service\NumberMonitorService::isPendingRealBetAttemptStatus(0, \backend\models\NumberMonitorBetAttempt::STATUS_QUEUED)
    && !\backend\service\NumberMonitorService::isPendingRealBetAttemptStatus(1, \backend\models\NumberMonitorBetAttempt::STATUS_WAITING)
    && !\backend\service\NumberMonitorService::isPendingRealBetAttemptStatus(0, \backend\models\NumberMonitorBetAttempt::STATUS_FAILED)
    && !\backend\service\NumberMonitorService::isPendingRealBetAttemptStatus(0, \backend\models\NumberMonitorBetAttempt::STATUS_UNKNOWN),
    'real attempts must hold ladder advancement until queued execution resolves, while terminal states must not hold it');
checkNumberMonitorBetConfig(\backend\service\NumberMonitorService::isBetTaskDefinitelyNotSent(
        \backend\models\BetErrorPlansTask::STATUS_CAN_NOT_RE_PUSH,
        '未开盘或者已关盘'
    )
    && !\backend\service\NumberMonitorService::isBetTaskDefinitelyNotSent(
        \backend\models\BetErrorPlansTask::STATUS_CAN_NOT_RE_PUSH,
        '盘口请求超时，结果不确定'
    )
    && \backend\service\NumberMonitorService::isBetTaskDefinitelyNotSent(
        \backend\models\BetErrorPlansTask::STATUS_FAIL,
        '投注数据处理超时，本任务未发送盘口请求'
    )
    && !\backend\service\NumberMonitorService::isBetTaskDefinitelyNotSent(
        \backend\models\BetErrorPlansTask::STATUS_FAIL,
        '已拒绝'
    ),
    'a closed-period task must not be mistaken for an ambiguous sportsbook result');
checkNumberMonitorBetConfig(\common\service\jobs\plan\UserTaskBetDispatchJob::isUncertainWaitState(
        \backend\models\BetErrorPlansTask::STATUS_WAIT,
        1760000000
    )
    && !\common\service\jobs\plan\UserTaskBetDispatchJob::isUncertainWaitState(
        \backend\models\BetErrorPlansTask::STATUS_WAIT,
        0
    )
    && !\common\service\jobs\plan\UserTaskBetDispatchJob::isUncertainWaitState(
        \backend\models\BetErrorPlansTask::STATUS_SUCCESS,
        1760000000
    ),
    'a task that started but remains waiting must not be automatically submitted again');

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

checkNumberMonitorBetConfig(NumberMonitorBetConfig::DEFAULT_REAL_PERIOD_CAP > 0
    && \backend\service\NumberMonitorService::DEFAULT_SCHEMES_PER_USER === 200
    && \backend\service\NumberMonitorService::MAX_SCHEMES_PER_USER === 800,
    'account scheme limits must default to 200 and allow a maximum of 800');
checkNumberMonitorBetConfig(\backend\service\NumberMonitorService::classifyBetPeriodState('20261129010', '20261129010', false) === 'active'
    && \backend\service\NumberMonitorService::classifyBetPeriodState('20261129010', '20261129011', false) === 'expired'
    && \backend\service\NumberMonitorService::classifyBetPeriodState('20261129011', '20261129010', false) === 'future'
    && \backend\service\NumberMonitorService::classifyBetPeriodState('20261129010', '20261129010', true) === 'expired'
    && \backend\service\NumberMonitorService::classifyBetPeriodState('20261129010', '', false) === 'unknown',
    'number-monitor bets must only write tasks for the active five-minute period');
checkNumberMonitorBetConfig(\backend\service\NumberMonitorService::canAddAccountSchemes(199, 1, 200)
    && !\backend\service\NumberMonitorService::canAddAccountSchemes(200, 1, 200)
    && \backend\service\NumberMonitorService::canAddAccountSchemes(799, 1, 800)
    && !\backend\service\NumberMonitorService::canAddAccountSchemes(800, 1, 800),
    'account scheme capacity must enforce the configured per-user limit');
checkNumberMonitorBetConfig(\backend\service\NumberMonitorService::normalizeAccountSchemeLimit(800) === 800,
    'the maximum VIP scheme limit must be accepted');
checkNumberMonitorBetConfig(\backend\service\NumberMonitorService::classifyBetPeriodState('20261129010', '20261129010', false) === 'active'
    && \backend\service\NumberMonitorService::classifyBetPeriodState('20261129010', '20261129011', false) === 'expired'
    && \backend\service\NumberMonitorService::classifyBetPeriodState('20261129011', '20261129010', false) === 'future'
    && \backend\service\NumberMonitorService::classifyBetPeriodState('20261129010', '20261129010', true) === 'expired'
    && \backend\service\NumberMonitorService::classifyBetPeriodState('20261129010', '', false) === 'unknown',
    'number-monitor bets must only write tasks for the active five-minute period');
checkNumberMonitorBetConfig(\backend\service\NumberMonitorService::resolveBetPeriodAfterDraw('20261129015', false, '20261129016') === '20261129015'
    && \backend\service\NumberMonitorService::resolveBetPeriodAfterDraw('20261129015', true, '20261129016') === '20261129016'
    && \backend\service\NumberMonitorService::resolveBetPeriodAfterDraw('20261129015', true, '') === '',
    'a stale period status must advance past locally confirmed draws without reusing an old period');

$invalidSchemeLimitRejected = false;
try {
    \backend\service\NumberMonitorService::normalizeAccountSchemeLimit(801);
} catch (InvalidArgumentException $exception) {
    $invalidSchemeLimitRejected = true;
}
checkNumberMonitorBetConfig($invalidSchemeLimitRejected, 'scheme limits above 800 must be rejected');
checkNumberMonitorBetConfig(\backend\service\NumberMonitorService::accountSchemeImportLockName(82)
    !== \backend\service\NumberMonitorService::accountSchemeImportLockName(83),
    'account imports must use separate locks per UID');

echo "Number monitor bet config regression checks passed\n";
