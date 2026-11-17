<?php

// Exercise account expiry in an isolated in-memory database.
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/vendor/yiisoft/yii2/Yii.php';
require dirname(__DIR__) . '/common/config/bootstrap.php';

use backend\service\AccountExpiryService;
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
    status INTEGER NOT NULL, expire_time INTEGER NOT NULL, updated_at INTEGER NOT NULL DEFAULT 0)')->execute();
$db->createCommand()->batchInsert('{{%admin}}', ['id', 'username', 'user_type', 'status'], [
    [1, 'admin', 0, 10], [85, 'expired', 1, 10], [86, 'renewed', 1, 10],
    [87, 'mixed', 1, 10], [88, 'unlimited', 1, 10], [89, 'already-disabled', 1, 1],
    [90, 'two-expired', 1, 10],
])->execute();
$db->createCommand()->batchInsert('{{%tz_systems_users}}',
    ['id', 'uid', 'status', 'expire_time'], [
        [1, 1, 1, 100], [100, 85, 1, 100], [101, 86, 1, time() + 1000],
        [102, 87, 1, 100], [103, 87, 1, 1000], [104, 88, 1, 100],
        [105, 88, 1, 0], [106, 89, 1, 100], [107, 90, 1, 100],
        [108, 90, 1, 100],
    ])->execute();

$app->cache->set('user_getAuthAccessTokens', ['old-token']);
$result = AccountExpiryService::expireDueAccounts(2, 500);
checkExpiry($result['closed'] === 6, 'expired accounts were not closed exactly once');
checkExpiry($app->cache->get('user_getAuthAccessTokens') === false,
    'cached account tokens were not invalidated');
checkExpiry(AdminModel::findByUsername('expired') === null
    && AdminModel::findIdentity(85) === null, 'expired user can still log in');
checkExpiry(AdminModel::findByUsername('renewed') !== null
    && AdminModel::findByUsername('mixed') !== null
    && AdminModel::findByUsername('unlimited') !== null,
    'valid or unlimited account lost backend access');
checkExpiry((int)$db->createCommand('SELECT status FROM lt_tz_systems_users WHERE id = 103')->queryScalar() === 1
    && (int)$db->createCommand('SELECT status FROM lt_tz_systems_users WHERE id = 105')->queryScalar() === 1,
    'another valid account was closed');
checkExpiry((int)$db->createCommand('SELECT status FROM lt_tz_systems_users WHERE id = 1')->queryScalar() === 1,
    'super administrator account was closed');
checkExpiry(AccountExpiryService::expireDueAccounts(1, 500)['closed'] === 0,
    'repeat sweep changed already closed accounts');
checkExpiry(UserExpireTimeOperateJob::handle(['user_id' => 86]) === 0
    && AdminModel::findByUsername('renewed') !== null,
    'delayed job disabled a renewed account');

echo "account_expiry_regression: OK\n";
