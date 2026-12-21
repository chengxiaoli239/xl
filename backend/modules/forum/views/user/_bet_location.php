<?php

use backend\models\thirdD\BetsBackend;
use yii\helpers\Html;

$request = Yii::$app->request;
$listParams = array_intersect_key($request->queryParams, array_flip(['page', 'per-page', 'sort', 'TzSystemsUsers']));
$locations = [BetsBackend::BET_TYPE_SERVER_API => '云服务器', BetsBackend::BET_TYPE_LOCAL_API => '本地电脑'];
?>
<div role="group" aria-label="下注位置" style="display:inline-flex">
<?php foreach ($locations as $location => $label): ?>
    <?php $selected = ($location === BetsBackend::BET_TYPE_LOCAL_API) === $isLocal; ?>
    <?= Html::beginForm(['/forum/user/switch-is-local-bet', 'id' => (int)$model->id, 'status' => $location] + $listParams, 'post', [
        'csrf' => false,
        'style' => 'margin:0',
        'onsubmit' => "if (!window.confirm('确定切换到" . $label . "下注？')) return false; var button = this.getElementsByTagName('button')[0]; if (button) { button.disabled = true; button.innerHTML = '正在切换…'; } return true;",
    ]) ?>
    <?= Html::hiddenInput($request->csrfParam, $request->csrfToken) ?>
    <?= Html::submitButton($label, [
        'class' => 'btn btn-' . $size . ($selected ? ' btn-success' : ' btn-default'),
        'aria-pressed' => $selected ? 'true' : 'false',
        'title' => $selected ? '当前已选择' . $label . '下注' : '点击切换到' . $label . '下注',
        'disabled' => $selected,
    ]) ?>
    <?= Html::endForm() ?>
<?php endforeach ?>
</div>
