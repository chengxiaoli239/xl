<?php

namespace backend\service\clients;

use PDO;
use Yii;
use yii\web\Request;

final class ClientLogService
{
    public const LEVELS = ['error' => '错误', 'warning' => '警告', 'info' => '信息', 'debug' => '调试'];
    private const TTL = 604800;
    private const MAX_ROWS = 10000;
    private const PAGE = 30;
    private const SENSITIVE = '~(?:token|password|passwd|pwd|cookie|authorization|bearer|secret|api[_-]?key|session|credential|user[_-]?name|account|bet[_-]?(?:content|url|number|money)|headers|post_data|密码|口令|密钥|账号|凭证|盘口地址|https?://)~iu';

    public static function receive(Request $request): array
    {
        if (!$request->isPost) {
            return ['status' => 405, 'msg' => '请使用 POST'];
        }
        if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 65536 || strlen($request->rawBody) > 65536) {
            return ['status' => 413, 'msg' => '日志请求不能超过 64 KiB'];
        }
        $post = $request->post();
        $token = $post['access_token'] ?? null;
        if (!is_string($token) || trim($token) === '' || strlen($token) > 512) {
            return ['status' => 401, 'msg' => '请提供有效的客户端凭证'];
        }
        $account = ClientAuthService::validateToken($token)['data']['account'] ?? null;
        if (!$account || !hash_equals((string)$account['access_token'], $token)) {
            return ['status' => 401, 'msg' => '客户端凭证无效'];
        }
        $level = $post['level'] ?? 'error';
        $context = $post['qihao'] ?? '';
        $version = $post['version'] ?? '';
        $type = $post['lottery_type'] ?? 8;
        $message = $post['err_log'] ?? $post['message'] ?? '';
        if (!is_string($level) || !isset(self::LEVELS[$level]) || !is_scalar($context)
            || !is_string($version) || !is_scalar($type) || !preg_match('/^\d{1,6}$/D', (string)$type)
            || (!is_array($message) && !is_string($message))
            || (trim((string)$context) === '' && (is_array($message) ? !$message : trim($message) === ''))) {
            return ['status' => 422, 'msg' => '请检查日志内容、级别、版本或彩种'];
        }
        $secrets = array_filter([$token, (string)$account['username'], (string)$account['account']], 'strlen');
        $text = self::clean($message, $secrets);
        if (is_array($text)) {
            $text = json_encode($text, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        }
        return self::append([
            'uid' => $account['uid'], 'account_id' => $account['id'], 'level' => $level,
            'context' => mb_strcut(self::clean((string)$context, $secrets), 0, 240, 'UTF-8'),
            'version' => mb_strcut(self::clean($version, $secrets), 0, 48, 'UTF-8'),
            'lottery_type' => (int)$type, 'message' => mb_strcut($text, 0, 4096, 'UTF-8'),
        ]);
    }

    private static function clean($value, array $secrets, int $depth = 0)
    {
        if ($depth > 8) {
            return '[省略]';
        }
        if (is_array($value)) {
            $out = [];
            foreach ($value as $key => $item) {
                if (is_string($key) && (preg_match(self::SENSITIVE, $key) !== 0 || str_replace($secrets, '', $key) !== $key)) {
                    continue;
                }
                $out[$key] = self::clean($item, $secrets, $depth + 1);
            }
            return $out;
        }
        if (!is_string($value) && !is_numeric($value)) {
            return $value;
        }
        $text = str_replace($secrets, '[隐藏]', (string)$value);
        if (!is_string($value) && $text === (string)$value) {
            return $value;
        }
        // 整段隐藏疑似凭证或原始请求，避免多行、嵌套 JSON 漏出字段值。
        return preg_match(self::SENSITIVE, $text) === 0 ? $text : '[敏感内容已隐藏]';
    }

    private static function storage(): PDO
    {
        $dir = Yii::$app->runtimePath . '/client-diagnostics';
        if (!is_dir($dir) && !@mkdir($dir, 0700) && !is_dir($dir)) {
            throw new \RuntimeException('日志目录不可用');
        }
        $file = $dir . '/events.sqlite';
        $db = new PDO('sqlite:' . $file, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $db->exec('PRAGMA busy_timeout = 150');
        if ((int)$db->query('PRAGMA user_version')->fetchColumn() === 0) {
            if (!chmod($file, 0600)) {
                throw new \RuntimeException('日志文件权限错误');
            }
            $db->exec('CREATE TABLE IF NOT EXISTS events (
                id INTEGER PRIMARY KEY AUTOINCREMENT, created_at INTEGER NOT NULL, uid INTEGER NOT NULL,
                account_id INTEGER NOT NULL, level TEXT NOT NULL, context TEXT NOT NULL,
                version TEXT NOT NULL, lottery_type INTEGER NOT NULL, message TEXT NOT NULL
            ); CREATE INDEX IF NOT EXISTS events_uid_time ON events(uid, created_at);
            CREATE INDEX IF NOT EXISTS events_time ON events(created_at); PRAGMA user_version = 1');
        }
        return $db;
    }

    private static function append(array $row): array
    {
        $db = self::storage();
        $now = time();
        // 先取得短写锁，保证并发上报不能绕过同一 UID 的限额。
        $db->exec('BEGIN IMMEDIATE');
        try {
            $count = $db->prepare('SELECT COUNT(*) FROM events WHERE uid = ? AND created_at > ?');
            $count->execute([$row['uid'], $now - 60]);
            if ((int)$count->fetchColumn() >= 60) {
                $db->exec('ROLLBACK');
                return ['status' => 429, 'msg' => '日志过于频繁，请稍后重试'];
            }
            $db->prepare('INSERT INTO events (created_at, uid, account_id, level, context, version, lottery_type, message)
                VALUES (:created_at, :uid, :account_id, :level, :context, :version, :lottery_type, :message)')
                ->execute($row + ['created_at' => $now]);
            $id = (int)$db->lastInsertId();
            $db->prepare('DELETE FROM events WHERE created_at < ?')->execute([$now - self::TTL]);
            $db->prepare('DELETE FROM events WHERE id <= ?')->execute([$id - self::MAX_ROWS]);
            $db->exec('COMMIT');
            return ['status' => 200, 'msg' => '接收成功', 'data' => ['id' => $id]];
        } catch (\Throwable $e) {
            $db->exec('ROLLBACK');
            throw $e;
        }
    }

    public static function search(array $filters): array
    {
        $where = ['created_at >= ?'];
        $params = [time() - self::TTL];
        foreach (['uid' => 'uid = ?', 'level' => 'level = ?', 'before' => 'id < ?'] as $name => $condition) {
            if ($filters[$name] !== '') {
                $where[] = $condition;
                $params[] = $filters[$name];
            }
        }
        if ($filters['date'] !== '') {
            $day = new \DateTimeImmutable($filters['date'], new \DateTimeZone('Asia/Shanghai'));
            $where[] = 'created_at >= ? AND created_at < ?';
            $params[] = $day->getTimestamp();
            $params[] = $day->modify('+1 day')->getTimestamp();
        }
        if ($filters['q'] !== '') {
            $where[] = '(instr(context, ?) > 0 OR instr(message, ?) > 0 OR instr(version, ?) > 0)';
            array_push($params, $filters['q'], $filters['q'], $filters['q']);
        }
        $query = self::storage()->prepare('SELECT * FROM events WHERE ' . implode(' AND ', $where)
            . ' ORDER BY id DESC LIMIT ' . (self::PAGE + 1));
        $query->execute($params);
        $rows = $query->fetchAll(PDO::FETCH_ASSOC);
        $more = count($rows) > self::PAGE;
        return [array_slice($rows, 0, self::PAGE), $more];
    }
}
