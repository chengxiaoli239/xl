<?php

// Run only against an isolated, disposable database named monitor_test.
$dsn = getenv('NUMBER_MONITOR_TEST_DSN') ?: '';
if (!preg_match('/(?:^|;)dbname=monitor_test(?:;|$)/', $dsn)) {
    fwrite(STDERR, "Set NUMBER_MONITOR_TEST_DSN to an isolated monitor_test database.\n");
    exit(2);
}

error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/vendor/yiisoft/yii2/Yii.php';
require dirname(__DIR__) . '/common/config/bootstrap.php';
require dirname(__DIR__) . '/console/migrations/m261115_000001_create_number_monitor_tables.php';
require dirname(__DIR__) . '/console/migrations/m261115_000002_add_occurrence_count_to_number_monitor_patterns.php';
require dirname(__DIR__) . '/console/migrations/m261125_000001_add_number_monitor_betting.php';
require dirname(__DIR__) . '/console/migrations/m261128_000001_create_number_monitor_account_metrics.php';
require dirname(__DIR__) . '/console/migrations/m261128_000002_add_number_monitor_account_scheme_limit.php';
require dirname(__DIR__) . '/console/migrations/m261218_000002_add_monitor_previous_streak.php';

use backend\models\NumberMonitorFile;
use backend\models\NumberMonitorBetGroup;
use backend\models\NumberMonitorAccountMetric;
use backend\models\NumberMonitorPattern;
use backend\models\NumberMonitorScheme;
use backend\service\NumberMonitorService;
use common\service\numberMonitor\NumberSchemeParser;
use yii\db\Query;

function checkMonitor($condition, $message)
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function push_queue_monitor($jobClass, array $params, $isRepush = false)
{
    $GLOBALS['numberMonitorQueuedJobs'][] = ['job_class' => $jobClass, 'params' => $params];
    return true;
}

$app = new yii\console\Application([
    'id' => 'number-monitor-mysql-test',
    'basePath' => dirname(__DIR__) . '/console',
    'runtimePath' => sys_get_temp_dir(),
    'components' => [
        'cache' => [
            'class' => yii\caching\ArrayCache::class,
        ],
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
$GLOBALS['numberMonitorQueuedJobs'] = [];
$db = $app->db;
$db->createCommand()->createTable('{{%ssc_kj_data}}', [
    'id' => 'BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY',
    'lottery_type' => 'SMALLINT NOT NULL',
    'qihao' => 'VARCHAR(24) NOT NULL',
    'index_id' => 'BIGINT NOT NULL',
    'kj_code' => 'VARCHAR(8) NOT NULL',
    'code_4n_str' => 'VARCHAR(24) NOT NULL',
    'date' => 'DATE NOT NULL',
    'created_at' => 'INT NOT NULL DEFAULT 0',
])->execute();
$db->createCommand()->createTable('{{%user_sys_plans}}', [
    'id' => 'INT NOT NULL AUTO_INCREMENT PRIMARY KEY',
    'uid' => 'INT NOT NULL DEFAULT 0',
    'plan_type' => 'INT NOT NULL DEFAULT 0',
    'status' => 'TINYINT NOT NULL DEFAULT 0',
    'tz_sites' => 'VARCHAR(100) NOT NULL DEFAULT ""',
    'is_test' => 'TINYINT NOT NULL DEFAULT 1',
    'is_batch_simulate' => 'TINYINT NOT NULL DEFAULT 0',
])->execute();
$db->createCommand()->createTable('{{%tz_systems}}', [
    'id' => 'INT NOT NULL PRIMARY KEY',
    'status' => 'TINYINT NOT NULL DEFAULT 1',
])->execute();
$db->createCommand()->createTable('{{%tz_systems_users}}', [
    'id' => 'INT NOT NULL AUTO_INCREMENT PRIMARY KEY',
    'uid' => 'INT NOT NULL',
    'tz_system_id' => 'INT NOT NULL',
    'status' => 'TINYINT NOT NULL DEFAULT 1',
    'is_auto_login' => 'TINYINT NOT NULL DEFAULT 1',
    'ssc_domain' => 'VARCHAR(100) NOT NULL DEFAULT "https://test.invalid"',
    'is_local_bet' => 'TINYINT NOT NULL DEFAULT 0',
    'username' => 'VARCHAR(80) NOT NULL DEFAULT "test"',
    'account' => 'VARCHAR(80) NOT NULL DEFAULT "test"',
    'access_token' => 'VARCHAR(100) NOT NULL DEFAULT ""',
])->execute();
$db->createCommand()->createTable('{{%admin}}', [
    'id' => 'INT NOT NULL PRIMARY KEY',
    'username' => 'VARCHAR(80) NOT NULL DEFAULT "monitor-test"',
])->execute();
$db->createCommand()->insert('{{%admin}}', ['id' => 9124, 'username' => 'monitor-vip-test'])->execute();
$db->createCommand()->insert('{{%tz_systems}}', ['id' => 9, 'status' => 1])->execute();
$migration = new m261115_000001_create_number_monitor_tables();
$migration->safeUp();
$migration = new m261115_000002_add_occurrence_count_to_number_monitor_patterns();
$migration->safeUp();
$migration = new m261125_000001_add_number_monitor_betting();
$migration->safeUp();
$migration = new m261128_000001_create_number_monitor_account_metrics();
$migration->up();
$migration->up();
$migration = new m261128_000002_add_number_monitor_account_scheme_limit();
$migration->up();
$migration->up();
checkMonitor(Yii::$app->db->getTableSchema('{{%number_monitor_account_metrics}}', true)->primaryKey === ['uid', 'lottery_type'],
    'account metric migration must apply and retry safely without a DDL transaction');
checkMonitor(isset(Yii::$app->db->getTableSchema('{{%number_monitor_user_settings}}', true)->columns['max_scheme_count']),
    'account scheme limit migration must apply and retry safely without a DDL transaction');
$db->createCommand()->insert('{{%number_monitor_account_metrics}}', [
    'uid' => 9124, 'lottery_type' => 8, 'monitor_scheme_count' => 1, 'updated_at' => time(),
])->execute();
(new m261128_000001_create_number_monitor_account_metrics())->down();
(new m261128_000002_add_number_monitor_account_scheme_limit())->down();
checkMonitor((int)(new Query())->select('monitor_scheme_count')->from('{{%number_monitor_account_metrics}}')
        ->where(['uid' => 9124, 'lottery_type' => 8])->scalar() === 1
    && isset(Yii::$app->db->getTableSchema('{{%number_monitor_user_settings}}', true)->columns['max_scheme_count']),
    'rolling back additive monitor migrations must preserve metrics and customer limit settings');
$db->createCommand()->createTable('{{%data_deal_status}}', [
    'id' => 'INT NOT NULL AUTO_INCREMENT PRIMARY KEY',
    'lottery_type' => 'SMALLINT NOT NULL',
    'qihao' => 'VARCHAR(24) NOT NULL',
    'next_qihao' => 'VARCHAR(24) NULL',
    'opProfitsPlans_status' => 'TINYINT NOT NULL DEFAULT 0',
    'created_at' => 'INT NOT NULL DEFAULT 0',
    'updated_at' => 'INT NOT NULL DEFAULT 0',
])->execute();
$db->createCommand()->createTable('{{%bet_error_plans_task}}', [
    'id' => 'INT NOT NULL AUTO_INCREMENT PRIMARY KEY',
    'uid' => 'INT NOT NULL', 'plan_id' => 'INT NOT NULL', 'lottery_type' => 'SMALLINT NOT NULL',
    'qihao' => 'VARCHAR(24) NOT NULL', 'status' => 'TINYINT NOT NULL', 'post_desc' => 'TEXT NOT NULL',
])->execute();
$db->createCommand()->createTable('{{%betting_records}}', [
    'id' => 'INT NOT NULL AUTO_INCREMENT PRIMARY KEY',
    'uid' => 'INT NOT NULL', 'plan_id' => 'INT NOT NULL', 'lottery_type' => 'SMALLINT NOT NULL',
    'qihao' => 'VARCHAR(24) NOT NULL',
    'is_profits_record' => 'TINYINT NOT NULL DEFAULT 0',
    'is_simulate' => 'TINYINT NOT NULL DEFAULT 0',
    'sn' => 'VARCHAR(64) NOT NULL DEFAULT ""',
    'profits' => 'DECIMAL(12,2) NOT NULL DEFAULT 0',
])->execute();

function addLoginTestPlan($db, int $uid, int $systemId, array $attributes = []): int
{
    $defaults = [
        'uid' => $uid,
        'plan_type' => 0,
        'status' => 0,
        'tz_sites' => (string)$systemId,
        'is_test' => 1,
        'is_batch_simulate' => 0,
        'is_number_monitor' => 0,
        'number_monitor_scheme_id' => null,
    ];
    $db->createCommand()->insert('{{%user_sys_plans}}', array_merge($defaults, $attributes))->execute();
    return (int)$db->getLastInsertID();
}

function addLoginTestMonitorPlan($db, int $uid, int $systemId, bool $isTest, int $groupStatus = 1, int $fileStatus = 1): int
{
    $now = time();
    $batchToken = 'monitor-login-' . $uid;
    $db->createCommand()->insert('{{%number_monitor_files}}', [
        'uid' => $uid,
        'lottery_type' => 8,
        'name' => 'login-test.txt',
        'status' => $fileStatus,
        'scheme_count' => 1,
        'created_at' => $now,
        'updated_at' => $now,
    ])->execute();
    $fileId = (int)$db->getLastInsertID();
    $db->createCommand()->insert('{{%number_monitor_bet_groups}}', [
        'uid' => $uid,
        'lottery_type' => 8,
        'batch_token' => $batchToken,
        'settings_hash' => hash('sha256', $batchToken),
        'name' => 'login-test',
        'status' => $groupStatus,
        'created_at' => $now,
        'updated_at' => $now,
    ])->execute();
    $groupId = (int)$db->getLastInsertID();
    $planId = addLoginTestPlan($db, $uid, $systemId, [
        'is_test' => $isTest ? 1 : 0,
        'is_number_monitor' => 1,
    ]);
    $db->createCommand()->insert('{{%number_monitor_schemes}}', [
        'file_id' => $fileId,
        'bet_group_id' => $groupId,
        'bet_plan_id' => $planId,
        'source_hash' => hash('sha256', $batchToken),
        'bet_mode' => 1,
        'bet_config' => json_encode(['mode' => 'bet', 'is_test' => $isTest ? 1 : 0]),
        'bet_state' => \backend\models\NumberMonitorScheme::BET_STATE_WAITING,
        'bet_updated_at' => $now,
        'batch_token' => $batchToken,
        'uid' => $uid,
        'lottery_type' => 8,
        'line_no' => 1,
        'title' => 'monitor-login-test',
        'fixed_count' => 4,
        'pattern_count' => 1,
        'created_at' => $now,
        'updated_at' => $now,
    ])->execute();
    $schemeId = (int)$db->getLastInsertID();
    $db->createCommand()->update('{{%user_sys_plans}}', [
        'number_monitor_scheme_id' => $schemeId,
    ], ['id' => $planId])->execute();
    return $planId;
}

function addMonitorDraw($db, $qihao, $code)
{
    $db->createCommand()->insert('{{%ssc_kj_data}}', [
        'lottery_type' => 8,
        'qihao' => $qihao,
        'index_id' => (int)$qihao,
        'kj_code' => $code,
        'code_4n_str' => implode(',', str_split(substr($code, 0, 4))),
        'date' => '2026-11-15',
        'created_at' => time(),
    ])->execute();
}

function addPausedRecoveryScheme($db, int $fileId, int $groupId, int $lineNo, string $targetQihao,
    string $pauseReason, int $attemptStatus, bool $addDefinitelyUnsentTask = false, bool $addAmbiguousTask = false): int
{
    $planId = 500000 + $lineNo;
    $db->createCommand()->insert('{{%number_monitor_schemes}}', [
        'file_id' => $fileId, 'bet_group_id' => $groupId, 'bet_plan_id' => $planId,
        'source_hash' => hash('sha256', 'paused-recovery-' . $lineNo), 'bet_mode' => 1,
        'bet_config' => json_encode(['trigger_misses' => 2, 'ladder' => ['0.10', '0.20'], 'is_test' => 0]),
        'bet_state' => NumberMonitorScheme::BET_STATE_PAUSED, 'bet_step' => 1,
        'bet_wait_until_streak' => 0, 'last_bet_draw_id' => (int)$GLOBALS['recoveryLatestDrawId'] - 1,
        'bet_target_qihao' => $targetQihao, 'bet_pause_reason' => $pauseReason,
        'uid' => 9010, 'lottery_type' => 8, 'line_no' => $lineNo, 'title' => 'paused-recovery-' . $lineNo,
        'fixed_count' => 4, 'pattern_count' => 1, 'started_draw_id' => (int)$GLOBALS['recoveryLatestDrawId'] - 2,
        'last_draw_id' => (int)$GLOBALS['recoveryLatestDrawId'], 'last_qihao' => (string)$GLOBALS['recoveryLatestDrawQihao'],
        'current_status' => NumberMonitorScheme::STATUS_MISS, 'streak_count' => 5,
        'created_at' => time(), 'updated_at' => time(), 'bet_updated_at' => time(),
    ])->execute();
    $schemeId = (int)$db->getLastInsertID();
    $db->createCommand()->insert('{{%number_monitor_bet_attempts}}', [
        'uid' => 9010, 'lottery_type' => 8, 'scheme_id' => $schemeId, 'qihao' => $targetQihao,
        'step' => 0, 'is_test' => 0, 'status' => $attemptStatus, 'planned_amount' => 0.10,
        'code_count' => 1, 'message' => $pauseReason, 'created_at' => time(), 'updated_at' => time(),
    ])->execute();
    if ($addDefinitelyUnsentTask || $addAmbiguousTask) {
        $message = $addDefinitelyUnsentTask ? '本任务未发送盘口请求' : '请求超时，结果不确定';
        $db->createCommand()->insert('{{%bet_error_plans_task}}', [
            'uid' => 9010, 'plan_id' => $planId, 'lottery_type' => 8, 'qihao' => $targetQihao,
            'status' => \backend\models\BetErrorPlansTask::STATUS_FAIL,
            'post_desc' => json_encode(['msg' => $message], JSON_UNESCAPED_UNICODE),
        ])->execute();
    }
    return $schemeId;
}

function monitorStreaks($fileId)
{
    $rows = NumberMonitorScheme::find()->select(['current_status', 'streak_count'])
        ->where(['file_id' => $fileId])->orderBy(['line_no' => SORT_ASC])->asArray()->all();
    return array_map(function ($row) {
        return ['current_status' => (int)$row['current_status'], 'streak_count' => (int)$row['streak_count']];
    }, $rows);
}

// Optional isolated load run. No queues or external services are connected by this fixture.
if (getenv('NUMBER_MONITOR_WALL_LOAD') === '1') {
    (new m261218_000002_add_monitor_previous_streak())->up();
    addMonitorDraw($db, '1000', '99999');
    $pool = array_map(static function ($i) { return sprintf('%04d', $i); }, range(0, 9499));
    $accounts = [7101 => 200, 7102 => 200, 7103 => 400];
    $db->createCommand()->insert('{{%admin}}', ['id' => 7103, 'username' => 'wall-load-test'])->execute();
    NumberMonitorService::setAccountSchemeLimit(7103, 400);
    foreach ($accounts as $uid => $size) {
        $capacity = $size === 400 ? 25 : 15;
        for ($offset = 0; $offset < $size; $offset += $capacity) {
            $count = min($capacity, $size - $offset);
            NumberMonitorService::createFile($uid, 8, 'load-' . $offset . '.txt', array_fill(0, $count, ['patterns' => $pool]));
        }
    }
    checkMonitor((int)NumberMonitorPattern::find()->count() === 7600000, 'unexpected workload size');
    try {
        NumberMonitorService::createFile(7103, 8, 'extra.txt', [['patterns' => ['0000']]]);
        throw new RuntimeException('401st scheme accepted');
    } catch (InvalidArgumentException $expected) {
        checkMonitor(strpos($expected->getMessage(), '400 套') !== false, 'unexpected limit error');
    }
    for ($round = 1; $round <= 6; $round++) {
        $period = (string)(1000 + $round);
        $hit = $round % 2 === 1;
        addMonitorDraw($db, $period, $hit ? '01234' : '99999');
        $start = microtime(true);
        checkMonitor(NumberMonitorService::processPendingDraws(8) === 1, 'missing wall draw');
        $processed = microtime(true);
        foreach ($accounts as $uid => $size) {
            $panel = NumberMonitorService::dashboardData($uid, 8);
            $rows = array_merge(...array_column($panel['files'], 'schemes'));
            checkMonitor(count($rows) === $size && $panel['latest_draw_id'] === $panel['processed_draw_id'], 'stale dashboard');
            foreach ($rows as $row) {
                checkMonitor((string)$row['last_qihao'] === $period && (int)$row['current_status'] === ($hit ? 1 : 2)
                    && (int)$row['streak_count'] === 1 && !(int)$row['bet_mode']
                    && (int)$row['previous_streak_count'] === ($round === 1 ? 0 : 1), 'unexpected scheme state');
            }
            json_encode($panel, JSON_THROW_ON_ERROR);
        }
        printf("wall round %d: draw %.1f ms, three dashboards %.1f ms\n", $round, ($processed - $start) * 1000, (microtime(true) - $processed) * 1000);
        checkMonitor(NumberMonitorService::processPendingDraws(8) === 0, 'replayed wall draw');
    }
    echo "number_monitor_wall_load: OK\n";
    exit;
}

addMonitorDraw($db, '1001', '99999');
for ($i = 0; $i < 101; $i++) {
    NumberMonitorService::createFile(7104, 8, 'single-' . $i . '.txt', [['patterns' => ['0000']]]);
}
checkMonitor((int)NumberMonitorFile::find()->where(['uid' => 7104])->count() === 101, 'file count overrode scheme quota');
foreach (NumberMonitorFile::find()->select('id')->where(['uid' => 7104])->column() as $singleId) {
    NumberMonitorService::deleteFile(7104, (int)$singleId);
}
checkMonitor(NumberMonitorService::hasDrawnBetPeriod(8, '1001')
    && !NumberMonitorService::hasDrawnBetPeriod(8, '1002'),
    'monitor betting must distinguish closed periods from future periods');
$schemes = NumberSchemeParser::parse("1234 4567 8923\n\n1,3,5,6 0,3,6,1 9,1,4,5\n\n12XX 23XX 89XX\n\n234X 890X 234X 892X 235X");
$created = NumberMonitorService::createFile(123, 8, 'sample.txt', $schemes);
$fileId = $created['id'];
checkMonitor($created['scheme_count'] === 4 && $created['pattern_count'] === 14, 'import counts are incorrect');
checkMonitor((int)NumberMonitorPattern::find()->count() === 13, 'patterns were duplicated during import');
checkMonitor((int)NumberMonitorPattern::find()->where(['pattern' => '234X'])->sum('occurrence_count') === 2,
    'duplicate pattern occurrence was not preserved');
$schemeId = (int)NumberMonitorScheme::find()->select('id')->where(['file_id' => $fileId, 'line_no' => 4])->scalar();
$schemePage = NumberMonitorService::schemePatterns(123, $schemeId, 1);
checkMonitor($schemePage['pattern_count'] === 5 && count($schemePage['patterns']) === 4
    && $schemePage['patterns'][0]['pattern'] === '234X'
    && (int)$schemePage['patterns'][0]['occurrence_count'] === 2
    && $schemePage['has_more'] === false, 'scheme detail lost order or duplicate counts');
try {
    NumberMonitorService::schemePatterns(456, $schemeId, 1);
    throw new RuntimeException('another account was able to read scheme patterns');
} catch (InvalidArgumentException $expected) {
}
checkMonitor(NumberMonitorService::dashboardData(456, 8)['files'] === [], 'files leaked across accounts');
try {
    NumberMonitorService::setFileStatus(456, $fileId, false);
    throw new RuntimeException('another account was able to pause the file');
} catch (InvalidArgumentException $expected) {
}
try {
    NumberMonitorService::deleteFile(456, $fileId);
    throw new RuntimeException('another account was able to clear the file');
} catch (InvalidArgumentException $expected) {
}

addMonitorDraw($db, '1002', '12345');
checkMonitor(NumberMonitorService::processPendingDraws(8) === 1, 'first draw not processed');
checkMonitor(monitorStreaks($fileId) === [
    ['current_status' => 1, 'streak_count' => 1],
    ['current_status' => 2, 'streak_count' => 1],
    ['current_status' => 1, 'streak_count' => 1],
    ['current_status' => 2, 'streak_count' => 1],
], 'first draw matching is incorrect');

addMonitorDraw($db, '1003', '12346');
checkMonitor(NumberMonitorService::processPendingDraws(8) === 1, 'second draw not processed');
checkMonitor((int)monitorStreaks($fileId)[0]['streak_count'] === 2, 'consecutive hits were not counted');
checkMonitor(!NumberMonitorService::dashboardData(123, 8)['supports_previous_streak'], 'old schema should still work');
$migration = new m261218_000002_add_monitor_previous_streak();
$migration->up();
$migration->up();
checkMonitor(NumberMonitorService::dashboardData(123, 8)['supports_previous_streak'], 'new schema not detected');
$migration->down();
checkMonitor(!NumberMonitorService::dashboardData(123, 8)['supports_previous_streak'], 'rollback did not remove previous streak support');
$migration->up();
checkMonitor(NumberMonitorService::dashboardData(123, 8)['supports_previous_streak'], 'reapplying migration did not restore previous streak support');
addMonitorDraw($db, '1004', '98765');
checkMonitor(NumberMonitorService::processPendingDraws(8) === 1, 'third draw not processed');
checkMonitor((int)monitorStreaks($fileId)[0]['streak_count'] === 1
    && (int)monitorStreaks($fileId)[1]['streak_count'] === 3, 'miss streak transition is incorrect');

$streaks = NumberMonitorService::dashboardData(123, 8)['files'][0]['schemes'];
checkMonitor((int)$streaks[0]['previous_streak_count'] === 2 && (int)$streaks[1]['previous_streak_count'] === 0,
    'previous streak must be captured only when the status changes');
addMonitorDraw($db, '10041', '98765');
NumberMonitorService::processPendingDraws(8);
$first = NumberMonitorService::dashboardData(123, 8)['files'][0]['schemes'][0];
checkMonitor((int)$first['previous_streak_count'] === 2 && (int)$first['streak_count'] === 2, 'previous streak lost');
NumberMonitorService::setFileStatus(123, $fileId, false);
$paused = monitorStreaks($fileId);
addMonitorDraw($db, '1005', '12345');
checkMonitor(monitorStreaks($fileId) === $paused, 'paused file changed during draw processing');
NumberMonitorService::setFileStatus(123, $fileId, true);
checkMonitor((int)monitorStreaks($fileId)[0]['current_status'] === 0, 'resume did not reset streak');
checkMonitor((int)NumberMonitorService::dashboardData(123, 8)['files'][0]['schemes'][0]['previous_streak_count'] === 0,
    'resume must not reuse an old streak');
checkMonitor(NumberMonitorService::dashboardData(123, 8)['processed_draw_id']
    === NumberMonitorService::dashboardData(123, 8)['latest_draw_id'], 'resume replayed paused draws');
addMonitorDraw($db, '1006', '12345');
NumberMonitorService::processPendingDraws(8);
checkMonitor((int)monitorStreaks($fileId)[0]['streak_count'] === 1, 'resumed file did not count next draw');
checkMonitor(NumberMonitorService::processPendingDraws(8) === 0, 'draw processed twice');

NumberMonitorService::deleteFile(123, $fileId);
checkMonitor((int)NumberMonitorFile::find()->count() === 0
    && (int)NumberMonitorScheme::find()->count() === 0
    && (int)NumberMonitorPattern::find()->count() === 0, 'clear left monitor rows behind');
addMonitorDraw($db, '1007', '99999');

$folderScheme = ['title' => 'folder-01', 'patterns' => ['1234', '1234']];
$leftColumn = NumberMonitorService::createFile(125, 8, 'existing-left.txt', array_fill(0, 14, $folderScheme));
$rightColumn = NumberMonitorService::createFile(125, 8, 'existing-right.txt', array_fill(0, 13, $folderScheme));
NumberMonitorService::setFileStatus(125, $leftColumn['id'], false);
$folderTargets = [];
for ($number = 1; $number <= 20; $number++) {
    $folderScheme['title'] = 'file-' . $number;
    $folderTargets[] = NumberMonitorService::createFile(125, 8, 'folder-name', [$folderScheme], true,
        [], 'folder-a', 'source-' . $number)['id'];
}
checkMonitor(count(array_unique($folderTargets)) === 1 && $folderTargets[0] !== $leftColumn['id']
    && $folderTargets[0] !== $rightColumn['id'], 'folder import touched earlier partial columns');
$folderFiles = NumberMonitorFile::find()->where(['uid' => 125])->orderBy(['id' => SORT_ASC])->all();
checkMonitor(array_map(function ($file) { return (int)$file->scheme_count; }, $folderFiles) === [14, 13, 20]
    && (int)$folderFiles[0]->status === 0 && $folderFiles[2]->name === 'folder-name',
    'folder column counts or paused status changed');
checkMonitor((string)NumberMonitorScheme::find()->select('title')
    ->where(['file_id' => $folderTargets[0], 'line_no' => 4])->scalar() === 'file-4', 'folder file title was not retained');
$retry = NumberMonitorService::createFile(125, 8, 'folder-name', [$folderScheme], true, [], 'folder-a', 'source-20');
checkMonitor(!empty($retry['already_imported']) && $retry['id'] === $folderTargets[0], 'retry duplicated a scheme');
for ($number = 1; $number <= 20; $number++) {
    $second = NumberMonitorService::createFile(125, 8, 'folder-name', [$folderScheme], true,
        [], 'folder-b', 'source-' . $number);
}
checkMonitor($second['id'] !== $folderTargets[0] && (int)NumberMonitorFile::findOne($folderTargets[0])->scheme_count === 20
    && (int)NumberMonitorFile::findOne($second['id'])->scheme_count === 20, 'two 20-file folders must remain 20 + 20');
$deletedSchemeId = (int)NumberMonitorScheme::find()->select('id')
    ->where(['file_id' => $leftColumn['id'], 'line_no' => 5])->scalar();
try {
    NumberMonitorService::deleteScheme(456, $deletedSchemeId);
    throw new RuntimeException('another account deleted a monitoring scheme');
} catch (InvalidArgumentException $expected) {
}
NumberMonitorService::deleteScheme(125, $deletedSchemeId);
checkMonitor((int)NumberMonitorFile::findOne($leftColumn['id'])->scheme_count === 13
    && (int)NumberMonitorScheme::find()->where(['file_id' => $leftColumn['id']])->max('line_no') === 13
    && (int)NumberMonitorPattern::find()->where(['scheme_id' => $deletedSchemeId])->count() === 0,
    'single scheme deletion left an incorrect column count or patterns');
$crossColumn = NumberMonitorService::createFile(125, 8, 'another-folder', array_fill(0, 3, $folderScheme), true);
checkMonitor($crossColumn['id'] !== $second['id']
    && array_map(function ($file) { return (int)$file->scheme_count; },
        NumberMonitorFile::find()->where(['uid' => 125])->orderBy(['id' => SORT_ASC])->all()) === [13, 13, 20, 20, 3],
    'an upload without a batch token reused a previous column');
foreach (NumberMonitorFile::find()->where(['uid' => 125])->all() as $file) {
    NumberMonitorService::deleteFile(125, (int)$file->id);
}
$oldFile = NumberMonitorService::createFile(126, 8, 'old.txt', array_fill(0, 15, $folderScheme));
$oldIds = NumberMonitorScheme::find()->select('id')->where(['file_id' => $oldFile['id']])->orderBy('line_no')->column();
$folderIds = [];
for ($number = 1; $number <= 26; $number++) {
    $folderIds[] = NumberMonitorService::createFile(126, 8, 'folder', [$folderScheme], true,
        [], 'new-folder', 'source-' . $number)['id'];
}
checkMonitor(count(array_unique($folderIds)) === 2
    && count(array_unique(array_slice($folderIds, 0, 25))) === 1
    && $folderIds[25] !== $folderIds[24], 'folder with more than 25 files did not start a second column');
$multiFile = NumberMonitorService::createFile(126, 8, 'folder', array_fill(0, 14, $folderScheme), true,
    [], 'new-folder', 'multi');
checkMonitor($multiFile['id'] === $folderIds[25] && (int)NumberMonitorFile::findOne($folderIds[0])->scheme_count === 25
    && (int)NumberMonitorFile::findOne($folderIds[25])->scheme_count === 15, '40 schemes must split into 25 + 15');
checkMonitor($oldIds === NumberMonitorScheme::find()->select('id')->where(['file_id' => $oldFile['id']])
    ->orderBy('line_no')->column(), 'old 15-scheme column changed');
foreach (NumberMonitorFile::find()->where(['uid' => 126])->all() as $file) {
    NumberMonitorService::deleteFile(126, (int)$file->id);
}
$singleSchemeFile = NumberMonitorService::createFile(127, 8, 'one.txt', [$folderScheme]);
$singleSchemeId = (int)NumberMonitorScheme::find()->select('id')->where(['file_id' => $singleSchemeFile['id']])->scalar();
NumberMonitorService::deleteScheme(127, $singleSchemeId);
checkMonitor(NumberMonitorFile::findOne($singleSchemeFile['id']) === null,
    'deleting the last scheme left an empty monitoring column');

$bulkSchemes = [];
for ($i = 0; $i < 10; $i++) {
    $patterns = [];
    for ($number = 0; $number < 10; $number++) {
        $patterns[] = str_pad((string)$number, 4, '0', STR_PAD_LEFT);
    }
    $bulkSchemes[] = ['patterns' => $patterns];
}
for ($file = 0; $file < 100; $file++) {
    // Spread the synthetic workload over accounts so the new 200-scheme default is respected.
    NumberMonitorService::createFile(2000 + $file, 8, 'bulk-' . $file . '.txt', $bulkSchemes);
}
checkMonitor(NumberMonitorService::dashboardData(2000, 8)['processed_draw_id']
    === NumberMonitorService::dashboardData(2000, 8)['latest_draw_id'], 'new file replayed draws from inactive period');
addMonitorDraw($db, '1008', '00000');
$startedAt = microtime(true);
checkMonitor(NumberMonitorService::processPendingDraws(8) === 1, 'bulk draw not processed');
$elapsedMs = round((microtime(true) - $startedAt) * 1000);
checkMonitor((int)NumberMonitorScheme::find()->where(['current_status' => 1, 'streak_count' => 1])->count() === 1000,
    'bulk monitor did not update all 1000 schemes');

$latestDraw = (new Query())->select(['id', 'qihao'])->from('{{%ssc_kj_data}}')
    ->where(['lottery_type' => 8])->orderBy(['id' => SORT_DESC])->one();
checkMonitor($latestDraw, 'latest monitor draw fixture is missing');
$latestDrawId = (int)$latestDraw['id'];
$GLOBALS['recoveryLatestDrawId'] = $latestDrawId;
$GLOBALS['recoveryLatestDrawQihao'] = (string)$latestDraw['qihao'];
$staleDraw = (new Query())->select(['id', 'qihao'])->from('{{%ssc_kj_data}}')
    ->where(['id' => $latestDrawId - 1, 'lottery_type' => 8])->one();
checkMonitor($staleDraw, 'stale monitor draw fixture is missing');
$settledDraw = (new Query())->select(['id', 'qihao'])->from('{{%ssc_kj_data}}')
    ->where(['id' => $latestDrawId - 2, 'lottery_type' => 8])->one();
checkMonitor($settledDraw, 'settlement regression draw fixture is missing');
$db->createCommand()->batchInsert('{{%data_deal_status}}',
    ['lottery_type', 'qihao', 'next_qihao', 'opProfitsPlans_status', 'created_at', 'updated_at'], [
        [8, (string)$latestDraw['qihao'], (string)$latestDraw['qihao'], 2, time(), time()],
    ])->execute();
$db->createCommand()->insert('{{%number_monitor_files}}', [
    'uid' => 9010, 'lottery_type' => 8, 'name' => 'bet-state-regression.txt', 'status' => 1,
    'scheme_count' => 1, 'created_at' => time(), 'updated_at' => time(),
])->execute();
$betStateFileId = (int)$db->getLastInsertID();
$db->createCommand()->insert('{{%number_monitor_bet_groups}}', [
    'uid' => 9010, 'lottery_type' => 8, 'batch_token' => 'bet-state-regression',
    'settings_hash' => hash('sha256', 'bet-state-regression'), 'name' => 'bet-state-regression',
    'status' => 1, 'created_at' => time(), 'updated_at' => time(),
])->execute();
$betStateGroupId = (int)$db->getLastInsertID();
$db->createCommand()->insert('{{%number_monitor_schemes}}', [
    'file_id' => $betStateFileId, 'bet_group_id' => $betStateGroupId, 'bet_plan_id' => null,
    'source_hash' => hash('sha256', 'bet-state-regression-scheme'), 'bet_mode' => 1,
    'bet_config' => json_encode([
        'trigger_misses' => 2, 'sound_misses_follow_trigger' => 0, 'sound_misses' => 5,
        'ladder' => ['0.10'], 'is_test' => 1,
    ]),
    'bet_state' => NumberMonitorScheme::BET_STATE_WAITING, 'bet_step' => 0,
    'bet_wait_until_streak' => 0, 'last_bet_draw_id' => 0,
    'uid' => 9010, 'lottery_type' => 8, 'line_no' => 1, 'title' => 'bet-state-regression',
    'fixed_count' => 4, 'pattern_count' => 1, 'started_draw_id' => $latestDrawId - 2,
    'last_draw_id' => $latestDrawId, 'last_qihao' => (string)$latestDraw['qihao'],
    'current_status' => NumberMonitorScheme::STATUS_MISS, 'streak_count' => 1,
    'created_at' => time(), 'updated_at' => time(), 'bet_updated_at' => time(),
])->execute();
$betStateSchemeId = (int)$db->getLastInsertID();
$betDashboard = NumberMonitorService::dashboardData(9010, 8);
$betDashboardScheme = null;
foreach ($betDashboard['files'] as $dashboardFile) {
    foreach ($dashboardFile['schemes'] as $dashboardScheme) {
        if ((int)$dashboardScheme['id'] === $betStateSchemeId) $betDashboardScheme = $dashboardScheme;
    }
}
checkMonitor((int)($betDashboardScheme['bet_sound_misses'] ?? 0) === 5,
    'dashboard must expose the independent bet sound threshold to the browser alert evaluator');
$db->createCommand()->insert('{{%number_monitor_schemes}}', [
    'file_id' => $betStateFileId, 'bet_group_id' => $betStateGroupId, 'bet_plan_id' => null,
    'source_hash' => hash('sha256', 'bet-state-no-attempt-regression'), 'bet_mode' => 1,
    'bet_config' => json_encode(['trigger_misses' => 2, 'ladder' => ['0.10', '0.20', '0.30'], 'is_test' => 1]),
    'bet_state' => NumberMonitorScheme::BET_STATE_ACTIVE, 'bet_step' => 3,
    'bet_wait_until_streak' => 0, 'last_bet_draw_id' => $latestDrawId - 1,
    'bet_target_qihao' => (string)$staleDraw['qihao'],
    'uid' => 9010, 'lottery_type' => 8, 'line_no' => 2, 'title' => 'bet-state-no-attempt-regression',
    'fixed_count' => 4, 'pattern_count' => 1, 'started_draw_id' => $latestDrawId - 2,
    'last_draw_id' => $latestDrawId, 'last_qihao' => (string)$latestDraw['qihao'],
    'current_status' => NumberMonitorScheme::STATUS_MISS, 'streak_count' => 5,
    'created_at' => time(), 'updated_at' => time(), 'bet_updated_at' => time(),
])->execute();
$noAttemptSchemeId = (int)$db->getLastInsertID();
$db->createCommand()->insert('{{%number_monitor_schemes}}', [
    'file_id' => $betStateFileId, 'bet_group_id' => $betStateGroupId, 'bet_plan_id' => null,
    'source_hash' => hash('sha256', 'bet-state-no-attempt-recovery-regression'), 'bet_mode' => 1,
    'bet_config' => json_encode(['trigger_misses' => 2, 'ladder' => ['0.10', '0.20', '0.30'], 'is_test' => 1]),
    'bet_state' => NumberMonitorScheme::BET_STATE_WAITING, 'bet_step' => 0,
    'bet_wait_until_streak' => 7, 'last_bet_draw_id' => $latestDrawId - 1,
    'bet_pause_reason' => '梯度走完仍未中，等待重新累计遗漏期数',
    'bet_target_qihao' => null,
    'uid' => 9010, 'lottery_type' => 8, 'line_no' => 3, 'title' => 'bet-state-no-attempt-recovery-regression',
    'fixed_count' => 4, 'pattern_count' => 1, 'started_draw_id' => $latestDrawId - 2,
    'last_draw_id' => $latestDrawId, 'last_qihao' => (string)$latestDraw['qihao'],
    'current_status' => NumberMonitorScheme::STATUS_MISS, 'streak_count' => 5,
    'created_at' => time(), 'updated_at' => time(), 'bet_updated_at' => time(),
])->execute();
$recoveredSchemeId = (int)$db->getLastInsertID();
$transactionFailureRecoveryId = addPausedRecoveryScheme(
    $db, $betStateFileId, $betStateGroupId, 4, (string)$staleDraw['qihao'],
    '投注任务未生成：号码监控任务与游戏记录未写入：操作成功',
    \backend\models\NumberMonitorBetAttempt::STATUS_FAILED
);
$explicitlyUnsentRecoveryId = addPausedRecoveryScheme(
    $db, $betStateFileId, $betStateGroupId, 5, (string)$staleDraw['qihao'],
    '盘口执行结果不确定，请核对异常监控后再继续',
    \backend\models\NumberMonitorBetAttempt::STATUS_UNKNOWN,
    true
);
$ambiguousResultSchemeId = addPausedRecoveryScheme(
    $db, $betStateFileId, $betStateGroupId, 6, (string)$staleDraw['qihao'],
    '盘口执行结果不确定，请核对异常监控后再继续',
    \backend\models\NumberMonitorBetAttempt::STATUS_UNKNOWN,
    false,
    true
);
$db->createCommand()->update('{{%bet_error_plans_task}}', [
    'status' => \backend\models\BetErrorPlansTask::STATUS_WAIT,
], ['plan_id' => 500006, 'qihao' => (string)$staleDraw['qihao']])->execute();
$unknownWithoutTaskSchemeId = addPausedRecoveryScheme(
    $db, $betStateFileId, $betStateGroupId, 7, (string)$staleDraw['qihao'],
    '盘口执行结果不确定，请核对异常监控后再继续',
    \backend\models\NumberMonitorBetAttempt::STATUS_UNKNOWN
);
$db->createCommand()->batchInsert('{{%number_monitor_bet_draw_events}}',
    ['lottery_type', 'draw_id', 'qihao', 'status', 'attempts', 'created_at', 'updated_at'], [
        [8, $latestDrawId - 1, (string)$staleDraw['qihao'], 0, 0, time(), time()],
        [8, $latestDrawId, (string)$latestDraw['qihao'], 0, 0, time(), time()],
    ])->execute();
$staleEventId = (int)(new Query())->select('id')->from('{{%number_monitor_bet_draw_events}}')
    ->where(['lottery_type' => 8, 'draw_id' => $latestDrawId - 1])->scalar();
$currentEventId = (int)(new Query())->select('id')->from('{{%number_monitor_bet_draw_events}}')
    ->where(['lottery_type' => 8, 'draw_id' => $latestDrawId])->scalar();
$db->createCommand()->insert('{{%number_monitor_bet_attempts}}', [
    'uid' => 9010, 'lottery_type' => 8, 'scheme_id' => $betStateSchemeId,
    'qihao' => (string)$settledDraw['qihao'], 'step' => 1, 'is_test' => 1,
    'status' => \backend\models\NumberMonitorBetAttempt::STATUS_EXECUTED,
    'planned_amount' => 0.10, 'code_count' => 1, 'created_at' => time(), 'updated_at' => time(),
])->execute();
$settledAttemptId = (int)$db->getLastInsertID();

$profitStopSchemeIds = [];
$profitStopGroupIds = [];
foreach ([
    [
        'name' => 'group-profit-stop', 'profit' => 12.00,
        'group_stop_profit' => 10.00, 'group_stop_loss' => null,
        'scheme_stop_profit' => 0, 'scheme_stop_loss' => 0,
    ],
    [
        'name' => 'group-loss-stop', 'profit' => -12.00,
        'group_stop_profit' => null, 'group_stop_loss' => 10.00,
        'scheme_stop_profit' => 0, 'scheme_stop_loss' => 0,
    ],
    [
        'name' => 'scheme-profit-stop', 'profit' => 12.00,
        'group_stop_profit' => null, 'group_stop_loss' => null,
        'scheme_stop_profit' => 10.00, 'scheme_stop_loss' => 0,
    ],
] as $profitCase) {
    $uid = 9012 + count($profitStopSchemeIds);
    $fileName = $profitCase['name'] . '.txt';
    $db->createCommand()->insert('{{%number_monitor_files}}', [
        'uid' => $uid, 'lottery_type' => 8, 'name' => $fileName, 'status' => 1,
        'scheme_count' => 1, 'created_at' => time(), 'updated_at' => time(),
    ])->execute();
    $profitFileId = (int)$db->getLastInsertID();
    $batchToken = $profitCase['name'] . '-group';
    $db->createCommand()->insert('{{%number_monitor_bet_groups}}', [
        'uid' => $uid, 'lottery_type' => 8, 'batch_token' => $batchToken,
        'settings_hash' => hash('sha256', $batchToken), 'name' => $batchToken, 'status' => 1,
        'stop_profit' => $profitCase['group_stop_profit'], 'stop_loss' => $profitCase['group_stop_loss'],
        'created_at' => time(), 'updated_at' => time(),
    ])->execute();
    $profitGroupId = (int)$db->getLastInsertID();
    $profitStopGroupIds[$profitCase['name']] = $profitGroupId;
    $profitPlanId = addLoginTestPlan($db, $uid, 9, [
        'is_number_monitor' => 1,
        'is_test' => 1,
    ]);
    $db->createCommand()->insert('{{%number_monitor_schemes}}', [
        'file_id' => $profitFileId, 'bet_group_id' => $profitGroupId, 'bet_plan_id' => $profitPlanId,
        'source_hash' => hash('sha256', $profitCase['name']), 'bet_mode' => 1,
        'bet_config' => json_encode([
            'trigger_misses' => 1,
            'ladder' => ['0.10'],
            'is_test' => 1,
            'stop_profit' => $profitCase['scheme_stop_profit'],
            'stop_loss' => $profitCase['scheme_stop_loss'],
        ]),
        'bet_state' => NumberMonitorScheme::BET_STATE_WAITING, 'bet_step' => 0,
        'last_bet_draw_id' => $latestDrawId - 1,
        'uid' => $uid, 'lottery_type' => 8, 'line_no' => 1, 'title' => $profitCase['name'],
        'fixed_count' => 4, 'pattern_count' => 1, 'started_draw_id' => $latestDrawId - 2,
        'last_draw_id' => $latestDrawId, 'last_qihao' => (string)$latestDraw['qihao'],
        'current_status' => NumberMonitorScheme::STATUS_MISS, 'streak_count' => 1,
        'created_at' => time(), 'updated_at' => time(), 'bet_updated_at' => time(),
    ])->execute();
    $profitStopSchemeId = (int)$db->getLastInsertID();
    $profitStopSchemeIds[$profitCase['name']] = $profitStopSchemeId;
    $db->createCommand()->update('{{%user_sys_plans}}', [
        'number_monitor_scheme_id' => $profitStopSchemeId,
    ], ['id' => $profitPlanId])->execute();
    $db->createCommand()->insert('{{%betting_records}}', [
        'uid' => $uid, 'plan_id' => $profitPlanId, 'lottery_type' => 8,
        'qihao' => (string)$latestDraw['qihao'], 'is_profits_record' => 1,
        'is_simulate' => 0, 'sn' => 'synthetic-real-record', 'profits' => $profitCase['profit'],
    ])->execute();
}
Yii::$app->cache->set(\common\service\cache\CacheKeyService::lotteryDealStatus(8, (string)$latestDraw['qihao'], 'opProfitsPlans_status'), 2, 300);
checkMonitor(NumberMonitorService::processBetDrawEvent($staleEventId) === 0
    && (int)(new Query())->select('status')->from('{{%number_monitor_bet_draw_events}}')
        ->where(['id' => $staleEventId])->scalar() === 2
    && (int)(new Query())->select('status')->from('{{%number_monitor_bet_attempts}}')
        ->where(['id' => $settledAttemptId])->scalar() === \backend\models\NumberMonitorBetAttempt::STATUS_SETTLED
    && (int)NumberMonitorScheme::find()->select('last_bet_draw_id')->where(['id' => $betStateSchemeId])->scalar() === 0,
    'stale bet draw events must settle prior attempts without replaying a bet-state transition');
checkMonitor(NumberMonitorService::processBetDrawEvent($currentEventId) === 10
    && (int)(new Query())->select('status')->from('{{%number_monitor_bet_draw_events}}')
        ->where(['id' => $currentEventId])->scalar() === 2
    && (int)NumberMonitorScheme::find()->select('last_bet_draw_id')->where(['id' => $betStateSchemeId])->scalar() === $latestDrawId,
    'current bet draw event must use a row lock and advance the scheme cursor');
foreach ($profitStopSchemeIds as $profitCase => $profitStopSchemeId) {
    checkMonitor((int)NumberMonitorScheme::find()->select('bet_state')->where(['id' => $profitStopSchemeId])->scalar()
        === NumberMonitorScheme::BET_STATE_PAUSED,
        $profitCase . ' thresholds from post-draw profits must pause betting while keeping monitoring active');
}
foreach (['group-profit-stop', 'group-loss-stop'] as $profitCase) {
    checkMonitor((int)NumberMonitorBetGroup::find()->select('status')
        ->where(['id' => $profitStopGroupIds[$profitCase]])->scalar() === NumberMonitorBetGroup::STATUS_PAUSED,
        $profitCase . ' must pause the whole file group after its realized profit threshold is reached');
}
checkMonitor((int)NumberMonitorScheme::find()->select('bet_state')->where(['id' => $noAttemptSchemeId])->scalar()
        === NumberMonitorScheme::BET_STATE_ACTIVE
    && (int)NumberMonitorScheme::find()->select('bet_step')->where(['id' => $noAttemptSchemeId])->scalar() === 1,
    'a missing bet attempt must not consume ladder steps');
checkMonitor((int)NumberMonitorScheme::find()->select('bet_state')->where(['id' => $recoveredSchemeId])->scalar()
        === NumberMonitorScheme::BET_STATE_ACTIVE
    && (int)NumberMonitorScheme::find()->select('bet_step')->where(['id' => $recoveredSchemeId])->scalar() === 1
    && (int)NumberMonitorScheme::find()->select('bet_wait_until_streak')->where(['id' => $recoveredSchemeId])->scalar() === 0,
    'a scheme paused only by exhausted ladder without attempts must recover at the first ladder step');
foreach ([$transactionFailureRecoveryId, $explicitlyUnsentRecoveryId] as $recoveredUnsentId) {
    $recoveredUnsent = NumberMonitorScheme::findOne($recoveredUnsentId);
    checkMonitor((int)$recoveredUnsent->bet_state === NumberMonitorScheme::BET_STATE_ACTIVE
        && (string)$recoveredUnsent->bet_target_qihao !== (string)$staleDraw['qihao'],
        'a verified unsent attempt must skip the expired period and resume on a later one');
}
foreach ([$ambiguousResultSchemeId, $unknownWithoutTaskSchemeId] as $expiredResultSchemeId) {
    $expiredResultScheme = NumberMonitorScheme::findOne($expiredResultSchemeId);
    checkMonitor((int)$expiredResultScheme->bet_state === NumberMonitorScheme::BET_STATE_ACTIVE
        && (string)$expiredResultScheme->bet_target_qihao !== (string)$staleDraw['qihao'],
        'an expired failed/ambiguous result must skip its old period and continue future monitoring without replay');
}
checkMonitor((int)(new Query())->select('status')->from('{{%bet_error_plans_task}}')
        ->where(['plan_id' => 500006, 'qihao' => (string)$staleDraw['qihao']])->scalar()
        === \backend\models\BetErrorPlansTask::STATUS_WAIT,
    'resuming future periods must retain, not delete or replay, an expired waiting task');
$db->createCommand()->update('{{%number_monitor_schemes}}', [
    'bet_target_qihao' => '20261127146',
], ['id' => $noAttemptSchemeId])->execute();
$placementStats = NumberMonitorService::queuePendingBetPlacements(10);
$queuedPlacementJobs = array_values(array_filter($GLOBALS['numberMonitorQueuedJobs'], static function ($job) {
    return ($job['job_class'] ?? '') === \common\service\jobs\number_monitor\PlaceNumberMonitorBetJob::class;
}));
$placementIdsFitQueueLog = count($queuedPlacementJobs) > 0;
foreach ($queuedPlacementJobs as $queuedPlacement) {
    if (strlen((string)($queuedPlacement['params']['business_id'] ?? '')) > 32) {
        $placementIdsFitQueueLog = false;
        break;
    }
}
checkMonitor(($placementStats['queued'] ?? 0) === count($queuedPlacementJobs)
    && $placementIdsFitQueueLog,
    'monitor betting queue business ID must fit the production queue_log varchar(32) column');
$reserveMethod = new ReflectionMethod(NumberMonitorService::class, 'reserveBetPeriodAmount');
$reserveMethod->setAccessible(true);
$reserveScheme = new NumberMonitorScheme();
$reserveScheme->setAttributes(['id' => $betStateSchemeId, 'uid' => 9011, 'lottery_type' => 8], false);
checkMonitor($reserveMethod->invoke(null, 9011, 8, 'test-period', 0.10, $reserveScheme, ['1234'], 0) === true
    && (int)(new Query())->select('real_period_cap')->from('{{%number_monitor_user_settings}}')
        ->where(['uid' => 9011])->scalar() === 100000,
    'real-bet amount reservation must lock or initialize the per-user settings row');
$db->createCommand()->insert('{{%number_monitor_bet_draw_events}}', [
    'lottery_type' => 8,
    'draw_id' => $latestDrawId + 1,
    'qihao' => 'regression-queued-event',
    'status' => 0,
    'attempts' => 255,
    'created_at' => time() - 10,
    'updated_at' => time() - 10,
])->execute();
$saturatedEventId = (int)$db->getLastInsertID();
checkMonitor(NumberMonitorService::queuePendingBetDrawEvents(1) === 1
    && (int)(new Query())->select('status')->from('{{%number_monitor_bet_draw_events}}')
        ->where(['id' => $saturatedEventId])->scalar() === 1
    && (int)(new Query())->select('attempts')->from('{{%number_monitor_bet_draw_events}}')
        ->where(['id' => $saturatedEventId])->scalar() === 255,
    'claiming a draw event at the unsigned tinyint retry limit must not overflow');

$allFourDigitPatterns = [];
for ($number = 0; $number < 10000; $number++) {
    $allFourDigitPatterns[] = str_pad((string)$number, 4, '0', STR_PAD_LEFT);
}
$largeFileSchemes = array_fill(0, 3, ['patterns' => $allFourDigitPatterns]);
$largeFile = NumberMonitorService::createFile(124, 8, 'large.txt', $largeFileSchemes);
$largeSchemeId = (int)NumberMonitorScheme::find()->select('id')
    ->where(['file_id' => $largeFile['id'], 'line_no' => 1])->scalar();
$firstPage = NumberMonitorService::schemePatterns(124, $largeSchemeId, 1);
$lastPage = NumberMonitorService::schemePatterns(124, $largeSchemeId, 25);
checkMonitor(count($firstPage['patterns']) === 400 && $firstPage['has_more']
    && count($lastPage['patterns']) === 400 && !$lastPage['has_more']
    && $lastPage['total_pages'] === 25 && $lastPage['total_unique'] === 10000,
    'large scheme detail pagination is incorrect');
$smallPage = NumberMonitorService::schemePatterns(124, $largeSchemeId, 100, 100);
checkMonitor(count($smallPage['patterns']) === 100 && !$smallPage['has_more']
    && $smallPage['total_pages'] === 100 && $smallPage['page_size'] === 100,
    'page size or last page is incorrect');
$storedLargePatterns = (new Query())->from(NumberMonitorPattern::tableName() . ' p')
    ->innerJoin(NumberMonitorScheme::tableName() . ' s', 's.id = p.scheme_id')
    ->where(['s.file_id' => $largeFile['id']])->count();
checkMonitor($largeFile['pattern_count'] === 30000 && (int)$storedLargePatterns === 30000,
    'large multi-scheme import exceeded the former file pattern limit');

$repeatedScheme = ['patterns' => array_fill(0, 10000, '1234')];
$additionalFile = NumberMonitorService::createFile(124, 8, 'additional.txt', array_fill(0, 15, $repeatedScheme));
checkMonitor($additionalFile['scheme_count'] === 15 && $additionalFile['pattern_count'] === 150000,
    'account import exceeded the former 100000 pattern limit');
checkMonitor((int)NumberMonitorScheme::find()->where(['uid' => 124])->sum('pattern_count') === 180000,
    'account pattern total did not preserve duplicate occurrences');

$limitUid = 9124;
$fifteenRepeatedSchemes = array_fill(0, 15, ['patterns' => ['1234']]);
for ($batch = 0; $batch < 13; $batch++) {
    NumberMonitorService::createFile($limitUid, 8, 'limit-' . $batch . '.txt', $fifteenRepeatedSchemes,
        false, [], 'limit-batch-' . $batch);
}
NumberMonitorService::createFile($limitUid, 8, 'limit-last.txt', array_slice($fifteenRepeatedSchemes, 0, 5),
    false, [], 'limit-batch-last');
checkMonitor((int)NumberMonitorScheme::find()->where(['uid' => $limitUid])->count() === 200,
    'the default account scheme capacity must stop at 200 across imported files');
$schemeLimitRejected = false;
try {
    NumberMonitorService::createFile($limitUid, 8, 'over-limit.txt', [['patterns' => ['5678']]]);
} catch (InvalidArgumentException $exception) {
    $schemeLimitRejected = strpos($exception->getMessage(), '200') !== false;
}
checkMonitor($schemeLimitRejected, 'the account must not import a 201st scheme under its default limit');
$db->createCommand()->insert('{{%number_monitor_user_settings}}', [
    'uid' => $limitUid,
    'real_period_cap' => 75000,
    'max_scheme_count' => 200,
    'updated_at' => time(),
])->execute();
checkMonitor(NumberMonitorService::setAccountSchemeLimit($limitUid, 800) === 800
    && NumberMonitorService::schemeLimitForUser($limitUid) === 800
    && (int)(new Query())->select('real_period_cap')->from('{{%number_monitor_user_settings}}')
        ->where(['uid' => $limitUid])->scalar() === 75000,
    'VIP quota update must preserve the separate real-bet cap');
for ($batch = 0; $batch < 40; $batch++) {
    NumberMonitorService::createFile($limitUid, 8, 'vip-' . $batch . '.txt', $fifteenRepeatedSchemes,
        false, [], 'vip-batch-' . $batch);
}
checkMonitor((int)NumberMonitorScheme::find()->where(['uid' => $limitUid])->count() === 800,
    'a VIP account must be able to import up to its configured 800-scheme limit');
$vipSchemeLimitRejected = false;
try {
    NumberMonitorService::createFile($limitUid, 8, 'vip-over-limit.txt', [['patterns' => ['5678']]]);
} catch (InvalidArgumentException $exception) {
    $vipSchemeLimitRejected = strpos($exception->getMessage(), '800') !== false;
}
checkMonitor($vipSchemeLimitRejected, 'the account must not import an 801st scheme at its VIP limit');

$legacyUid = 9126;
$legacyFile = NumberMonitorService::createFile($legacyUid, 8, 'legacy-scheme-owner.txt', [
    ['patterns' => ['1234']], ['patterns' => ['2345']], ['patterns' => ['3456']],
]);
NumberMonitorScheme::updateAll(['uid' => 0], ['file_id' => $legacyFile['id']]);
$legacyCapacity = NumberMonitorService::schemeCapacityForUsers([$legacyUid]);
$legacyOwner = null;
foreach (NumberMonitorService::monitorOwners(8) as $owner) {
    if ((int)$owner['uid'] === $legacyUid) {
        $legacyOwner = $owner;
        break;
    }
}
checkMonitor(($legacyCapacity[$legacyUid]['scheme_count'] ?? 0) === 3
    && (int)($legacyOwner['account_scheme_count'] ?? 0) === 3,
    'account scheme totals must use the owning file for legacy scheme rows');

$db->createCommand()->insert('{{%admin}}', ['id' => $limitUid + 1, 'username' => 'monitor-new-vip-test'])->execute();
checkMonitor(NumberMonitorService::setAccountSchemeLimit($limitUid + 1, 800) === 800
    && NumberMonitorService::schemeLimitForUser($limitUid + 1) === 800
    && (int)(new Query())->select('real_period_cap')->from('{{%number_monitor_user_settings}}')
        ->where(['uid' => $limitUid + 1])->scalar() === 100000,
    'creating a VIP quota for a new account must preserve the default real-bet cap');

NumberMonitorService::recordMonitorProcessingMetrics(8, '20261128001', [[
    'uid' => $limitUid, 'scheme_count' => 200, 'hit_count' => 2, 'compute_ms' => 17,
]], 42);
NumberMonitorService::recordBetStateProcessingMetrics(8, '20261128001', [[
    'uid' => $limitUid, 'scheme_count' => 20, 'processing_ms' => 31,
]], 55);
$accountMetric = NumberMonitorAccountMetric::findOne(['uid' => $limitUid, 'lottery_type' => 8]);
checkMonitor($accountMetric && (int)$accountMetric->monitor_scheme_count === 200
    && (int)$accountMetric->monitor_hit_count === 2 && (int)$accountMetric->monitor_compute_ms === 17
    && (int)$accountMetric->monitor_total_ms === 42
    && $accountMetric->monitor_queue_class === \common\service\jobs\number_monitor\ProcessNumberMonitorDrawJob::class
    && (int)$accountMetric->bet_scheme_count === 20 && (int)$accountMetric->bet_processing_ms === 31
    && $accountMetric->bet_queue_class === \common\service\jobs\number_monitor\ProcessNumberMonitorBetDrawJob::class,
    'per-account monitoring and bet-state performance metrics must upsert without replacing each other');

checkMonitor(!\common\service\CommonService::hasRealPlansActiveSys(9, 9001)
    && !\common\service\CommonService::hasPlansActiveSys(9, 9001),
    'a user with no plans must not qualify for automatic login');
addLoginTestPlan($db, 9002, 9, ['status' => 1, 'is_test' => 1]);
checkMonitor(!\common\service\CommonService::hasRealPlansActiveSys(9, 9002),
    'a simulation-only plan must not qualify for automatic login');
addLoginTestMonitorPlan($db, 9003, 9, true);
checkMonitor(!\common\service\CommonService::hasRealPlansActiveSys(9, 9003)
    && !\common\service\CommonService::hasPlansActiveSys(9, 9003),
    'a simulated number-monitor bet must not qualify for automatic login');
addLoginTestMonitorPlan($db, 9004, 9, false);
checkMonitor(\common\service\CommonService::hasRealPlansActiveSys(9, 9004)
    && \common\service\CommonService::hasPlansActiveSys(9, 9004),
    'an active real number-monitor bet must qualify for automatic login');
addLoginTestMonitorPlan($db, 9005, 9, false, 0, 1);
checkMonitor(!\common\service\CommonService::hasRealPlansActiveSys(9, 9005),
    'a paused number-monitor bet group must not qualify for automatic login');
addLoginTestPlan($db, 9006, 9, ['status' => 1, 'is_test' => 0]);
checkMonitor(\common\service\CommonService::hasRealPlansActiveSys(9, 9006),
    'an existing active real plan must retain automatic-login eligibility');
addLoginTestMonitorPlan($db, 9007, 9, false);
addLoginTestMonitorPlan($db, 9008, 9, false);
addLoginTestMonitorPlan($db, 9009, 9, true);
$db->createCommand()->batchInsert(
    '{{%tz_systems_users}}',
    ['uid', 'tz_system_id', 'status', 'is_auto_login', 'is_local_bet', 'access_token'],
    [[9001, 9, 1, 1, 0, 'login-test-token-9001'], [9002, 9, 1, 1, 0, 'login-test-token-9002'],
        [9003, 9, 1, 1, 0, 'login-test-token-9003'], [9004, 9, 1, 1, 0, 'login-test-token-9004'],
        [9005, 9, 1, 1, 0, 'login-test-token-9005'], [9006, 9, 1, 1, 0, 'login-test-token-9006'],
        [9007, 9, 1, 0, 0, 'login-test-token-9007'], [9008, 9, 1, 1, 1, 'login-test-token-9008'],
        [9009, 9, 1, 1, 1, 'login-test-token-9009']]
)->execute();
$candidateUids = array_map('intval', \common\service\index\CrontabIndexService::autoLoginCandidateQuery()
    ->select('u.uid')->column());
sort($candidateUids);
checkMonitor($candidateUids === [9004, 9006],
    'automatic login candidates must include active real monitor bets and exclude monitoring-only/simulation users');
$localLoginRequired = \backend\service\UserService::isLocalMonitorBetLoginRequired([
    'access_token' => 'login-test-token-9008',
]);
$localLoginNotRequired = \backend\service\UserService::isLocalMonitorBetLoginRequired([
    'access_token' => 'login-test-token-9009',
]);
checkMonitor($localLoginRequired['required'] === true && $localLoginNotRequired['required'] === false,
    'local client login must be requested only for active real monitor betting');

echo "number_monitor_mysql_regression: OK (1000 schemes, 10000 active patterns, duplicate counts and 180000 imported patterns, draw {$elapsedMs} ms)\n";
