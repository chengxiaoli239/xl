<?php

namespace backend\components;

use common\models\AdminModel;
use Yii;
use yii\web\User;

/** 为旧版 Yii 补充会话凭证校验；不改变客户端 access_token 或队列认证。 */
class PasswordSessionUser extends User
{
    const CREDENTIAL_PARAM = '__xl_web_credential';

    public function switchIdentity($identity, $duration = 0)
    {
        parent::switchIdentity($identity, $duration);
        if (!$this->enableSession) {
            return;
        }
        $session = Yii::$app->getSession();
        if ($identity === null) {
            $session->remove(self::CREDENTIAL_PARAM);
        } else {
            $session->set(self::CREDENTIAL_PARAM, self::credential($identity));
        }
    }

    protected function renewAuthStatus()
    {
        parent::renewAuthStatus();
        if (!$this->enableSession || ($identity = $this->getIdentity(false)) === null) {
            return;
        }

        $session = Yii::$app->getSession();
        $saved = $session->get(self::CREDENTIAL_PARAM);
        $current = self::credential($identity);
        if ($saved === null
            && strpos((string)$identity->getAuthKey(), AdminModel::PASSWORD_AUTH_PREFIX) !== 0) {
            // 首次上线兼容未改密客户已有的会话，不要求全站重新登录。
            $session->set(self::CREDENTIAL_PARAM, $current);
            return;
        }
        if (!is_string($saved) || !hash_equals($current, $saved)) {
            // 同时移除旧自动登录 Cookie，异步轮询也会在下一请求变为未登录。
            $this->logout(false);
        }
    }

    private static function credential($identity): string
    {
        return hash('sha256', (string)$identity->getId() . ':' . (string)$identity->getAuthKey());
    }
}
