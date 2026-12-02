<?php

namespace backend\components;

class AdminRequestLogPolicy
{
    const ASYNC_SAMPLE_SECONDS = 300;

    public static function shouldCaptureNumberMonitorAction(string $actionId): bool
    {
        return in_array($actionId, [
            'index',
            'data',
            'scheme',
            'history',
            'bet-settings',
            'save-history-retention',
            'preview',
            'create',
            'create-folder-scheme',
            'update-bet-settings',
            'toggle',
            'clear',
            'delete-scheme',
        ], true);
    }

    public static function sampleCacheKey(int $userId, string $actionId, ?int $timestamp = null): ?string
    {
        if ($userId <= 0 || $actionId !== 'data') {
            return null;
        }

        $timestamp = $timestamp ?? time();
        $period = (int)floor($timestamp / self::ASYNC_SAMPLE_SECONDS);
        return 'admin-log:number-monitor:data:' . $userId . ':' . $period;
    }
}
