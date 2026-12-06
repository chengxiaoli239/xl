<?php

// Exercise account expiry in an isolated in-memory database.
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/vendor/yiisoft/yii2/Yii.php';
require dirname(__DIR__) . '/common/config/bootstrap.php';

use backend\service\AccountExpiryService;
use backend\service\UserService;
use backend\models\LoginForm;
use console\modules\user\controllers\IndexController;
use common\models\AdminModel;
use common\service\jobs\user\UserExpireTimeOperateJob;

function checkExpiry(bool $valid, string $message): void
{
    if (!$valid) {
        throw new RuntimeException($message);
    }
}

$app = new yii\console\Application([
    'id' => 'account-expiry-test',
    'basePath' => dirname(__DIR__) . '/console',
    'runtimePath' => sys_get_temp_dir(),
    'components' => [
        'db' => [
            'class' => yii\db\Connection::class,
            'dsn' => 'sqlite::memory:',
            'tablePrefix' => 'lt_',
        ],
        'cache' => ['class' => yii\caching\ArrayCache::class],
    ],
]);

$db = $app->db;
$db->createCommand('CREATE TABLE lt_admin (id INTEGER PRIMARY KEY, username TEXT NOT NULL,
    user_type INTEGER NOT NULL, status INTEGER NOT NULL, updated_at INTEGER NOT NULL DEFAULT 0)')->execute();
$db->createCommand('CREATE TABLE lt_tz_systems_users (id INTEGER PRIMARY KEY, uid INTEGER NOT NULL,
    status INTEGER NOT NULL, expire_time INTEGER NOT NULL, updated_at INTEGER NOT NULL DEFAULT 0,
    desc TEXT NOT NULL DEFAULT "")')->execute();
$db->createCommand()->batchInsert('{{%admin}}', ['id', 'username', 'user_type', 'status'], [
    [1, 'admin', 0, 10], [85, 'expired', 1, 10], [86, 'renewed', 1, 10],
    [87, 'mixed', 1, 10], [88, 'unlimited', 1, 10], [89, 'already-disabled', 1, 1],
    [90, 'two-expired', 1, 10], [91, 'closed-account-active-login', 1, 10],
    [92, 'login-stale-expired', 1, 10], [93, 'no-account', 1, 10],
])->execute();
$db->createCommand()->batchInsert('{{%tz_systems_users}}',
    ['id', 'uid', 'status', 'expire_time'], [
        [1, 1, 1, 100], [100, 85, 1, 100], [101, 86, 1, time() + 1000],
        [102, 87, 1, 100], [103, 87, 1, 1000], [104, 88, 1, 100],
        [105, 88, 1, 0], [106, 89, 1, 100], [107, 90, 1, 100],
        [108, 90, 1, 100], [109, 91, 0, 100], [110, 92, 0, 100],
    ])->execute();

$app->cache->set('user_getAuthAccessTokens', ['old-token']);
$loginForm = new LoginForm();
$loginForm->username = 'login-stale-expired';
$getUser = new ReflectionMethod(LoginForm::class, 'getUser');
$getUser->setAccessible(true);
checkExpiry($getUser->invoke($loginForm) === null && AdminModel::findIdentity(92) === null,
    'login lookup allowed an account with a closed expired betting record');
$noAccountLogin = new LoginForm();
$noAccountLogin->username = 'no-account';
checkExpiry($getUser->invoke($noAccountLogin) !== null && AdminModel::findIdentity(93) !== null,
    'login lookup disabled a user without an expired betting account');
$result = AccountExpiryService::expireDueAccounts(2, 500);
checkExpiry($result['closed'] === 6, 'expired accounts were not closed exactly once');
checkExpiry($result['disabled'] === 3, 'expired-only users were not disabled');
checkExpiry($app->cache->get('user_getAuthAccessTokens') === false,
    'cached account tokens were not invalidated');
checkExpiry(AdminModel::findByUsername('expired') === null
    && AdminModel::findIdentity(85) === null, 'expired user can still log in');
checkExpiry(AdminModel::findIdentity(91) === null,
    'an already-closed expired account left its admin login active');
checkExpiry(AdminModel::findByUsername('renewed') !== null
    && AdminModel::findByUsername('mixed') !== null
    && AdminModel::findByUsername('unlimited') !== null,
    'valid or unlimited account lost backend access');

$renewedUntil = date('Y-m-d H:i:s', time() + 86400);
$app->cache->set('user_getAuthAccessTokens', ['stale-token']);
$renewal = UserService::upExpireTime(100, $renewedUntil);
checkExpiry($renewal['status'] === 200
    && (int)$db->createCommand('SELECT status FROM lt_tz_systems_users WHERE id = 100')->queryScalar() === 1
    && AdminModel::findIdentity(85) !== null,
    'renewing an expired closed account did not restore backend login');
checkExpiry($app->cache->get('user_getAuthAccessTokens') === false,
    'renewing an expired account did not invalidate account-token cache');
$invalidRenewal = UserService::upExpireTime(100, 'invalid date');
checkExpiry($invalidRenewal['status'] === 422
    && (int)$db->createCommand('SELECT status FROM lt_tz_systems_users WHERE id = 100')->queryScalar() === 1,
    'invalid renewal time changed the account state');

$db->createCommand()->update('{{%tz_systems_users}}', ['expire_time' => time() + 3600], ['id' => 103])->execute();
AdminModel::updateAll(['status' => 1], ['id' => 87]);
$manualDisableRenewal = UserService::upExpireTime(102, $renewedUntil);
checkExpiry($manualDisableRenewal['status'] === 200
    && (int)$db->createCommand('SELECT status FROM lt_tz_systems_users WHERE id = 102')->queryScalar() === 1
    && AdminModel::findIdentity(87) === null,
    'renewal overrode a manually disabled login that still had another valid account');

checkExpiry((int)$db->createCommand('SELECT status FROM lt_tz_systems_users WHERE id = 103')->queryScalar() === 1
    && (int)$db->createCommand('SELECT status FROM lt_tz_systems_users WHERE id = 105')->queryScalar() === 1,
    'another valid account was closed');
checkExpiry((int)$db->createCommand('SELECT status FROM lt_tz_systems_users WHERE id = 1')->queryScalar() === 1,
    'super administrator account was closed');
checkExpiry(AccountExpiryService::expireDueAccounts(1, 500)['closed'] === 0
    && AccountExpiryService::expireDueAccounts(1, 500)['disabled'] === 0,
    'repeat sweep changed already closed accounts');
checkExpiry(UserExpireTimeOperateJob::handle(['user_id' => 86]) === 0
    && AdminModel::findByUsername('renewed') !== null,
    'delayed job disabled a renewed account');

$db->createCommand()->insert('{{%admin}}', [
    'id' => 94, 'username' => 'cron-expired', 'user_type' => 1, 'status' => 10,
])->execute();
$db->createCommand()->insert('{{%tz_systems_users}}', [
    'id' => 112, 'uid' => 94, 'status' => 1, 'expire_time' => 100,
])->execute();
$module = new yii\base\Module('user', $app);
$controller = new IndexController('index', $module);
ob_start();
$controller->actionExpireAccounts();
$expiryOutput = ob_get_clean();
checkExpiry(strpos($expiryOutput, 'Closed 1 expired account(s)') !== false
    && (int)$db->createCommand('SELECT status FROM lt_tz_systems_users WHERE id = 112')->queryScalar() === 0,
    'scheduled account expiry action must report completion without calling an unavailable stdout() method');

echo "account_expiry_regression: OK\n";
