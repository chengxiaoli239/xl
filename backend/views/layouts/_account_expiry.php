<?php

use backend\models\TzSystemsUsers;
use yii\helpers\Html;
use yii\helpers\Json;

$now = time();
$accounts = TzSystemsUsers::find()
    ->select(['id', 'sys_name', 'expire_time'])
    ->where(['uid' => $uid, 'status' => 1])
    ->andWhere(['>', 'expire_time', $now])
    ->orderBy(['expire_time' => SORT_ASC, 'id' => SORT_ASC])
    ->asArray()->all();
if (!$accounts) {
    return;
}
$this->registerCssFile('@web/statics/css/account-expiry.css');
$this->registerJsFile('@web/statics/js/account-expiry.js', ['position' => \yii\web\View::POS_END]);
?>
<button type="button" id="xl-expiry-notice" hidden aria-haspopup="dialog"
        data-uid="<?= (int)$uid ?>" data-now="<?= $now ?>"
        data-accounts="<?= Html::encode(Json::encode($accounts)) ?>">
    <i class="fa fa-clock-o" aria-hidden="true"></i>
    <span class="xl-expiry-track"><span></span></span>
</button>
<dialog id="xl-expiry-dialog" aria-labelledby="xl-expiry-title" aria-describedby="xl-expiry-description">
    <h2 id="xl-expiry-title">账号即将到期</h2>
    <p id="xl-expiry-description">请在以下时间前续费（北京时间）。</p>
    <ul></ul>
    <form method="dialog"><button type="submit" class="btn btn-primary" autofocus>知道了</button></form>
</dialog>
