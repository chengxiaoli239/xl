<?php

namespace backend\service\clients;

use backend\models\Lucky5AiAccess;
use backend\models\Lucky5AiSettings;
use common\models\AdminModel;
use Yii;

/** Central fail-closed access checks for the Lucky5 AI feature. */
class Lucky5AiAccessService
{
    public static function isGloballyEnabled(): bool
    {
        try {
            $settings = Lucky5AiSettings::findOne(1);
            return $settings !== null && (int)$settings->enabled === 1;
        } catch (\Throwable $exception) {
            return false;
        }
    }

    public static function getUserAccess(int $uid): array
    {
        try {
            $access = Lucky5AiAccess::findOne($uid);
        } catch (\Throwable $exception) {
            $access = null;
        }
        return [
            'enabled' => $access !== null && (int)$access->enabled === 1,
            'billing_mode' => $access === null ? Lucky5AiAccess::BILLING_FREE : (int)$access->billing_mode,
        ];
    }

    public static function getEntitlementForToken(string $accessToken): array
    {
        $validated = ClientAuthService::validateToken($accessToken);
        if (($validated['status'] ?? 0) !== 200) {
            return $validated;
        }
        $uid = (int)$validated['data']['account']['uid'];
        $userAccess = self::getUserAccess($uid);
        $globallyEnabled = self::isGloballyEnabled();
        $available = $globallyEnabled && $userAccess['enabled'];

        return [
            'status' => 200,
            'msg' => '查询成功',
            'data' => [
                'available' => $available,
                'billing_mode' => $userAccess['billing_mode'],
                'reason' => !$globallyEnabled ? '服务暂未开放' : (!$userAccess['enabled'] ? '账号尚未开通' : ''),
            ],
        ];
    }

    public static function saveUserAccess(int $uid, bool $enabled, int $billingMode, string $note = ''): bool
    {
        $user = AdminModel::findIdentity($uid);
        if (!$user) {
            return false;
        }
        $model = Lucky5AiAccess::findOne($uid) ?: new Lucky5AiAccess();
        $model->uid = $uid;
        $model->enabled = $enabled ? 1 : 0;
        $model->billing_mode = $billingMode === Lucky5AiAccess::BILLING_PAID
            ? Lucky5AiAccess::BILLING_PAID
            : Lucky5AiAccess::BILLING_FREE;
        $model->note = trim(function_exists('mb_substr') ? mb_substr($note, 0, 255) : substr($note, 0, 255));
        $model->updated_by = (int)Yii::$app->user->id;
        $model->updated_at = time();
        return $model->save();
    }

    public static function setGlobalEnabled(bool $enabled): bool
    {
        $model = Lucky5AiSettings::findOne(1) ?: new Lucky5AiSettings();
        $model->id = 1;
        $model->enabled = $enabled ? 1 : 0;
        $model->updated_by = (int)Yii::$app->user->id;
        $model->updated_at = time();
        return $model->save();
    }

    public static function saveProviderSettings(array $input, int $updatedBy): array
    {
        return Lucky5AiPredictionService::saveSettings($input, $updatedBy);
    }
}
