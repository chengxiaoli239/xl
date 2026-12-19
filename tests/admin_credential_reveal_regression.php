<?php

// Exercise the real Yii action and CSRF implementation with synthetic credentials.
define('YII_ENV_TEST', true);
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/vendor/yiisoft/yii2/Yii.php';
require dirname(__DIR__) . '/common/config/bootstrap.php';

use backend\modules\forum\controllers\UserController;
use common\models\AdminModel;
use yii\web\HttpException;

class CredentialTestController extends UserController
{
    public function init() {}
}

class CredentialTestIdentity implements \yii\web\IdentityInterface
{
    public $id;
    public $status;
    public $user_type;

    public function __construct(int $id, int $type, int $status = AdminModel::STATUS_ACTIVE)
    {
        $this->id = $id;
        $this->user_type = $type;
        $this->status = $status;
    }

    public static function findIdentity($id) { return null; }
    public static function findIdentityByAccessToken($token, $type = null) { return null; }
    public function getId() { return $this->id; }
    public function getAuthKey() { return ''; }
    public function validateAuthKey($authKey) { return false; }
}

class CredentialTestUser extends \yii\web\User
{
    public $allowView = true;

    public function can($permissionName, $params = [], $allowCaching = true)
    {
        return $this->allowView && $permissionName === '/forum/user/view';
    }
}

$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['HTTPS'] = 'on';
$app = new \yii\web\Application([
    'id' => 'credential-test',
    'basePath' => dirname(__DIR__) . '/backend',
    'components' => [
        'db' => ['class' => \yii\db\Connection::class, 'dsn' => 'sqlite::memory:'],
        'user' => ['class' => CredentialTestUser::class, 'identityClass' => CredentialTestIdentity::class, 'enableSession' => false],
        'request' => [
            'scriptUrl' => '/index.php',
            'enableCsrfValidation' => false,
            'cookieValidationKey' => 'synthetic-csrf-test',
        ],
        'authManager' => ['class' => \yii\rbac\PhpManager::class],
    ],
]);
$app->errorHandler->unregister();
$controller = new CredentialTestController('user', new \yii\base\Module('forum', $app));
$app->db->createCommand('CREATE TABLE tz_systems_users (
    id INTEGER PRIMARY KEY, user_type INT, ssc_domain TEXT, account TEXT, password TEXT
)')->execute();
$fixture = ['ssc_domain' => 'https://synthetic.invalid', 'account' => 'fixture-user', 'password' => 'fixture-value'];
$app->db->createCommand()->insert('tz_systems_users', $fixture + ['id' => 23, 'user_type' => AdminModel::USER_TYPE_3D])->execute();
$app->db->createCommand()->insert('tz_systems_users', $fixture + ['id' => 24, 'user_type' => AdminModel::USER_TYPE_QX])->execute();
$app->db->createCommand()->insert('tz_systems_users', [
    'id' => 25,
    'user_type' => AdminModel::USER_TYPE_3D,
    'ssc_domain' => '',
    'account' => '',
    'password' => '',
])->execute();
$app->user->setIdentity(new CredentialTestIdentity(1, AdminModel::USER_TYPE_SUPER_ADMIN));
$token = $app->request->getCsrfToken();

$assertRejected = static function (int $status, array $params) use ($app, $controller): void {
    $app->request->setBodyParams($params);
    try {
        $controller->runAction('reveal-tz-credential');
    } catch (HttpException $exception) {
        if ($exception->statusCode === $status) {
            return;
        }
        throw $exception;
    }
    throw new RuntimeException('Expected credential request rejection ' . $status);
};

$params = ['id' => 23, 'field' => 'password'];
$assertRejected(400, $params);
$app->request->headers->set('X-CSRF-Token', 'invalid');
$assertRejected(400, $params);
$app->request->headers->set('X-CSRF-Token', $token);
$assertRejected(400, ['id' => 23, 'field' => 'not_allowed']);
$assertRejected(400, ['id' => 23, 'field' => ['password']]);
$assertRejected(404, ['id' => 99, 'field' => 'password']);
$_SERVER['REQUEST_METHOD'] = 'GET';
$assertRejected(405, $params);
$_SERVER['REQUEST_METHOD'] = 'POST';
unset($_SERVER['HTTPS']);
$assertRejected(403, $params);
$_SERVER['HTTPS'] = 'on';

foreach ([null, new CredentialTestIdentity(8, AdminModel::USER_TYPE_QX),
    new CredentialTestIdentity(1, AdminModel::USER_TYPE_SUPER_ADMIN, AdminModel::STATUS_DELETED)] as $identity) {
    $app->user->setIdentity($identity);
    $assertRejected(403, $params);
}

$app->user->setIdentity(new CredentialTestIdentity(8, AdminModel::USER_TYPE_3D_ADMIN));
$assertRejected(403, ['id' => 23, 'field' => 'password']);
$app->user->setIdentity(new CredentialTestIdentity(1, AdminModel::USER_TYPE_SUPER_ADMIN));
foreach ($fixture as $field => $expected) {
    $app->request->setBodyParams(['id' => 23, 'field' => $field]);
    $result = $controller->runAction('reveal-tz-credential');
    if ($result !== ['status' => 200, 'value' => $expected]) {
        throw new RuntimeException('Unexpected credential response');
    }
}
$app->request->setBodyParams(['id' => 23, 'fields' => ['account', 'password', 'ssc_domain']]);
$result = $controller->runAction('reveal-tz-credential');
if (($result['values'] ?? []) != $fixture) {
    throw new RuntimeException('Grouped credential response mismatch');
}
$app->request->setBodyParams(['id' => 25, 'fields' => ['account', 'password', 'ssc_domain']]);
$result = $controller->runAction('reveal-tz-credential');
if (($result['values'] ?? null) !== ['account' => '', 'password' => '', 'ssc_domain' => '']) {
    throw new RuntimeException('Empty credentials must be returned explicitly for the UI to label them as unconfigured');
}
$app->user->setIdentity(new CredentialTestIdentity(1, AdminModel::USER_TYPE_SUPER_ADMIN));
$app->request->setBodyParams(['id' => 24, 'field' => 'account']);
if ($controller->runAction('reveal-tz-credential')['value'] !== $fixture['account']
    || $app->response->headers->get('Cache-Control') !== 'no-store, private'
    || $app->request->enableCsrfValidation) {
    throw new RuntimeException('Credential cache, scope or global CSRF policy mismatch');
}

echo "Admin credential reveal regression passed.\n";
