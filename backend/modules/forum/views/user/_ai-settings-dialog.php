<?php

use yii\bootstrap\Modal;
use yii\helpers\Html;
use yii\helpers\Url;

echo Html::a('AI 分析设置', ['/forum/user/ai-settings'], [
    'class' => 'btn btn-xs btn-info',
    'id' => 'lucky5-ai-settings-trigger',
    'data-url' => Url::to(['/forum/user/ai-settings', 'modal' => '1']),
    'aria-haspopup' => 'dialog',
    'aria-controls' => 'lucky5-ai-settings-dialog',
]);

Modal::begin([
    'id' => 'lucky5-ai-settings-dialog',
    'size' => Modal::SIZE_LARGE,
    'header' => '<h4 class="modal-title" id="lucky5-ai-settings-title">AI 分析设置</h4>',
    'options' => ['aria-labelledby' => 'lucky5-ai-settings-title'],
    'closeButton' => ['aria-label' => '关闭', 'aria-hidden' => null],
]);
?>
<div class="lucky5-ai-settings-feedback alert" role="status" hidden></div>
<div class="lucky5-ai-settings-content"></div>
<?php Modal::end(); ?>
<?php
$this->registerJs(<<<'JS'
var aiSettingsDialog = $('#lucky5-ai-settings-dialog');
var aiSettingsContent = aiSettingsDialog.find('.lucky5-ai-settings-content');
var aiSettingsFeedback = aiSettingsDialog.find('.lucky5-ai-settings-feedback');
var aiSettingsRequest;

function showAiSettingsFeedback(message, success) {
    aiSettingsFeedback.toggleClass('alert-success', success).toggleClass('alert-danger', !success)
        .text(message).prop('hidden', false);
}

$('#lucky5-ai-settings-trigger').on('click', function (event) {
    if (typeof aiSettingsDialog.modal !== 'function') return;
    event.preventDefault();
    aiSettingsFeedback.prop('hidden', true);
    aiSettingsContent.text('正在加载设置…');
    aiSettingsDialog.modal('show');
    aiSettingsRequest = $.ajax({url: $(this).attr('data-url'), dataType: 'html', cache: false});
    aiSettingsRequest.done(function (html) {
        var content = $($.parseHTML(html)).filter('.ai-settings-modal-body');
        aiSettingsContent.empty();
        if (content.length === 1) {
            aiSettingsContent.append(content);
        } else {
            showAiSettingsFeedback('无法加载设置，请确认登录状态后重试。', false);
        }
    }).fail(function (xhr, status) {
        if (status === 'abort') return;
        aiSettingsContent.empty();
        showAiSettingsFeedback('无法加载设置，请稍后重试。', false);
    });
});

aiSettingsDialog.on('submit', '.ai-modal-form', function (event) {
    event.preventDefault();
    var form = $(this);
    var buttons = aiSettingsContent.find(':submit');
    if (buttons.filter(':disabled').length) return;
    buttons.prop('disabled', true);
    aiSettingsFeedback.prop('hidden', true);
    $.ajax({url: form.attr('action'), type: 'POST', data: form.serialize(), dataType: 'json'})
        .done(function (result) {
            if (result.status === 200) {
                form.find('[name="AiProvider[api_key]"]').val('');
                if (result.provider) {
                    form.find('[name="AiProvider[api_key]"]').attr('placeholder',
                        result.provider.api_key_configured ? '已配置，留空保持不变' : '尚未配置');
                    form.find('[data-ai-provider-status]').text(result.provider.provider_configured ? '配置完整，待实测' : '配置未完成');
                }
            }
            showAiSettingsFeedback(result.msg || '保存失败，请重试。', result.status === 200);
        }).fail(function () {
            showAiSettingsFeedback('保存请求未完成，请检查登录状态和连接后重试。', false);
        }).always(function () {
            buttons.prop('disabled', false);
        });
});

aiSettingsDialog.on('hide.bs.modal', function (event) {
    if (aiSettingsContent.find(':submit:disabled').length) event.preventDefault();
}).on('hidden.bs.modal', function () {
    if (aiSettingsRequest) aiSettingsRequest.abort();
    aiSettingsContent.empty();
    $('#lucky5-ai-settings-trigger').focus();
});
JS);
