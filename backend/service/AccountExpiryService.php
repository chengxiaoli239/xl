<?php

namespace backend\service;

use backend\models\TzSystemsUsers;
use common\models\AdminModel;
use Yii;
use yii\db\Expression;
use yii\db\Query;

class AccountExpiryService
{
    const BATCH_SIZE = 100;
    const MAX_BATCHES = 5;

    /**
     * Close only accounts whose deadline has passed. A user's other valid
     * accounts keep the backend login available.
     */
    public static function expireUser(int $uid, ?int $now = null): int
    {
        $result = self::expireUserWithStats($uid, $now);
        return $result['closed'];
    }

    private static function expireUserWithStats(int $uid, ?int $now = null): array
    {
        if ($uid <= 1) {
            return ['closed' => 0, 'disabled' => 0];
        }

        $now = $now ?? time();
        $transaction = TzSystemsUsers::getDb()->beginTransaction();
        try {
            $admin = AdminModel::findOne($uid);
            if (!$admin || (int)$admin->user_type === AdminModel::USER_TYPE_SUPER_ADMIN) {
                $transaction->commit();
                return ['closed' => 0, 'disabled' => 0];
            }

            $hasExpiredAccount = TzSystemsUsers::find()
                ->where(['uid' => $uid])
                ->andWhere(['>', 'expire_time', 0])
                ->andWhere(['<=', 'expire_time', $now])
                ->exists();
            if (!$hasExpiredAccount) {
                $transaction->commit();
                return ['closed' => 0, 'disabled' => 0];
            }

            $closed = TzSystemsUsers::updateAll(
                ['status' => 0, 'updated_at' => $now],
                ['and', ['uid' => $uid, 'status' => 1], ['>', 'expire_time', 0], ['<=', 'expire_time', $now]]
            );

            $hasValidAccount = TzSystemsUsers::find()
                ->where(['uid' => $uid, 'status' => 1])
                ->andWhere(['or', ['expire_time' => 0], ['>', 'expire_time', $now]])
                ->exists();
            $disabled = 0;
            if (!$hasValidAccount) {
                $disabled = AdminModel::updateAll(
                    ['status' => 1, 'updated_at' => $now],
                    ['id' => $uid, 'status' => AdminModel::STATUS_ACTIVE]
                );
            }

            $transaction->commit();
        } catch (\Throwable $exception) {
            $transaction->rollBack();
            throw $exception;
        }

        if ($closed > 0 || $disabled > 0) {
            Yii::$app->cache->delete('user_getAuthAccessTokens');
        }

        return ['closed' => (int)$closed, 'disabled' => (int)$disabled];
    }

    public static function expireDueAccounts(int $batchSize = self::BATCH_SIZE, ?int $now = null): array
    {
        $now = $now ?? time();
        $batchSize = max(1, min(self::BATCH_SIZE, $batchSize));
        $lastUid = 0;
        $closed = 0;
        $disabled = 0;
        $checked = 0;
        $batches = 0;
        $validAccountQuery = (new Query())
            ->select(new Expression('1'))
            ->from(['valid' => TzSystemsUsers::tableName()])
            ->where('valid.uid = expired.uid')
            ->andWhere(['valid.status' => 1])
            ->andWhere(['or', ['valid.expire_time' => 0], ['>', 'valid.expire_time', $now]]);

        do {
            $batches++;
            $accounts = TzSystemsUsers::find()
                ->alias('expired')
                ->select(['uid' => 'expired.uid'])
                ->distinct()
                ->innerJoin(['admin' => AdminModel::tableName()], 'admin.id = expired.uid')
                ->where(['and',
                    ['<>', 'admin.user_type', AdminModel::USER_TYPE_SUPER_ADMIN],
                    ['>', 'expired.expire_time', 0],
                    ['<=', 'expired.expire_time', $now],
                    ['or',
                        ['expired.status' => 1],
                        ['and',
                            ['expired.status' => 0, 'admin.status' => AdminModel::STATUS_ACTIVE],
                            ['not exists', $validAccountQuery],
                        ],
                    ],
                ])
                ->andWhere(['>', 'expired.uid', $lastUid])
                ->orderBy(['expired.uid' => SORT_ASC])
                ->limit($batchSize)
                ->asArray()
                ->all();

            foreach ($accounts as $account) {
                $lastUid = (int)$account['uid'];
                $checked++;
                $result = self::expireUserWithStats($lastUid, $now);
                $closed += $result['closed'];
                $disabled += $result['disabled'];
            }
        } while (count($accounts) === $batchSize && $batches < self::MAX_BATCHES);

        return ['checked' => $checked, 'closed' => $closed, 'disabled' => $disabled];
    }
}
