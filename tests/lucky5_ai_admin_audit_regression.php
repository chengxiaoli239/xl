<?php

define('YII_ENV_TEST', true);
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/vendor/yiisoft/yii2/Yii.php';
require dirname(__DIR__) . '/common/config/bootstrap.php';

$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['REQUEST_URI'] = '/forum/user/save-ai-access';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'Synthetic AI audit test';

$app = new yii\web\Application([
    'id' => 'lucky5-ai-admin-audit-test',
    'basePath' => dirname(__DIR__) . '/backend',
    'runtimePath' => sys_get_temp_dir(),
    'components' => [
        'db' => ['class' => yii\db\Connection::class, 'dsn' => 'sqlite::memory:', 'tablePrefix' => 'lt_'],
        'request' => ['scriptUrl' => '/index.php', 'hostInfo' => 'http://localhost', 'cookieValidationKey' => 'test-key'],
        'user' => ['identityClass' => common\models\AdminModel::class, 'enableSession' => false],
        'assetManager' => ['basePath' => sys_get_temp_dir(), 'baseUrl' => '/test-assets', 'bundles' => false],
    ],
]);
$app->errorHandler->unregister();
$app->db->createCommand('CREATE TABLE lt_admin_log (
    id INTEGER PRIMARY KEY AUTOINCREMENT, route VARCHAR(255) NOT NULL, url VARCHAR(255) NOT NULL,
    user_agent VARCHAR(255) NOT NULL, gets TEXT, posts TEXT NOT NULL, admin_id INTEGER NOT NULL,
    admin_email VARCHAR(255) NOT NULL, ip VARCHAR(255) NOT NULL, created_at INTEGER NOT NULL, updated_at INTEGER NOT NULL
)')->execute();

if (!backend\service\AdminAccessLogService::recordLucky5AiAdminEvent(
    'user_entitlement_changed', 9001, ['enabled' => 1, 'billing_mode' => 1], 1, 'admin@example.invalid'
)) {
    throw new RuntimeException('超级管理员AI授权变更未记录');
}
if (backend\service\AdminAccessLogService::recordLucky5AiAdminEvent(
    'user_entitlement_changed', 9001, ['enabled' => 1], 2
)) {
    throw new RuntimeException('非超级管理员不应写入Lucky5 AI管理审计');
}

$row = $app->db->createCommand('SELECT route, posts, admin_id FROM lt_admin_log')->queryOne();
$event = json_decode($row['posts'], true);
if ($row['route'] !== 'forum/user/ai-access' || (int)$row['admin_id'] !== 1
    || $event !== [
        'event' => 'user_entitlement_changed',
        'target_uid' => 9001,
        'enabled' => 1,
        'billing_mode' => 1,
    ]) {
    throw new RuntimeException('AI授权审计字段超出安全白名单或缺少操作内容');
}

$_SERVER['HTTPS'] = 'on';
$_SERVER['LUCKY5_AI_ENCRYPTION_KEY'] = 'test-log-encryption-marker';
putenv('LUCKY5_AI_ENCRYPTION_KEY=test-log-encryption-marker');
$_POST['AiProvider'] = [
    'protocol' => 'responses', 'base_url' => 'https://api.openai.com',
    'model' => 'synthetic-model', 'api_key' => 'test-log-provider-marker',
];

require dirname(__DIR__) . '/console/migrations/m261207_120000_create_lucky5_ai_access.php';
(new m261207_120000_create_lucky5_ai_access())->safeUp();
$app->db->createCommand('CREATE TABLE lt_admin (id INTEGER PRIMARY KEY, status INTEGER, user_type INTEGER, email TEXT)')->execute();
$app->db->createCommand()->batchInsert('lt_admin', ['id', 'status', 'user_type', 'email'], [
    [1, 10, 0, 'admin@example.invalid'], [2, 10, 1, 'other@example.invalid'],
])->execute();
$app->setModule('forum', ['class' => backend\modules\forum\Module::class]);
$app->set('session', new class extends yii\web\Session {
    public function open()
    {
    }

    public function setFlash($key, $value = true, $removeAfterAccess = true)
    {
    }
});
$app->request->enableCsrfValidation = false;
$app->request->enableCsrfCookie = false;
$controller = new backend\modules\forum\controllers\UserController('user', $app->getModule('forum'));
$controller->layout = false;
$app->controller = $controller;
$admin = common\models\AdminModel::findIdentity(1);
$app->user->setIdentity($admin);
$accessFilter = new backend\components\AdminAccessControl();
$isFilterActive = new ReflectionMethod($accessFilter, 'isActive');
$accessFilter->attach($app);
foreach (['ai-access', 'save-ai-access', 'toggle-ai-access', 'ai-settings', 'save-ai-settings', 'save-ai-provider', 'ai-simulation', 'start-ai-simulation'] as $actionId) {
    $controller->action = $controller->createAction($actionId);
    if ($isFilterActive->invoke($accessFilter, $controller->action)) {
        throw new RuntimeException('超级管理员 AI 路由仍被旧菜单 RBAC 阻挡');
    }
    foreach ([common\models\AdminModel::findIdentity(2), null] as $identity) {
        $app->user->setIdentity($identity);
        try {
            $isFilterActive->invoke($accessFilter, $controller->action);
            throw new RuntimeException('普通管理员或访客可以绕过 AI 路由权限');
        } catch (yii\web\ForbiddenHttpException $e) {
            // Expected before action dispatch.
        }
    }
    $app->user->setIdentity($admin);
}
$controller->action = null;
$controller->_user_id = 1;
$app->request->setBodyParams($_POST);
try {
    $controller->actionSaveAiProvider();
    throw new RuntimeException('缺失 CSRF 未被拒绝');
} catch (yii\web\BadRequestHttpException $e) {
    // Expected.
}
$app->request->setBodyParams($_POST + [$app->request->csrfParam => $app->request->getCsrfToken()]);
$app->user->setIdentity(common\models\AdminModel::findIdentity(2));
try {
    $controller->actionSaveAiProvider();
    throw new RuntimeException('普通管理员可以保存模型配置');
} catch (yii\web\ForbiddenHttpException $e) {
    // Expected.
}
$app->user->setIdentity($admin);
$controller->actionSaveAiProvider();
$page = $controller->actionAiSettings();
if (!str_contains($page, 'Chat Completions') || !str_contains($page, '4,096') || str_contains($page, 'test-log-provider-marker')) {
    throw new RuntimeException('设置页面缺少协议或覆盖数，或泄漏了 Key');
}
$modalRequest = Yii::$app->request;
$_GET['modal'] = '1';
$modalRequest->setQueryParams(['modal' => '1']);
$modalPage = $controller->actionAiSettings();
if (!str_contains($modalPage, 'ai-settings-modal-body') || !str_contains($modalPage, '测试连接') || str_contains($modalPage, '<section class="wrapper site-min-height">')) {
    throw new RuntimeException('AI 设置未按弹窗模式渲染');
}
$modalRequest->setQueryParams([]);
$_GET = [];

$providerAudit = $app->db->createCommand('SELECT posts FROM lt_admin_log ORDER BY id DESC LIMIT 1')->queryScalar();
if (json_decode($providerAudit, true) !== ['event' => 'provider_setting_changed', 'target_uid' => 0, 'api_key_changed' => true]) {
    throw new RuntimeException('保存模型配置未生成脱敏审计');
}
$action = $controller->createAction('save-ai-provider');
(new backend\components\AdminAccessControl())->afterAction($action, null);
if ((int)$app->db->createCommand('SELECT COUNT(*) FROM lt_admin_log')->queryScalar() !== 2) {
    throw new RuntimeException('模型配置不得重复记录原始请求');
}

$app->db->createCommand()->insert('lt_admin', [
    'id' => 3, 'status' => 10, 'user_type' => 1, 'email' => 'customer@example.invalid',
])->execute();
$csrf = [$app->request->csrfParam => $app->request->getCsrfToken()];
foreach ([
    [$admin, ['enabled' => '1'], yii\web\BadRequestHttpException::class],
    [$admin, ['enabled' => 'flip'] + $csrf, yii\web\BadRequestHttpException::class],
    [common\models\AdminModel::findIdentity(2), ['enabled' => '1'] + $csrf, yii\web\ForbiddenHttpException::class],
] as [$identity, $body, $expectedError]) {
    $app->user->setIdentity($identity);
    $app->request->setBodyParams($body);
    try {
        $controller->actionToggleAiAccess(3);
        throw new RuntimeException('无效请求修改了客户授权');
    } catch (yii\web\HttpException $error) {
        if (!$error instanceof $expectedError) {
            throw $error;
        }
    }
}
if (backend\models\Lucky5AiAccess::findOne(3)) {
    throw new RuntimeException('无效请求新增了客户授权');
}
$app->user->setIdentity($admin);
$app->request->headers->set('X-Requested-With', 'XMLHttpRequest');
$app->request->setBodyParams(['test_saved' => '1'] + $csrf);
$probe = $controller->actionSaveAiProvider();
if ($probe['status'] !== 422 || !str_contains($probe['msg'], '总开关') || !$app->db->createCommand('SELECT api_key_ciphertext IS NOT NULL FROM lt_lucky5_ai_settings WHERE id=1')->queryScalar()) {
    throw new RuntimeException('测试连接必须遵守总开关且不得覆盖已保存的模型配置');
}
foreach (['1', '0', '0', '1'] as $i => $enabled) {
    $app->request->setBodyParams(['enabled' => $enabled] + $csrf);
    $result = $controller->actionToggleAiAccess(3);
    $access = backend\models\Lucky5AiAccess::findOne(3);
    $billingMode = $i === 0 ? 0 : 1;
    $note = $i === 0 ? '' : '保留已有备注';
    if ($result['status'] !== 200 || $result['data'] !== ['id' => 3, 'enabled' => $enabled === '1']
        || (int)$access->enabled !== (int)$enabled || (int)$access->billing_mode !== $billingMode || $access->note !== $note) {
        throw new RuntimeException('一键授权状态不一致或改动了已有收费设置');
    }
    if ($i === 0) {
        $access->updateAttributes(['billing_mode' => 1, 'note' => '保留已有备注']);
    }
}
$toggleAudit = $app->db->createCommand('SELECT posts FROM lt_admin_log ORDER BY id DESC LIMIT 1')->queryScalar();
if (json_decode($toggleAudit, true) !== [
    'event' => 'user_entitlement_changed', 'target_uid' => 3, 'enabled' => 1, 'billing_mode' => 1,
] || backend\models\Lucky5AiAccess::findOne(2)) {
    throw new RuntimeException('一键授权的审计或影响范围有误');
}
foreach (['1', '0'] as $enabled) {
    $app->request->setBodyParams(['enabled' => $enabled] + $csrf);
    $result = $controller->actionSaveAiSettings();
    if ($result['status'] !== 200 || backend\service\clients\Lucky5AiAccessService::isGloballyEnabled() !== ($enabled === '1')) {
        throw new RuntimeException('弹窗总开关未正确保存');
    }
}

foreach (['backend', 'console'] as $surface) {
    $config = file_get_contents(dirname(__DIR__) . "/$surface/config/main.php");
    // Read the literal log variable list without loading local deployment settings.
    if (!preg_match("/'logVars'\s*=>\s*\[([^\]]*)\]/", $config, $logVars)) {
        throw new RuntimeException("$surface 缺少日志字段配置");
    }
    preg_match_all("/'([^']+)'/", $logVars[1], $fields);
    $target = new class extends yii\log\FileTarget {
        public function context(): string
        {
            return $this->getContextMessage();
        }
    };
    $target->logVars = $fields[1];
    $context = $target->context();
    if (str_contains($context, 'test-log-encryption-marker') || ($surface === 'backend' && str_contains($context, 'test-log-provider-marker'))) {
        throw new RuntimeException("$surface 错误日志包含密钥");
    }
}

echo "Lucky5 AI admin audit regression: ok\n";
