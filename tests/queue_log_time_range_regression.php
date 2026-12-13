<?php

require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/backend/service/BaseService.php';
require dirname(__DIR__) . '/backend/service/tools/QueueService.php';

$service = new \backend\service\tools\QueueService();
$method = new ReflectionMethod($service, 'isValidTimeRange');
$method->setAccessible(true);

$cases = [
    ['2026-12-13 06:00:00 ~ 2026-12-13 07:00:00', true],
    ['', false],
    ['{{ defaultCreateTime }}', false],
    [['2026-12-13 06:00:00', '2026-12-13 07:00:00'], false],
    ['2026-02-30 06:00:00 ~ 2026-03-01 07:00:00', false],
    ['2026-12-13 07:00:00 ~ 2026-12-13 06:00:00', false],
    ['2026-12-13 06:00:00', false],
];

foreach ($cases as [$value, $expected]) {
    $actual = $method->invoke($service, $value);
    if ($actual !== $expected) {
        throw new RuntimeException('Unexpected validation result for ' . $value);
    }
}

$view = file_get_contents(dirname(__DIR__) . '/backend/modules/forum/views/queue-log/list.html');
if (strpos($view, '{{ defaultCreateTime }}') !== false
    || strpos($view, "$('#create_time').val(formatDateTime(start) + ' ~ ' + formatDateTime(now))") === false) {
    throw new RuntimeException('Queue log list must initialize a real client-side date range');
}

echo "queue_log_time_range_regression: OK\n";
