<?php

define('YII_ENV_TEST', true);
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/vendor/yiisoft/yii2/Yii.php';
require dirname(__DIR__) . '/common/config/bootstrap.php';

$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['REQUEST_URI'] = '/site/login?ignored=query-secret';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'Synthetic login audit test';

$app = new \yii\web\Application([
    'id' => 'admin-login-audit-test',
    'basePath' => dirname(__DIR__) . '/backend',
    'vendorPath' => dirname(__DIR__) . '/vendor',
    'runtimePath' => sys_get_temp_dir(),
    'components' => [
        'db' => [
            'class' => \yii\db\Connection::class,
            'dsn' => 'sqlite::memory:',
            'tablePrefix' => 'lt_',
        ],
        'cache' => ['class' => \yii\caching\ArrayCache::class],
        'assetManager' => [
            'basePath' => sys_get_temp_dir(),
            'baseUrl' => '/assets',
        ],
        'user' => [
            'identityClass' => \common\models\AdminModel::class,
            'enableSession' => false,
        ],
        'request' => [
            'scriptUrl' => '/index.php',
            'hostInfo' => 'http://localhost',
            'cookieValidationKey' => 'test-key',
        ],
    ],
]);
$app->errorHandler->unregister();
$app->i18n->translations['rbac-admin'] = [
    'class' => \yii\i18n\PhpMessageSource::class,
    'sourceLanguage' => 'en-US',
];
$app->db->createCommand('CREATE TABLE lt_admin_log (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    route VARCHAR(255) NOT NULL,
    url VARCHAR(255) NOT NULL,
    user_agent VARCHAR(255) NOT NULL,
    gets TEXT,
    posts TEXT NOT NULL,
    admin_id INTEGER NOT NULL,
    admin_email VARCHAR(255) NOT NULL,
    ip VARCHAR(255) NOT NULL,
    created_at INTEGER NOT NULL,
    updated_at INTEGER NOT NULL
)')->execute();
$app->db->createCommand('CREATE TABLE lt_admin (
    id INTEGER PRIMARY KEY,
    username VARCHAR(255) NOT NULL,
    email VARCHAR(255) NOT NULL
)')->execute();

if (!\backend\service\AdminAccessLogService::recordLogin('failure', 0, 'unknown-client')) {
    throw new \RuntimeException('Unknown account login failure did not log');
}
if (!\backend\service\AdminAccessLogService::recordLogin('success', 42, 'known-client', 'test@example.invalid')) {
    throw new \RuntimeException('Successful login did not log');
}
if (!\backend\service\AdminAccessLogService::recordLogout(42, 'known-client', 'test@example.invalid')) {
    throw new \RuntimeException('Logout did not log');
}

$rows = $app->db->createCommand('SELECT route, url, posts, admin_id FROM lt_admin_log ORDER BY id')->queryAll();
if (count($rows) !== 3 || $rows[0]['route'] !== 'site/login' || (int)$rows[0]['admin_id'] !== 0) {
    throw new \RuntimeException('Login event rows are incomplete');
}
$failedEvent = json_decode($rows[0]['posts'], true);
$successfulEvent = json_decode($rows[1]['posts'], true);
$logoutEvent = json_decode($rows[2]['posts'], true);
if ($failedEvent !== ['username' => 'unknown-client', 'result' => 'failure']
    || $successfulEvent !== ['username' => 'known-client', 'result' => 'success']
    || $logoutEvent !== ['username' => 'known-client', 'result' => 'logout']) {
    throw new \RuntimeException('Login event fields are not safely scoped');
}
if (strpos($rows[0]['url'], 'query-secret') !== false || strpos($rows[0]['posts'], 'password') !== false) {
    throw new \RuntimeException('Login audit stored a query string or password field');
}

$app->db->createCommand()->insert('lt_admin', [
    'id' => 42,
    'username' => 'known-client',
    'email' => 'test@example.invalid',
])->execute();
$failedLoginSearch = new \backend\models\searchs\AdminLogSearch();
$failedLoginProvider = $failedLoginSearch->search([
    'AdminLogSearch' => ['admin' => 'unknown-client'],
]);
$failedLoginRows = $failedLoginProvider->getModels();
if (count($failedLoginRows) !== 1 || $failedLoginRows[0]->route !== 'site/login') {
    throw new \RuntimeException('Failed login username search did not find the audit record');
}
$knownAccountSearch = new \backend\models\searchs\AdminLogSearch();
$knownAccountProvider = $knownAccountSearch->search([
    'AdminLogSearch' => ['admin' => 'known-client'],
]);
if (count($knownAccountProvider->getModels()) !== 2) {
    throw new \RuntimeException('Known account login/logout search did not find both records');
}

$controller = file_get_contents(dirname(__DIR__) . '/backend/controllers/SiteController.php');
$loginForm = file_get_contents(dirname(__DIR__) . '/backend/models/LoginForm.php');
$view = file_get_contents(dirname(__DIR__) . '/backend/views/admin-log/index.php');
$layout = file_get_contents(dirname(__DIR__) . '/backend/views/layouts/main.php');
if (substr_count($controller, 'AdminAccessLogService::recordLogin(') !== 2
    || strpos($controller, 'AdminAccessLogService::recordLogout') === false
    || strpos($loginForm, 'getLoginAuditIdentity') === false
    || strpos($view, "'label' => '行为'") === false
    || strpos($view, "'label' => '操作路由'") === false
    || strpos($layout, "'admin/log/index'") === false
    || strpos($layout, 'xl-menu-favorite-toggle') === false
    || strpos($layout, 'xl-common-menu-favorites-v1-') === false
    || strpos($layout, 'id="xl-custom-common-items"') === false) {
    throw new \RuntimeException('Login audit is not connected to the login flow and admin list');
}

$app->controller = new \yii\web\Controller('test', $app);
$loginRows = [];
foreach ($rows as $index => $row) {
    $loginRows[] = (object)[
        'id' => $index + 1,
        'route' => $row['route'],
        'url' => $row['url'],
        'user_agent' => 'Synthetic login audit test',
        'gets' => '{}',
        'posts' => $row['posts'],
        'admin_id' => $row['admin_id'],
        'admin_email' => '',
        'ip' => '127.0.0.1',
        'created_at' => time(),
        'updated_at' => time(),
        'admin' => null,
    ];
}
$html = $app->view->renderFile(
    dirname(__DIR__) . '/backend/views/admin-log/index.php',
    [
        'dataProvider' => new \yii\data\ArrayDataProvider([
            'allModels' => $loginRows,
            'key' => static function ($model) { return $model->id; },
            'sort' => false,
        ]),
        'searchModel' => new \izyue\admin\models\searchs\Log(),
    ]
);
if (strpos($html, '登录失败') === false
    || strpos($html, '登录成功') === false
    || strpos($html, '退出登录') === false
    || strpos($html, 'unknown-client') === false) {
    throw new \RuntimeException('Admin log list does not render login activity and account identity');
}

echo "admin_login_audit_regression: OK\n";
