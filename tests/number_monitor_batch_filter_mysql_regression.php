<?php

$dsn = getenv('NUMBER_MONITOR_TEST_DSN') ?: '';
if (!preg_match('/(?:^|;)dbname=monitor_test(?:;|$)/', $dsn)) {
    fwrite(STDERR, "Set NUMBER_MONITOR_TEST_DSN to an isolated monitor_test database.\n");
    exit(2);
}
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/vendor/yiisoft/yii2/Yii.php';
require dirname(__DIR__) . '/common/config/bootstrap.php';

new yii\console\Application([
    'id' => 'number-monitor-batch-filter-test',
    'basePath' => dirname(__DIR__) . '/console',
    'runtimePath' => sys_get_temp_dir(),
    'components' => [
        'cache' => ['class' => yii\caching\ArrayCache::class],
        'db' => [
            'class' => yii\db\Connection::class,
            'dsn' => $dsn,
            'username' => getenv('NUMBER_MONITOR_TEST_USER') ?: 'root',
            'password' => getenv('NUMBER_MONITOR_TEST_PASSWORD') ?: '',
            'tablePrefix' => 'lt_',
            'charset' => 'utf8mb4',
        ],
    ],
]);

$db = Yii::$app->db;
$db->createCommand('DROP TABLE IF EXISTS `lt_num4_type`')->execute();
$columns = [
    'id' => 'INT NOT NULL AUTO_INCREMENT PRIMARY KEY',
    'code' => 'VARCHAR(16) NOT NULL',
    'code_type' => 'TINYINT NOT NULL',
    'code_1' => 'CHAR(1) NOT NULL', 'code_2' => 'CHAR(1) NOT NULL',
    'code_3' => 'CHAR(1) NOT NULL', 'code_4' => 'CHAR(1) NOT NULL',
    'code_5' => 'CHAR(1) NULL', 'codes_hz' => 'INT NOT NULL DEFAULT 0',
    'type_2' => 'TINYINT NOT NULL DEFAULT 0', 'type_3' => 'TINYINT NOT NULL DEFAULT 0',
    'type_4' => 'TINYINT NOT NULL DEFAULT 0', 'type_22' => 'TINYINT NOT NULL DEFAULT 0',
    'type_2b' => 'TINYINT NOT NULL DEFAULT 0', 'type_22b' => 'TINYINT NOT NULL DEFAULT 0',
    'type_3b' => 'TINYINT NOT NULL DEFAULT 0', 'type_4b' => 'TINYINT NOT NULL DEFAULT 0',
    'type_3n_2b' => 'TINYINT NOT NULL DEFAULT 0', 'type_4s' => 'TINYINT NOT NULL DEFAULT 0',
];
$db->createCommand()->createTable('{{%num4_type}}', $columns)->execute();
foreach ([
    ['1000', 1, 0], ['2000', 0, 0], ['1111', 1, 1], ['1234', 0, 0],
] as $row) {
    $digits = str_split($row[0]);
    $db->createCommand()->insert('{{%num4_type}}', [
        'code' => implode(',', $digits), 'code_type' => 4,
        'code_1' => $digits[0], 'code_2' => $digits[1], 'code_3' => $digits[2], 'code_4' => $digits[3],
        'codes_hz' => array_sum($digits), 'type_2' => $row[1], 'type_3' => $row[2],
    ])->execute();
}

function checkBatchFilter(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$positionFiltered = common\service\numberMonitor\NumberMonitorBatchExportService::filterPatterns(
    ['1000', '2000', '1111', '1234'], 4, ['position_limits' => '千:1'], 8
);
checkBatchFilter($positionFiltered === ['1000', '1111', '1234'], 'position filters must use the existing quick-select filter engine');

$oddFiltered = common\service\numberMonitor\NumberMonitorBatchExportService::filterPatterns(
    ['1000', '2000', '1111', '1234'], 4,
    ['odd_sel' => 2, 'odd_pos' => '1'], 8
);
checkBatchFilter($oddFiltered === ['1000', '1111', '1234'], 'odd-position filters must apply to imported patterns');

$typeFiltered = common\service\numberMonitor\NumberMonitorBatchExportService::filterPatterns(
    ['1000', '2000', '1111', '1234'], 4, ['type_2' => 1], 8
);
checkBatchFilter($typeFiltered === ['1000', '1111'], 'number-type filters must use the stored canonical type flags');

$db->createCommand('DROP TABLE IF EXISTS `lt_num4_type`')->execute();
echo "number_monitor_batch_filter_mysql_regression: OK\n";
