<?php
namespace common\service\jobs\user;

use backend\service\AccountExpiryService;
use common\service\jobs\CommonJob;
use Yii;

class UserExpireTimeOperateJob extends CommonJob {

    public static function getName($params) {
        self::$name = '账号到期自动关闭';
        return self::$name;
    }

    public function exec($params) {
        return self::handle($params);
    }

    public static function handle($params){
        $closed = AccountExpiryService::expireUser((int)($params['user_id'] ?? 0));
        if ($closed > 0) {
            Yii::$app->cache->delete('user_getAuthAccessTokens');
        }

        return $closed;
    }

}
