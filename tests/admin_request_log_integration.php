<?php

// Exercise the request logger and list view against an in-memory database only.
define('YII_ENV_TEST', true);
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/vendor/yiisoft/yii2/Yii.php';
require dirname(__DIR__) . '/common/config/bootstrap.php';

class SyntheticLogIdentity implements \yii\web\IdentityInterface, \ArrayAccess
{
    public static function findIdentity($id) { return null; }
    public static function findIdentityByAccessToken($token, $type = null) { return null; }
    public function getId() { return 42; }
    public function getAuthKey() { return ''; }
    public function validateAuthKey($authKey) { return false; }
    public function offsetExists($offset) { return in_array($offset, ['id', 'email'], true); }
    public function offsetGet($offset) { return $offset === 'id' ? 42 : 'test@example.invalid'; }
    public function offsetSet($offset, $value) { throw new \LogicException('read only'); }
    public function offsetUnset($offset) { throw new \LogicException('read only'); }
}

class SyntheticMonitorController extends \backend\modules\forum\controllers\NumberMonitorController
{
    public function init() {}
}

$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/forum/number-monitor/index.html?lottery_type=8';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'Synthetic integration test';

$app = new \yii\web\Application([
    'id' => 'admin-log-test',
    'basePath' => dirname(__DIR__) . '/backend',
    'vendorPath' => dirname(__DIR__) . '/vendor',
    'runtimePath' => sys_get_temp_dir(),
    'components' => [
        'db' => ['class' => \yii\db\Connection::class, 'dsn' => 'sqlite::memory:', 'tablePrefix' => 'lt_'],
        'cache' => ['class' => \yii\caching\ArrayCache::class],
        'assetManager' => ['basePath' => sys_get_temp_dir(), 'baseUrl' => '/assets'],
        'user' => ['identityClass' => SyntheticLogIdentity::class, 'enableSession' => false],
        'request' => ['scriptUrl' => '/index.php', 'hostInfo' => 'http://localhost', 'cookieValidationKey' => 'test-key'],
        'urlManager' => ['enablePrettyUrl' => true, 'showScriptName' => false],
    ],
]);
$app->errorHandler->unregister();
$app->i18n->translations['rbac-admin'] = [
    'class' => \yii\i18n\PhpMessageSource::class,
    'sourceLanguage' => 'en-US',
];
$app->setModule('admin', [
    'class' => \izyue\admin\Module::class,
    'controllerMap' => ['log' => ['class' => \backend\controllers\AdminLogController::class]],
]);
$resolved = $app->createController('admin/log/index');
if (!$resolved || !($resolved[0] instanceof \backend\controllers\AdminLogController)) {
    throw new \RuntimeException('Admin log route did not resolve to the project controller');
}
$app->db->createCommand('CREATE TABLE lt_admin_log (
    id INTEGER PRIMARY KEY AUTOINCREMENT, route VARCHAR(255) NOT NULL,
    url VARCHAR(255) NOT NULL, user_agent VARCHAR(255) NOT NULL,
    gets TEXT, posts TEXT NOT NULL, admin_id INTEGER NOT NULL,
    admin_email VARCHAR(255) NOT NULL, ip VARCHAR(255) NOT NULL,
    created_at INTEGER NOT NULL, updated_at INTEGER NOT NULL
)')->execute();
$app->user->setIdentity(new SyntheticLogIdentity());
$module = new \yii\base\Module('forum', $app);
$controller = new SyntheticMonitorController('number-monitor', $module);
$controller->_user_id = 42;

foreach (['index', 'index', 'data', 'data', 'scheme'] as $actionId) {
    $action = new \yii\base\Action($actionId, $controller);
    $controller->afterAction($action, []);
}
$routes = $app->db->createCommand('SELECT route, COUNT(*) AS total FROM lt_admin_log GROUP BY route')->queryAll();
$counts = array_map('intval', array_column($routes, 'total', 'route'));
if ($counts !== [
    'forum/number-monitor/data' => 1,
    'forum/number-monitor/index' => 2,
    'forum/number-monitor/scheme' => 1,
]) {
    throw new \RuntimeException('Monitor logging or sampling failed: ' . json_encode($counts));
}

$record = (object)[
    'id' => 1,
    'route' => 'forum/number-monitor/index',
    'url' => 'http://example.invalid/' . str_repeat('long-segment/', 30),
    'admin' => (object)['username' => 'synthetic'],
    'admin_email' => 'test@example.invalid',
    'gets' => '{"lottery_type":8}',
    'posts' => '{}',
    'created_at' => time(),
    'ip' => '127.0.0.1',
];
$app->controller = $resolved[0];
$html = $app->view->renderFile(
    dirname(__DIR__) . '/backend/views/admin-log/index.php',
    [
        'dataProvider' => new \yii\data\ArrayDataProvider([
            'allModels' => [$record],
            'key' => static function ($model) { return $model->id; },
            'sort' => false,
        ]),
        'searchModel' => new \izyue\admin\models\searchs\Log(),
    ]
);
if (strpos($html, 'admin-log-url') === false
    || strpos($html, 'admin-log-params-modal') === false
    || strpos($html, '/admin/log/params') === false
    || strpos($html, 'data-content=') !== false
    || substr_count($html, 'js-admin-log-params') < 2) {
    throw new \RuntimeException('Admin log list did not render compact parameter controls');
}

echo "admin_request_log_integration: OK\n";
