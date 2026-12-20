<?php

define('YII_ENV_TEST', true);
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
putenv('LUCKY5_AI_ENCRYPTION_KEY=synthetic-lucky5-ai-key');
putenv('LUCKY5_AI_ALLOWED_API_HOSTS=proxy.example.com');

require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/vendor/yiisoft/yii2/Yii.php';
require dirname(__DIR__) . '/common/config/bootstrap.php';

use backend\service\clients\Lucky5AiPredictionService;
use backend\service\clients\Lucky5AiSimulationService;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;

function assertLucky5AiPrediction(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$app = new yii\console\Application([
    'id' => 'lucky5-ai-prediction-test',
    'basePath' => dirname(__DIR__) . '/console',
    'runtimePath' => sys_get_temp_dir(),
    'components' => [
        'db' => ['class' => yii\db\Connection::class, 'dsn' => 'sqlite::memory:', 'tablePrefix' => 'lt_'],
        'security' => ['class' => yii\base\Security::class],
    ],
]);

require dirname(__DIR__) . '/console/migrations/m261207_120000_create_lucky5_ai_access.php';
$migration = new m261207_120000_create_lucky5_ai_access();
assertLucky5AiPrediction($migration->safeUp() !== false, 'AI settings migration should apply cleanly');

require dirname(__DIR__) . '/console/migrations/m261216_180000_create_lucky5_ai_simulation.php';
$simulationMigration = new m261216_180000_create_lucky5_ai_simulation();
assertLucky5AiPrediction($simulationMigration->safeUp() !== false, 'AI simulation migration should apply cleanly');
assertLucky5AiPrediction(Lucky5AiSimulationService::tick() === 'migration_required', 'partially migrated experiment must stay disabled');
$app->db->createCommand()->insert('lt_lucky5_ai_simulation_period', ['run_started_at' => 1, 'qihao' => '20261216001'])->execute();

require dirname(__DIR__) . '/console/migrations/m261216_180001_add_predicted_at_to_lucky5_ai_simulation.php';
$timestampMigration = new m261216_180001_add_predicted_at_to_lucky5_ai_simulation();
assertLucky5AiPrediction($timestampMigration->safeUp() !== false, 'prediction timestamp migration should upgrade an existing table');
assertLucky5AiPrediction($timestampMigration->safeUp() !== false, 'prediction timestamp migration should be idempotent');
assertLucky5AiPrediction((int)$app->db->createCommand('SELECT COUNT(*) FROM lt_lucky5_ai_simulation_period')->queryScalar() === 1, 'upgrade must preserve earlier period rows');

$saved = Lucky5AiPredictionService::saveSettings([
    'protocol' => 'responses',
    'base_url' => 'https://proxy.example.com/v1',
    'model' => 'gpt-6.3-astra',
    'api_key' => 'synthetic-key',
    'timeout_seconds' => 5,
    'coverage_size' => 9,
    'simulation_enabled' => 1,
], 1);
assertLucky5AiPrediction(($saved['status'] ?? 0) === 200, 'allowed proxy configuration should save');
assertLucky5AiPrediction(($saved['data']['api_key_configured'] ?? false) === true, 'API key should be encrypted and marked configured');
assertLucky5AiPrediction(!str_contains(json_encode($saved, JSON_UNESCAPED_UNICODE), 'synthetic-key'), 'saved settings must not expose the API key');

$history = [];
for ($i = 0; $i < 60; $i++) {
    $history[] = ['qihao' => '20261208' . str_pad((string)(288 - $i), 3, '0', STR_PAD_LEFT), 'code' => '1234'];
}
$modelPayload = json_encode([
    'positions' => [
        ['0','1','2','3','4','5','6','7','8'],
        ['0','1','2','3','4','5','6','7','8'],
        ['0','1','2','3','4','5','6','7','8'],
        ['0','1','2','3','4','5','6','7','8'],
    ],
], JSON_THROW_ON_ERROR);
$responseBody = json_encode([
    'output' => [['content' => [['type' => 'output_text', 'text' => $modelPayload]]]],
], JSON_THROW_ON_ERROR);
$mock = new MockHandler([new Response(200, [], $responseBody), new Response(500)]);
$client = new Client(['handler' => HandlerStack::create($mock)]);
$closed = Lucky5AiPredictionService::predictFromHistory($history, 9, $client);
assertLucky5AiPrediction($closed['source'] === 'statistical_fallback' && count($mock) === 2,
    'saving provider settings must preserve the closed global switch and skip HTTP');
$app->db->createCommand()->update('lt_lucky5_ai_settings', ['enabled' => 1], ['id' => 1])->execute();
$probeMock = new MockHandler([new Response(200, [], $responseBody), new Response(401, [], 'secret-error'), new Response(200, [], '{}')]);
$probeClient = new Client(['handler' => HandlerStack::create($probeMock)]);
$beforeProbe = Lucky5AiPredictionService::getSettings()->attributes;
assertLucky5AiPrediction(Lucky5AiPredictionService::testConnection($probeClient)['status'] === 200, 'saved provider should accept a synthetic test');
$probe = $probeMock->getLastRequest();
assertLucky5AiPrediction((string)$probe->getUri() === 'https://proxy.example.com/v1/responses' && !str_contains((string)$probe->getBody(), '20261208'), 'probe must only send a synthetic request');
$denied = Lucky5AiPredictionService::testConnection($probeClient);
assertLucky5AiPrediction($denied['status'] !== 200 && str_contains($denied['msg'], '401') && !str_contains($denied['msg'], 'secret-error'), 'show status, not provider response');
assertLucky5AiPrediction(Lucky5AiPredictionService::testConnection($probeClient)['status'] !== 200, 'invalid output is not a passing test');
assertLucky5AiPrediction(Lucky5AiPredictionService::getSettings()->attributes === $beforeProbe, 'probe must not save');
$predicted = Lucky5AiPredictionService::predictFromHistory($history, 9, $client);
assertLucky5AiPrediction($predicted['source'] === 'model' && $predicted['coverage'] === 9, 'Responses API mock should produce a 9-digit-per-position candidate set');
assertLucky5AiPrediction(count($predicted['positions'][0]) === 9, 'model positions should preserve the configured coverage');

$fallback = Lucky5AiPredictionService::predictFromHistory($history, 9, $client);
assertLucky5AiPrediction($fallback['source'] === 'statistical_fallback_after_error', 'non-200 provider response must fall back to statistics');
assertLucky5AiPrediction(count($fallback['baseline'][0]) === 9, 'fallback must preserve the configured coverage');

$invalid = Lucky5AiPredictionService::saveSettings([
    'protocol' => 'responses', 'base_url' => 'https://not-allowed.example/v1', 'model' => 'test',
], 1);
assertLucky5AiPrediction(($invalid['status'] ?? 0) === 422, 'unapproved proxy host must be rejected');
assertLucky5AiPrediction(str_contains($invalid['msg'], '白名单'), 'explain unapproved relay host');
$badPath = Lucky5AiPredictionService::saveSettings(['protocol'=>'responses', 'base_url'=>'https://proxy.example.com/v1/chat/completions'], 1);
assertLucky5AiPrediction(str_contains($badPath['msg'], '协议'), 'distinguish protocol mismatch');
assertLucky5AiPrediction(Lucky5AiPredictionService::getSettings()->attributes === $beforeProbe, 'failed validation must preserve saved settings');

$settings = Lucky5AiPredictionService::saveSettings([
    'protocol' => 'chat_completions', 'base_url' => 'https://proxy.example.com/v1',
    'model' => 'gpt-6.3-astra', 'simulation_enabled' => 1, 'coverage_size' => 9,
], 1);
assertLucky5AiPrediction($settings['data']['provider_configured'] === true, 'same host should retain its saved key');
$chatBody = json_encode(['choices' => [['message' => ['content' => $modelPayload]]]], JSON_THROW_ON_ERROR);
$chatMock = new MockHandler([
    new Response(200, [], $chatBody),
    new ConnectException('synthetic timeout', new Request('POST', 'https://proxy.example.com')),
    new Response(200, [], 'invalid JSON'),
]);
$chatClient = new Client(['handler' => HandlerStack::create($chatMock)]);
assertLucky5AiPrediction(Lucky5AiPredictionService::predictFromHistory($history, 9, $chatClient)['source'] === 'model', 'compatible Chat Completions response must be accepted');
assertLucky5AiPrediction($chatMock->getLastRequest()->getUri()->getPath() === '/v1/chat/completions', 'Chat Completions must use its own endpoint');
foreach (['timeout', 'invalid JSON'] as $failure) {
    assertLucky5AiPrediction(Lucky5AiPredictionService::predictFromHistory($history, 9, $chatClient)['source'] === 'statistical_fallback_after_error', "$failure must fall back to statistics");
}

$app->db->createCommand('CREATE TABLE lt_admin (id INTEGER PRIMARY KEY, status INTEGER)')->execute();
$app->db->createCommand('CREATE TABLE lt_ssc_kj_data (lottery_type INTEGER, qihao TEXT, code_4n_str TEXT, code_str TEXT)')->execute();
$app->db->createCommand('CREATE TABLE lt_data_deal_status (lottery_type INTEGER, qihao TEXT, next_qihao TEXT)')->execute();
$app->db->createCommand()->insert('lt_admin', ['id' => 9001, 'status' => 10])->execute();
assertLucky5AiPrediction(!Lucky5AiSimulationService::start(9001), 'account entitlement is required');
$app->db->createCommand()->insert('lt_lucky5_ai_access', ['uid' => 9001, 'enabled' => 1])->execute();
$app->db->createCommand()->update('lt_lucky5_ai_settings', ['enabled' => 0], ['id' => 1])->execute();
assertLucky5AiPrediction(!Lucky5AiSimulationService::start(9001), 'global switch must remain authoritative');
$app->db->createCommand()->update('lt_lucky5_ai_settings', ['enabled' => 1], ['id' => 1])->execute();
assertLucky5AiPrediction(Lucky5AiSimulationService::start(9001) && !Lucky5AiSimulationService::start(9001), 'start must be limited to a single active run');
$run = Lucky5AiSimulationService::overview()['run'];
assertLucky5AiPrediction((int)$run['ends_at'] - (int)$run['started_at'] === 86400, 'trial must last 24 hours');

$midnight = (new DateTimeImmutable('2026-12-16 00:00:00', new DateTimeZone('Asia/Shanghai')))->getTimestamp();
$app->db->createCommand()->update('lt_lucky5_ai_simulation', ['started_at' => $midnight - 60, 'ends_at' => $midnight + 86340])->execute();
$addDraw = static function (string $qihao, string $code) use ($app): void {
    $app->db->createCommand()->insert('lt_ssc_kj_data', ['lottery_type' => 8, 'qihao' => $qihao, 'code_4n_str' => $code])->execute();
};
$addNext = static function (string $qihao, string $next) use ($app): void {
    $app->db->createCommand()->insert('lt_data_deal_status', ['lottery_type' => 8, 'qihao' => $qihao, 'next_qihao' => $next])->execute();
};
$addDraw('20261215288', '0123');
$addNext('20261215288', '20261216001');
$now = $midnight - 1;
$clock = static function () use (&$now): int { return $now; };
$simulationMock = new MockHandler([new Response(200, [], $chatBody), static function () use ($addDraw, $chatBody) {
    $addDraw('20261216002', '5678');
    return new Response(200, [], $chatBody);
}]);
$simulationClient = new Client(['handler' => HandlerStack::create($simulationMock)]);
assertLucky5AiPrediction(Lucky5AiSimulationService::tick($simulationClient, $clock) === 'outside_prediction_window', 'do not generate before the five-minute window');
$now = $midnight + 300;
assertLucky5AiPrediction(Lucky5AiSimulationService::tick($simulationClient, $clock) === 'outside_prediction_window', 'do not generate after the scheduled draw even if collection is late');
$now = $midnight + 5;
assertLucky5AiPrediction(Lucky5AiSimulationService::tick($simulationClient, $clock) === 'recorded', 'first period after midnight must be recorded');
assertLucky5AiPrediction(Lucky5AiSimulationService::tick($simulationClient, $clock) === 'already_processed' && count($simulationMock) === 1, 'duplicate tick must not call the model again');
$addDraw('20261216001', '0123');
$addNext('20261216001', '20261216002');
$now = $midnight + 310;
assertLucky5AiPrediction(Lucky5AiSimulationService::tick($simulationClient, $clock) === 'skipped', 'drop a result if the draw arrives during the request');
$overview = Lucky5AiSimulationService::overview();
assertLucky5AiPrediction($overview['periods'][0]['positions'] === null, 'late candidate must not be stored');
assertLucky5AiPrediction((int)$overview['comparisons'][0]['hits'] === 1 && (int)$overview['comparisons'][0]['baseline_hits'] === 1, 'settlement must compare model and baseline on the same draw');
$addNext('20261216002', '20261216003');
$now = $midnight + 610;
$simulationMock->append(new Response(200, [], $chatBody));
assertLucky5AiPrediction(Lucky5AiSimulationService::tick($simulationClient, $clock) === 'recorded', 'record a candidate before expiration');
$addDraw('20261216003', '9999');
$now = $midnight + 86340;
assertLucky5AiPrediction(Lucky5AiSimulationService::tick($simulationClient, $clock) === 'inactive', 'expired run must stop making predictions');
$comparison = Lucky5AiSimulationService::overview()['comparisons'][0];
assertLucky5AiPrediction((int)$comparison['sample_count'] === 2 && (int)$comparison['hits'] === 1, 'expiration must still settle earlier candidates including misses');

putenv('LUCKY5_AI_ALLOWED_API_HOSTS=proxy.example.com,relay.example.com');
$changed = Lucky5AiPredictionService::saveSettings([
    'protocol' => 'chat_completions', 'base_url' => 'https://relay.example.com/v1', 'model' => 'gpt-6.3-astra',
], 1);
assertLucky5AiPrediction($changed['data']['api_key_configured'] === false, 'a new origin must clear the old credential');
$app->db->createCommand()->update('lt_lucky5_ai_settings', ['simulation_enabled' => 1], ['id' => 1])->execute();
$app->db->createCommand()->update('lt_lucky5_ai_simulation', ['ends_at' => time() - 1])->execute();
assertLucky5AiPrediction(!Lucky5AiSimulationService::start(9001), 'an unconfigured provider must not start the trial clock');

echo "Lucky5 AI prediction regression: ok\n";
