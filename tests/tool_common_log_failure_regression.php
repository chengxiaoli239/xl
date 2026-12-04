<?php

require dirname(__DIR__) . '/common/tools/Tool_Common.php';

$appendLogLine = new ReflectionMethod(\common\tools\Tool_Common::class, 'appendLogLine');
if (PHP_VERSION_ID < 80100) {
    $appendLogLine->setAccessible(true);
}
$tempDirectory = sys_get_temp_dir() . '/tool-common-log-' . bin2hex(random_bytes(6));
if (!mkdir($tempDirectory, 0700)) {
    throw new RuntimeException('Unable to create temporary test directory');
}

try {
    $logFile = $tempDirectory . '/test.log';
    if ($appendLogLine->invoke(null, $logFile, "first\n") !== true) {
        throw new RuntimeException('Writable log destination should accept a line');
    }
    if (file_get_contents($logFile) !== "first\n") {
        throw new RuntimeException('Writable log destination did not retain the line');
    }

    $missingParent = $tempDirectory . '/missing/test.log';
    if ($appendLogLine->invoke(null, $missingParent, "second\n") !== false) {
        throw new RuntimeException('Unavailable log destination should report failure');
    }
} finally {
    @unlink($tempDirectory . '/test.log');
    @rmdir($tempDirectory);
}

echo "tool_common_log_failure_regression: OK\n";
