<?php

// SQLite + independent in-memory sessions; no production account, Redis or HTTP calls.
define('YII_ENV_TEST', true);
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/vendor/yiisoft/yii2/Yii.php';
require dirname(__DIR__) . '/common/config/bootstrap.php';

use backend\components\PasswordSessionUser;
use common\models\AdminModel;

class PasswordTestSession extends yii\web\Session
{
    public $values = [];
    public function open() {}
    public function close() {}
    public function getIsActive() { return true; }
    public function getHasSessionId() { return true; }
    public function get($key, $defaultValue = null) { return $this->values[$key] ?? $defaultValue; }
    public function set($key, $value) { $this->values[$key] = $value; }
    public function remove($key) { $old = $this->get($key); unset($this->values[$key]); return $old; }
}

function assertPasswordSession(bool $condition, string $message): void
{
    if (!$condition) { throw new RuntimeException($message); }
}

$app = new yii\web\Application([
    'id' => 'password-session-test',
    'basePath' => dirname(__DIR__) . '/backend',
    'runtimePath' => sys_get_temp_dir(),
    'components' => [
        'request' => ['cookieValidationKey' => 'synthetic-only', 'scriptUrl' => '/index.php'],
        'session' => ['class' => PasswordTestSession::class],
        'db' => ['class' => yii\db\Connection::class, 'dsn' => 'sqlite::memory:', 'tablePrefix' => 'lt_'],
        'user' => ['class' => PasswordSessionUser::class, 'identityClass' => AdminModel::class,
            'enableAutoLogin' => true],
    ],
]);
$app->errorHandler->unregister();
$app->db->createCommand('CREATE TABLE lt_admin (id INTEGER PRIMARY KEY, username TEXT,
    auth_key TEXT, password_hash TEXT, status INTEGER, created_at INTEGER, updated_at INTEGER)')->execute();
$app->db->createCommand('CREATE TABLE lt_tz_systems_users (id INTEGER PRIMARY KEY, uid INTEGER, access_token TEXT)')->execute();
foreach ([9124, 9125] as $id) {
    $app->db->createCommand()->insert('lt_admin', [
        'id' => $id, 'username' => 'synthetic-' . $id, 'auth_key' => 'legacy-' . $id,
        'password_hash' => $app->security->generatePasswordHash('old-synthetic-password'),
        'status' => 10, 'created_at' => time(), 'updated_at' => time(),
    ])->execute();
}
$app->db->createCommand()->insert('lt_tz_systems_users', [
    'id' => 1, 'uid' => 9124, 'access_token' => 'synthetic-client-token-must-not-rotate',
])->execute();

function resumePasswordDevice(array $session): PasswordSessionUser
{
    Yii::$app->session->values = $session;
    Yii::$app->set('user', ['class' => PasswordSessionUser::class,
        'identityClass' => AdminModel::class, 'enableAutoLogin' => true]);
    return Yii::$app->user;
}

$user = resumePasswordDevice(['__id' => 9124]);
assertPasswordSession(!$user->isGuest, 'initial rollout must not expel a legacy session');
$deviceA = $app->session->values;
$deviceB = $deviceA;
$legacySleepingDevice = ['__id' => 9124];
$otherUserDevice = ['__id' => 9125];
$oldIdentity = AdminModel::findIdentity(9124);
$oldKey = $oldIdentity->getAuthKey();
$model = AdminModel::findIdentity(9124);
$model->setPassword('new-synthetic-password');
assertPasswordSession($model->save(false), 'password change should persist');
$newKey = $model->getAuthKey();
assertPasswordSession($newKey !== $oldKey && strlen($newKey) === 32
    && strpos($newKey, AdminModel::PASSWORD_AUTH_PREFIX) === 0, 'saved password must rotate its key');
foreach ([$deviceA, $deviceB, $legacySleepingDevice] as $device) {
    $resumed = resumePasswordDevice($device);
    assertPasswordSession($resumed->isGuest, 'every old device, including a dormant pre-rollout device, must log out');
    assertPasswordSession($app->session->get('__id') === null, 'old login id must be removed');
    assertPasswordSession($app->response->cookies->get('_identity') !== null,
        'logout should remove the remember-me cookie in the response');
}
assertPasswordSession(!resumePasswordDevice($otherUserDevice)->isGuest,
    'changing one password must leave another customer authenticated');
assertPasswordSession(!AdminModel::findIdentity(9124)->validateAuthKey($oldKey), 'old cookie key must be invalid');
assertPasswordSession(AdminModel::findIdentity(9124)->validatePassword('new-synthetic-password')
    && !AdminModel::findIdentity(9124)->validatePassword('old-synthetic-password'), 'only the new password must validate');
assertPasswordSession($app->db->createCommand('SELECT access_token FROM lt_tz_systems_users WHERE uid = 9124')->queryScalar()
    === 'synthetic-client-token-must-not-rotate', 'password reset must not rotate the local betting client token');
$user = resumePasswordDevice([]);
assertPasswordSession($user->login(AdminModel::findIdentity(9124), 3600), 'new login must succeed');
$freshSession = $app->session->values;
assertPasswordSession(!resumePasswordDevice($freshSession)->isGuest, 'new login must survive next request');

$model = AdminModel::findIdentity(9124);
$model->username = 'synthetic-renamed';
$model->save(false);
assertPasswordSession($model->getAuthKey() === $newKey
    && !resumePasswordDevice($freshSession)->isGuest, 'editing account information must not revoke sessions');
$transaction = $app->db->beginTransaction();
$model->setPassword('rolled-back-password');
$model->save(false);
$transaction->rollBack();
assertPasswordSession(!resumePasswordDevice($freshSession)->isGuest, 'rolled-back changes must not revoke sessions');

// Administrator reset path can set password_hash directly and generateAuthKey in either order.
$model = AdminModel::findIdentity(9124);
$model->password_hash = $app->security->generatePasswordHash('admin-reset-password');
$model->generateAuthKey();
$model->save(false);
assertPasswordSession(resumePasswordDevice($freshSession)->isGuest, 'administrator reset must revoke old sessions');
assertPasswordSession(strpos($model->getAuthKey(), AdminModel::PASSWORD_AUTH_PREFIX) === 0,
    'administrator reset must retain version marker');
$model = AdminModel::findIdentity(9125);
$model->setPassword('not-saved-password');
assertPasswordSession(!resumePasswordDevice($otherUserDevice)->isGuest, 'unsaved password must have no effect');
echo "password_session_regression: OK (multiple devices, legacy migration, reset, rollback, other users)\n";
