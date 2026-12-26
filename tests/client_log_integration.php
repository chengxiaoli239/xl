<?php
// CLI only. A private temporary runtime and an in-memory account database, never application config.
if (PHP_SAPI !== 'cli') {
    exit;
}
define('YII_ENV_TEST', true);
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
$root = getcwd();
require $root . '/vendor/autoload.php';
require $root . '/vendor/yiisoft/yii2/Yii.php';
require $root . '/common/config/bootstrap.php';

class TestClientLogViewer extends \backend\modules\forum\controllers\ClientLogController
{
    public function init() {}
    public function getViewPath() { return Yii::getAlias('@backend/modules/forum/views/client-log'); }
}
function checkLog($ok, $label) {
    if (!$ok) {
        throw new RuntimeException($label);
    }
}
$dir = sys_get_temp_dir() . '/xl-log-' . bin2hex(random_bytes(10));
mkdir($dir, 0700);
$file = $dir . '/client-diagnostics/events.sqlite';
register_shutdown_function(static function () use ($dir, $file) {
    if (is_file($file)) {
        unlink($file);
    }
    if (is_dir(dirname($file))) {
        rmdir(dirname($file));
    }
    rmdir($dir);
});
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['REQUEST_URI'] = '/api/tz-system-users/push-err-log';
$_SERVER['CONTENT_TYPE'] = 'application/json';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$app = new \yii\web\Application([
    'id' => 'client-log-test', 'basePath' => $root . '/backend', 'runtimePath' => $dir,
    'vendorPath' => $root . '/vendor', 'modules' => ['api' => ['class' => \backend\modules\api\Module::class]],
    'components' => [
        'db' => ['class'=>\yii\db\Connection::class, 'dsn'=>'sqlite::memory:', 'tablePrefix'=>'lt_'],
        'user' => ['identityClass'=>\common\models\AdminModel::class, 'enableSession'=>false],
        'request' => ['scriptUrl'=>'/index.php', 'hostInfo'=>'http://localhost', 'cookieValidationKey'=>'fixture',
            'parsers'=>['application/json'=>\yii\web\JsonParser::class]],
        'urlManager' => ['enablePrettyUrl'=>true, 'showScriptName'=>false],
    ],
]);
$app->errorHandler->unregister();
$app->db->createCommand('CREATE TABLE lt_admin (id INTEGER PRIMARY KEY, status INTEGER, user_type INTEGER)')->execute();
$app->db->createCommand('INSERT INTO lt_admin VALUES (1,10,0),(42,10,1),(43,0,1)')->execute();
$app->db->createCommand('CREATE TABLE lt_tz_systems_users (id INTEGER PRIMARY KEY, uid INTEGER, status INTEGER,
    username TEXT, account TEXT, sys_name TEXT, access_token TEXT COLLATE NOCASE, is_local_bet INTEGER,
    is_auto_login INTEGER, is_auto_bet INTEGER)')->execute();
$token = 'test-' . bin2hex(random_bytes(16));
foreach ([42,43] as $uid) {
    $app->db->createCommand()->insert('lt_tz_systems_users', ['id'=>$uid+10,'uid'=>$uid,'status'=>1,
        'username'=>'synthetic-owner','account'=>'synthetic-member','access_token'=>$uid === 42 ? $token : $token.'x'])->execute();
}
$send = static function ($body, $status) use ($app) {
    $app->request->setRawBody(is_string($body) ? $body : json_encode($body));
    $app->request->setBodyParams(null);
    $response = $app->handleRequest($app->request);
    checkLog($response->statusCode === $status && $response->data['status'] === $status, 'Expected status ' . $status . ', got ' . $response->statusCode);
    return $response->data;
};
$send('{', 400);
$send(str_repeat('a', 65537), 413);
$send(['from'=>'hk_server'], 401);
$send(['access_token'=>$token.'x'], 401);
$bad = $send(['access_token'=>strtoupper($token)], 401);
checkLog(!isset($bad['data']) && !is_file($file), 'rejected requests must not be stored or echoed');
$auth = ['access_token'=>$token];
$send($auth + ['level'=>'invalid', 'err_log'=>'test'], 422);
$send($auth + ['qihao'=>'同步进度', 'err_log'=>[], 'lottery_type'=>8], 200);
$result = $send($auth + ['uid'=>99, 'level'=>'info', 'version'=>'2.0', 'qihao'=>'连接检查 <script>alert(1)</script>',
    'err_log'=>['detail'=>'客户端联调成功', 'nested'=>['password'=>'not-for-display'], 'misc'=>[$token, 'Cookie: not-for-display', 'synthetic-member']]], 200);
checkLog($result['data']['id'] === 2, 'receipt');
$db = new PDO('sqlite:' . $file);
$row = $db->query('SELECT * FROM events WHERE id=2')->fetch(PDO::FETCH_ASSOC);
checkLog((int)$row['uid'] === 42 && (int)$row['account_id'] === 52, 'server ownership');
foreach ([$token,'not-for-display','synthetic-member'] as $private) {
    checkLog(strpos(implode(' ', $row), $private) === false, 'redaction');
}
checkLog((fileperms($file) & 0777) === 0600, 'private storage');
for ($i=0; $i<58; ++$i) {
    $send($auth + ['err_log'=>str_repeat('测', 1800)], 200);
}
$send($auth + ['message'=>'rate limit'], 429);
checkLog(strlen($db->query('SELECT message FROM events WHERE id=3')->fetchColumn()) <= 4096, 'size');
$_SERVER['REQUEST_METHOD'] = 'GET';
$send([], 405);
$module = new \yii\base\Module('forum', $app);
$controller = new TestClientLogViewer('client-log', $module, ['layout'=>false]);
$app->controller = $controller;
$app->user->setIdentity(\common\models\AdminModel::findOne(42));
try {
    $controller->actionIndex();
    throw new RuntimeException('ordinary member read logs');
} catch (\yii\web\ForbiddenHttpException $expected) {}
$app->user->setIdentity(\common\models\AdminModel::findOne(1));
$render = static function ($params) use ($app, $controller) {
    $app->request->setQueryParams($params);
    return $controller->actionIndex();
};
checkLog(strpos($render([]), '更早的日志') !== false, 'pagination');
checkLog(strpos($render(['before'=>'31']), '更早的日志') === false, 'cursor');
checkLog(strpos($render(['uid'=>'99']), '暂无匹配') !== false, 'owner filter');
$html = $render(['uid'=>'42', 'level'=>'info', 'date'=>gmdate('Y-m-d',time()+28800), 'q'=>'联调']);
checkLog(strpos($html, '客户端联调成功') !== false && strpos($html, '&lt;script&gt;') !== false
    && strpos($html, '<script>') === false && substr_count($html,'<article>') === 1, 'filtered and encoded');
if (in_array('--preview', $argv, true)) {
    echo '<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><style>',
        file_get_contents($root . '/backend/web/statics/css/bootstrap.min.css'), '</style>', $html;
}
$db->exec('UPDATE events SET created_at=0 WHERE id=2');
checkLog(strpos($render(['level'=>'info']), '暂无匹配') !== false, 'expiry before purge');
$db->exec("UPDATE sqlite_sequence SET seq=10000 WHERE name='events'");
$_SERVER['REQUEST_METHOD'] = 'POST';
$send($auth + ['message'=>'new log'], 200);
checkLog((int)$db->query('SELECT MIN(id) FROM events')->fetchColumn() === 3, 'purge on write');
$db->exec('BEGIN IMMEDIATE');
$send($auth + ['message'=>'busy'], 503);
$db->exec('ROLLBACK');
if (!in_array('--preview', $argv, true)) {
    echo "client_log_integration: OK\n";
}
