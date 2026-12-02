<?php

// Uses an isolated in-memory database; no production data or betting requests.
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/vendor/yiisoft/yii2/Yii.php';
require dirname(__DIR__) . '/common/config/bootstrap.php';

use backend\service\NumberMonitorService;
use backend\modules\forum\controllers\NumberMonitorController;
use backend\models\SystemConfig;
use common\models\AdminModel;

function checkHistory(bool $valid, string $message): void
{
    if (!$valid) {
        throw new RuntimeException($message);
    }
}

$app = new yii\console\Application([
    'id' => 'number-monitor-history-test',
    'basePath' => dirname(__DIR__) . '/console',
    'runtimePath' => sys_get_temp_dir(),
    'components' => [
        'cache' => ['class' => yii\caching\ArrayCache::class],
        'db' => [
            'class' => yii\db\Connection::class,
            'dsn' => 'sqlite::memory:',
            'tablePrefix' => 'lt_',
        ],
        'user' => [
            'class' => yii\web\User::class,
            'identityClass' => AdminModel::class,
            'enableSession' => false,
        ],
    ],
]);
$db = $app->db;
$db->createCommand('CREATE TABLE lt_admin (id INTEGER PRIMARY KEY, username TEXT NOT NULL,
    user_type INTEGER NOT NULL DEFAULT 0, status INTEGER NOT NULL DEFAULT 10)')->execute();
$db->createCommand('CREATE TABLE lt_number_monitor_files (id INTEGER PRIMARY KEY, uid INTEGER NOT NULL,
    lottery_type INTEGER NOT NULL DEFAULT 8, status INTEGER NOT NULL DEFAULT 1,
    scheme_count INTEGER NOT NULL DEFAULT 2)')->execute();
$db->createCommand('CREATE TABLE lt_number_monitor_schemes (id INTEGER PRIMARY KEY, file_id INTEGER NOT NULL,
    uid INTEGER NOT NULL DEFAULT 0,
    title TEXT NOT NULL, lottery_type INTEGER NOT NULL, pattern_count INTEGER NOT NULL DEFAULT 1,
    started_draw_id INTEGER NOT NULL, last_draw_id INTEGER NOT NULL)')->execute();
$db->createCommand('CREATE TABLE lt_number_monitor_patterns (id INTEGER PRIMARY KEY, scheme_id INTEGER NOT NULL,
    pattern TEXT NOT NULL, occurrence_count INTEGER NOT NULL DEFAULT 1)')->execute();
$db->createCommand('CREATE TABLE lt_number_monitor_user_settings (uid INTEGER PRIMARY KEY,
    real_period_cap INTEGER NOT NULL DEFAULT 100000, max_scheme_count INTEGER NOT NULL DEFAULT 200,
    updated_at INTEGER NOT NULL DEFAULT 0)')->execute();
$db->createCommand("CREATE TABLE lt_number_monitor_account_metrics (
    uid INTEGER NOT NULL, lottery_type INTEGER NOT NULL, monitor_qihao TEXT, monitor_scheme_count INTEGER NOT NULL DEFAULT 0,
    monitor_hit_count INTEGER NOT NULL DEFAULT 0, monitor_compute_ms INTEGER NOT NULL DEFAULT 0,
    monitor_total_ms INTEGER NOT NULL DEFAULT 0, monitor_queue_class TEXT NOT NULL DEFAULT '',
    monitor_queue_name TEXT NOT NULL DEFAULT '', monitor_processed_at INTEGER,
    bet_qihao TEXT, bet_scheme_count INTEGER NOT NULL DEFAULT 0, bet_processing_ms INTEGER NOT NULL DEFAULT 0,
    bet_total_ms INTEGER NOT NULL DEFAULT 0, bet_queue_class TEXT NOT NULL DEFAULT '',
    bet_queue_name TEXT NOT NULL DEFAULT '', bet_processed_at INTEGER,
    server_bet_qihao TEXT, server_bet_duration_ms INTEGER NOT NULL DEFAULT 0,
    server_bet_job_class TEXT NOT NULL DEFAULT '', server_bet_queue_name TEXT NOT NULL DEFAULT '',
    server_bet_processed_at INTEGER, updated_at INTEGER NOT NULL DEFAULT 0,
    PRIMARY KEY (uid, lottery_type))")->execute();
$db->createCommand('CREATE TABLE lt_ssc_kj_data (id INTEGER PRIMARY KEY, lottery_type INTEGER NOT NULL,
    qihao TEXT NOT NULL, code_4n_str TEXT NOT NULL, created_at INTEGER NOT NULL DEFAULT 0)')->execute();
$db->createCommand('CREATE TABLE lt_system_config (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL,
    key TEXT NOT NULL, value TEXT NOT NULL, desc TEXT NOT NULL DEFAULT "", extend TEXT NOT NULL DEFAULT "",
    status INTEGER NOT NULL DEFAULT 2, created_at INTEGER NOT NULL DEFAULT 0, updated_at INTEGER NOT NULL DEFAULT 0)')->execute();

$db->createCommand()->insert('{{%number_monitor_files}}', ['id' => 1, 'uid' => 123])->execute();
$db->createCommand()->batchInsert('{{%admin}}', ['id', 'username'], [
    [123, 'owner-a'], [456, 'owner-b'],
])->execute();
$db->createCommand()->insert('{{%number_monitor_files}}', [
    'id' => 2, 'uid' => 456, 'scheme_count' => 1, 'status' => 0,
])->execute();
$db->createCommand()->insert('{{%number_monitor_schemes}}', [
    'id' => 10, 'file_id' => 1, 'uid' => 123, 'title' => '方案 1', 'lottery_type' => 8,
    'started_draw_id' => 1, 'last_draw_id' => 54,
])->execute();
$db->createCommand()->insert('{{%number_monitor_schemes}}', [
    'id' => 11, 'file_id' => 1, 'uid' => 123, 'title' => '等待方案', 'lottery_type' => 8,
    'started_draw_id' => 54, 'last_draw_id' => 54,
])->execute();
$db->createCommand()->insert('{{%number_monitor_schemes}}', [
    'id' => 12, 'file_id' => 2, 'uid' => 456, 'title' => '另一账号', 'lottery_type' => 8,
    'started_draw_id' => 1, 'last_draw_id' => 54,
])->execute();
$db->createCommand()->batchInsert('{{%number_monitor_patterns}}', ['id', 'scheme_id', 'pattern'], [
    [1, 10, '1234'], [2, 10, '12XX'], [3, 12, '5678'],
])->execute();

$now = time();
$drawRows = [[1, 8, '1001', '9,9,9,9', $now - 2000]];
for ($id = 2; $id <= 55; $id++) {
    $code = $id === 53 ? '1,2,9,9' : ($id === 54 ? '9,9,1,1' : '1,2,3,4');
    $createdAt = $id === 2 ? $now - (91 * 86400) : $now - 1000 + $id;
    $drawRows[] = [$id, 8, (string)(1000 + $id), $code, $createdAt];
}
$db->createCommand()->batchInsert('{{%ssc_kj_data}}',
    ['id', 'lottery_type', 'qihao', 'code_4n_str', 'created_at'], $drawRows)->execute();
$db->createCommand()->insert('{{%number_monitor_account_metrics}}', [
    'uid' => 123,
    'lottery_type' => 8,
    'monitor_qihao' => '1054',
    'monitor_scheme_count' => 2,
    'monitor_hit_count' => 1,
    'monitor_compute_ms' => 17,
    'monitor_total_ms' => 42,
    'monitor_queue_class' => \common\service\jobs\number_monitor\ProcessNumberMonitorDrawJob::class,
    'monitor_queue_name' => 'queue_monitor',
    'monitor_processed_at' => $now,
    'updated_at' => $now,
])->execute();

$page = NumberMonitorService::schemeHistory(123, 10);
checkHistory(NumberMonitorService::historyRetentionDays() === 90 && $page['retention_days'] === 90,
    'default retention window is not 90 days');
checkHistory(count($page['records']) === 50 && $page['has_more'] === true,
    'history page size or next-page marker is incorrect');
checkHistory($page['records'][0]['id'] === 54 && $page['records'][0]['status'] === 2
    && $page['records'][1]['id'] === 53 && $page['records'][1]['status'] === 1,
    'recent hit and miss results do not match monitoring rules');
checkHistory($page['records'][0]['created_at'] === $now - 1000 + 54
    && $page['records'][1]['created_at'] === $now - 1000 + 53,
    'history records did not return the corresponding draw timestamps');
checkHistory($page['next_before_id'] === 5, 'history cursor is incorrect');
$older = NumberMonitorService::schemeHistory(123, 10, $page['next_before_id']);
checkHistory(count($older['records']) === 2 && $older['records'][1]['id'] === 3
    && $older['has_more'] === false, 'older history included unmonitored draws');
checkHistory(NumberMonitorService::setHistoryRetentionDays(30) === 30
    && NumberMonitorService::historyRetentionDays() === 30,
    'admin retention value did not persist');
try {
    NumberMonitorService::setHistoryRetentionDays(0);
    throw new RuntimeException('zero-day retention was accepted');
} catch (InvalidArgumentException $expected) {
}
checkHistory(NumberMonitorService::schemeHistory(123, 11)['records'] === [],
    'unprocessed scheme returned history');
try {
    NumberMonitorService::schemeHistory(456, 10);
    throw new RuntimeException('history was visible to another account');
} catch (InvalidArgumentException $expected) {
}
checkHistory(NumberMonitorService::schemeOwnerUid(12) === 456,
    'scheme owner lookup returned the wrong account');
checkHistory(NumberMonitorService::schemePatterns(456, 12, 1)['patterns'][0]['pattern'] === '5678',
    'scheme owner could not read their patterns');
try {
    NumberMonitorService::schemePatterns(123, 12, 1);
    throw new RuntimeException('another account patterns were visible without owner scoping');
} catch (InvalidArgumentException $expected) {
}
$owners = NumberMonitorService::monitorOwners(8);
checkHistory(count($owners) === 2 && (int)$owners[0]['uid'] === 123
    && $owners[0]['username'] === 'owner-a'
    && (int)$owners[0]['scheme_count'] === 2
    && (int)$owners[0]['account_scheme_limit'] === 200
    && (int)$owners[0]['monitor_compute_ms'] === 17
    && (int)$owners[0]['monitor_total_ms'] === 42
    && $owners[0]['monitor_queue_name'] === 'queue_monitor'
    && $owners[0]['monitor_queue_class'] === \common\service\jobs\number_monitor\ProcessNumberMonitorDrawJob::class
    && (int)$owners[1]['uid'] === 456
    && (int)$owners[1]['active_file_count'] === 0
    && (int)$owners[1]['account_scheme_limit'] === 200,
    'admin owner summary omitted accounts or changed counts');
$capacities = NumberMonitorService::schemeCapacityForUsers([123, 456, 789]);
checkHistory($capacities[123] === ['scheme_count' => 2, 'scheme_limit' => 200]
    && $capacities[456] === ['scheme_count' => 1, 'scheme_limit' => 200]
    && $capacities[789] === ['scheme_count' => 0, 'scheme_limit' => 200],
    'account capacity must default to 200 and count schemes across inactive files');
$db->createCommand()->insert('{{%number_monitor_user_settings}}', [
    'uid' => 123, 'real_period_cap' => 75000, 'max_scheme_count' => 200, 'updated_at' => $now,
])->execute();
checkHistory(NumberMonitorService::setAccountSchemeLimit(123, 800) === 800
    && NumberMonitorService::schemeLimitForUser(123) === 800
    && (int)(new yii\db\Query())->select('real_period_cap')->from('{{%number_monitor_user_settings}}')
        ->where(['uid' => 123])->scalar() === 75000,
    'VIP quota update must persist 800 without changing the existing betting cap');
$ownersAfterQuotaUpdate = NumberMonitorService::monitorOwners(8);
checkHistory((int)$ownersAfterQuotaUpdate[0]['account_scheme_limit'] === 800,
    'admin monitor summary must show the updated VIP quota');
try {
    NumberMonitorService::setAccountSchemeLimit(123, 801);
    throw new RuntimeException('scheme quota above 800 was accepted');
} catch (InvalidArgumentException $expected) {
}
try {
    NumberMonitorService::schemeHistory(123, 12);
    throw new RuntimeException('another account history was visible without owner scoping');
} catch (InvalidArgumentException $expected) {
}
$controller = (new ReflectionClass(NumberMonitorController::class))->newInstanceWithoutConstructor();
$roleCheck = new ReflectionMethod(NumberMonitorController::class, 'isSuperAdmin');
$visibleOwner = new ReflectionMethod(NumberMonitorController::class, 'visibleOwnerUid');
$ownerCheck = new ReflectionMethod(NumberMonitorController::class, 'readOwnerUid');
foreach ([$roleCheck, $visibleOwner, $ownerCheck] as $method) {
    $method->setAccessible(true);
}
$admin = new AdminModel();
$admin->id = 1;
$admin->user_type = AdminModel::USER_TYPE_SUPER_ADMIN;
$admin->status = AdminModel::STATUS_ACTIVE;
$app->user->setIdentity($admin);
$controller->_user_id = 1;
checkHistory($roleCheck->invoke($controller) === true
    && $visibleOwner->invoke($controller, 456) === 456
    && $visibleOwner->invoke($controller, 0) === 0
    && $ownerCheck->invoke($controller, 12) === 456,
    'super admin could not read another account scheme');
$controller->_user_id = 123;
checkHistory($roleCheck->invoke($controller) === false
    && $visibleOwner->invoke($controller, 456) === 123
    && $ownerCheck->invoke($controller, 12) === 123,
    'non-admin was allowed to read another account scheme');
$controller->_user_id = 1;
$admin->user_type = AdminModel::USER_TYPE_3D_ADMIN;
checkHistory($roleCheck->invoke($controller) === false,
    'non-super-admin role retained cross-account access');
$admin->user_type = AdminModel::USER_TYPE_SUPER_ADMIN;
$admin->status = AdminModel::STATUS_DELETED;
checkHistory($roleCheck->invoke($controller) === false,
    'disabled super admin retained cross-account access');

echo "number_monitor_history_regression: OK\n";
