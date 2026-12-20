<?php

use yii\helpers\Html;
use backend\service\clients\Lucky5AiPredictionService;

$this->title = 'Lucky5 AI分析服务设置';
$this->params['breadcrumbs'][] = ['label' => '用户管理', 'url' => ['index']];
$this->params['breadcrumbs'][] = $this->title;
$request = Yii::$app->request;
$coverage = (int)$settings->coverage_size ?: Lucky5AiPredictionService::DEFAULT_COVERAGE;
$asModal = $asModal ?? false;
if (!$asModal):
?>
<section class="wrapper site-min-height">
    <div class="panel">
        <header class="panel-heading"><?= Html::encode($this->title) ?></header>
        <div class="panel-body">
<?php else: ?>
<div class="ai-settings-modal-body">
<?php endif; ?>
            <div class="alert alert-info">模拟实验独立记录候选和开奖结果。服务总开关关闭后，实验停止生成新候选。</div>
            <?= Html::beginForm(['save-ai-settings'], 'post', ['class' => 'ai-modal-form', 'csrf' => false]) ?>
                <?= Html::hiddenInput($request->csrfParam, $request->getCsrfToken()) ?>
                <div class="form-group">
                    <label for="ai-global-enabled">服务状态</label>
                    <select class="form-control" id="ai-global-enabled" name="enabled">
                        <option value="0" <?= !$globalEnabled ? 'selected' : '' ?>>关闭（默认）</option>
                        <option value="1" <?= $globalEnabled ? 'selected' : '' ?>>开启授权功能</option>
                    </select>
                </div>
                <div class="form-group">
                    <?= Html::submitButton('保存总开关', ['class' => 'btn btn-primary']) ?>
                    <?php if (!$asModal): ?>
                        <?= Html::a('返回用户列表', ['index'], ['class' => 'btn btn-default']) ?>
                    <?php endif; ?>
                </div>
            <?= Html::endForm() ?>

            <hr>
            <h4>模型与中转 API</h4>
            <p class="text-muted">请填写已加入白名单的 HTTPS 地址。API Key 加密保存，不会回显。更换域名时请重新填写。</p>
            <div class="alert alert-warning"><strong>安全边界：</strong>模型只用于独立模拟实验，不会创建下注任务，也不会进入开奖、异常监控或号码监控队列。</div>
            <?= Html::beginForm(['save-ai-provider'], 'post', ['class' => 'ai-modal-form', 'csrf' => false]) ?>
                <?= Html::hiddenInput($request->csrfParam, $request->getCsrfToken()) ?>
                <div class="form-group">
                    <label for="ai-provider-protocol">接口协议</label>
                    <select id="ai-provider-protocol" class="form-control" name="AiProvider[protocol]">
                        <option value="responses" <?= $settings->protocol === 'responses' ? 'selected' : '' ?>>Responses API</option>
                        <option value="chat_completions" <?= $settings->protocol === 'chat_completions' ? 'selected' : '' ?>>Chat Completions 兼容接口</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="ai-provider-url">中转 API 地址</label>
                    <input id="ai-provider-url" class="form-control" name="AiProvider[base_url]" value="<?= Html::encode($settings->base_url) ?>" placeholder="https://api.example.com">
                </div>
                <div class="form-group">
                    <label for="ai-provider-model">模型名称</label>
                    <input id="ai-provider-model" class="form-control" name="AiProvider[model]" value="<?= Html::encode($settings->model) ?>" placeholder="填写供应商提供的模型 ID">
                </div>
                <div class="form-group">
                    <label for="ai-provider-key">API Key</label>
                    <input id="ai-provider-key" class="form-control" type="password" name="AiProvider[api_key]" autocomplete="new-password" placeholder="<?= $providerSettings['api_key_configured'] ? '已配置，留空保持不变' : '尚未配置' ?>">
                </div>
                <div class="form-group">
                    <label for="ai-provider-timeout">请求超时（秒）</label>
                    <input id="ai-provider-timeout" class="form-control" type="number" min="5" max="60" name="AiProvider[timeout_seconds]" value="<?= (int)$settings->timeout_seconds ?: 20 ?>">
                </div>
                <div class="form-group">
                    <label for="ai-provider-coverage">每位号码覆盖数</label>
                    <input id="ai-provider-coverage" class="form-control" type="number" min="5" max="9" name="AiProvider[coverage_size]" value="<?= $coverage ?>">
                    <p class="help-block">当前配置每期覆盖 <?= number_format($coverage ** 4) ?> 组。命中表现按相同覆盖数和统计基线比较。</p>
                </div>
                <div class="checkbox">
                    <label><input type="checkbox" name="AiProvider[simulation_enabled]" value="1" <?= (int)$settings->simulation_enabled === 1 ? 'checked' : '' ?>> 允许模拟实验持续跟进</label>
                </div>
                <div class="form-group">
                    <?= Html::submitButton('保存模型配置', ['class' => 'btn btn-primary']) ?>
                    <?= Html::a('查看模拟实验', ['ai-simulation'], ['class' => 'btn btn-default', 'style' => 'margin-left:8px']) ?>
                    <span class="text-muted" style="margin-left:10px" data-ai-provider-status><?= $providerSettings['provider_configured'] ? '配置完整，待实测' : '配置未完成' ?></span>
                </div>
            <?= Html::endForm() ?>
            <?= Html::beginForm(['save-ai-provider'], 'post', ['class' => 'ai-modal-form ai-test-saved', 'csrf' => false]) ?>
                <?= Html::hiddenInput($request->csrfParam, $request->getCsrfToken()) ?>
                <?= Html::hiddenInput('test_saved', '1') ?>
                <?= Html::submitButton('测试连接', ['class' => 'btn btn-info']) ?>
                <span class="help-block">仅测试已保存的配置，发送一次模拟样本，可能产生 API 费用。不会启动实验。</span>
            <?= Html::endForm() ?>
            <?php if ($asModal): ?>
                <div class="ai-provider-feedback alert" role="status" hidden></div>
            <?php endif; ?>
<?php if (!$asModal): ?>
        </div>
    </div>
</section>
<?php else: ?>
</div>
<?php endif; ?>
