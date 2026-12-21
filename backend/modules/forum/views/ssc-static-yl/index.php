<?php

use backend\service\SscDataService;
use yii\helpers\Html;
use yii\helpers\Json;
use yii\grid\GridView;

/* @var $this yii\web\View */
/* @var $searchModel backend\models\searchs\SscStaticYl */
/* @var $dataProvider yii\data\ActiveDataProvider */

//p($codeTypeName);
$this->title = Yii::t('app', 'Ssc Static Yls'); # .' [ '.$codeTypeName.' ]';
$this->params['breadcrumbs'][] = $this->title;

$qiShu = SscDataService::getQiShu($lottery_type);
$hasOpenQiShu = \backend\models\SscKjData::find()->where(['lottery_type'=>$lottery_type, 'date'=>date('Y-m-d')])->count();
$isWindowAdmin = !Yii::$app->user->isGuest && (int)Yii::$app->user->id === 1 && (int)Yii::$app->user->identity->status === 10;
$configuredWindowStart = $windowSetting->exclude_start_time ?? '05:00:00';
$configuredWindowEnd = $windowSetting->exclude_end_time ?? '08:00:00';
$windowStart = $windowSetting->active_start_time ?? '05:00:00';
$windowEnd = $windowSetting->active_end_time ?? '08:00:00';
$windowStatus = $windowSetting->rebuild_status ?? 'idle';
$windowLabel = static function (string $start, string $end): string {
    if ($start === $end) {
        return '全天 00:00–24:00';
    }
    $minutes = static fn(string $time): string => substr($time, -3) === ':00' ? substr($time, 0, 5) : $time;
    return '每日排除 ' . $minutes($start) . '–' . ($start > $end ? '次日 ' : '') . $minutes($end) . '（含开始，不含结束）';
};
$windowCompleted = $useWindowStats && $windowSetting->completed_at
    ? (new DateTimeImmutable('@' . $windowSetting->completed_at))->setTimezone(new DateTimeZone('Asia/Shanghai'))->format('Y-m-d H:i:s')
    : '';
?>
<section class="ssc-static-yl-index wrapper site-min-height">
    <!-- page start-->
    <section class="panel">
        <header class="panel-heading">
            <?php include(dirname(__FILE__).'/index_tab.php'); ?>
            <?= Html::encode($this->title) . ($isCodeTypeWindowTab ? '，全天开奖进度：' : '，') . '总期数:<font color="#663399">'.$qiShu.'</font>期，已开:<font color="green">'.$hasOpenQiShu . '</font>期，待开:<font color="red">'.($qiShu-$hasOpenQiShu).'</font>期'; ?>
            <?php if ($isCodeTypeWindowTab): ?>
                <div class="text-muted" style="font-size:13px;margin-top:8px;">
                    <?php if ($useWindowStats): ?>
                        统计时段（北京时间）：<?= Html::encode($windowLabel($windowStart, $windowEnd)) ?>
                        · 更新于 <?= Html::encode($windowCompleted) ?>
                        <?php if ($isWindowAdmin && ($configuredWindowStart !== $windowStart || $configuredWindowEnd !== $windowEnd)): ?> · 待生效：<?= Html::encode($windowLabel($configuredWindowStart, $configuredWindowEnd)) ?><?php endif; ?>
                    <?php else: ?>
                        统计时段：当前仍显示原统计，按时间段过滤的首轮统计尚未完成。
                    <?php endif; ?>
                </div>
                <?php if ($isWindowAdmin): ?>
                    <div style="margin-top:8px;">
                        <button type="button" class="btn btn-xs btn-primary" data-toggle="modal" data-target="#codeTypeWindowModal">时间段设置</button>
                        <button type="button" class="btn btn-xs btn-default" id="rebuildCodeTypeWindowBtn">实时重新统计</button>
                        <span id="codeTypeWindowStatus" class="text-muted" role="status" aria-live="polite"><?= Html::encode($windowSetting->rebuild_message ?? '') ?></span>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </header>
        <div class="panel-body">
            <div class="adv-table editable-table ">
                <!--div class="clearfix">
                    <div class="btn-group">
                        <?= Html::a('Create Ssc Static Yl', ['create'], ['class' => 'btn btn-success', 'style' => 'margin-bottom:15px;']) ?>
                    </div>
                </div-->

                <?php include(dirname(__FILE__).'/code_type_tab.php'); ?>
                <?php include(dirname(__FILE__).'/_miss_history_assets.php'); ?>


                <?php // echo $this->render('_search', ['model' => $searchModel]); ?>

                <?php $compactTypes = (int)$code_type === 1; ?>
                <div class="table-responsive<?= $compactTypes ? ' code-type-grid' : '' ?>">
                <?= GridView::widget([
                    'dataProvider' => $dataProvider,
                    //'filterModel' => $searchModel,
                    'tableOptions' => ['class' => 'table table-striped table-bordered'],
                    'columns' => [
                        [
                            'class' => 'yii\grid\SerialColumn',
                            'headerOptions' => ['width'=>'3%', 'class' => 'code-type-mobile-serial'],
                            'contentOptions' => ['class' => 'code-type-mobile-serial'],
                        ],

                        //'id',
                        //'val',
                        ['attribute' => 'val','headerOptions'=>['width'=>'6%'],'label'=>'号码',
                            'format'=>'raw',
                            'value' => function($model) use ($useWindowStats, $lottery_type) {
                                $txt = \backend\service\SscDataService::getStaticNameByType($model->val);
                                $txt = is_string($txt) ? $txt : $model->val;
                                $options = [
                                    'class' => 'code_val',
                                    'data-val' => $model->val,
                                    'data-lottery_type' => (int)$lottery_type,
                                    'data-window-version' => $useWindowStats ? $model->version : 0,
                                ];
                                if ($useWindowStats && (int)$model->sample_nums < (int)$model->static_nums) {
                                    $options['title'] = '有效历史不足，已统计 ' . $model->sample_nums . ' / ' . $model->static_nums . ' 期';
                                    $txt .= '（样本不足）';
                                }
                                return Html::a(Html::encode($txt), 'javascript:;', $options);
                            }
                        ],
                        ['attribute' => 'current_miss','headerOptions'=>['width'=>'6%', 'class' => 'hidden-xs'],'contentOptions'=>['class' => 'hidden-xs'],'label'=>'当前遗漏',
                            'value' => function($model) {
                                return $model->current_miss;
                            }
                        ],
                        [
                            'label'=>'上次/最大/历史',
                            'headerOptions'=>['width'=>'10%','title'=>'依次为：上次遗漏 / 区间最大遗漏 / 历史最大遗漏'] + ($compactTypes ? ['class'=>'hidden-xs'] : []),
                            'contentOptions'=>$compactTypes ? ['class'=>'hidden-xs'] : [],
                            'value'=>function($model){
                                return $model->last_time_miss.' / '.$model->max_miss.' / '.$model->history_max_miss;
                            }
                        ],
                        ['attribute' => 'count','headerOptions'=>['width'=>'5%'] + ($compactTypes ? ['class'=>'hidden-xs'] : []),'contentOptions'=>$compactTypes ? ['class'=>'hidden-xs'] : [],'label'=>'组数',
                            'value' => function($model) {
                                return $model->count;
                            }
                        ],
                        ['attribute' => 'theory_nums_perdate','headerOptions'=>['width'=>'7%'] + ($compactTypes ? ['class'=>'hidden-xs'] : []),'contentOptions'=>$compactTypes ? ['class'=>'hidden-xs'] : [],'label'=>'理论次/天',
                            'value' => function($model) {
                                return $model->theory_nums_perdate;
                            }
                        ],
                        ['attribute' => 'today_nums','headerOptions'=>['width'=>'5%'] + ($compactTypes ? ['class'=>'hidden-xs'] : []),'contentOptions'=>$compactTypes ? ['class'=>'hidden-xs'] : [],'label'=>'今出(次)',
                            'value' => function($model) {
                                return $model->today_nums;
                            }
                        ],
                        ['attribute' => 'ytd_nums','headerOptions'=>['width'=>'5%'] + ($compactTypes ? ['class'=>'hidden-xs'] : []),'contentOptions'=>$compactTypes ? ['class'=>'hidden-xs'] : [],'label'=>'昨出(次)',
                            'value' => function($model) {
                                return $model->ytd_nums;
                            }
                        ],
                        ['attribute' => 'update_time','headerOptions'=>['width'=>'7%'] + ($compactTypes ? ['class'=>'hidden-xs'] : []),'contentOptions'=>$compactTypes ? ['class'=>'hidden-xs'] : [],'label'=>'更新时间',
                            'format'=>'raw',
                            'value' => function($model) {
                                return substr($model->update_time, 10, 9);
                            }
                        ],
                        ...($compactTypes ? require __DIR__ . '/_code_type_columns.php' : []),
                        ['attribute'=>'yl_records','label'=>'遗漏记录','format'=>'raw','headerOptions'=>$compactTypes ? ['class'=>'code-type-mobile-history'] : [],'contentOptions'=>$compactTypes ? ['class'=>'code-type-mobile-history'] : [],# 'yl_records:ntext',
                            'value'=>function($model){
                                // 本页各号码类型的 yl_records 不一定含当前遗漏，保持原样不去重
                                return \backend\helpers\MissHistoryFormatter::renderListCell($model->current_miss, $model->yl_records, false);
                            }
                        ],

                        //['class' => 'yii\grid\ActionColumn'],
                    ],
                ]); ?>
                </div>
            </div>
        </div>
    </section>
    <!-- page end-->
</section>
<div class="modal fade" id="rstTipModal" tabindex="-1" role="dialog" aria-labelledby="ModalLabel"
     style="display: none;left: 50%; top: 50%;transform: translate(-50%,-50%);
     min-width:90%;min-height:50%;overflow: visible;bottom: inherit; right: inherit;
">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">×</span></button>
                <h4 class="modal-title" id="tip_msg_title">提示信息</h4>
            </div>
            <div class="modal-body">
                <div class="form-group up-reason">
                    <label id="tip_msg_rst" for="tip_msg_rst"></label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">取消</button>
                <button type="button" class="btn btn-primary" data-dismiss="modal" id="opRstConfirm">确定</button>
            </div>
        </div>
    </div>
</div>
<?php if ($isCodeTypeWindowTab && $isWindowAdmin): ?>
<div class="modal fade" id="codeTypeWindowModal" tabindex="-1" role="dialog" aria-labelledby="codeTypeWindowModalLabel">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="关闭"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title" id="codeTypeWindowModalLabel">号码类型统计时间段</h4>
            </div>
            <div class="modal-body">
                <p class="text-muted">按北京时间设置要排除的开奖时段。需恢复全天统计时，起止都填 00:00。新统计完成前继续显示原结果。</p>
                <div class="form-group"><label for="codeTypeWindowStart">排除开始时间</label><input id="codeTypeWindowStart" class="form-control" value="<?= Html::encode($configuredWindowStart) ?>" placeholder="05:00:00"></div>
                <div class="form-group"><label for="codeTypeWindowEnd">排除结束时间（结束点计入）</label><input id="codeTypeWindowEnd" class="form-control" value="<?= Html::encode($configuredWindowEnd) ?>" placeholder="08:00:00"></div>
                <div id="codeTypeWindowMsg" class="text-muted"></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">取消</button><button type="button" class="btn btn-primary" id="saveCodeTypeWindowBtn">保存并重新统计</button></div>
        </div>
    </div>
</div>
<?php endif; ?>
<script src="/chat_statics/js/jquery-1.8.0.min.js"></script>
<script>
    $(function () {
        $('.code_val').click(function () {
            var val = $(this).data('val');
            var lotteryType = $(this).data('lottery_type');
            var version = $(this).data('window-version') || 0;
            $.post('/forum/ssc-static-yl/get-code-type-static', {val:val,lottery_type:lotteryType,window_version:version}, function(rst) {
                var label = $('<div>').text(rst.val_desc).html();
                $('#tip_msg_rst').html('<strong>号码：</strong>'+label + "<br>" +'<strong>当前：</strong>'+ Number(rst.current_times) + "<br>" + '<strong>历史最大：</strong>'+ Number(rst.max_miss) + "<br>" + "<strong>遗漏记录（最新 → 更早）：</strong>" + renderMissHistory(rst.current_times, rst.yl_str));
                $('#rstTipModal').modal('show');
            }).fail(function (xhr) {
                if (xhr.status === 409) {
                    $('#tip_msg_rst').text('统计结果已更新，请刷新页面后查看。');
                    $('#rstTipModal').modal('show');
                }
            });
        });
        <?php if ($isCodeTypeWindowTab && $isWindowAdmin): ?>
        var status = $('#codeTypeWindowStatus');
        var modalMessage = $('#codeTypeWindowMsg');
        var buttons = $('#saveCodeTypeWindowBtn, #rebuildCodeTypeWindowBtn');
        var periodType = <?= (int)$lottery_type ?>;
        function poll(attempt) {
            if (attempt >= 90) {
                status.text('统计尚未完成，可稍后刷新查看。');
                buttons.prop('disabled', false);
                return;
            }
            window.setTimeout(function () {
                $.ajax({url: '/forum/ssc-static-yl/code-type-yl-window-status', data: {lottery_type: periodType}, dataType: 'json', cache: false, timeout: 5000})
                    .done(function (rst) {
                        status.text(rst.message || '');
                        if (rst.rebuild_status === 'queued' || rst.rebuild_status === 'running') {
                            poll(attempt + 1);
                        } else if (rst.rebuild_status === 'success') {
                            window.location.reload();
                        } else {
                            buttons.prop('disabled', false);
                        }
                    }).fail(function () {
                        status.text('暂时无法读取统计状态，正在重试…');
                        poll(attempt + 1);
                    });
            }, 6000);
        }
        function submit(path, fields, saving) {
            fields.lottery_type = periodType;
            fields[<?= Json::htmlEncode(Yii::$app->request->csrfParam) ?>] = <?= Json::htmlEncode(Yii::$app->request->csrfToken) ?>;
            buttons.prop('disabled', true);
            $.ajax({url: '/forum/ssc-static-yl/' + path, type: 'POST', data: fields, dataType: 'json', timeout: 10000})
                .done(function (rst) {
                    if (saving) { $('#codeTypeWindowModal').modal('hide'); }
                    modalMessage.text('');
                    status.text(rst.message || '已进入后台队列');
                    poll(0);
                }).fail(function (xhr) {
                    var rst;
                    try { rst = JSON.parse(xhr.responseText); } catch (error) { rst = {}; }
                    (saving ? modalMessage : status).text(rst.message || '提交未确认，请刷新页面查看状态。');
                    buttons.prop('disabled', false);
                });
        }
        $('#saveCodeTypeWindowBtn').click(function () {
            submit('save-code-type-yl-window-settings', {
                exclude_start_time: $('#codeTypeWindowStart').val(), exclude_end_time: $('#codeTypeWindowEnd').val()
            }, true);
        });
        $('#rebuildCodeTypeWindowBtn').click(function () { submit('rebuild-code-type-yl-window', {}, false); });
        <?php if (in_array($windowStatus, ['queued', 'running'], true)): ?>
        buttons.prop('disabled', true);
        poll(0);
        <?php endif; ?>
        <?php endif; ?>
    })
</script>
