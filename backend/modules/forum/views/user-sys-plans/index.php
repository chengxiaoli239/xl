<link rel="stylesheet" href="/vendors/layui/2.5.4/css/layui.css?v=2020">
<link rel="stylesheet" href="/css/layui/global.css?v={{STATIC_VERSION}}">
<link rel="stylesheet" href="//at.alicdn.com/t/font_1529192_39xhl8um9u9.css">
<script type="text/javascript" src="/vendors/layui-layer/3.1.1/layer.js"></script>
<script type="text/javascript" src="/vendors/layui/2.4.5/layui.js"></script>
<script type="text/javascript" src="/vendors/atrtemplate/4.13.2/template-web.js"></script>
<script type="text/javascript" src="/statics/js/jquery-2.0.3.js"></script>
<script type="text/javascript" src="/js/layui/global.js?v={{STATIC_VERSION}}"></script>
<script type="text/javascript" src="/js/common.js?v={{STATIC_VERSION}}"></script>
<style>
.red-text {
    color: red;              /* 字体颜色为红色 */
    font-size: 14px;        /* 字体大小为12号 */
    background-color: white; /* 背景颜色为白色 */
}
/* 悬浮方块按钮 */
.chat-trigger {
    position: fixed;
    right: 20px;
    top: 50%;
    width: 50px;
    height: 50px;
    background: #1E9FFF;
    border-radius: 4px;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: move;
    box-shadow: 0 2px 12px rgba(0,0,0,0.15);
    z-index: 1000;
    transition: transform 0.2s, opacity 0.3s;
}

.chat-trigger i {
    color: #fff;
    font-size: 24px;
}

.chat-trigger.hidden {
    opacity: 0;
    pointer-events: none;
}

/* 聊天窗口样式优化 */
.deepseek-chat {
     position: fixed;
    display: none;
    opacity: 0;
    right: 20px;
    top: 50%;
    transform: translateY(-50%);
    width: 400px; /* PC端更宽的聊天窗口 */
    height: 70vh; /* 适应屏幕高度 */
    max-height: 800px;
    background: #fff;
    border-radius: 8px;
    box-shadow: 0 4px 20px rgba(0,0,0,0.15);
    z-index: 1001;
    transition: opacity 0.3s;
}



.deepseek-chat.active {
    right: 0;
    display: block;
}

.chat-header {
    padding: 15px 20px;
    background: #1E9FFF; /* 深色背景 */
    border-radius: 8px 8px 0 0;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.chat-header span {
    color: #fff;
    font-size: 16px;
    font-weight: 500;
}

.chat-close {
    width: 32px;
    height: 32px;
    border-radius: 50%;
    background: rgba(255,255,255,0.2);
    border: none;
    color: #fff;
    font-size: 20px;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
}


.chat-close:hover {
    background: rgba(255,255,255,0.3);
}

/* 移动端适配 */
@media (max-width: 768px) {
    .deepseek-chat {
        width: 90%;
        height: 80vh;
        right: 5%;
        left: 5%;
    }
}


.chat-body {
    height: calc(100% - 65px);
    display: flex;
    flex-direction: column;
}

.chat-messages {
    flex: 1;
    overflow-y: auto;
    padding: 20px;
    background: #f8f9fa;
}

.chat-input-container {
    padding: 15px;
    border-top: 1px solid #eee;
    background: #fff;
    border-radius: 0 0 8px 8px;
}

.chat-input-wrapper {
    display: flex;
    gap: 10px;
}

#userInput {
    flex: 1;
    height: 40px;
    padding: 8px 12px;
    border: 1px solid #ddd;
    border-radius: 4px;
    resize: none;
    font-size: 14px;
}

.send-button {
    width: 80px;
    height: 40px;
    background: #1E9FFF;
    color: #fff;
    border: none;
    border-radius: 4px;
    cursor: pointer;
    font-size: 14px;
    transition: background 0.3s;
}

.send-button:hover {
    background: #0d8aff;
}
</style>
<?php

use backend\models\PlanStaticProfits;
use backend\service\SscDataService;
use yii\helpers\Html;
use yii\helpers\Url;
use yii\grid\GridView;
use yii\helpers\BaseStringHelper;
use backend\service\PlanProfitStatGroupService;
use common\widgets\Alert;

/* @var $this yii\web\View */
/* @var $searchModel backend\models\searchs\UserSysPlans */
/* @var $dataProvider yii\data\ActiveDataProvider */
$this->title = Yii::t('app', 'User Sys Plans');
$this->params['breadcrumbs'][] = $this->title;
$lottery_type_name = \common\service\CommonService::getLotteryName($lottery_type);
$planSummary = static function (array $rows) {
    $content = '';
    foreach ($rows as $row) {
        $content .= Html::tag('div',
            Html::tag('span', Html::encode($row[0]), ['class' => 'plan-summary-label']).
            Html::tag('span', $row[1], ['class' => 'plan-summary-value']),
            ['class' => 'plan-summary-line']
        );
    }
    return Html::tag('div', $content, ['class' => 'plan-summary']);
};
$planValue = static function ($value) {
    return trim((string)$value) === '' ? Html::tag('span', '-', ['class' => 'text-muted']) : Html::encode($value);
};
$isSuperAdmin = (int)Yii::$app->user->id === 1;
$columns = array_merge(
    [
        ['class' => 'yii\grid\CheckboxColumn', 'headerOptions'=>['width'=>'2%']],

        ['attribute' => 'plan_summary','headerOptions'=>['width'=>'18%'],'label'=>'计划/类型',
            'format'=>'raw',
            'contentOptions' => ['class'=>'plan-summary-cell'],
            'value' => function($model) use ($planSummary, $planValue, $isSuperAdmin, $statOwnerUid, $planGroupUiByPlanId, $statIndexBase, $currentIdsNorm) {
                $playWayArr = [1=>'二字定', 2=>'三字定', 3=>'四字定', 4=>'一字定', 6=>'X字现'];
                $url = '/forum/betting-records/index?BettingRecords[plan_id]='.$model->id;
                $remark = '<br>'.Html::a($model->remark?'[备:'.$model->remark.']':'[备注]', 'javascript:;', ['class'=>'set_remark_pop', 'id'=>'remark_plan_id_'.$model->id, 'data-id'=>$model->id, 'data-remark'=>$model->remark]);
                $plan = ($playWayArr[$model->playway] ?? '-').'['.Html::a($model->id, $url).']'.$remark;
                $typeName = '';
                if($model->playway == 2 && in_array($model->tz_type, [1,2,3])){
                    $typeName = [1=>'大小单双三字定', 2=>'大小三字定', 3=>'单双三字定'][$model->tz_type];
                }elseif(in_array($model->playway, [1,2,3,4]) || in_array($model->tz_type, Yii::$app->params['IMPORT_CODES_TYPES'])){
                    $typeName = \backend\service\BetService::getTypeNameByTzType($model->tz_type);
                }
                if(in_array($model->tz_type, Yii::$app->params['IS_XIAN'])){
                    $typeName = [36=>'二字现', 17=>'三字现', 37=>'四字现'][$model->tz_type] ?? $typeName;
                }
                $type = str_replace('三定-', '', str_replace('四定-', '', $typeName));
                $planType = \backend\service\TzService::getTzPlanTypes($model->plan_type).'_';
                $testUrl = "/forum/user-sys-plans/switch-test?id=".$model->id.'&status='.(int)$model->is_test;
                $planType .= $model->is_test
                    ? Html::a("<font color='gray'><strong>模拟</strong></font>", $testUrl, ['title' => '切换真实'])
                    : Html::a("<font color='green'><strong>真实</strong></font>", $testUrl, ['title' => '切换模拟']);
                $rows = [
                    ['计划', $plan],
                    ['类型', $planValue($type)],
                    ['计划类', $planType],
                ];
                if($isSuperAdmin){
                    $rows[] = ['账号', Html::a($planValue($model->account), '/forum/user-sys-plans/index?UserSysPlans[account]='.$model->account)];
                }
                if ($statOwnerUid !== null) {
                    $groupInfo = $planGroupUiByPlanId[$model->id] ?? null;
                    if (!$groupInfo) {
                        $rows[] = ['分组', Html::tag('span', '—', ['class' => 'text-muted'])];
                    } else {
                        $groupActive = $currentIdsNorm !== '' && $currentIdsNorm === $groupInfo['ids_normalized'];
                        $groupParams = $statIndexBase;
                        if (!$groupActive && $groupInfo['ids_normalized'] !== '') {
                            $groupParams['UserSysPlans[ids]'] = $groupInfo['ids_normalized'];
                        }
                        $groupLink = Html::a(Html::encode($groupInfo['name']), Url::to($groupParams), [
                            'title' => $groupActive ? '再次点击取消分组筛选' : '按该分组内计划在列表中筛选',
                        ]);
                        $groupLink .= ' '.Html::a('×', 'javascript:;', [
                            'class' => 'profit-stat-remove-plan text-danger',
                            'data-plan-id' => (int)$model->id,
                            'title' => '移出分组',
                        ]);
                        $rows[] = ['分组', $groupLink];
                    }
                }
                return $planSummary($rows);
            }
        ],
        ['attribute' => 'direction_status','label'=>'正/反/状态',
            'contentOptions' => ['class'=>'plan-summary-cell direction-status-summary'],
            'format'=>'raw',
            'value' => function($model) use ($planSummary) {
                $buy_type_Arr = [0=>'反买', 1=>'正买'];
                $txt = $buy_type_Arr[$model->buy_type];
                $url0 = "/forum/user-sys-plans/switch-buy-type?id=".$model->id.'&status=1'; # 切换正买
                $url1 = "/forum/user-sys-plans/switch-buy-type?id=".$model->id.'&status=0'; # 切换反买
                if($model->tz_type==22){  # 四定单双
                    $buyType = '';
                }elseif($model->buy_type == 1){
                    $txt = "<font color='green'>$txt</font>" ;
                    $buyType = Html::a($txt, $url1, ['title' => '切换反买']);
                }else{
                    $txt = "<font color='red'>$txt</font>";
                    $buyType = Html::a($txt, $url0, ['title' => '切换正买']);
                }
                $statusUrl = "/forum/user-sys-plans/switch-status?id=".$model->id.'&status='.(int)!$model->status;
                if($model->status == 1){
                    $status = Html::a("<font color='green'>已开启</font>", $statusUrl, ['title' => '点击关闭']);
                }else{
                    $status = Html::a("<font color='red'>已关闭</font>", $statusUrl, ['title' => '点击开启']);
                }
                $triggerHz = json_decode((string)$model->hz_Arr, true) ?: [];
                $waitingReason = $triggerHz['three_indefinite_trigger']['waiting_reason'] ?? '';
                if ($waitingReason !== '') {
                    $status .= Html::tag('div', Html::encode($waitingReason), ['class' => 'text-warning']);
                }
                return $planSummary([
                    ['方向', $buyType],
                    ['状态<br>', $status.'<i class="icon-refresh"></i>'],
                ]);
            }
        ],
        ['attribute' => 'money_profit','headerOptions'=>['width'=>'14%'],'label'=>'倍数/盈利',
            'contentOptions' => ['class'=>'plan-summary-cell'],
            'format'=>'raw',
            'value' => function($model) use ($planSummary, $planValue) {
                if(in_array($model->plan_type,[1, 3]) OR ($model->take_profits>0 OR $model->stop_loss)){
                    $currentProfits = PlanStaticProfits::find()->select(['cut_profits'])->where(['plan_id'=>$model->id])->scalar()?:0.00;
                    $txt = '止盈:'.floatval($model->take_profits)." 止损:".floatval($model->stop_loss) .' 当前:<font data-profits="'.$currentProfits.'" color="'.(($model->current_profits>0)?'green':($model->current_profits<0?'red':'')).'">'.round($currentProfits, 2).'</font>' ;
                }else{
                    $txt = '';
                }
                return $planSummary([
                    ['倍数', $planValue($model->single)],
                    ['盈利', $txt === '' ? $planValue('') : $txt],
                ]);
            }
        ],
        ['attribute' => 'tz_type','label'=>'操作', 'headerOptions'=>['width'=>'18%'],
            'contentOptions' => ['class'=>'plan-operation-cell'],
            'format'=>'raw',
            'value' => function($model) use ($isSuperAdmin) {
                $url = "/forum/user-sys-plans/tz-now?id=".$model->id; # 立即下注
                $links = \backend\service\plans\ThreeIndefiniteTriggerRuntime::enabled($model)
                    ? [Html::tag('span', '随开奖单期触发', ['class' => 'text-muted', 'title' => '仅在符合条件的下一期自动生成一次任务'])]
                    : [Html::a('立即下注', $url, ['title' => '立即下注'.$model->id,'alt'=>$model->id])];
                if(in_array($model->plan_type,[1, 3]) OR ($model->take_profits>0 OR $model->stop_loss)){
                    $url1 = "/forum/user-sys-plans/re-calculate-profits?id=".$model->id; # 重新计算盈利
                    $links[] = Html::a('重算盈利', $url1, ['title' => '重算盈利'.$model->id,'alt'=>$model->id]);
                }
                $links[] = Html::a('每期盈利', ['period-profits', 'id' => $model->id], ['title' => '查看计划每期盈利记录', 'target' => '_blank']);
                if ($isSuperAdmin) {
                    $links[] = Html::a('复制计划', 'javascript:;', [
                        'class' => 'plan-copy-open',
                        'data-plan-id' => (int)$model->id,
                        'title' => '复制到其他账号，新计划为关闭的测试计划',
                    ]);
                }
                return Html::tag('div', implode('<br>', $links), ['class' => 'plan-operation-links']);
            }
        ],
        //'tz_sites',
        ['attribute' => 'tz_sites','label'=>'站点',#'headerOptions'=>['width'=>'5%'],
            'value' => function($model) {
                $site_ids = explode(',',$model->tz_sites);
                $str = '';
                foreach ($site_ids as $site_id){
                    $str .= ','.\backend\models\TzSystems::findOne($site_id)->name;
                }
                return trim($str,',');
            }
        ]
    ],
    [
        ['attribute' => 'extension_time','label'=>'扩展/时间',
            'contentOptions' => ['class'=>'plan-summary-cell'],
            'format'=>'raw',
            'value' => function($model) use ($planSummary, $planValue) {
                $str = '';
                $title = '';
                $desc_str = '';
                $betStatusTxt = '等待中...';
                $codes_hz = json_decode($model->hz_Arr, true);

                if(\backend\service\BaseService::is_json($model->hz_Arr) OR in_array($model->tz_type, [18, 19, 20, 23, 25, 27, 28, 29, 30, 31, 32, 33, 34, 17,36,37])){
                    $str = is_array($codes_hz) ? \backend\service\NumService::getDescByKuaixuan($codes_hz, $model->id) : $model->hz_Arr;
                    $desc_str = $str;
                    if(in_array($model->tz_type, \Yii::$app->params['IMPORT_CODES_TYPES'])){
                        $importPlanCodes = \backend\models\ImportPlanCodes::findOne(['plan_id'=>$model->id]);
                        $title = !empty($importPlanCodes) ? $importPlanCodes->codes : $model->hz_Arr;
                    }
                    if(is_array($codes_hz)){
                        $betStatusTxt = (($codes_hz['areaBetStatus'] ?? 0) == 1 OR ($codes_hz['betStatus'] ?? 0) == 1) ? '正在下注...' : '等待中...';
                    }
                }else{
                    $title = $model->hz_Arr;
                    $str = $model->hz_Arr;
                    $desc_str = $str;
                }
                $txt = BaseStringHelper::truncate($str,24);
                $desc_str .= !empty($model->singles) ? '翻倍：'.$model->singles : '';
                $str = Html::a($txt, 'javascript:;', ['title' => \backend\service\SscDataService::getCodesDesc($title),'alt'=>\backend\service\SscDataService::getCodesDesc($desc_str), 'class'=>'act-desc', 'plan_id'=>$model->id, 'current_profits'=>round($model->current_profits, 2), 'betStatusTxt'=>$betStatusTxt]);
                if(!empty($model->singles) OR in_array($model->plan_type,[2, 3, 4, 5, 9, 10])){
                    $str .= '翻倍梯度:'.$model->singles;
                }
                return $planSummary([
                    ['扩展', $str],
                    ['创建（创建时间）', $planValue(date('m-d H:i', (int)$model->created_at))],
                    ['更新（更新时间）', $planValue(date('m-d H:i', (int)$model->updated_at))],
                ]);
            }
        ],
        /*
        [
            'class' => 'yii\grid\ActionColumn',
            'headerOptions' => ['width' => '5%'],
            'template' => '{update} &nbsp;&nbsp;&nbsp;&nbsp; {delete}',
            'buttons' => [
                'update' => function ($url, $model) {
                    return Html::a('更新', $url, ['class' => 'btn btn-primary btn-xs', 'title' => '更新']);
                },
                'delete' => function ($url, $model) {
                    return '<br><br>' . Html::a('删除', 'javascript:void(0);', [
                            'class' => 'btn btn-danger btn-xs delete-button',
                            'title' => '删除',
                            'data-url' => $url,
                            'data-confirm' => '确认要删除该项吗?',
                        ]);
                },
            ],
        ],
        */
        [
            'class' => 'yii\grid\ActionColumn',
            'headerOptions' => ['width' => '5%'],
            'template' => '{update} {delete}',
            'buttons' => [
                'delete' => static function ($url, $model) {
                    return Html::button('<span class="glyphicon glyphicon-trash" aria-hidden="true"></span>', [
                        'type' => 'button',
                        'class' => 'btn btn-link plan-delete-button',
                        'data-url' => $url,
                        'data-plan-id' => $model->id,
                        'title' => '删除计划',
                        'aria-label' => '删除计划 '.$model->id,
                    ]);
                },
            ],
        ],
    ]
);
?>
<?php $this->registerCss(<<<'CSS'
.user-sys-plans-index .operation-row {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    gap: 12px 20px;
}
.user-sys-plans-index .plan-action-groups {
    display: flex;
    flex-wrap: wrap;
    gap: 12px 20px;
    flex: 1 1 540px;
}
.user-sys-plans-index .plan-action-group {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    align-items: center;
}
.user-sys-plans-index .plan-action-group .btn,
.user-sys-plans-index .plan-delete-button {
    min-height: 34px;
    min-width: 0;
    padding: 6px 9px;
    white-space: nowrap;
}
.user-sys-plans-index .plan-action-group--danger {
    border-left: 1px solid #ddd;
    padding-left: 16px;
}
@media (max-width: 767px) {
    .user-sys-plans-index .operation-row {
        gap: 10px;
    }
    .user-sys-plans-index .plan-action-groups {
        flex-basis: 100%;
        width: 100%;
        gap: 8px;
    }
    .user-sys-plans-index .plan-action-group {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 6px;
        width: 100%;
    }
    .user-sys-plans-index .plan-action-group .btn {
        width: 100%;
        min-height: 34px;
        padding: 5px 4px;
        overflow: hidden;
        text-overflow: ellipsis;
        font-size: 12px;
    }
    .user-sys-plans-index .plan-action-group--danger {
        border-top: 1px solid #eee;
        border-left: 0;
        padding-top: 8px;
        padding-left: 0;
    }
    .user-sys-plans-index .plan-action-group--danger .btn {
        grid-column: span 1;
    }
    .user-sys-plans-index .operation-row > .pull-right {
        float: none !important;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        width: 100%;
    }
    .user-sys-plans-index .operation-row > .pull-right .btn {
        min-width: 0;
        padding: 5px 6px;
        font-size: 12px;
    }
}
.user-sys-plans-index .grid-view {
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
}
.user-sys-plans-index .grid-view th,
.user-sys-plans-index .grid-view td {
    vertical-align: top;
}
.user-sys-plans-index .plan-summary-cell {
    min-width: 142px;
}
.user-sys-plans-index .plan-summary {
    line-height: 1.55;
    min-width: 124px;
}
.user-sys-plans-index .plan-summary-line {
    display: flex;
    align-items: flex-start;
    gap: 4px;
    white-space: normal;
}
.user-sys-plans-index .plan-summary-label {
    color: #888;
    flex: 0 0 46px;
    white-space: nowrap;
}
.user-sys-plans-index .plan-summary-value {
    min-width: 0;
    white-space: normal;
    overflow-wrap: anywhere;
}
.user-sys-plans-index .direction-status-summary .plan-summary-line:first-child {
    margin-bottom: 12px;
}
.user-sys-plans-index .plan-operation-cell {
    min-width: 180px;
    white-space: normal;
}
.user-sys-plans-index .plan-operation-links {
    line-height: 1.8;
    white-space: normal;
}
@media (max-width: 767px) {
    .user-sys-plans-index .panel-body {
        padding: 10px;
    }
    .user-sys-plans-index .grid-view table {
        min-width: 900px;
        margin-bottom: 0;
        font-size: 12px;
    }
    .user-sys-plans-index .grid-view th,
    .user-sys-plans-index .grid-view td {
        padding: 6px 5px;
    }
    .user-sys-plans-index .plan-summary-cell {
        min-width: 150px;
        max-width: 240px;
    }
}
CSS
); ?>
<section class="user-sys-plans-index wrapper site-min-height">
    <!-- page start-->
    <?= Alert::widget() ?>
    <section class="panel">
        <header class="panel-heading">
            <?= Html::encode($this->title); ?>
            <?php include(dirname(__FILE__).'/index_tab.php'); ?>
        </header>
        <div class="panel-body">
            <div class="adv-table editable-table ">
                <div class="clearfix">
                    <span><strong>添加计划：</strong></span>
                    <!--div class="btn-group">
                        <?= Html::a(Yii::t('app', 'User Sys Plans 2d'), ['create', 'playway'=>2, 'tz_type'=>16, 'lottery_type'=>$lottery_type], ['class' => 'btn btn-success', 'style' => 'margin-bottom:15px;']) ?>
                    </div-->

                    <!--div class="btn-group">
                        <?= Html::a(Yii::t('app', 'User Sys Plans 3d'), ['create', 'playway'=>3, 'lottery_type'=>$lottery_type], ['class' => 'btn btn-success', 'style' => 'margin-bottom:15px;']) ?>
                    </div-->
                    <?php foreach ($myTzTypes as $typeData):?>
                    <div class="btn-group">
                        <?= Html::a($typeData['type_name'], ['create', 'tz_type'=>$typeData['tz_type'], 'lottery_type'=>$typeData['lottery_type']], ['class' => 'btn btn-success btn-sm', 'style' => 'margin-bottom:15px;']) ?>
                    </div>
                    <?php endforeach; ?>
                </div>

                <?php echo $this->render('_search', ['model' => $searchModel, 'ids' => $ids, 'lottery_type' => $lottery_type]); ?>
                <?php
                $userId = \Yii::$app->user->id;
                $canUseProfitStatGroups = ($statOwnerUid !== null);
                ?>
                <?php if ($canUseProfitStatGroups): ?>
                <div class="panel panel-default" style="margin-bottom:15px;">
                    <div class="panel-heading" style="padding:8px 12px;">利润统计分组（每组最多 <?= PlanProfitStatGroupService::MAX_PLANS_PER_GROUP ?> 个计划，分组盈利为组内计划「当前盈利」合计）</div>
                    <div class="panel-body" style="padding:10px 12px;">
                        <div class="row" style="margin-bottom:8px;">
                            <div class="col-sm-8">
                                <?php foreach ($profitStatGroupsUi as $g):
                                    $urlParams = $statIndexBase;
                                    if (!$g['filter_active'] && $g['ids_normalized'] !== '') {
                                        $urlParams['UserSysPlans[ids]'] = $g['ids_normalized'];
                                    }
                                    $u = Url::to($urlParams);
                                    $cls = $g['filter_active'] ? 'btn-success' : 'btn-default';
                                    ?>
                                    <span style="display:inline-block;margin:0 10px 8px 0;white-space:nowrap;">
                                        <a href="<?= Html::encode($u) ?>" class="btn btn-xs <?= $cls ?>" title="<?= $g['filter_active'] ? '再次点击取消分组筛选' : '点击按分组内计划筛选列表（与计划ID搜索一致）' ?>">
                                            <?= Html::encode($g['name']) ?>
                                            <span style="opacity:.85;">(<?= (int)$g['plan_count'] ?>)</span>
                                            盈利 <?= number_format($g['total_profit'], 2) ?>
                                        </a>
                                        <button type="button" class="btn btn-xs btn-link text-danger profit-stat-delete-group" data-id="<?= (int)$g['id'] ?>">删除</button>
                                    </span>
                                <?php endforeach; ?>
                                <?php if (empty($profitStatGroupsUi)): ?>
                                    <span class="text-muted">暂无分组，右侧可新建</span>
                                <?php endif; ?>
                            </div>
                            <div class="col-sm-4 text-right">
                                <div class="input-group input-group-sm" style="max-width:340px;float:right;">
                                    <input type="text" class="form-control" id="profitStatNewName" placeholder="新分组名称">
                                    <span class="input-group-btn">
                                        <button class="btn btn-primary" type="button" id="profitStatCreateBtn">新建分组</button>
                                    </span>
                                </div>
                            </div>
                        </div>
                        <?= Html::hiddenInput('profit_stat_lottery_type', (string)$lottery_type, ['id'=>'profitStatLotteryType']) ?>
                        <?= Html::hiddenInput('profit_stat_account', (string)($searchModel->account ?? ''), ['id'=>'profitStatAccount']) ?>
                    </div>
                </div>
                <?php elseif ($userId == 1): ?>
                <div class="alert alert-warning" style="margin-bottom:15px;padding:8px 12px;">利润统计分组：请先在上方搜索条件中选择<b>账号名称</b>并搜索后，再使用分组功能。</div>
                <?php endif; ?>
                <div class="operation-row" style="margin-bottom: 15px;">
                    <div class="plan-action-groups">
                      <div class="plan-action-group" role="group" aria-label="计划启停与复制">
                        <?= Html::button("批量开启", ['class' => 'btn btn-success btn-xs', 'id' => 'batchOpen']) ?>
                        <?= Html::button("批量关闭", ['class' => 'btn btn-default btn-xs', 'id' => 'batchClose']) ?>
                        <?php if ($isSuperAdmin): ?>
                            <?= Html::button('批量复制', ['class' => 'btn btn-primary btn-xs', 'id' => 'batchPlanCopy']) ?>
                        <?php endif; ?>
                      </div>
                      <div class="plan-action-group" role="group" aria-label="计划模式与类型">
                        <?= Html::button("批量真实", ['class' => 'btn btn-success btn-xs', 'id' => 'batchTrue']) ?>
                        <?= Html::button("批量模拟", ['class' => 'btn btn-default btn-xs', 'id' => 'batchSimulate']) ?>
                        <?= Html::button("批量正", ['class' => 'btn btn-success btn-xs', 'id' => 'batchForward']) ?>
                        <?= Html::button("批量反", ['class' => 'btn btn-danger btn-xs', 'id' => 'batchReverse']) ?>
                        <?= Html::button("批量修改类型", ['class' => 'btn btn-primary btn-xs', 'id' => 'batchUpdatePlanType']) ?>
                        <?= Html::button("加入利润统计分组", array_merge([
                            'class' => 'btn btn-info btn-xs',
                            'id' => 'profitStatAssignOpen',
                        ], !$canUseProfitStatGroups ? ['disabled' => true] : [])) ?>
                      </div>
                      <div class="plan-action-group plan-action-group--danger" role="group" aria-label="删除计划">
                        <?= Html::button("批量删除", ['class' => 'btn btn-danger btn-xs', 'id' => 'batchDelete']) ?>
                      </div>
                    </div>
                    <div class="pull-right">
                        <?= Html::a($tipTxt, 'javascript:;', ['class' => 'btn red-text']) ?>
                        <?= Html::tag('span', '总盈利: ' . number_format($all_profits, 2), [
                            'class' => 'btn',
                            'style' => 'color:' . ($all_profits > 0 ? 'green' : ($all_profits < 0 ? 'red' : 'black')) .
                                      ';font-weight:bold;margin-left:10px;'
                        ]) ?>
                    </div>
                </div>

                <div style="clear:both;"></div>

                <?= GridView::widget([
                    'dataProvider' => $dataProvider,
                    //'options' => ['class' => 'grid-view table-responsive'],
                    //'tableOptions' => ['class' => 'table table-striped table-bordered'],
                    #'filterModel' => $searchModel,
                    'columns' => $columns,
                ]); ?>
            </div>
        </div>
    </section>
    <!-- page end-->
    <!-- 悬浮方块按钮 -->
    <!--
    <div class="chat-trigger" onclick="toggleChat()">
        <i class="layui-icon layui-icon-dialogue"></i>
    </div>
    -->

    <!-- 聊天窗口 -->
    <div class="deepseek-chat" id="deepseekChat">
        <div class="chat-header">
            <span>智能投注助手</span>
            <button class="chat-close" onclick="toggleChat()">×</button>
        </div>
        <div class="chat-body">
            <div class="chat-messages" id="chatMessages">
                <!-- 消息会动态添加到这里 -->
            </div>
            <div class="chat-input-container">
                <div class="chat-input-wrapper">
                    <textarea id="userInput" placeholder="请描述您的投注需求..."></textarea>
                    <button class="send-button" onclick="sendMessage()">发送</button>
                </div>
            </div>
        </div>
    </div>
</section>
<!--提示框-start-->
<div class="modal fade " id="exampleModal_msg" tabindex="-1" role="dialog" aria-labelledby="ModalLabel" >
    <div class="modal-dialog modal-lg" role="document" style="width: 800px;margin: 100px auto;">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">×</span></button>
                <h4 class="modal-title" id="tip_msg_title">信息提示：</h4>
            </div>
            <div class="modal-body">
                <form id="tip_form_msg" style="display:block; width:100%;height: 560px;overflow-y: scroll">
                    <strong>计划描述：</strong>
                    <pre><code id="rst_code"></code></pre>
                    <strong>计划内容：</strong>
                    <pre><code id="push_content"></code></pre>
                </form>
            </div>
            <!--div class="form-group down-reason">
                <p><label>备注信息:</label><input class="form-control" id="message" name="message" /></p>
            </div-->
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">取消</button>
                <button type="button" class="btn btn-primary" data-dismiss="modal" data-type="" id="confirm_ms">确定</button>
            </div>
        </div>
    </div>
</div>
<div class="modal fade " id="exampleModal_set_remark" tabindex="-1" role="dialog" aria-labelledby="ModalLabel" >
    <div class="modal-dialog modal-lg" role="document" style="width: 500px;margin: 10px auto;">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">×</span></button>
                <h4 class="modal-title" id="remark_title">计划备注：</h4>
            </div>
            <div class="modal-body">
                <form id="tip_form_remark" style="display:block; width:95%;height: 200px;overflow-y: scroll">
                    <p><label>备注信息:</label><textarea rows="5" class="form-control" id="remark_text" name="remark_text" ></textarea></p>
                </form>
            </div>
            <!--div class="form-group down-reason">
                <p><label>备注信息:</label><input class="form-control" id="message" name="message" /></p>
            </div-->
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">取消</button>
                <button type="button" class="btn btn-primary" data-dismiss="modal" data-type="" id="confirm_set_remark">确定</button>
            </div>
        </div>
    </div>
</div>
<div class="modal fade" id="batchUpdatePlanTypeModal" tabindex="-1" role="dialog" aria-labelledby="batchUpdatePlanTypeModalLabel">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title" id="batchUpdatePlanTypeModalLabel">批量修改计划类型</h4>
            </div>
            <div class="modal-body">
                <form id="batchUpdatePlanTypeForm">
                    <div class="row">
                        <div class="col-md-12">
                            <div class="form-horizontal">
                                <div class="form-group" style="margin-bottom: 15px;">
                                    <label class="col-sm-3 control-label">修改计划类型：</label>
                                    <div class="col-sm-9">
                                        <select class="form-control" id="newPlanType" name="newPlanType" style="width: 200px; display: inline-block;">
                                            <?php foreach (SscDataService::PLAN_TYPE_OPTIONS as $key => $value): ?>
                                                <option value="<?= $key ?>"><?= $value ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                                <div class="form-group" style="margin-bottom: 15px;">
                                    <label class="col-sm-3 control-label">倍数梯度：</label>
                                    <div class="col-sm-8">
                                        <input type="text" class="form-control" id="newSingles" name="newSingles" placeholder="请输入倍数梯度[元],如:0.1-0.3-0.7-1.5-3.1">
                                    </div>
                                </div>
                                <div class="form-group" style="margin-bottom: 15px;">
                                    <label class="col-sm-3 control-label">打盘口方向：</label>
                                    <div class="col-sm-9">
                                        <div id="betOpToWpCheckboxes">
                                            <?php foreach (\backend\models\UserSysPlans::BET_DIRECT_OPTION as $value => $label): ?>
                                                <label class="checkbox-inline">
                                                    <input type="checkbox" class="checkbox-item" name="bet_op_to_wp[]" value="<?= $value ?>"> <?= $label ?>
                                                </label>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                </div>
                                <div class="form-group" style="margin-bottom: 15px;">
                                    <label class="col-sm-3 control-label">倍数（乘倍数为真实打的倍数,例：0.5）：</label>
                                    <div class="col-sm-8">
                                        <input type="text" class="form-control" id="betOpToWpSingles" name="betOpToWpSingles" placeholder="乘倍数为真实打的倍数,例：0.5">
                                    </div>
                                </div>
                                <div class="form-group">
                                    <label class="col-sm-3 control-label">修改的计划ID：</label>
                                    <div class="col-sm-9">
                                        <div id="selectedPlanIds" class="form-control-static" style="word-break: break-all; padding-top: 7px;">
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary" id="confirmBatchUpdatePlanType">确认</button>
            </div>
        </div>
    </div>
</div>
<input type="hidden" id="operate_id" name="operate_id" value="">
<div class="modal fade" id="profitStatAssignModal" tabindex="-1" role="dialog">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
                <h4 class="modal-title">将勾选计划加入利润统计分组</h4>
            </div>
            <div class="modal-body">
                <?php if (!empty($statGroupOptions)): ?>
                    <label>选择分组</label>
                    <select class="form-control" id="profitStatGroupSelect">
                        <?php foreach ($statGroupOptions as $gid => $glabel): ?>
                            <option value="<?= (int)$gid ?>"><?= Html::encode($glabel) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="text-muted" style="margin-top:10px;">每组最多 <?= PlanProfitStatGroupService::MAX_PLANS_PER_GROUP ?> 个计划；若计划已在其它分组会先移到本组。</p>
                <?php else: ?>
                    <p class="text-warning">请先在上方「利润统计分组」区域新建分组。</p>
                <?php endif; ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">取消</button>
                <button type="button" class="btn btn-primary" id="confirmProfitStatAssign" <?= empty($statGroupOptions) ? 'disabled' : '' ?>>确定</button>
            </div>
        </div>
    </div>
</div>
<?php if ($isSuperAdmin): ?>
<div class="modal fade" id="planCopyModal" tabindex="-1" role="dialog" aria-labelledby="planCopyModalLabel">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
                <h4 class="modal-title" id="planCopyModalLabel">复制计划</h4>
            </div>
            <div class="modal-body">
                <?= Html::hiddenInput(Yii::$app->request->csrfParam, Yii::$app->request->getCsrfToken(), ['id' => 'planCopyCsrf']) ?>
                <div class="form-group">
                    <label>源计划</label>
                    <p class="form-control-static" id="planCopySource"></p>
                </div>
                <div class="form-group">
                    <label for="planCopyTargetUid">目标账号</label>
                    <?= Html::dropDownList('plan_copy_target_uid', null, $copyTargetAccounts, [
                        'id' => 'planCopyTargetUid',
                        'class' => 'form-control',
                        'prompt' => '请选择目标账号',
                    ]) ?>
                </div>
                <div class="alert alert-info" style="margin-bottom:0;">
                    新计划默认关闭且为测试计划。确认计划配置和目标账号盘口后，再按需批量转为真实。
                </div>
                <p id="planCopyFeedback" class="help-block" role="status" style="overflow-wrap:anywhere;"></p>
                <ul id="planCopyDetails" class="list-group" style="max-height:35vh;overflow:auto;margin-bottom:0;"></ul>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">取消</button>
                <button type="button" class="btn btn-primary" id="confirmPlanCopy">预检</button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>
<!--提示框-end-->
<script src="/statics/js/jquery-2.0.3.js"></script>
<script>
    $(document).ready(function() {
        <?php if ($isSuperAdmin): ?>
        var copyIds = [];
        var copyToken = '';
        var copyPending = false;
        var copyComplete = false;
        var copyModal = $('#planCopyModal');
        var copyTarget = $('#planCopyTargetUid');
        var copyButton = $('#confirmPlanCopy');
        var copyFeedback = $('#planCopyFeedback');
        var copyDetails = $('#planCopyDetails');

        function resetCopyPreview() {
            copyToken = '';
            copyButton.text('预检').prop('disabled', false);
            copyFeedback.text('').removeClass('text-danger');
            copyDetails.empty();
        }

        function openPlanCopy(ids) {
            var limit = <?= \backend\service\PlanCopyService::MAX_BATCH_SIZE ?>;
            if (!ids.length || ids.length > limit) {
                layer.alert('请选择 1 至 ' + limit + ' 条要复制的计划');
                return;
            }
            copyIds = ids;
            copyComplete = false;
            resetCopyPreview();
            $('#planCopySource').text(ids.length === 1 ? '计划 #' + ids[0] : '已勾选 ' + ids.length + ' 条计划');
            copyTarget.val('').prop('disabled', false);
            copyModal.modal('show');
        }

        $(document).on('click', '.plan-copy-open', function (event) {
            event.preventDefault();
            openPlanCopy([$(this).attr('data-plan-id')]);
        });
        $('#batchPlanCopy').on('click', function () {
            openPlanCopy($('input[name="selection[]"]:checked').map(function () { return this.value; }).get());
        });
        copyTarget.on('change', resetCopyPreview);
        copyModal.on('hide.bs.modal', function (event) {
            if (copyPending) {
                event.preventDefault();
            }
        });

        function printCopyDetails(plans, format) {
            copyDetails.empty();
            $.each(plans, function (index, plan) {
                $('<li>').addClass('list-group-item').text(format(plan)).appendTo(copyDetails);
            });
        }

        copyButton.on('click', function () {
            if (copyPending || copyComplete) {
                return;
            }
            if (!copyTarget.val()) {
                copyFeedback.text('请选择目标账号').addClass('text-danger');
                return;
            }
            var confirming = copyToken !== '';
            var requestData = confirming
                ? {step: 'confirm', token: copyToken}
                : {step: 'preview', source_plan_ids: copyIds, target_uid: copyTarget.val()};
            var csrf = $('#planCopyCsrf');
            requestData[csrf.attr('name')] = csrf.val();
            copyPending = true;
            copyButton.prop('disabled', true);
            copyTarget.prop('disabled', true);
            copyFeedback.text(confirming ? '正在复制…' : '正在预检…').removeClass('text-danger');

            $.post(<?= \yii\helpers\Json::htmlEncode(Url::to(['copy-plan'])) ?>, requestData, function (response) {
                if (response.status !== 200) {
                    resetCopyPreview();
                    copyFeedback.text(response.message || '操作失败').addClass('text-danger');
                    return;
                }
                if (confirming) {
                    copyComplete = true;
                    copyButton.text('已复制');
                    copyFeedback.text(response.message + '。目标账号 ' + response.data.account);
                    printCopyDetails(response.data.plans, function (plan) {
                        return '#' + plan.source_plan_id + ' → #' + plan.plan_id;
                    });
                    return;
                }
                copyToken = response.data.token;
                copyButton.text('确认复制');
                copyFeedback.text('预检通过，请核对目标账号 ' + response.data.account + ' 和盘口类型。');
                printCopyDetails(response.data.plans, function (plan) {
                    return '计划 #' + plan.source_plan_id + ' → ' + plan.site_label;
                });
            }, 'json').fail(function (xhr) {
                var response = xhr.responseJSON || {};
                copyFeedback.text(response.message || (confirming ? '未收到复制结果，请重试确认。' : '预检请求失败，请重试。'))
                    .addClass('text-danger');
            }).always(function () {
                copyPending = false;
                copyButton.prop('disabled', copyComplete);
                copyTarget.prop('disabled', copyComplete);
            });
        });
        <?php endif; ?>

        // 多选框变单选效果
        $('.checkbox-item').click(function() {
            const name = $(this).attr('name');
            $('input[name="' + name + '"]').not(this).prop('checked', false);
        });
        $('#batchUpdatePlanType').click(function() {
            var selectedIds = $('input[name="selection[]"]:checked').map(function() {
                return this.value;
            }).get();

            if (selectedIds.length <= 0) {
                Ewin.confirm({ message: '至少选择一项' });
                return;
            }

            // Update the selected IDs display
            $('#selectedPlanIds').html(selectedIds.join(', '));

            // 获取第一个计划的bet_op_to_wp_singles值
            $.post('/forum/user-sys-plans/get-plan-bet-op-to-wp-singles',
                {
                    id: selectedIds[0]
                },
                function(response) {
                    if (response.status === 200) {
                        $('#betOpToWpSingles').val(response.bet_op_to_wp_singles || '1');
                    } else {
                        $('#betOpToWpSingles').val('1');
                    }
                }, 'json'
            ).fail(function() {
                $('#betOpToWpSingles').val('1');
            });

            $('#batchUpdatePlanTypeModal').modal('show');
        });

        $('#profitStatCreateBtn').on('click', function () {
            var name = $('#profitStatNewName').val();
            $.post('/forum/user-sys-plans/create-profit-stat-group', {
                name: name,
                lottery_type: $('#profitStatLotteryType').val(),
                account: $('#profitStatAccount').val()
            }, function (r) {
                if (r.status === 200) {
                    layer.msg(r.message);
                    location.reload();
                } else {
                    layer.alert(r.message || '操作失败');
                }
            }, 'json').fail(function () {
                layer.alert('请求失败');
            });
        });
        $(document).on('click', '.profit-stat-delete-group', function () {
            var gid = $(this).data('id');
            layer.confirm('确定删除该分组？组内计划关联会解除。', function (idx) {
                layer.close(idx);
                $.post('/forum/user-sys-plans/delete-profit-stat-group', {
                    id: gid,
                    account: $('#profitStatAccount').val()
                }, function (r) {
                    if (r.status === 200) {
                        layer.msg(r.message);
                        location.reload();
                    } else {
                        layer.alert(r.message || '操作失败');
                    }
                }, 'json');
            });
        });
        $('#profitStatAssignOpen').on('click', function () {
            if ($(this).prop('disabled')) {
                return;
            }
            if (!$('#profitStatGroupSelect option').length) {
                layer.msg('请先新建分组');
                return;
            }
            var selectedIds = $('input[name="selection[]"]:checked').map(function () {
                return this.value;
            }).get();
            if (selectedIds.length <= 0) {
                layer.alert('至少选择一项');
                return;
            }
            $('#profitStatAssignModal').modal('show');
        });
        $('#confirmProfitStatAssign').on('click', function () {
            var selectedIds = $('input[name="selection[]"]:checked').map(function () {
                return this.value;
            }).get();
            var groupId = $('#profitStatGroupSelect').val();
            $.post('/forum/user-sys-plans/assign-profit-stat-group', {
                group_id: groupId,
                plan_ids: selectedIds,
                account: $('#profitStatAccount').val()
            }, function (r) {
                if (r.status === 200) {
                    layer.msg(r.message);
                    $('#profitStatAssignModal').modal('hide');
                    location.reload();
                } else {
                    layer.alert(r.message || '操作失败');
                }
            }, 'json');
        });
        $(document).on('click', '.profit-stat-remove-plan', function () {
            var pid = $(this).data('plan-id');
            layer.confirm('将该计划移出利润统计分组？', function (idx) {
                layer.close(idx);
                $.post('/forum/user-sys-plans/remove-plan-profit-stat-group', {
                    plan_id: pid,
                    account: $('#profitStatAccount').val()
                }, function (r) {
                    if (r.status === 200) {
                        layer.msg(r.message);
                        location.reload();
                    } else {
                        layer.alert(r.message || '操作失败');
                    }
                }, 'json');
            });
        });

        $('#confirmBatchUpdatePlanType').click(function() {
            const selectedIds = $('input[name="selection[]"]:checked').map(function () {
                return this.value;
            }).get();
            const newPlanType = $('#newPlanType').val();
            const selectedCheckboxes = $('input[name="bet_op_to_wp[]"]:checked').map(function() {
                return this.value;
            }).get();

            if (selectedIds.length <= 0) {
                alert('至少选择一项');
                return;
            }
            const planTypeName = $('#newPlanType option:selected').text();

            // 添加更详细的确认对话框
            layer.confirm(`确认类型修改为：${planTypeName}`, {
                btn: ['确认修改','取消']
            }, function(){
                // 用户点击确认
                $.post('/forum/user-sys-plans/batch-update-plan-type',
                    {
                        ids: selectedIds,
                        newPlanType: newPlanType,
                        newSingles: $('#newSingles').val(),
                        betOpToWp: selectedCheckboxes[0],
                        betOpToWpSingles: $('#betOpToWpSingles').val() || '1'
                    },
                    function(response) {
                        if (response.status === 200) {
                            layer.msg('修改成功');
                            location.reload();
                        } else {
                            layer.alert('批量操作失败: ' + response.message);
                        }
                    }, 'json'
                );
            });
        });
    });
    $(function () {
        $(".act-desc").click(function (rst) {
            bet_rst = $(this).attr('alt');
            content = $(this).attr('title');
            plan_id = $(this).attr('plan_id');
            betStatusTxt = $(this).attr('betStatusTxt');
            current_profits = parseFloat($(this).attr('current_profits'));

            push_desc = {"plan_id":plan_id, "desc":bet_rst, "all_profits":current_profits, 'status_txt':betStatusTxt}
            push_content = {"desc":bet_rst, "detail":content};
            $('#rst_code').text(JSON.stringify(push_desc, null,' '))
            $('#push_content').text(JSON.stringify(push_content,null,' '))

            $('#exampleModal_msg').modal('show');
        });

        // Batch update status
        $('#batchOpen').click(function () {
            var selectedIds = $('input[name="selection[]"]:checked').map(function () {
                return this.value;
            }).get();

            batchUpdate('status', selectedIds, 1);
        });

        // Batch close status
        $('#batchClose').click(function () {
            var selectedIds = $('input[name="selection[]"]:checked').map(function () {
                return this.value;
            }).get();

            batchUpdate('status', selectedIds, 0);
        });
        // Batch delete status
        var batchDeleteBusy = false;
        $('#batchDelete').click(function () {
            if (batchDeleteBusy) {
                return;
            }
            var selectedIds = $('input[name="selection[]"]:checked').map(function () {
                return this.value;
            }).get();

            if (!selectedIds.length) {
                window.alert('请先勾选要删除的计划');
                return;
            }
            if (window.confirm('确认删除选中的 ' + selectedIds.length + ' 个计划？删除后无法恢复。')) {
                batchDeleteBusy = true;
                $('#batchDelete').prop('disabled', true);
                batchUpdate('status', selectedIds, -2).always(function () {
                    batchDeleteBusy = false;
                    $('#batchDelete').prop('disabled', false);
                });
            }
        });
        $('#batchTrue').click(function () {
            var selectedIds = $('input[name="selection[]"]:checked').map(function () {
                return this.value;
            }).get();

            batchUpdate('is_test', selectedIds, 0);
        });
        $('#batchSimulate').click(function () {
            var selectedIds = $('input[name="selection[]"]:checked').map(function () {
                return this.value;
            }).get();

            batchUpdate('is_test', selectedIds, 1);
        });
        $('#batchForward').click(function () {
            var selectedIds = $('input[name="selection[]"]:checked').map(function () {
                return this.value;
            }).get();

            batchUpdate('buy_type', selectedIds, 1);
        });
        $('#batchReverse').click(function () {
            var selectedIds = $('input[name="selection[]"]:checked').map(function () {
                return this.value;
            }).get();

            batchUpdate('buy_type', selectedIds, 0);
        });
        function batchUpdate(field, ids, val) {
            console.log(field, ids, val)
            if (ids.length <= 0) {
                layer.alert('至少选择一项')
                return;
            }
            // Perform AJAX request to update the selected items
            var payload = {field: field, ids: ids, val: val};
            var csrfParam = $('meta[name="csrf-param"]').attr('content');
            if (csrfParam) {
                payload[csrfParam] = $('meta[name="csrf-token"]').attr('content');
            }
            return $.post('/forum/user-sys-plans/batch-switch-status', payload, function (response) {
                if (response.status === 200) {
                    layer.alert(val===-2?'删除成功':'更新成功', function(index){
                        layer.close(index); // Close the alert
                        setTimeout(function(){
                            location.reload(); // Reload the current page after 2 seconds
                        }, 1000); // 2000 milliseconds (2 seconds)
                    });
                } else {
                    layer.alert(response.msg || '批量操作失败.');
                }
            }, 'json').fail(function () { window.alert('批量操作请求失败，请刷新列表确认结果'); });
        }

        $(".set_remark_pop").click(function (rst) {
            id = $(this).data('id');
            $('#remark_title').html('计划ID：'+id+'，修改备注')
            $('#remark_text').val($(this).data('remark'))
            $('#operate_id').val(id)

            $('#exampleModal_set_remark').modal('show');
        });

        $("#confirm_set_remark").click(function (rst) {
            remark = $('#remark_text').val()
            id = $('#operate_id').val()

            console.log(id, remark)
            $.post('/forum/user-sys-plans/update-desc', {id:id, remark:remark}, function (response) {
                if(response.status === 200){
                    // 这里使用Layer UI的提示来确认刷新
                    var remarkId = '#remark_plan_id_' + id;
                    $(remarkId).html('备:'+$('#remark_text').val())
                    // 为该元素添加 class，使字体颜色变为红色
                    $(remarkId).addClass('red-text'); // 为 ID 对应的元素添加类

                    /*
                    layer.confirm('修改成功，计划ID:'+id+'，备注：' + remark, {
                        btn: ['是', '否'] //按钮
                    }, function(){
                        // 刷新页面
                        location.reload();
                    }, function(){
                        // 如果选“否”，就不做任何事情
                        layer.closeAll(); // 关闭所有层
                    });
                     */
                }
            });
        });
    });
    $(document).off('click.planDelete', '.plan-delete-button').on('click.planDelete', '.plan-delete-button', function (event) {
        event.preventDefault();
        event.stopImmediatePropagation();
        var button = $(this);
        if (button.prop('disabled') || !window.confirm('确认删除计划 ' + button.data('plan-id') + '？删除后无法恢复。')) {
            return;
        }
        button.prop('disabled', true);
        var payload = {};
        var csrfParam = $('meta[name="csrf-param"]').attr('content');
        if (csrfParam) {
            payload[csrfParam] = $('meta[name="csrf-token"]').attr('content');
        }
        $.ajax({url: button.data('url'), type: 'POST', dataType: 'json', data: payload})
            .done(function (data) {
                if (data && data.success === true) {
                    window.location.reload();
                } else {
                    window.alert(data && data.message || '删除失败，请刷新后重试');
                }
            })
            .fail(function () { window.alert('删除请求失败，请刷新列表确认结果'); })
            .always(function () { button.prop('disabled', false); });
    });

    // 修改拖拽功能的实现
    function makeDraggable(element) {
        let pos = { left: 20, top: window.innerHeight / 2 };
        let isDragging = false;
        let startPos = { x: 0, y: 0 };

        element.addEventListener('mousedown', onMouseDown);
        element.addEventListener('touchstart', onTouchStart, { passive: false });

        function onMouseDown(e) {
            isDragging = true;
            startPos = {
                x: e.clientX - pos.left,
                y: e.clientY - pos.top
            };

            document.addEventListener('mousemove', onMouseMove);
            document.addEventListener('mouseup', onMouseUp);
            e.preventDefault();
        }

        function onTouchStart(e) {
            isDragging = true;
            startPos = {
                x: e.touches[0].clientX - pos.left,
                y: e.touches[0].clientY - pos.top
            };

            document.addEventListener('touchmove', onTouchMove, { passive: false });
            document.addEventListener('touchend', onTouchEnd);
            e.preventDefault();
        }

        function moveElement(clientX, clientY) {
            pos.left = clientX - startPos.x;
            pos.top = clientY - startPos.y;

            // 限制范围
            pos.left = Math.min(Math.max(0, pos.left), window.innerWidth - element.offsetWidth);
            pos.top = Math.min(Math.max(0, pos.top), window.innerHeight - element.offsetHeight);

            element.style.transform = `translate3d(${pos.left}px, ${pos.top}px, 0)`;
        }

        function onMouseMove(e) {
            if (!isDragging) return;
            moveElement(e.clientX, e.clientY);
        }

        function onTouchMove(e) {
            if (!isDragging) return;
            moveElement(e.touches[0].clientX, e.touches[0].clientY);
            e.preventDefault();
        }

        function onMouseUp() {
            isDragging = false;
            document.removeEventListener('mousemove', onMouseMove);
            document.removeEventListener('mouseup', onMouseUp);
        }

        function onTouchEnd() {
            isDragging = false;
            document.removeEventListener('touchmove', onTouchMove);
            document.removeEventListener('touchend', onTouchEnd);
        }
    }

        // 优化聊天窗口显示/隐藏逻辑
    function toggleChat(event) {
        if (event) {
            event.preventDefault();
            event.stopPropagation();
        }
        console.log('dddddd')

        const chatWindow = document.getElementById('deepseekChat');
        const chatTrigger = document.querySelector('.chat-trigger');
        const isVisible = chatWindow.style.display === 'block';

        if (!isVisible) {
            // 显示聊天窗口，隐藏触发按钮
            chatWindow.style.display = 'block';
            chatTrigger.classList.add('hidden');

            setTimeout(() => {
                chatWindow.style.opacity = '1';
            }, 10);
        } else {
            // 隐藏聊天窗口，显示触发按钮
            chatWindow.style.opacity = '0';
            setTimeout(() => {
                chatWindow.style.display = 'none';
                chatTrigger.classList.remove('hidden');
            }, 300);
        }
    }

    // 初始化
    document.addEventListener('DOMContentLoaded', function() {
        const chatTrigger = document.querySelector('.chat-trigger');
        const chatWindow = document.getElementById('deepseekChat');

        makeDraggable(chatTrigger);

        // 点击聊天框外部关闭
        document.addEventListener('click', function(event) {
            if (chatWindow.style.display === 'block' &&
                !chatWindow.contains(event.target) &&
                !chatTrigger.contains(event.target)) {
                toggleChat();
            }
        });

        // 防止点击聊天框内部触发关闭
        chatWindow.addEventListener('click', function(event) {
            event.stopPropagation();
        });

        // ESC键关闭聊天窗口
        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape' && chatWindow.style.display === 'block') {
                toggleChat();
            }
        });
    });

    async function sendMessage() {
        const userInput = document.getElementById('userInput');
        const message = userInput.value.trim();
        if (!message) return;

        // 添加用户消息
        addMessage(message, 'user');
        userInput.value = '';

        try {
            // 调用后端API
            const response = await fetch('/forum/deepseek/chat', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({ message })
            });

            const data = await response.json();

            // 添加机器人回复
            addMessage(data.message, 'bot');

            // 如果有投注建议，显示可点击的建议
            if (data.suggestions) {
                data.suggestions.forEach(suggestion => {
                    addSuggestion(suggestion);
                });
            }
        } catch (error) {
            console.error('Error:', error);
            addMessage('抱歉，服务出现错误，请稍后重试。', 'bot');
        }
    }

    function addMessage(message, type) {
        const chatMessages = document.getElementById('chatMessages');
        const messageDiv = document.createElement('div');
        messageDiv.className = `message ${type}-message`;
        messageDiv.textContent = message;
        chatMessages.appendChild(messageDiv);
        chatMessages.scrollTop = chatMessages.scrollHeight;
    }

    function addSuggestion(suggestion) {
        const chatMessages = document.getElementById('chatMessages');
        const suggestionDiv = document.createElement('div');
        suggestionDiv.className = 'plan-suggestion';
        suggestionDiv.innerHTML = `
            推荐方案: ${suggestion.name}<br>
            胜率: ${suggestion.winRate}%<br>
            <button onclick="addToPlan(${JSON.stringify(suggestion)})">添加到计划</button>
        `;
        chatMessages.appendChild(suggestionDiv);
    }

    function addToPlan(suggestion) {
        // 调用创建计划的接口
        $.post('/forum/user-sys-plans/create-from-suggestion', suggestion, function(response) {
            if (response.status === 200) {
                layer.msg('计划添加成功');
                location.reload();
            } else {
                layer.msg('计划添加失败：' + response.message);
            }
        });
    }
</script>
<style>
.deepseek-chat {
    position: fixed;
    display: none;
    opacity: 0;
    right: 20px;
    top: 50%;
    transform: translateY(-50%);
    width: 400px; /* PC端更宽的聊天窗口 */
    height: 70vh; /* 适应屏幕高度 */
    max-height: 800px;
    background: #fff;
    border-radius: 8px;
    box-shadow: 0 4px 20px rgba(0,0,0,0.15);
    z-index: 1001;
    transition: opacity 0.3s;
}

.chat-header {
     padding: 15px 20px;
    background: #1E9FFF; /* 深色背景 */
    border-radius: 8px 8px 0 0;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.chat-body {
    height: calc(100% - 50px);
    display: flex;
    flex-direction: column;
}

.chat-messages {
    flex: 1;
    overflow-y: auto;
    padding: 10px;
}

.chat-input {
    padding: 10px;
    border-top: 1px solid #ddd;
}

.message {
    margin: 5px 0;
    padding: 8px;
    border-radius: 5px;
}

.user-message {
    background: #e3f2fd;
    margin-left: 20px;
}

.bot-message {
    background: #f5f5f5;
    margin-right: 20px;
}

.plan-suggestion {
    background: #e8f5e9;
    padding: 10px;
    margin: 5px 0;
    border-radius: 5px;
    cursor: pointer;
}
</style>
