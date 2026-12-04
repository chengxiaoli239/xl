<?php

function assertPostDrawChain(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$root = dirname(__DIR__);
$drawPipeline = file_get_contents($root . '/common/tools/KjDataGet.php');
$planPipeline = file_get_contents($root . '/backend/service/BetService.php');
$profitPipeline = file_get_contents($root . '/backend/service/OpKjService.php');
$monitorPipeline = file_get_contents($root . '/backend/service/NumberMonitorService.php');
$betRecordWriter = file_get_contents($root . '/backend/service/BetService.php');

foreach ([
    'OperateBetPlans::class',
    'Update1NumYlJob::class',
    'PeiShuProfitsJob::class',
    'CommonDataStaticsJob::class',
    'StaticHzProfitsJob::class',
    'StaticSdProfitsJob::class',
    'UpdateCodeTypeYlJob::class',
    'UpdateThreeComboYlJob::class',
    'UpdateFiveComboYlJob::class',
    'UpdateFiveAllReverseYlJob::class',
    'UpdateThreeDistinctYlJob::class',
    'UpdateThreeBrothersYlJob::class',
] as $job) {
    assertPostDrawChain(strpos($drawPipeline, $job) !== false, 'post-draw chain is missing ' . $job);
}

assertPostDrawChain(
    strpos($planPipeline, 'push_queue_fast(UserPlanBetJob::class') !== false,
    'post-draw plan creation must keep dispatching plan record processing'
);
assertPostDrawChain(
    strpos($profitPipeline, "'profits' => \$profits") !== false
        && strpos($profitPipeline, "'status' => 1") !== false,
    '开奖 record processing must persist calculated profit and handled status'
);
assertPostDrawChain(
    strpos($monitorPipeline, 'INSERT IGNORE INTO {{%number_monitor_bet_draw_events}}') !== false
        && strpos($monitorPipeline, 'self::advanceBetState(') !== false,
    'number-monitor draw events must persist and advance streak/ladder state'
);

$insertRecordStart = strpos($betRecordWriter, 'public static function insertRecord(');
$insertRecordEnd = strpos($betRecordWriter, 'public static function getCodesByPlan(', $insertRecordStart);
$insertRecordBody = $insertRecordStart === false || $insertRecordEnd === false
    ? '' : substr($betRecordWriter, $insertRecordStart, $insertRecordEnd - $insertRecordStart);
assertPostDrawChain(
    strpos($insertRecordBody, 'if(!$isMonitorBetPlan && !DataDealStatus::find()') !== false,
    'an incomplete post-draw statistics status must not block number-monitor plan record creation'
);

$placeBetStart = strpos($monitorPipeline, 'private static function placeBetLocked(');
$placeBetEnd = strpos($monitorPipeline, 'public static function hasDrawnBetPeriod(', $placeBetStart);
$placeBetBody = $placeBetStart === false || $placeBetEnd === false
    ? '' : substr($monitorPipeline, $placeBetStart, $placeBetEnd - $placeBetStart);
$recordWriteOffset = strpos($placeBetBody, '\\backend\\service\\BetService::insertRecord(');
$taskLookupOffset = $recordWriteOffset === false ? false : strpos(
    $placeBetBody,
    '\\backend\\models\\BetErrorPlansTask::find()',
    $recordWriteOffset + strlen('\\backend\\service\\BetService::insertRecord(')
);
assertPostDrawChain(
    $recordWriteOffset !== false && $taskLookupOffset !== false && $recordWriteOffset < $taskLookupOffset,
    'game-record/task persistence must run before any later execution/login decision'
);

$queueConfig = file_get_contents($root . '/deploy/supervisor/xl-lottery-queues.ini');
$monitorConfig = file_get_contents($root . '/deploy/supervisor/xl-lottery-monitor.ini');
$batchConfig = file_get_contents($root . '/deploy/supervisor/xl-lottery-batch-export.ini');
foreach ([$queueConfig, $monitorConfig, $batchConfig] as $config) {
    assertPostDrawChain(
        strpos($config, '/www/server/php/84/bin/php') !== false
            && strpos($config, 'php74-yii') === false,
        'all deployed Yii worker templates must use the approved PHP 8.4 CLI path'
    );
}

echo "post_draw_worker_chain_regression: OK\n";
