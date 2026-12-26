<?php

use backend\models\thirdD\BetsBackend;
use backend\models\TzSystemsUsers;
use common\models\AdminModel;
use common\widgets\Alert;
use yii\helpers\Html;
use yii\grid\GridView;

/* @var $this yii\web\View */
/* @var $searchModel backend\models\searchs\TzSystemsUsers */
/* @var $dataProvider yii\data\ActiveDataProvider */
/* @var $schemeCapacities array */
/* @var $canEditSchemeLimits bool */
/* @var $canRevealCredentials bool */
/* @var $recentActiveAdmins array<int, true>|null */
$recentActiveAdmins = $recentActiveAdmins ?? null;
$recentActiveAdminCount = $recentActiveAdmins === null ? null : count($recentActiveAdmins);

$this->title = Yii::t('app', 'Tz Systems Users');
$this->params['breadcrumbs'][] = $this->title;
$aiEnabledUids = $aiEnabledUids ?? null;
$textValue = static function ($value) {
    $value = trim((string)$value);
    return $value === '' ? Html::tag('span', '-', ['class'=>'text-muted']) : Html::encode($value);
};
$summary = static function (array $rows) {
    $content = '';
    foreach ($rows as $row) {
        $content .= Html::tag('div',
            Html::tag('span', Html::encode($row[0]), ['class'=>'admin-summary-label']).
            Html::tag('div', $row[1], ['class'=>'admin-summary-value']),
            ['class'=>'admin-summary-line']
        );
    }

    return Html::tag('div', $content, ['class'=>'admin-summary']);
};
$credentialControl = static function ($id, string $field, string $label) {
    return Html::tag('span',
        Html::tag('span', '••••••', ['class' => 'credential-value', 'data-loaded' => '0']) . ' ' .
        Html::button('', [
            'type' => 'button',
            'class' => 'btn btn-default btn-xs credential-copy',
            'title' => '复制' . $label,
            'aria-label' => '复制' . $label,
            'style' => 'display:none',
        ]),
        ['class' => 'credential-control', 'data-id' => (int)$id, 'data-field' => $field]
    );
};
$credentialToggle = static function ($id) {
    return Html::button('查看凭证', [
        'type' => 'button',
        'class' => 'btn btn-default btn-xs credential-reveal',
        'title' => '显示盘口账号、密码和地址',
        'aria-label' => '显示盘口账号、密码和地址',
        'data-id' => (int)$id,
        'aria-pressed' => 'false',
    ]);
};
?>
<section class="tz-systems-users-index wrapper site-min-height">
    <!-- page start-->
    <?= Alert::widget() ?>
    <section class="panel">
        <header class="panel-heading">
            <?= Html::encode($this->title) ?>
            <?php if ($canEditSchemeLimits): ?>
                <span class="recent-active-admins" title="按最近 5 分钟内的后台操作日志估算，最多检查最近 1000 条；不是精确在线连接数">
                    近 5 分钟活跃账号：<strong><?= $recentActiveAdminCount === null ? '暂不可用' : (int)$recentActiveAdminCount ?></strong>
                    <small>日志估算</small>
                </span>
            <?php endif; ?>
            <span class="pull-right">
                <?php if ($canEditSchemeLimits): ?>
                    <?= Html::a('客户端日志', ['/forum/client-log/index'], ['class' => 'btn btn-sm btn-info']) ?>
                    <?= $this->render('_ai-settings-dialog') ?>
                <?php endif; ?>
                <?php $clientDownloadCompact = true; include dirname(__FILE__) . '/_client_download_links.php'; ?>
            </span>
        </header>
        <div class="panel-body">
            <?php if ($canEditSchemeLimits): ?>
                <div id="lucky5-ai-access-feedback" class="alert" role="status" hidden></div>
            <?php endif; ?>
            <div class="adv-table editable-table ">
                <!--div class="clearfix">
                    <div class="btn-group">
                        <?= Html::a(Yii::t('app', 'Create Tz Systems Users'), ['create'], ['class' => 'btn btn-success', 'style' => 'margin-bottom:15px;']) ?>
                    </div>
                </div-->

                <?php include(dirname(__FILE__).'/view_tab.php'); ?>
                <?php //echo $this->render('_search', ['model' => $searchModel]); ?>

                <?= GridView::widget([
                    'dataProvider' => $dataProvider,
                    #'filterModel' => $searchModel,
                    'columns' => [
                        ['class' => 'yii\grid\SerialColumn'],

                        //'id',
                        //'tz_system_id',
                        ['attribute' => 'uid_username', 'label'=>'UID/账号', 'headerOptions' => ['width' => '10%'],
                            'contentOptions'=>['class'=>'admin-summary-cell admin-login-cell'],
                            'format'=>'raw',
                            'value'=> function($model) use ($summary, $textValue, $aiEnabledUids, $canEditSchemeLimits, $recentActiveAdmins){
                                $options = [
                                    'class' => 'act-login',
                                    'data-id'=>$model->id,
                                    'data-uid'=>$model->uid,
                                    'data-username'=>$model->username, # 系统账号
                                    'data-ssl-mode'=>TzSystemsUsers::SSL_MODE_OPTIONS[(int)$model->ssl_mode] ?? '继承全局',
                                ];
                                $login = Html::a($textValue($model->username), 'javascript:;', $options);
                                $rows = [
                                    ['UID', $textValue($model->uid)],
                                    ['账号', $login],
                                ];
                                if ($canEditSchemeLimits) {
                                    $online = isset($recentActiveAdmins[(int)$model->uid]);
                                    $status = $recentActiveAdmins === null ? '未知' : ($online ? '在线' : '未活跃');
                                    $rows[] = ['状态', Html::tag('span', $status, [
                                        'class' => 'admin-activity' . ($online ? ' is-online' : ''),
                                        'title' => $recentActiveAdmins === null ? '活跃数据暂不可用' : '按近 5 分钟后台操作日志估算',
                                    ])];
                                }
                                if ($aiEnabledUids !== null) {
                                    $enabled = isset($aiEnabledUids[$model->uid]);
                                    $toggle = Html::button($enabled ? '关闭授权' : '一键开启', [
                                        'type' => 'button',
                                        'class' => 'btn btn-xs ' . ($enabled ? 'btn-success' : 'btn-warning') . ' lucky5-ai-access',
                                        'data-url' => \yii\helpers\Url::to(['/forum/user/toggle-ai-access', 'id' => (int)$model->uid]),
                                        'data-uid' => (int)$model->uid,
                                        'aria-label' => 'UID ' . (int)$model->uid . ' AI 授权',
                                        'aria-pressed' => $enabled ? 'true' : 'false',
                                    ]);
                                    $simulation = ' ' . Html::a('查看模拟', ['/forum/user/ai-simulation', 'uid' => (int)$model->uid], [
                                        'class' => 'btn btn-xs btn-info ai-simulation-link' . ($enabled ? '' : ' hidden'),
                                        'title' => '查看当前 AI 模拟实验记录',
                                    ]);
                                    $rows[] = ['AI', $toggle . $simulation];
                                }
                                return $summary($rows);
                            },
                        ],
                        ['attribute' => 'number_monitor_scheme_limit', 'label' => '号码监控额度', 'format' => 'raw',
                            'headerOptions' => ['class' => 'nm-limit-column', 'style' => 'width:120px'],
                            'contentOptions' => ['class' => 'admin-summary-cell nm-limit-column'],
                            'value' => function ($model) use ($summary, $schemeCapacities, $canEditSchemeLimits) {
                                $capacity = $schemeCapacities[(int)$model->uid] ?? [
                                    'scheme_count' => 0,
                                    'scheme_limit' => \backend\service\NumberMonitorService::DEFAULT_SCHEMES_PER_USER,
                                ];
                                $count = (int)$capacity['scheme_count'];
                                $limit = (int)$capacity['scheme_limit'];
                                $countClass = $count > $limit ? 'text-danger' : 'text-muted';
                                $rows = [['已用 / 上限', Html::tag('span', $count . ' / ' . $limit . ' 套', ['class' => $countClass])]];
                                if ($canEditSchemeLimits) {
                                    $form = Html::beginForm(['/forum/user/set-number-monitor-scheme-limit'], 'post', [
                                        'class' => 'nm-scheme-limit-form',
                                    ]);
                                    $form .= Html::hiddenInput(Yii::$app->request->csrfParam, Yii::$app->request->csrfToken);
                                    $form .= Html::hiddenInput('uid', (int)$model->uid);
                                    $form .= Html::input('number', 'max_scheme_count', $limit, [
                                        'min' => 1,
                                        'max' => \backend\service\NumberMonitorService::MAX_SCHEMES_PER_USER,
                                        'step' => 1,
                                        'required' => true,
                                        'class' => 'form-control input-sm',
                                        'aria-label' => 'UID ' . (int)$model->uid . ' 号码监控方案上限',
                                    ]);
                                    $form .= Html::submitButton('保存', ['class' => 'btn btn-primary btn-xs']);
                                    $form .= Html::endForm();
                                    $rows[] = ['调整上限', $form];
                                }
                                return $summary($rows);
                            },
                        ],
                        ['attribute' => 'account_summary', 'label'=>'盘口/账号', 'format'=>'raw',
                            'contentOptions'=>['class'=>'admin-summary-cell'],
                            'value'=> function($model) use ($summary, $textValue, $credentialControl, $credentialToggle, $canRevealCredentials){
                                $rows = [
                                    ['盘口', $textValue($model->sys_name)],
                                    ['账号', $canRevealCredentials ? $credentialControl($model->id, 'account', '盘口账号') : '无查看权限'],
                                    ['密码', $canRevealCredentials ? $credentialControl($model->id, 'password', '盘口密码') : '无查看权限'],
                                    ['地址', $canRevealCredentials ? $credentialControl($model->id, 'ssc_domain', '盘口地址') : '无查看权限'],
                                ];
                                if ($canRevealCredentials) {
                                    $rows[] = ['凭证', $credentialToggle($model->id)];
                                }
                                if ((int)Yii::$app->user->id === 1 && Yii::$app->user->identity
                                    && (int)Yii::$app->user->identity->status === 10) {
                                    $confirmMessage = '确认初始化该盘口账号？系统余额、盈亏及账号止盈止损将归零，盘口填写信息和该盘口的下注记录、异常任务及专属计划将清除。共用计划仅移除该盘口。此操作无法撤销。';
                                    $initForm = Html::beginForm(
                                        ['/forum/user/initialize-account', 'id' => (int)$model->id],
                                        'post',
                                        ['class' => 'initialize-account-form', 'onsubmit' => 'return confirm(' . json_encode($confirmMessage, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) . ');']
                                    );
                                    $initForm .= Html::submitButton('初始化账号', ['class' => 'btn btn-warning btn-xs']);
                                    $initForm .= Html::endForm();
                                    $rows[] = ['操作', $initForm];
                                }
                                return $summary($rows);
                            },
                        ],
                        ['attribute' => 'account_status', 'label'=>'余额/状态', 'format'=>'raw',
                            'contentOptions'=>['class'=>'admin-summary-cell'],
                            'value'=> function($model) use ($summary, $textValue){
                                $balance = Html::a(
                                    $textValue($model->balance ?: '0.00'), '#',
                                    ['id'=>'balance_'.$model->id]
                                );
                                $profitClass = $model->current_profits >= 0 ? 'text-success' : 'text-danger';
                                $balance .= ' '.Html::tag('span', '['.Html::encode($model->current_profits).']',
                                    ['class'=>$profitClass]);
                                $statusValue = $model->status == 1 ? '已启用' : '已禁用';
                                $statusClass = $model->status == 1 ? 'text-success' : 'text-danger';
                                $statusUrl = '/forum/user/switch-tz-system-status?id='.$model->id.'&status='.($model->status == 1 ? 0 : 1);
                                $status = Html::a(Html::tag('span', $statusValue, ['class'=>$statusClass]), $statusUrl,
                                    ['title'=>'开通系统权限', 'alt'=>$model->status == 1 ? '点击禁用' : '点击启用']);
                                $desc = empty($model->desc)
                                    ? Html::tag('span', '正常', ['class'=>'text-success'])
                                    : Html::tag('span', Html::encode($model->desc), ['class'=>'text-danger']);
                                return $summary([
                                    ['余额', $balance],
                                    ['状态', $status],
                                    ['说明', $desc],
                                    ['到期', \backend\service\UserService::accountIsExpireDesc($model->uid, $model->tz_system_id)],
                                ]);
                            },
                        ],
                        ['attribute' => 'proxy_summary', 'label'=>'代理', 'format'=>'raw',
                            'contentOptions'=>['class'=>'admin-summary-cell'],
                            'value'=>function($model) use ($summary){
                                $flag = static function ($enabled) {
                                    return Html::tag('span', $enabled ? '是' : '否',
                                        ['class'=>$enabled ? 'text-success' : 'text-danger']);
                                };
                                $proxyEnabled = (int)$model->is_use_proxy === 1;
                                $proxyUrl = '/forum/user/switch-proxy?id='.$model->id.'&status='.($proxyEnabled ? 0 : 1);
                                $loginUrl = '/forum/user/switch-proxy-scene?id='.$model->id.'&field=is_proxy_login';
                                $betUrl = '/forum/user/switch-proxy-scene?id='.$model->id.'&field=is_proxy_bet';
                                $provider = $proxyEnabled
                                    ? (TzSystemsUsers::PROXY_TYPE_OPTIONS[(int)$model->proxy_type] ?? '原代理')
                                    : '直连';
                                if((int)$model->proxy_type === 4 && method_exists($model, 'hasAttribute')
                                    && $model->hasAttribute('proxy_node_port') && (int)$model->proxy_node_port > 0){
                                    $provider .= ' · 节点 '.(int)$model->proxy_node_port;
                                }
                                $isAdmin = (int)Yii::$app->user->id === 1
                                    && Yii::$app->user->identity && (int)Yii::$app->user->identity->status === 10;
                                $providerHtml = Html::encode($provider);
                                if($isAdmin){
                                    $providerHtml .= ' '.Html::a('代理设置',
                                        ['/forum/proxy-nodes/index', 'id'=>$model->id],
                                        ['class'=>'btn btn-default btn-xs']);
                                }
                                $rows = [
                                    ['总开关', Html::a($flag($proxyEnabled), $proxyUrl,
                                        ['title'=>'开通使用代理IP', 'alt'=>$proxyEnabled ? '点击禁用' : '点击启用'])],
                                    ['登录', Html::a($flag((int)$model->is_proxy_login === 1), $loginUrl,
                                        ['title'=>'登录接口是否走代理'])],
                                    ['接口', Html::a($flag((int)$model->is_proxy_bet === 1), $betUrl,
                                        ['title'=>'非登录/下注接口是否走代理'])],
                                ];
                                if($isAdmin){
                                    $rows[] = ['代理商', $providerHtml];
                                }
                                return $summary($rows);
                            },
                        ],
                        ['attribute' => 'runtime_summary', 'label'=>'运行配置', 'format'=>'raw',
                            'contentOptions'=>['class'=>'admin-summary-cell'],
                            'value'=>function($model) use ($summary){
                                $flag = static function ($enabled) {
                                    return Html::tag('span', $enabled ? '是' : '否',
                                        ['class'=>$enabled ? 'text-success' : 'text-danger']);
                                };
                                $tls = Html::dropDownList(
                                    'ssl_mode_'.$model->id,
                                    (int)$model->ssl_mode,
                                    TzSystemsUsers::SSL_MODE_OPTIONS,
                                    [
                                        'class'=>'form-control input-sm ssl-mode-select',
                                        'data-id'=>$model->id,
                                        'data-saved-value'=>(int)$model->ssl_mode,
                                        'title'=>'该盘口账号的TLS连接模式',
                                    ]
                                );
                                $isLocal = (int)$model->is_local_bet !== BetsBackend::BET_TYPE_SERVER_API;
                                $betLocation = $this->render('_bet_location', ['model'=>$model, 'isLocal'=>$isLocal, 'size'=>'xs']);
                                $followUrl = '/forum/user/switch-field-status?id='.$model->id.'&field=follow_status&status='.($model->follow_status ? 0 : 1);
                                $follow = Html::a($flag((int)$model->follow_status === 1), $followUrl,
                                    ['title'=>'自动跟开启']);
                                $autoLoginValue = (int)$model->is_auto_login === 1;
                                $autoLogin = $flag($autoLoginValue);
                                if($isLocal && !$autoLoginValue){
                                    $autoLogin = Html::tag('span', $autoLogin, ['title'=>'本地电脑下注不启用自动登']);
                                }else{
                                    $autoLoginUrl = '/forum/user/switch-auto-login?id='.$model->id.'&status='.($autoLoginValue ? 0 : 1);
                                    $autoLogin = Html::a($autoLogin, $autoLoginUrl, ['title'=>'自动登陆开启']);
                                }
                                $autoBetValue = (int)$model->is_auto_bet === 1;
                                $autoBetUrl = '/forum/user/switch-auto-bet-status?id='.$model->id.'&status='.($autoBetValue ? 0 : 1);
                                $autoBet = Html::a($flag($autoBetValue), $autoBetUrl, ['title'=>'自动下注脚本开启']);
                                $rows = [
                                    ['TLS', $tls],
                                    ['下注', $betLocation],
                                    ['自动跟', $follow],
                                    ['自动登', $autoLogin],
                                    ['自动下', $autoBet],
                                ];
                                $identity = Yii::$app->user->identity;
                                $canEditAll = $identity && (int)$identity->id === 1
                                    && (int)$identity->user_type === AdminModel::USER_TYPE_SUPER_ADMIN;
                                // The page can be rendered against an older release/model during an
                                // atomic rollout. Do not let an optional account-level feature break
                                // the whole administrator list when its model method is unavailable.
                                if (method_exists($model, 'supportsFourFixedRequestMode')
                                    && $model->supportsFourFixedRequestMode() && $identity
                                    && (int)$identity->status === AdminModel::STATUS_ACTIVE
                                    && ($canEditAll || (int)$identity->id === (int)$model->uid)) {
                                    $rows[] = ['四定兼容', $this->render('../tz-systems-users/_four_fixed_request_mode', ['model' => $model])];
                                }
                                return $summary($rows);
                            },
                        ],
                        ['attribute' => 'follow_summary', 'label'=>'跟投/时间', 'format'=>'raw',
                            'contentOptions'=>['class'=>'admin-summary-cell'],
                            'value'=> function($model) use ($summary, $textValue){
                                $follow = $model->flow_wp_accounts
                                    ? '['.$model->flow_wp_player_bs.'倍]正:'.$model->flow_wp_accounts : '';
                                $follow .= $model->flow_op_accounts
                                    ? ' ['.$model->flow_op_player_bs.'倍]反:'.$model->flow_op_accounts : '';
                                $updatedAt = (string)$model->update_time;
                                $updatedAt = $updatedAt === '' ? '' : substr($updatedAt, 5, -3);
                                return $summary([
                                    ['账号', $textValue($follow)],
                                    ['更新', $textValue($updatedAt)],
                                ]);
                            },
                        ],
                        //'updated_at',
                        //'update_time',

                        //['class' => 'yii\grid\ActionColumn'],
                    ],
                ]); ?>
            </div>
        </div>
    </section>
    <!-- page end-->
</section>
<script src="/statics/js/jquery-2.0.3.js"></script>
<?php include(dirname(__FILE__).'/user-renew.php'); ?>
<?php include(dirname(__FILE__).'/act-user-login.php'); ?>

<?php
if ($aiEnabledUids !== null) {
    $this->registerJsVar('lucky5AiAccessCsrf', [Yii::$app->request->csrfParam => Yii::$app->request->getCsrfToken()]);
    $this->registerJs(<<<'JS'
$(document).on('click', '.lucky5-ai-access', function () {
    var button = $(this);
    var uid = button.attr('data-uid');
    var buttons = $('.lucky5-ai-access[data-uid="' + uid + '"]');
    var enabled = button.attr('aria-pressed') !== 'true';
    var feedback = $('#lucky5-ai-access-feedback');
    feedback.prop('hidden', true);
    buttons.prop('disabled', true);
    $.ajax({
        url: button.attr('data-url'),
        type: 'POST',
        dataType: 'json',
        data: $.extend({}, lucky5AiAccessCsrf, {enabled: enabled ? '1' : '0'})
    }).done(function (result) {
        if (result && result.status === 200 && result.data && String(result.data.id) === uid) {
            buttons.attr('aria-pressed', result.data.enabled ? 'true' : 'false')
                .text(result.data.enabled ? '关闭授权' : '一键开启')
                .toggleClass('btn-success', !!result.data.enabled)
                .toggleClass('btn-warning', !result.data.enabled);
            buttons.siblings('.ai-simulation-link').toggleClass('hidden', !result.data.enabled);
            feedback.removeClass('alert-danger').addClass('alert-success').text(result.msg).prop('hidden', false);
        } else {
            feedback.removeClass('alert-success').addClass('alert-danger').text('授权保存失败，请重试').prop('hidden', false);
        }
    }).fail(function () {
        feedback.removeClass('alert-success').addClass('alert-danger').text('授权请求未完成，请刷新页面确认状态').prop('hidden', false);
    }).always(function () {
        buttons.prop('disabled', false);
    });
});
JS);
}
$this->registerJsVar('tzCredentialCsrfToken', Yii::$app->request->csrfToken);
$this->registerJs(<<<'JS'
$(document).on('click', '.credential-reveal', function () {
    var button = $(this);
    var id = button.data('id');
    var controls = $('.credential-control[data-id="' + id + '"]');
    var values = controls.find('.credential-value');
    var copies = controls.find('.credential-copy');
    if (values.length && values.first().data('loaded') === 1) {
        values.text('••••••').removeData('secret').data('loaded', 0).data('visible', 0);
        copies.hide();
        button.attr('aria-pressed', 'false').text('查看凭证')
            .attr('title', '显示盘口账号、密码和地址')
            .attr('aria-label', '显示盘口账号、密码和地址');
        return;
    }

    if (window.location.protocol !== 'https:') {
        alert('盘口凭证仅允许通过 HTTPS 安全连接查看。请使用 https://xl.ylcaizhan.com/ 登录后台后重试。');
        return;
    }

    button.prop('disabled', true);
    $.ajax({
        url: '/forum/user/reveal-tz-credential',
        method: 'POST',
        dataType: 'json',
        data: {
            _csrf: tzCredentialCsrfToken,
            id: id,
            fields: ['account', 'password', 'ssc_domain']
        }
    }).done(function (result) {
        var credentialValues = result && result.values;
        if (!result || Number(result.status) !== 200 || !credentialValues || typeof credentialValues !== 'object') {
            alert('凭证接口返回格式异常，请刷新页面后重试');
            return;
        }
        var missingFields = [];
        controls.each(function () {
            var control = $(this);
            var field = String(control.data('field') || '');
            var value = control.find('.credential-value');
            var hasField = Object.prototype.hasOwnProperty.call(credentialValues, field);
            var secret = hasField && credentialValues[field] !== null
                ? String(credentialValues[field]) : '';
            if (!hasField) {
                missingFields.push(String(control.closest('.admin-summary-line').find('.admin-summary-label').text() || field));
                value.text('未返回').addClass('credential-value-missing');
            } else if (secret === '') {
                value.text('未配置').removeClass('credential-value-missing');
            } else {
                value.text(secret).removeClass('credential-value-missing');
            }
            value.data('loaded', 1).data('visible', 1);
            if (secret !== '') {
                value.data('secret', secret);
            } else {
                value.removeData('secret');
            }
            control.find('.credential-copy').toggle(secret.length > 0);
        });
        if (missingFields.length) {
            alert('部分凭证字段未由接口返回：' + missingFields.join('、') + '。请刷新页面后重试。');
        }
        button.attr('aria-pressed', 'true').text('隐藏凭证')
            .attr('title', '隐藏盘口账号、密码和地址')
            .attr('aria-label', '隐藏盘口账号、密码和地址');
    }).fail(function (xhr) {
        var status = xhr && xhr.status ? '（HTTP ' + xhr.status + '）' : '';
        alert('凭证读取失败' + status + '。请确认使用 HTTPS 后台登录，并确认账号有权限。');
    }).always(function () {
        button.prop('disabled', false);
    });
});

$(document).on('click', '.credential-copy', function () {
    var button = $(this);
    var value = button.closest('.credential-control').find('.credential-value');
    var secret = String(value.data('secret') || '');
    if (!secret) {
        alert('没有可复制的内容');
        return;
    }
    function copied() {
        var originalTitle = button.attr('title');
        button.attr('title', '已复制');
        setTimeout(function () { button.attr('title', originalTitle); }, 1200);
    }
    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(secret).then(copied).catch(function () {
            copyFallback(secret, copied);
        });
        return;
    }
    copyFallback(secret, copied);
});

function copyFallback(value, callback) {
    var input = $('<textarea>').val(value).css({position: 'fixed', opacity: 0}).appendTo('body');
    input[0].focus();
    input[0].select();
    try {
        if (!document.execCommand('copy')) {
            alert('复制失败，请手动选择内容');
        } else {
            callback();
        }
    } catch (error) {
        alert('复制失败，请手动选择内容');
    }
    input.remove();
}

$(document).on('change', '.ssl-mode-select', function () {
    var select = $(this);
    var oldValue = select.data('saved-value');
    select.prop('disabled', true);
    $.post('/forum/tz-systems-users/set-ssl-mode', {
        id: select.data('id'),
        ssl_mode: select.val()
    }, function (rst) {
        if (rst.status === 200) {
            select.data('saved-value', select.val());
            $('.act-login[data-id="' + select.data('id') + '"]')
                .data('ssl-mode', rst.ssl_mode_label)
                .attr('data-ssl-mode', rst.ssl_mode_label);
            return;
        }
        select.val(oldValue);
        alert(rst.msg || 'TLS模式保存失败');
    }, 'json').fail(function () {
        select.val(oldValue);
        alert('TLS模式保存失败');
    }).always(function () {
        select.prop('disabled', false);
    });
});
JS
);
$this->registerCss(<<<'CSS'
.tz-systems-users-index .admin-activity { color:#626d78; white-space:nowrap; }
.tz-systems-users-index .admin-activity::before { content:'';display:inline-block;width:7px;height:7px;border-radius:50%;margin-right:5px;background:currentColor;vertical-align:1px; }
.tz-systems-users-index .admin-activity.is-online { color:#087649; font-weight:600; }
.tz-systems-users-index .grid-view {
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
}
.tz-systems-users-index .grid-view th,
.tz-systems-users-index .grid-view td {
    vertical-align: top;
}
.tz-systems-users-index .admin-summary-cell {
    min-width: 132px;
}
.tz-systems-users-index .admin-login-cell {
    min-width: 72px;
    white-space: nowrap;
}
.tz-systems-users-index .admin-summary {
    line-height: 1.65;
    min-width: 118px;
}
.tz-systems-users-index .nm-limit-column {
    width: 140px;
    min-width: 122px;
    max-width: 160px;
    box-sizing: border-box;
}
.tz-systems-users-index .nm-limit-column .admin-summary {
    min-width: 0;
    width: 100%;
}
.tz-systems-users-index .nm-limit-column .admin-summary-value {
    flex: 1 1 0;
}
.tz-systems-users-index .nm-limit-column .nm-scheme-limit-form {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    width: 100%;
    min-width: 0;
}
.tz-systems-users-index .initialize-account-form {
    display: inline-block;
    margin: 0;
}
.tz-systems-users-index .admin-summary-line {
    display: flex;
    align-items: flex-start;
    gap: 4px;
    white-space: normal;
}
.tz-systems-users-index .admin-summary-label {
    color: #888;
    flex: 0 0 42px;
    white-space: nowrap;
}
.tz-systems-users-index .admin-summary-value {
    min-width: 0;
    white-space: normal;
    overflow-wrap: anywhere;
}
.tz-systems-users-index .admin-summary .btn {
    margin: 1px 2px 1px 0;
}
.tz-systems-users-index .credential-control {
    display: inline-flex;
    align-items: center;
    gap: 3px;
    min-height: 22px;
}
.tz-systems-users-index .credential-reveal {
    min-width: 72px;
    touch-action: manipulation;
}
.tz-systems-users-index .credential-value {
    display: inline-block;
    min-width: 50px;
    overflow-wrap: anywhere;
}
.tz-systems-users-index .credential-value-missing {
    color: #a94442;
    font-style: italic;
}
.tz-systems-users-index .credential-reveal::before {
    content: "";
}
.tz-systems-users-index .credential-reveal::after {
    font-family: "Glyphicons Halflings";
    content: "\e105";
}
.tz-systems-users-index .credential-reveal[aria-pressed="true"]::after {
    content: "\e106";
}
.tz-systems-users-index .credential-copy::after {
    font-family: "Glyphicons Halflings";
    content: "\e205";
}
.tz-systems-users-index .recent-active-admins {
    display: inline-block;
    margin-left: 16px;
    color: #5b6573;
    font-size: 13px;
}
.tz-systems-users-index .recent-active-admins strong {
    color: #238443;
    font-size: 15px;
}
.tz-systems-users-index .recent-active-admins small {
    color: #8993a1;
}
.tz-systems-users-index .nm-scheme-limit-form {
    display: flex;
    align-items: center;
    gap: 4px;
}
.tz-systems-users-index .nm-limit-column .nm-scheme-limit-form .form-control {
    width: 100%;
    min-width: 0;
    max-width: 100%;
    box-sizing: border-box;
    padding: 3px 5px;
}
.tz-systems-users-index .nm-scheme-limit-form .btn {
    white-space: nowrap;
    min-width: 0;
    justify-self: start;
}
@media (max-width: 767px) {
    .tz-systems-users-index .panel-body {
        padding: 10px;
    }
    .tz-systems-users-index .grid-view table {
        min-width: 760px;
        margin-bottom: 0;
        font-size: 12px;
    }
    .tz-systems-users-index .grid-view th,
    .tz-systems-users-index .grid-view td {
        padding: 6px 5px;
    }
    .tz-systems-users-index .admin-summary-cell {
        min-width: 142px;
        max-width: 220px;
    }
    .tz-systems-users-index .grid-view th.nm-limit-column,
    .tz-systems-users-index .grid-view td.nm-limit-column {
        width: 136px !important;
        min-width: 122px !important;
        max-width: 150px !important;
    }
    .tz-systems-users-index .nm-limit-column .admin-summary-line {
        gap: 2px;
    }
    .tz-systems-users-index .nm-limit-column .admin-summary-label {
        flex-basis: 38px;
    }
    .tz-systems-users-index .admin-login-cell {
        min-width: 74px;
    }
    .tz-systems-users-index .admin-summary .form-control {
        max-width: 126px;
        min-width: 96px;
        padding: 3px 5px;
        font-size: 12px;
    }
}
CSS
);
?>
