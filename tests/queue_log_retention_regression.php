<?php

namespace common\models {
    class QueueLog
    {
        public static function find(): QueueLogQueryStub
        {
            return new QueueLogQueryStub();
        }
    }

    class QueueLogQueryStub
    {
        public function andWhere($condition): self
        {
            return $this;
        }

        public function limit($limit): self
        {
            return $this;
        }

        public function one()
        {
            return null;
        }
    }
}

namespace common\tools {
    class Tool_Common
    {
        public static $messages = [];

        public static function log(...$arguments): void
        {
            self::$messages[] = $arguments;
        }
    }
}

namespace {
    require dirname(__DIR__) . '/vendor/autoload.php';
    require dirname(__DIR__) . '/vendor/yiisoft/yii2/Yii.php';
    require dirname(__DIR__) . '/common/service/jobs/CommonJob.php';

    class QueueLogRetentionRegressionJob extends \common\service\jobs\CommonJob
    {
        public function exec($params)
        {
            throw new RuntimeException('An orphaned queue message must not execute its job');
        }
    }

    $job = new QueueLogRetentionRegressionJob('expired-queue-log');
    $startedAt = microtime(true);
    $result = $job->execute(null);
    $elapsed = microtime(true) - $startedAt;

    if ($result !== true) {
        throw new RuntimeException('An orphaned queue message must be acknowledged');
    }
    if ($elapsed >= 1) {
        throw new RuntimeException('An orphaned queue message must not block its worker');
    }
    if (empty(\common\tools\Tool_Common::$messages)) {
        throw new RuntimeException('An orphaned queue message must be logged');
    }

    $cleanupSource = file_get_contents(dirname(__DIR__) . '/backend/service/datas/DatasClearService.php');
    $cleanupMethodStart = strpos($cleanupSource, 'private static function deleteExpiredQueueLogsInBatches');
    if ($cleanupMethodStart === false) {
        throw new RuntimeException('Queue log batch cleanup is missing');
    }
    $cleanupMethod = substr($cleanupSource, $cleanupMethodStart);
    if (strpos($cleanupMethod, 'status IN') !== false || strpos($cleanupMethod, 'create_time < :cutoffTime') === false) {
        throw new RuntimeException('Retention must remove all old queue-log statuses by creation time');
    }

    echo "queue_log_retention_regression: OK\n";
}
