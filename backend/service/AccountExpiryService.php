<?php

namespace backend\service;

use backend\models\TzSystemsUsers;
use common\models\AdminModel;
use Yii;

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
        if ($uid <= 1) {
            return 0;
        }

        $now = $now ?? time();
        $transaction = TzSystemsUsers::getDb()->beginTransaction();
        try {
            $admin = AdminModel::findOne($uid);
            if (!$admin || (int)$admin->user_type === AdminModel::USER_TYPE_SUPER_ADMIN) {
                $transaction->commit();
                return 0;
            }

            $closed = TzSystemsUsers::updateAll(
                ['status' => 0, 'updated_at' => $now],
                ['and', ['uid' => $uid, 'status' => 1], ['>', 'expire_time', 0], ['<=', 'expire_time', $now]]
            );

            if ($closed > 0) {
                $hasValidAccount = TzSystemsUsers::find()
                    ->where(['uid' => $uid, 'status' => 1])
                    ->andWhere(['or', ['expire_time' => 0], ['>', 'expire_time', $now]])
                    ->exists();
                if (!$hasValidAccount) {
                    AdminModel::updateAll(
                        ['status' => 1, 'updated_at' => $now],
                        ['id' => $uid, 'status' => AdminModel::STATUS_ACTIVE]
                    );
                }
            }

            $transaction->commit();
            return $closed;
        } catch (\Throwable $exception) {
            $transaction->rollBack();
            throw $exception;
        }
    }

    public static function expireDueAccounts(int $batchSize = self::BATCH_SIZE, ?int $now = null): array
    {
        $now = $now ?? time();
        $batchSize = max(1, min(self::BATCH_SIZE, $batchSize));
        $lastId = 0;
        $closed = 0;
        $checked = 0;
        $batches = 0;

        do {
            $batches++;
            $accounts = TzSystemsUsers::find()
                ->select(['id', 'uid'])
                ->where(['status' => 1])
                ->andWhere(['>', 'expire_time', 0])
                ->andWhere(['<=', 'expire_time', $now])
                ->andWhere(['>', 'id', $lastId])
                ->orderBy(['id' => SORT_ASC])
                ->limit($batchSize)
                ->asArray()
                ->all();

            foreach ($accounts as $account) {
                $lastId = (int)$account['id'];
                $checked++;
                $closed += self::expireUser((int)$account['uid'], $now);
            }
        } while (count($accounts) === $batchSize && $batches < self::MAX_BATCHES);

        if ($closed > 0) {
            Yii::$app->cache->delete('user_getAuthAccessTokens');
        }

        return ['checked' => $checked, 'closed' => $closed];
    }
}
