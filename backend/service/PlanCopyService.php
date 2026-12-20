<?php

namespace backend\service;

use backend\models\ImportPlanCodes;
use backend\models\TzSystemsAuth;
use backend\models\TzSystems;
use backend\models\TzSystemsUsers;
use backend\models\UserSysPlans;
use common\models\AdminModel;
use RuntimeException;
use Throwable;
use Yii;

class PlanCopyService
{
    public const MAX_BATCH_SIZE = 50;

    private const RUNTIME_DEFAULTS = [
        'current_miss' => 0,
        'history_max_miss' => 0,
        'singles_key' => 0,
        'single_key' => 0,
        'turn_key' => 0,
        'betStatus' => 0,
        'areaBetStatus' => 0,
        'current_area_profits' => 0,
        'area_arise_qishus' => 0,
        'area_msg' => '',
        'is_init' => 1,
        'A_x_B_y_status' => 0,
        'A_x_B_y_start_time' => '',
        'current_arise_A_times' => 0,
        'current_arise_B_times' => 0,
        'current_yl_desc' => '',
        'start_bet_yl_nums' => 0,
        'type13_last_qihao' => '',
        'current_kj_qihao' => '',
        'has_bet_nums' => 0,
    ];

    public static function copyPlan(int $sourcePlanId, int $targetUid): UserSysPlans
    {
        return self::copyPlans([$sourcePlanId], $targetUid)[$sourcePlanId];
    }

    /** @return UserSysPlans[] 以源计划 ID 为键 */
    public static function copyPlans(array $sourcePlanIds, int $targetUid, ?array $expectedPreview = null): array
    {
        $transaction = Yii::$app->db->beginTransaction();
        try {
            [$preview, $sources] = self::inspectPlans($sourcePlanIds, $targetUid);
            if ($preview['errors']) {
                throw new \DomainException(implode('；', $preview['errors']));
            }
            if ($expectedPreview !== null && $preview !== $expectedPreview) {
                throw new \DomainException('计划或目标账号的绑定已变化，请重新预检');
            }

            $now = time();
            $copies = [];
            foreach ($preview['plans'] as $plan) {
                $sourcePlanId = $plan['source_plan_id'];
                try {
                    $copies[$sourcePlanId] = self::insertCopy(
                        $sources[$sourcePlanId], $targetUid, $preview['account'], $plan['tz_sites'], $now
                    );
                } catch (Throwable $e) {
                    throw new \DomainException("计划 #{$sourcePlanId} 复制失败，整批复制已取消", 0, $e);
                }
            }
            $transaction->commit();
            return $copies;
        } catch (Throwable $e) {
            $transaction->rollBack();
            throw $e;
        }
    }

    public static function previewPlans(array $sourcePlanIds, int $targetUid): array
    {
        return self::inspectPlans($sourcePlanIds, $targetUid)[0];
    }

    private static function inspectPlans(array $sourcePlanIds, int $targetUid): array
    {
        if (!$sourcePlanIds || count($sourcePlanIds) > self::MAX_BATCH_SIZE) {
            throw new \DomainException('请选择 1 至 ' . self::MAX_BATCH_SIZE . ' 条计划');
        }
        $ids = [];
        foreach ($sourcePlanIds as $id) {
            if (self::validateId($id) === null) {
                throw new \DomainException('源计划 ID 无效');
            }
            $ids[(int)$id] = (int)$id;
        }
        $target = $targetUid > 1 ? AdminModel::findOne([
            'id' => $targetUid,
            'status' => AdminModel::STATUS_ACTIVE,
        ]) : null;
        if (!$target) {
            throw new \DomainException('请选择启用中的目标客户账号');
        }

        $auth = TzSystemsAuth::findOne(['uid' => $targetUid]);
        $lotteries = $auth
            ? self::normalizeIds(explode(',', (string)$auth->lottery_types))
            : [];
        if (!$auth || !$lotteries) {
            throw new \DomainException('目标账号未配置彩种权限');
        }
        $authorizedSites = self::normalizeIds(explode(',', (string)$auth->tz_systems_ids));
        $enabledSites = self::normalizeIds(TzSystemsUsers::find()->select(['tz_system_id'])
            ->where(['uid' => $targetUid, 'status' => 1])->column());
        $sources = UserSysPlans::find()->where(['id' => array_values($ids)])->indexBy('id')->all();
        $siteIds = array_merge($enabledSites, $authorizedSites);
        foreach ($sources as $source) {
            $siteIds = array_merge($siteIds, explode(',', (string)$source->tz_sites));
        }
        $siteInfo = TzSystems::find()->select(['id', 'name', 'system_type_id'])
            ->where(['id' => self::normalizeIds($siteIds)])->indexBy('id')->asArray()->all();
        $plans = [];
        $errors = [];
        foreach ($ids as $id) {
            $source = $sources[$id] ?? null;
            $sourceAttributes = $source ? $source->getAttributes() : [];
            if (!$source || !in_array((int)($sourceAttributes['status'] ?? -2), [0, 1], true)
                || (int)($sourceAttributes['is_number_monitor'] ?? 0) !== 0
                || (int)($sourceAttributes['number_monitor_scheme_id'] ?? 0) > 0) {
                $errors[] = "计划 #{$id} 不存在或不是可复制的普通计划";
                continue;
            }
            if ((int)($sourceAttributes['uid'] ?? 0) === $targetUid) {
                $errors[] = "计划 #{$id} 已属于目标账号";
                continue;
            }
            if (!in_array((int)($sourceAttributes['lottery_type'] ?? 0), $lotteries, true)) {
                $errors[] = "计划 #{$id} 的彩种未授权给目标账号";
                continue;
            }
            $sourceSites = self::normalizeIds(explode(',', (string)$source->tz_sites));
            if (!$sourceSites) {
                $errors[] = "计划 #{$id} 未配置源盘口，无法安全复制";
                continue;
            }
            $sites = self::resolveTargetSites($sourceSites, $enabledSites, $authorizedSites, $siteInfo);
            if ($sites === '') {
                $errors[] = "计划 #{$id} 无法确定目标账号的同类型盘口，请检查盘口配置";
                continue;
            }
            $plans[] = [
                'source_plan_id' => $id,
                'source_uid' => (int)$source->uid,
                'tz_sites' => $sites,
                'site_label' => implode('、', array_map(static function ($id) use ($siteInfo) {
                    return ($siteInfo[$id]['name'] ?? '') ?: "#{$id}";
                }, explode(',', $sites))),
            ];
        }

        return [['account' => (string)$target->username, 'plans' => $plans, 'errors' => $errors], $sources];
    }

    public static function validateId($value): ?int
    {
        if (!is_int($value) && (!is_string($value) || !preg_match('/\A[1-9][0-9]*\z/', $value))) {
            return null;
        }
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $id === false ? null : $id;
    }

    private static function insertCopy(UserSysPlans $source, int $targetUid, string $account, string $sites, int $now): UserSysPlans
    {
        $copy = new UserSysPlans();
        $copy->setAttributes(self::preparePlanAttributes($source->getAttributes(), $targetUid, $account, $sites, $now), false);
        if (!$copy->save()) {
            throw new RuntimeException('计划写入失败');
        }

        $sourceCodes = ImportPlanCodes::find()->where(['plan_id' => $source->id])
            ->orderBy(['id' => SORT_ASC])->each(25);
        foreach ($sourceCodes as $sourceCode) {
            if ((int)$sourceCode->uid !== (int)$source->uid) {
                throw new RuntimeException('导入号码归属与源计划不一致');
            }
            $codeCopy = new ImportPlanCodes();
            $codeCopy->setAttributes(self::prepareImportCodeAttributes(
                $sourceCode->getAttributes(), $targetUid, (int)$copy->id, $now
            ), false);
            if (!$codeCopy->save()) {
                throw new RuntimeException('导入号码写入失败');
            }
        }
        return $copy;
    }

    public static function preparePlanAttributes(
        array $source,
        int $targetUid,
        string $targetAccount,
        string $targetSites,
        int $now
    ): array {
        unset($source['id']);
        $source['uid'] = $targetUid;
        $source['account'] = $targetAccount;
        $source['status'] = 0;
        $source['is_test'] = 1;
        $source['is_parent'] = 0;
        $source['children_plan_id'] = '';
        $source['tz_sites'] = $targetSites;
        $source['current_profits'] = 0;
        $source['created_at'] = $now;
        $source['updated_at'] = $now;
        $source['update_time'] = date('Y-m-d H:i:s', $now);

        if (isset($source['hz_Arr']) && is_string($source['hz_Arr'])) {
            $decoded = json_decode($source['hz_Arr'], true);
            if (is_array($decoded) && json_last_error() === JSON_ERROR_NONE) {
                if (in_array(53, array_map('intval', array_column((array)($decoded['filter_dynamic_types2'] ?? []), 'type')), true)) {
                    $decoded[\backend\service\plans\ThreeIndefiniteTriggerService::STATE_KEY] = \backend\service\plans\ThreeIndefiniteTriggerService::savedState($decoded, $source);
                    if ((int)$source['plan_type'] === 9) {
                        $source['single'] = \backend\service\plans\ThreeIndefiniteTriggerService::singles((string)$source['singles'], $source['single'])[0];
                    }
                }
                $source['hz_Arr'] = json_encode(
                    self::resetRuntimeState($decoded),
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                );
            }
        }

        return $source;
    }

    public static function prepareImportCodeAttributes(
        array $source,
        int $targetUid,
        int $targetPlanId,
        int $now
    ): array {
        unset($source['id']);
        $source['uid'] = $targetUid;
        $source['plan_id'] = $targetPlanId;
        $source['created_at'] = $now;
        $source['updated_at'] = $now;
        $source['update_time'] = date('Y-m-d H:i:s', $now);

        return $source;
    }

    public static function resolveTargetSites(
        array $sourceSites,
        array $enabledSites,
        array $authorizedSites,
        array $siteInfo
    ): string {
        $types = array_map('intval', array_column($siteInfo, 'system_type_id', 'id'));
        if (!$sourceSites || !$types) {
            return '';
        }

        $usedTargets = [];
        $resolved = [];
        foreach ($sourceSites as $sourceId) {
            $sourceType = $types[$sourceId] ?? 0;
            if ($sourceType <= 0) {
                return '';
            }
            $exact = array_values(array_intersect([$sourceId], $enabledSites, $authorizedSites));
            if ($exact) {
                $targetId = (int)$exact[0];
            } else {
                $targetId = 0;
                foreach ([$enabledSites, $authorizedSites] as $candidates) {
                    $sameType = array_values(array_filter($candidates, static function ($id) use ($sourceType, $types, $usedTargets) {
                        return !in_array((int)$id, $usedTargets, true)
                            && (int)($types[$id] ?? 0) === $sourceType;
                    }));
                    if (count($sameType) === 1) {
                        $targetId = (int)$sameType[0];
                        break;
                    }
                    if (count($sameType) > 1) {
                        return '';
                    }
                }
                if ($targetId <= 0) {
                    return '';
                }
            }
            if (in_array($targetId, $usedTargets, true)) {
                return '';
            }
            $usedTargets[] = $targetId;
            $resolved[] = $targetId;
        }

        return implode(',', $resolved);
    }

    private static function normalizeIds(array $siteIds): array
    {
        $normalized = [];
        foreach ($siteIds as $siteId) {
            $siteId = (int)$siteId;
            if ($siteId > 0 && !in_array($siteId, $normalized, true)) {
                $normalized[] = $siteId;
            }
        }

        return $normalized;
    }

    private static function resetRuntimeState(array $data): array
    {
        foreach ($data as $key => $value) {
            if (array_key_exists($key, self::RUNTIME_DEFAULTS)) {
                $data[$key] = self::RUNTIME_DEFAULTS[$key];
            } elseif (is_array($value)) {
                $data[$key] = self::resetRuntimeState($value);
            }
        }

        return $data;
    }
}
