<?php

namespace backend\service;

use izyue\admin\models\Log as AdminRequestLog;
use Yii;

/**
 * 记录后台账号登录与退出事件，不保存密码或原始登录请求。
 */
class AdminAccessLogService
{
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
