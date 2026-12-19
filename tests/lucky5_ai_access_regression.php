<?php

// Synthetic SQLite-only checks for closed-by-default Lucky5 AI entitlements.
define('YII_ENV_TEST', true);
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/vendor/yiisoft/yii2/Yii.php';
require dirname(__DIR__) . '/common/config/bootstrap.php';

use backend\service\clients\Lucky5AiAccessService;
use backend\service\BetService;
use common\models\AdminModel;

function assertLucky5AiAccess(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$app = new yii\console\Application([
    'id' => 'lucky5-ai-access-test',
    'basePath' => dirname(__DIR__) . '/console',
    'runtimePath' => sys_get_temp_dir(),
    'components' => [
        'db' => ['class' => yii\db\Connection::class, 'dsn' => 'sqlite::memory:', 'tablePrefix' => 'lt_'],
    ],
]);

$db = $app->db;
$db->createCommand('CREATE TABLE lt_admin (id INTEGER PRIMARY KEY, username TEXT, status INTEGER)')->execute();
$db->createCommand('CREATE TABLE lt_tz_systems_users (
    id INTEGER PRIMARY KEY, uid INTEGER, username TEXT, account TEXT, sys_name TEXT,
    access_token TEXT, is_local_bet INTEGER, is_auto_login INTEGER, is_auto_bet INTEGER, status INTEGER
)')->execute();
require dirname(__DIR__) . '/console/migrations/m261207_120000_create_lucky5_ai_access.php';
$migration = new m261207_120000_create_lucky5_ai_access();
assertLucky5AiAccess($migration->safeUp() !== false, 'AI access migration should apply cleanly to SQLite');
$db->createCommand('CREATE TABLE lt_ssc_kj_data (
    id INTEGER PRIMARY KEY, index_id INTEGER, lottery_type INTEGER, date TEXT, qihao TEXT, update_time TEXT,
    code1 INTEGER, code2 INTEGER, code3 INTEGER, code4 INTEGER, code5 INTEGER
)')->execute();
$db->createCommand('CREATE TABLE lt_user_sys_plans (
    id INTEGER PRIMARY KEY, uid INTEGER, lottery_type INTEGER, is_number_monitor INTEGER
)')->execute();
$db->createCommand('CREATE TABLE lt_betting_records (
    id INTEGER PRIMARY KEY, uid INTEGER, lottery_type INTEGER, is_profits_record INTEGER,
    create_time TEXT, is_simulate INTEGER, sn TEXT, betting_money NUMERIC, bonus NUMERIC, profits NUMERIC
)')->execute();
$db->createCommand()->insert('lt_admin', [
    'id' => 82001, 'username' => 'synthetic-ai-user', 'status' => AdminModel::STATUS_ACTIVE,
])->execute();
$db->createCommand()->insert('lt_tz_systems_users', [
    'id' => 1, 'uid' => 82001, 'username' => 'synthetic-ai-user', 'account' => 'synthetic-account',
    'sys_name' => 'Lucky5', 'access_token' => 'synthetic-ai-token', 'is_local_bet' => 0,
    'is_auto_login' => 0, 'is_auto_bet' => 0, 'status' => 1,
])->execute();
$db->createCommand()->insert('lt_lucky5_ai_access', [
    'uid' => 82001, 'enabled' => 1, 'billing_mode' => 1, 'note' => '', 'updated_by' => 1, 'updated_at' => time(),
])->execute();
$db->createCommand()->batchInsert('lt_ssc_kj_data', [
    'id', 'index_id', 'lottery_type', 'date', 'qihao', 'update_time', 'code1', 'code2', 'code3', 'code4', 'code5',
], [
    [1, 1, 8, '2026-11-05', '20261105001', '2026-11-05 12:05:00', 1, 2, 3, 4, 5],
    [2, 2, 8, '2026-11-08', '20261108001', '2026-11-08 12:05:00', 1, 2, 3, 4, 5],
    [3, 3, 3, '2026-11-08', '20261108001', '2026-11-08 12:05:00', 9, 9, 9, 9, 9],
])->execute();
$db->createCommand()->batchInsert('lt_user_sys_plans', ['id', 'uid', 'lottery_type', 'is_number_monitor'], [
    [1, 82001, 8, 0], [2, 82001, 8, 1], [3, 82002, 8, 0],
])->execute();
$db->createCommand()->batchInsert('lt_betting_records', [
    'id', 'uid', 'lottery_type', 'is_profits_record', 'create_time', 'is_simulate', 'sn',
    'betting_money', 'bonus', 'profits',
], [
    [1, 82001, 8, 1, '2026-11-07 10:00:00', 0, 'real', 5, 0, -5],
    [2, 82001, 8, 1, '2026-11-07 11:00:00', 1, BetService::$test_true_sn, 5, 12, 7],
    [3, 82001, 8, 1, '2026-11-07 12:00:00', 1, 'unapproved', 100, 200, 100],
    [4, 82001, 8, 0, '2026-11-07 13:00:00', 0, 'excluded', 200, 0, -200],
    [5, 82002, 8, 1, '2026-11-07 14:00:00', 0, 'foreign', 500, 0, -500],
])->execute();

assertLucky5AiAccess(!Lucky5AiAccessService::isGloballyEnabled(), 'global AI service must default closed');
$globalOff = Lucky5AiAccessService::getEntitlementForToken('synthetic-ai-token');
assertLucky5AiAccess($globalOff['status'] === 200 && $globalOff['data']['available'] === false
    && $globalOff['data']['reason'] === '服务暂未开放', 'global off must override a user grant');
$db->createCommand()->update('lt_lucky5_ai_settings', ['enabled' => 1], ['id' => 1])->execute();
$enabled = Lucky5AiAccessService::getEntitlementForToken('synthetic-ai-token');
assertLucky5AiAccess($enabled['data']['available'] === true && $enabled['data']['billing_mode'] === 1,
    'global on plus user grant should expose only the entitlement and billing marker');
$db->createCommand()->update('lt_lucky5_ai_access', ['enabled' => 0], ['uid' => 82001])->execute();
$userOff = Lucky5AiAccessService::getEntitlementForToken('synthetic-ai-token');
assertLucky5AiAccess($userOff['data']['available'] === false && $userOff['data']['reason'] === '账号尚未开通',
    'an ungranted customer must remain blocked while the global switch is on');
$db->createCommand()->update('lt_lucky5_ai_access', ['enabled' => 1], ['uid' => 82001])->execute();
$invalid = Lucky5AiAccessService::getEntitlementForToken('invalid-token');
assertLucky5AiAccess($invalid['status'] === 401, 'invalid client token must not inspect entitlements');
$preview = backend\service\clients\Lucky5AiAnalysisService::preview(
    'synthetic-ai-token', 8, '2026-11-01', '2026-11-30', true, true
);
assertLucky5AiAccess($preview['status'] === 200 && $preview['data']['draws']['count'] === 2
    && $preview['data']['draws']['first_period'] === '20261105001'
    && array_sum($preview['data']['draws']['position_frequency'][1]) === 2
    && array_sum($preview['data']['draws']['recent_100_position_frequency'][5]) === 2
    && $preview['data']['account_data']['plan_count'] === 1
    && $preview['data']['account_data']['record_count'] === 2
    && $preview['data']['account_data']['bet_amount'] === '10.00'
    && $preview['data']['account_data']['bonus_amount'] === '12.00'
    && $preview['data']['account_data']['net_profit'] === '2.00',
    'preview must use only this account, in-range Lucky5, canonical profits and exclude monitor plans: ' . json_encode($preview['data'] ?? $preview));
assertLucky5AiAccess($preview['data']['third_party_transfer'] === false
    && $preview['data']['generation_ready'] === false
    && !array_key_exists('access_token', $preview['data'])
    && !array_key_exists('account_id', $preview['data']),
    'preview must not send to a third party or expose credentials/account identity');
$drawOnlyPreview = backend\service\clients\Lucky5AiAnalysisService::preview(
    'synthetic-ai-token', 8, '2026-11-01', '2026-11-30', true, false
);
assertLucky5AiAccess($drawOnlyPreview['status'] === 200
    && $drawOnlyPreview['data']['account_data'] === null
    && $drawOnlyPreview['data']['account_data_included'] === false,
    'account plan/performance data must be absent when not selected');
$emptyPreview = backend\service\clients\Lucky5AiAnalysisService::preview(
    'synthetic-ai-token', 8, '2026-11-01', '2026-11-30', false, false
);
assertLucky5AiAccess($emptyPreview['status'] === 422, 'data preview must require at least one selected source');
$db->createCommand()->update('lt_lucky5_ai_settings', ['enabled' => 0], ['id' => 1])->execute();
$blockedPreview = backend\service\clients\Lucky5AiAnalysisService::preview(
    'synthetic-ai-token', 8, '2026-11-01', '2026-11-30', true, false
);
assertLucky5AiAccess($blockedPreview['status'] === 403, 'preview must stop when the global feature switch is disabled');
$db->createCommand()->dropTable('lt_lucky5_ai_settings')->execute();
$db->createCommand()->dropTable('lt_lucky5_ai_access')->execute();
assertLucky5AiAccess(!Lucky5AiAccessService::isGloballyEnabled()
    && Lucky5AiAccessService::getUserAccess(82001)['enabled'] === false,
    'missing/unapplied entitlement tables must fail closed instead of enabling or crashing the feature');

echo "Lucky5 AI access regression: ok\n";
