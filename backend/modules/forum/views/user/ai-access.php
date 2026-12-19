<?php

use backend\models\Lucky5AiAccess;
use yii\helpers\Html;
use yii\widgets\ActiveForm;

$this->title = 'Lucky5 AI分析授权';
$this->params['breadcrumbs'][] = ['label' => '用户管理', 'url' => ['index']];
$this->params['breadcrumbs'][] = $this->title;
$enabled = $access ? (int)$access->enabled : 0;
$billingMode = $access ? (int)$access->billing_mode : Lucky5AiAccess::BILLING_FREE;
?>
<section class="wrapper site-min-height">
    <div class="panel">
        <header class="panel-heading"><?= Html::encode($this->title) ?></header>
        <div class="panel-body">
            <p><strong>客户：</strong><?= Html::encode($targetUser->username) ?>（UID <?= (int)$targetUser->id ?>）</p>
            <p><strong>服务总开关：</strong><?= $globalEnabled ? '已开启' : '关闭中' ?></p>
            <?php if (!$globalEnabled): ?>
                <div class="alert alert-warning">全局服务关闭期间，所有客户均不可调用AI分析。新授权默认关闭。</div>
            <?php endif; ?>
            <div class="alert alert-info">此处只管理AI功能授权和免费/收费标记；目前不会调用模型、扣款或改变客户投注计划。</div>
            <?php $form = ActiveForm::begin(['action' => ['save-ai-access', 'id' => $targetUser->id], 'method' => 'post']); ?>
                <?= Html::hiddenInput(Yii::$app->request->csrfParam, Yii::$app->request->getCsrfToken()) ?>
                <div class="form-group">
                    <label for="ai-enabled">客户授权</label>
                    <select class="form-control" id="ai-enabled" name="AiAccess[enabled]">
                        <option value="0" <?= $enabled === 0 ? 'selected' : '' ?>>未开通</option>
                        <option value="1" <?= $enabled === 1 ? 'selected' : '' ?>>已开通</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="ai-billing-mode">服务类型标记</label>
                    <select class="form-control" id="ai-billing-mode" name="AiAccess[billing_mode]">
                        <option value="0" <?= $billingMode === Lucky5AiAccess::BILLING_FREE ? 'selected' : '' ?>>免费</option>
                        <option value="1" <?= $billingMode === Lucky5AiAccess::BILLING_PAID ? 'selected' : '' ?>>收费服务（仅标记，未接入扣费）</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="ai-note">管理员备注</label>
                    <input class="form-control" id="ai-note" name="AiAccess[note]" maxlength="255" value="<?= Html::encode($access->note ?? '') ?>">
                </div>
                <div class="form-group">
                    <?= Html::submitButton('保存授权', ['class' => 'btn btn-primary']) ?>
                    <?= Html::a('返回用户列表', ['index'], ['class' => 'btn btn-default']) ?>
                </div>
            <?php ActiveForm::end(); ?>
        </div>
    </div>
</section>
