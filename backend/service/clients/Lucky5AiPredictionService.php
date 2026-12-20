<?php

namespace backend\service\clients;

use backend\models\Lucky5AiSettings;
use backend\models\SscKjData;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use Yii;

/**
 * Isolated prediction adapter for the Lucky5 simulation experiment.
 * It never participates in real betting and always has a deterministic fallback.
 */
class Lucky5AiPredictionService
{
    public const DEFAULT_COVERAGE = 8;

    public static function getSettings(): Lucky5AiSettings
    {
        $settings = Lucky5AiSettings::findOne(1);
        if ($settings === null) {
            $settings = new Lucky5AiSettings();
            $settings->id = 1;
            $settings->enabled = 0;
            $settings->simulation_enabled = 0;
            $settings->provider = 'openai_compatible';
            $settings->protocol = 'responses';
            $settings->base_url = 'https://api.openai.com';
            $settings->model = 'gpt-6.3-astra';
            $settings->timeout_seconds = 20;
            $settings->coverage_size = self::DEFAULT_COVERAGE;
        }
        return $settings;
    }

    public static function providerConfigured(?Lucky5AiSettings $settings = null): bool
    {
        $settings = $settings ?? self::getSettings();
        return trim((string)$settings->model) !== ''
            && self::endpoint((string)$settings->base_url, (string)$settings->protocol) !== null
            && self::readApiKey($settings) !== '';
    }

    public static function saveSettings(array $input, int $updatedBy): array
    {
        foreach (['protocol', 'base_url', 'model', 'api_key', 'timeout_seconds', 'coverage_size', 'simulation_enabled'] as $field) {
            if (isset($input[$field]) && !is_scalar($input[$field])) {
                return ['status' => 422, 'msg' => '模型配置格式无效'];
            }
        }
        $settings = self::getSettings();
        $settings->simulation_enabled = !empty($input['simulation_enabled']) ? 1 : 0;
        $settings->provider = 'openai_compatible';
        $settings->protocol = $input['protocol'] ?? 'responses';
        $baseUrl = trim((string)($input['base_url'] ?? ''));
        if (strlen($baseUrl) > 255 || self::endpoint($baseUrl, $settings->protocol) === null) {
            $host = strtolower((string)parse_url($baseUrl, PHP_URL_HOST));
            if ($host !== '' && !self::hostAllowed($host)) {
                return ['status' => 422, 'msg' => '中转域名未加入服务器白名单，本次修改未保存。'];
            }
            return ['status' => 422, 'msg' => '请使用 HTTPS 域名或 /v1 地址，检查路径与接口协议是否一致。'];
        }
        $settings->base_url = rtrim($baseUrl, '/');
        $settings->model = trim((string)($input['model'] ?? ''));
        if ($settings->model !== '' && !preg_match('~^[a-z0-9_][a-z0-9_.:/-]{0,127}$~iD', $settings->model)) {
            return ['status' => 422, 'msg' => '请填写接口供应商提供的模型 ID'];
        }
        $settings->timeout_seconds = max(5, min(60, (int)($input['timeout_seconds'] ?? 20)));
        $settings->coverage_size = max(5, min(9, (int)($input['coverage_size'] ?? self::DEFAULT_COVERAGE)));
        $settings->updated_by = $updatedBy;
        $settings->updated_at = time();

        $apiKey = trim((string)($input['api_key'] ?? ''));
        $previousCiphertext = $settings->api_key_ciphertext;
        $previousUrl = (string)$settings->getOldAttribute('base_url');
        if ($previousUrl !== '' && strcasecmp((string)parse_url($previousUrl, PHP_URL_HOST), (string)parse_url($baseUrl, PHP_URL_HOST)) !== 0) {
            $settings->api_key_ciphertext = null;
        }
        if ($apiKey !== '') {
            if ($settings->model === '') {
                return ['status' => 422, 'msg' => '保存 API Key 时请填写供应商提供的模型 ID'];
            }
            if (strlen($apiKey) > 4096 || preg_match('/[\x00-\x20\x7f]/', $apiKey)) {
                return ['status' => 422, 'msg' => 'API Key 格式无效'];
            }
            $encryptionKey = self::encryptionKey();
            if ($encryptionKey === '') {
                return ['status' => 422, 'msg' => '请先配置 LUCKY5_AI_ENCRYPTION_KEY，再保存模型 Key'];
            }
            $settings->api_key_ciphertext = base64_encode(Yii::$app->security->encryptByKey($apiKey, $encryptionKey));
        }
        if ($settings->simulation_enabled && !self::providerConfigured($settings)) {
            return ['status' => 422, 'msg' => '开启持续模拟前请填写模型名称和 API Key。更换中转域名后须重新填写 Key。'];
        }
        if (!$settings->save()) {
            return ['status' => 500, 'msg' => 'AI配置保存失败'];
        }
        return ['status' => 200, 'msg' => 'AI配置已保存', 'data' => self::publicSettings($settings) + [
            'api_key_changed' => $settings->api_key_ciphertext !== $previousCiphertext,
        ]];
    }

    public static function publicSettings(?Lucky5AiSettings $settings = null): array
    {
        $settings = $settings ?: self::getSettings();
        return [
            'enabled' => (int)$settings->enabled === 1,
            'simulation_enabled' => (int)$settings->simulation_enabled === 1,
            'provider' => (string)$settings->provider,
            'protocol' => (string)$settings->protocol,
            'base_url' => (string)$settings->base_url,
            'model' => (string)$settings->model,
            'timeout_seconds' => (int)$settings->timeout_seconds,
            'coverage_size' => (int)$settings->coverage_size,
            'provider_configured' => self::providerConfigured($settings),
            'api_key_configured' => self::readApiKey($settings) !== '',
        ];
    }

    /** Test the saved provider only; no draw queries, fallback or simulation writes. */
    public static function testConnection(?ClientInterface $client = null): array
    {
        $settings = self::getSettings();
        if ((int)$settings->enabled !== 1) {
            return ['status' => 422, 'msg' => '请先开启并保存 AI 服务总开关。'];
        }
        if (!self::providerConfigured($settings)) {
            return ['status' => 422, 'msg' => '请先保存有效的中转地址、模型名称和 API Key。'];
        }
        $coverage = (int)$settings->coverage_size;
        $settings->timeout_seconds = min(15, (int)$settings->timeout_seconds);
        try {
            $sample = [['qihao' => 'sample', 'code' => '0123']];
            $result = self::callProvider($settings, self::buildBaseline($sample, $coverage), $sample, $coverage, $client ?: new Client());
            self::normalizePositions($result['positions'] ?? [], $coverage);
            return ['status' => 200, 'msg' => '连接成功，模型返回的模拟数据格式正确。'];
        } catch (\GuzzleHttp\Exception\GuzzleException $e) {
            return ['status' => 502, 'msg' => '中转服务连接失败或超时，请检查网络和 HTTPS 地址。'];
        } catch (\Throwable $e) {
            $status = (int)$e->getCode();
            if ($status >= 300 && $status <= 599) {
                $hint = match ($status) {
                    401, 403 => '请检查 API Key 和模型权限',
                    429 => '请检查额度或稍后重试',
                    400, 404, 422 => '请检查协议、路径和模型名称',
                    default => '请检查中转服务状态',
                };
                return ['status' => 502, 'msg' => "中转服务返回 HTTP {$status}，{$hint}。"];
            }
            return ['status' => 502, 'msg' => '模型未返回有效的四位候选数据，请检查协议和模型输出。'];
        }
    }

    public static function predictFromHistory(array $history, ?int $coverage = null, ?ClientInterface $client = null, ?Lucky5AiSettings $settings = null): array
    {
        $settings = $settings ?? self::getSettings();
        $coverage = max(5, min(9, $coverage ?: (int)$settings->coverage_size ?: self::DEFAULT_COVERAGE));
        $baseline = self::buildBaseline($history, $coverage);
        if ((int)$settings->enabled !== 1 || !self::providerConfigured($settings)) {
            return [
                'source' => 'statistical_fallback',
                'coverage' => $coverage,
                'positions' => $baseline,
                'baseline' => $baseline,
                'confidence' => null,
                'reason_summary' => '模型未启用或未配置，使用统计基线',
            ];
        }
        try {
            $result = self::callProvider($settings, $baseline, $history, $coverage, $client ?: new Client());
            $positions = self::normalizePositions($result['positions'] ?? [], $coverage);
            return [
                'source' => 'model',
                'coverage' => $coverage,
                'positions' => $positions,
                'baseline' => $baseline,
                'confidence' => null,
                'reason_summary' => '模型已生成实验候选号码',
            ];
        } catch (\Throwable $exception) {
            Yii::warning('Lucky5 AI prediction fallback', 'lucky5.ai');
            return [
                'source' => 'statistical_fallback_after_error',
                'coverage' => $coverage,
                'positions' => $baseline,
                'baseline' => $baseline,
                'confidence' => null,
                'reason_summary' => '模型请求失败，已回退统计基线',
            ];
        }
    }

    public static function recentHistory(int $limit = 300): array
    {
        $rows = SscKjData::find()->select(['qihao', 'code_4n_str', 'code_str'])
            ->where(['lottery_type' => 8])->orderBy(['qihao' => SORT_DESC])->limit(max(20, min(1000, $limit)))->asArray()->all();
        return array_values(array_filter(array_map(static function (array $row): array {
            return ['qihao' => (string)$row['qihao'], 'code' => self::drawCode($row)];
        }, $rows), static function (array $row): bool { return strlen($row['code']) === 4; }));
    }

    public static function drawCode(array $row): string
    {
        $code = preg_replace('/[,\s]+/', '', (string)(($row['code_4n_str'] ?? '') ?: ($row['code_str'] ?? '')));
        return preg_match('/^[0-9]{4,5}$/D', $code) ? substr($code, 0, 4) : '';
    }

    private static function buildBaseline(array $history, int $coverage): array
    {
        $scores = array_fill(0, 4, array_fill(0, 10, 0.0));
        foreach ($history as $index => $row) {
            $code = (string)($row['code'] ?? '');
            if (!preg_match('/^[0-9]{4}$/D', $code)) continue;
            $weight = 1.0 / (1.0 + ($index * 0.015));
            for ($pos = 0; $pos < 4; $pos++) $scores[$pos][(int)$code[$pos]] += $weight;
        }
        $result = [];
        foreach ($scores as $score) {
            arsort($score, SORT_NUMERIC);
            $result[] = array_map('strval', array_slice(array_keys($score), 0, $coverage));
        }
        return $result;
    }

    private static function callProvider(Lucky5AiSettings $settings, array $baseline, array $history, int $coverage, ClientInterface $client): array
    {
        $apiKey = self::readApiKey($settings);
        $endpoint = self::endpoint((string)$settings->base_url, (string)$settings->protocol);
        if ($endpoint === null || $apiKey === '') {
            throw new \RuntimeException('模型接口未配置');
        }
        $prompt = json_encode([
            'task' => '为四定位对照实验生成四组候选，每个位置从0到9独立选指定数量的互不重复数字，统计基线仅供参考。',
            'coverage' => $coverage,
            'baseline' => $baseline,
            'recent_history' => array_slice($history, 0, 120),
            'output' => ['positions' => '四个数字数组，按第一位至第四位排序'],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $headers = ['Authorization' => 'Bearer ' . $apiKey, 'Content-Type' => 'application/json'];
        if ($settings->protocol === 'chat_completions') {
            $body = ['model' => $settings->model, 'messages' => [
                ['role' => 'system', 'content' => '只输出要求的JSON。'],
                ['role' => 'user', 'content' => $prompt],
            ]];
        } else {
            $body = ['model' => $settings->model, 'input' => [
                ['role' => 'system', 'content' => [['type' => 'input_text', 'text' => '只输出要求的JSON。']]],
                ['role' => 'user', 'content' => [['type' => 'input_text', 'text' => $prompt]]],
            ], 'max_output_tokens' => 800, 'store' => false];
        }
        $response = $client->request('POST', $endpoint, [
            'headers' => $headers, 'json' => $body, 'allow_redirects' => false,
            'timeout' => max(5, min(60, (int)$settings->timeout_seconds)), 'connect_timeout' => 5, 'http_errors' => false,
        ]);
        if ($response->getStatusCode() !== 200) {
            throw new \RuntimeException('模型接口状态异常', $response->getStatusCode());
        }
        $payload = json_decode($response->getBody()->read(65536), true);
        $text = $payload['choices'][0]['message']['content'] ?? $payload['output_text'] ?? '';
        if ($text === '' && $settings->protocol === 'responses') {
            foreach ($payload['output'] ?? [] as $item) {
                foreach ($item['content'] ?? [] as $part) {
                    if (($part['type'] ?? '') === 'output_text') {
                        $text .= $part['text'] ?? '';
                    }
                }
            }
        }
        $text = trim((string)$text);
        $text = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $text);
        $result = json_decode($text, true);
        if (!is_array($result)) throw new \RuntimeException('模型返回格式无效');
        return $result;
    }

    private static function normalizePositions(array $positions, int $coverage): array
    {
        $normalized = [];
        for ($i = 0; $i < 4; $i++) {
            $values = $positions[$i] ?? $positions['position_' . ($i + 1)] ?? null;
            if (!is_array($values)) {
                throw new \RuntimeException('模型候选格式无效');
            }
            $digits = [];
            foreach ($values as $value) {
                if ((!is_int($value) && !is_string($value)) || !preg_match('/^[0-9]$/D', (string)$value)) {
                    throw new \RuntimeException('模型候选号码无效');
                }
                $digits[] = (string)$value;
            }
            if (count($digits) !== $coverage || count(array_unique($digits)) !== $coverage) {
                throw new \RuntimeException('模型候选覆盖数不符');
            }
            $normalized[] = $digits;
        }
        return $normalized;
    }

    private static function endpoint(string $baseUrl, string $protocol): ?string
    {
        if (!in_array($protocol, ['responses', 'chat_completions'], true)) {
            return null;
        }
        if (!preg_match('~^https://([a-z0-9.-]+)(/[a-z0-9/_-]*)?$~iD', $baseUrl, $matches)) {
            return null;
        }
        $host = strtolower($matches[1]);
        if (!preg_match('/^[a-z0-9-]+(?:\.[a-z0-9-]+)*\.[a-z]{2,}$/D', $host)
            || preg_match('/(?:^|\.)(?:local|localhost|internal|lan)$/i', $host)) {
            return null;
        }
        if (!self::hostAllowed($host)) {
            return null;
        }
        $suffix = $protocol === 'chat_completions' ? '/chat/completions' : '/responses';
        $path = rtrim($matches[2] ?? '', '/');
        if (preg_match('~/(responses|chat/completions)$~D', $path)) {
            return substr($path, -strlen($suffix)) === $suffix ? 'https://' . $host . $path : null;
        }
        if (!preg_match('~/v[0-9]+$~D', $path)) {
            $path .= '/v1';
        }
        return 'https://' . $host . $path . $suffix;
    }

    private static function readApiKey(Lucky5AiSettings $settings): string
    {
        if (empty($settings->api_key_ciphertext)) return '';
        $key = self::encryptionKey();
        if ($key === '') return '';
        $ciphertext = base64_decode((string)$settings->api_key_ciphertext, true);
        if ($ciphertext === false) return '';
        $value = Yii::$app->security->decryptByKey($ciphertext, $key);
        return is_string($value) ? trim($value) : '';
    }

    private static function hostAllowed(string $host): bool
    {
        $hosts = preg_split('/[\s,]+/', strtolower(self::runtimeSetting('LUCKY5_AI_ALLOWED_API_HOSTS')), -1, PREG_SPLIT_NO_EMPTY);
        return $host === 'api.openai.com' || in_array($host, $hosts, true);
    }

    // FPM and cron share one project-only file outside the web root and releases.
    private static function runtimeSetting(string $name): string
    {
        $releases = dirname(__DIR__, 4);
        if (basename($releases) === 'releases') {
            $path = dirname($releases) . '/shared/config/lucky5-ai.json';
            if (is_readable($path)) {
                $config = json_decode((string)file_get_contents($path), true);
                return is_string($config[$name] ?? null) ? trim($config[$name]) : '';
            }
        }
        return trim((string)getenv($name));
    }

    private static function encryptionKey(): string
    {
        return self::runtimeSetting('LUCKY5_AI_ENCRYPTION_KEY');
    }

}
