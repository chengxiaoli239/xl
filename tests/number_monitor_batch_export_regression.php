<?php

require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/vendor/yiisoft/yii2/Yii.php';
require dirname(__DIR__) . '/common/config/bootstrap.php';

use common\service\numberMonitor\NumberMonitorBatchExportService;
use common\service\numberMonitor\NumberSchemeParser;

function checkBatchExport(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$allFour = NumberMonitorBatchExportService::universe(4);
$selected = array_slice($allFour, 0, 5800);
$result = NumberMonitorBatchExportService::complement($selected, 4);
checkBatchExport(count($allFour) === 10000, 'four-fixed universe must contain 10,000 groups');
checkBatchExport(count($result) === 4200, '5,800 selected four-fixed groups must produce a 4,200-group complement');
checkBatchExport(count(array_intersect($selected, $result)) === 0, 'complement must not include imported groups');
checkBatchExport(count(array_unique(array_merge($selected, $result))) === 10000, 'selected plus complement must cover the full universe');

checkBatchExport(count(NumberMonitorBatchExportService::universe(3)) === 4000, 'three-fixed universe must contain 4,000 position-aware groups');
checkBatchExport(count(NumberMonitorBatchExportService::universe(2)) === 600, 'two-fixed universe must contain 600 position-aware groups');
checkBatchExport(in_array('12XX', NumberMonitorBatchExportService::universe(2), true), 'two-fixed groups must preserve positional X masks');
checkBatchExport(in_array('123X', NumberMonitorBatchExportService::universe(3), true), 'three-fixed groups must preserve positional X masks');

checkBatchExport(NumberMonitorBatchExportService::formatItemName(1, 'arabic') === '1', 'Arabic item name mismatch');
checkBatchExport(NumberMonitorBatchExportService::formatItemName(15, 'chinese') === '十五', 'Chinese item name mismatch');
checkBatchExport(NumberMonitorBatchExportService::formatItemName(21, 'chinese') === '二十一', 'multi-digit Chinese item name mismatch');
checkBatchExport(NumberMonitorBatchExportService::formatArchiveName(1, 'chinese') === '一_号码过滤结果.zip', 'single Chinese archive name mismatch');
checkBatchExport(NumberMonitorBatchExportService::formatArchiveName(1, 'chinese', [
    ['kind' => 'folder', 'name' => '夕阳1号'],
]) === '夕阳1号.zip', 'single folder archive name must match its source folder name');
checkBatchExport(NumberMonitorBatchExportService::formatArchiveName(1, 'arabic', [
    ['kind' => 'folder', 'name' => '../夕阳1号'],
]) === '夕阳1号.zip', 'folder archive name must remove path traversal components');
checkBatchExport(NumberMonitorBatchExportService::formatArchiveName(3, 'arabic') === '1-3_号码过滤结果.zip', 'multiple Arabic archive name mismatch');
checkBatchExport(NumberMonitorBatchExportService::formatArchiveName(3, 'chinese') === '一至三_号码过滤结果.zip', 'multiple Chinese archive name mismatch');
$queueBusinessId = NumberMonitorBatchExportService::queueBusinessId(str_repeat('a', 32));
checkBatchExport(strlen($queueBusinessId) === 32, 'batch queue business ID must fit the live 32-character column');
checkBatchExport($queueBusinessId !== NumberMonitorBatchExportService::queueBusinessId(str_repeat('b', 32)),
    'batch queue business IDs must remain unique across submitted tasks');
$serialized = NumberMonitorBatchExportService::formatPatterns(['1234', '5678']) . "\n"
    . NumberMonitorBatchExportService::formatPatterns(['12XX']);
$roundTrip = NumberSchemeParser::parse($serialized);
checkBatchExport(count($roundTrip) === 2 && $roundTrip[0]['patterns'] === ['1234', '5678']
    && $roundTrip[1]['patterns'] === ['12XX'], 'exported multi-scheme TXT must round-trip through the existing import parser');

$originalBackend = Yii::getAlias('@backend');
$testRoot = sys_get_temp_dir() . '/nm-batch-export-test-' . bin2hex(random_bytes(6));
mkdir($testRoot, 0775, true);
Yii::setAlias('@backend', $testRoot);
$sourcePath = $testRoot . '/source.txt';
file_put_contents($sourcePath, "1234 4567\n");
$upload = (object)[
    'error' => UPLOAD_ERR_OK,
    'extension' => 'txt',
    'size' => filesize($sourcePath),
    'tempName' => $sourcePath,
    'name' => 'plan-source.txt',
];
$queued = NumberMonitorBatchExportService::createQueuedJob(
    1,
    [$upload],
    ['items' => [['kind' => 'file', 'name' => '来源号码计划.txt', 'files' => [0]]]],
    [],
    true,
    'folder',
    'chinese'
);
checkBatchExport($queued['status'] === 'queued', 'batch export should create a queued task record');
checkBatchExport($queued['input_items'][0]['name'] === '来源号码计划.txt', 'source item name should be recorded');
checkBatchExport($queued['input_items'][0]['source_names'][0] === 'plan-source.txt', 'uploaded filename should be recorded');
checkBatchExport($queued['download_name'] === '一_号码过滤结果.zip', 'planned archive filename should be recorded before processing');
$downloaded = NumberMonitorBatchExportService::markDownloaded(1, $queued['job_id']);
checkBatchExport($downloaded === null, 'queued tasks must not be marked as downloaded before completion');
$statusPath = $testRoot . '/runtime/number-monitor-batch-export/uid-1/' . $queued['job_id'] . '/status.json';
$status = json_decode(file_get_contents($statusPath), true);
$status['status'] = 'completed';
file_put_contents($statusPath, json_encode($status, JSON_UNESCAPED_UNICODE));
$downloaded = NumberMonitorBatchExportService::markDownloaded(1, $queued['job_id']);
checkBatchExport($downloaded['download_count'] === 1, 'download count should be persisted');
checkBatchExport($downloaded['downloads'][0]['name'] === '一_号码过滤结果.zip', 'downloaded archive filename should be persisted');
$jobs = NumberMonitorBatchExportService::listJobs(1);
checkBatchExport(count($jobs) === 1 && $jobs[0]['input_items'][0]['name'] === '来源号码计划.txt', 'task history should expose input source names');
Yii::setAlias('@backend', $originalBackend);
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($testRoot, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
foreach ($iterator as $entry) {
    $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
}
rmdir($testRoot);

echo "number_monitor_batch_export_regression: OK\n";
