<?php

namespace backend\service;

use izyue\admin\models\Log as AdminRequestLog;
use Yii;

/**
 * 记录后台账号登录与退出事件，不保存密码或原始登录请求。
 */
class AdminAccessLogService
{
    const RECENT_ACTIVITY_WINDOW_SECONDS = 300;
    const RECENT_ACTIVITY_LOG_LIMIT = 1000;

    public static function recentActiveAdminCount(int $currentAdminId = 0, ?int $now = null): ?int
    {
        $active = self::recentActiveAdminMap($currentAdminId, $now);
        return $active === null ? null : count($active);
    }

    /** @return array<int, true>|null 查询失败时不能将所有账号标成未活跃。 */
    public static function recentActiveAdminMap(int $currentAdminId = 0, ?int $now = null): ?array
    {
        $now = $now ?? time();
        try {
            $logs = AdminRequestLog::find()
                ->select(['id', 'admin_id', 'route', 'created_at'])
                ->orderBy(['id' => SORT_DESC])
                ->limit(self::RECENT_ACTIVITY_LOG_LIMIT)
                ->asArray()
                ->all();

            return self::activeAdminMapFromLogs(
                $logs,
                $now - self::RECENT_ACTIVITY_WINDOW_SECONDS,
                $currentAdminId
            );
        } catch (\Throwable $exception) {
            Yii::warning('后台活跃账号估算失败', 'admin-log');
            return null;
        }
    }

    public static function countRecentActiveAdminIds(array $logs, int $cutoff, int $currentAdminId = 0): int
    {
        return count(self::activeAdminMapFromLogs($logs, $cutoff, $currentAdminId));
    }

    /** 日志按 ID 倒序，同一账号只认最新一条。 */
    public static function activeAdminMapFromLogs(array $logs, int $cutoff, int $currentAdminId = 0): array
    {
        $seen = [];
        $active = [];
        foreach ($logs as $log) {
            $adminId = (int)($log['admin_id'] ?? 0);
            if ($adminId <= 0 || isset($seen[$adminId])) {
                continue;
            }
            $seen[$adminId] = true;

            if ((int)($log['created_at'] ?? 0) < $cutoff) {
                continue;
            }
            $route = strtolower(trim((string)($log['route'] ?? ''), '/'));
            if (preg_match('~(?:^|/)(?:login|logout)$~', $route)) {
                continue;
            }
            $active[$adminId] = true;
        }

        if ($currentAdminId > 0) {
            $active[$currentAdminId] = true;
        }

        return $active;
    }

    public static function recordLogin(string $result, int $adminId, string $username, string $email = ''): bool
    {
        if (!in_array($result, ['success', 'failure'], true) || trim($username) === '') {
            return false;
        }

        return self::write('site/login', [
            'username' => self::limit($username, 255),
            'result' => $result,
        ], $adminId, $email);
    }

    public static function recordLogout(int $adminId, string $username, string $email = ''): bool
    {
        if ($adminId <= 0 || trim($username) === '') {
            return false;
        }

        return self::write('site/logout', [
            'username' => self::limit($username, 255),
            'result' => 'logout',
        ], $adminId, $email);
    }

    public static function recordLucky5AiAdminEvent(
        string $event,
        int $targetUid,
        array $state,
        int $adminId,
        string $email = ''
    ): bool {
        if (!in_array($event, ['global_setting_changed', 'user_entitlement_changed', 'simulation_started', 'provider_setting_changed'], true)
            || $adminId !== 1 || $targetUid < 0) {
            return false;
        }
        $safeState = [
            'event' => $event,
            'target_uid' => $targetUid,
        ];
        foreach (['enabled', 'billing_mode'] as $key) {
            if (array_key_exists($key, $state)) {
                $safeState[$key] = (int)$state[$key];
            }
        }
        if ($event === 'provider_setting_changed') {
            $safeState['api_key_changed'] = !empty($state['api_key_changed']);
        }
        return self::write('forum/user/ai-access', $safeState, $adminId, $email);
    }

    private static function write(string $route, array $event, int $adminId, string $email): bool
    {
        try {
            $request = Yii::$app->request;
            $log = new AdminRequestLog();
            $log->route = $route;
            $log->url = self::limit($request->hostInfo . '/' . ltrim($request->pathInfo, '/'), 255);
            $log->user_agent = self::limit((string)$request->userAgent, 255);
            $log->gets = '{}';
            $log->posts = json_encode(
                $event,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
            );
            $log->admin_id = max(0, $adminId);
            $log->admin_email = self::limit($email, 255);
            $log->ip = self::limit((string)$request->userIP, 255);

            if (!$log->save()) {
                Yii::warning('后台登录操作日志保存失败', 'admin-log');
                return false;
            }

            return true;
        } catch (\Throwable $exception) {
            Yii::warning('后台登录操作日志写入异常', 'admin-log');
            return false;
        }
    }

    private static function limit(string $value, int $length): string
    {
        if (function_exists('mb_substr')) {
            return mb_substr($value, 0, $length, 'UTF-8');
        }

        return substr($value, 0, $length);
    }
}
