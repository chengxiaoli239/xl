<?php

use yii\helpers\Html;
use yii\grid\GridView;

/* @var $this yii\web\View */
/* @var $searchModel backend\models\searchs\SscStaticYl */
/* @var $dataProvider yii\data\ActiveDataProvider */

//p($codeTypeName);
$this->title = Yii::t('app', 'Ssc Static Yls'); # .' [ '.$codeTypeName.' ]';
$this->params['breadcrumbs'][] = $this->title;

$this->registerCss(<<<'CSS'
.code-type-legacy-grid .legacy-mobile-omission {
    display: none;
}

@media (max-width: 767px) {
    .code-type-legacy-grid {
        margin-right: -8px;
        margin-left: -8px;
    }

    .code-type-legacy-grid .table {
        display: block;
        width: 100%;
        table-layout: fixed;
    }

    .code-type-legacy-grid .table thead,
    .code-type-legacy-grid .table tbody {
        display: block;
    }

    .code-type-legacy-grid .table tr {
        display: grid;
        grid-template-columns: minmax(88px, .9fr) minmax(122px, 1.25fr) minmax(0, 2.35fr);
        align-items: stretch;
    }

    .code-type-legacy-grid .table tr > * {
        display: none !important;
        min-width: 0;
        width: auto;
        padding: 5px 6px;
        font-size: 12px;
        line-height: 1.45;
        overflow-wrap: anywhere;
        word-break: break-word;
    }

    .code-type-legacy-grid .table tr > :nth-child(2),
    .code-type-legacy-grid .table tr > .legacy-mobile-omission,
    .code-type-legacy-grid .table tr > .legacy-mobile-history {
        display: table-cell !important;
    }

    .code-type-legacy-grid .table tr > :nth-child(2) {
        grid-column: 1;
        grid-row: 1;
    }

    .code-type-legacy-grid .table tr > .legacy-mobile-omission {
        grid-column: 2;
        grid-row: 1;
        text-align: left;
    }

    .code-type-legacy-grid .table tr > .legacy-mobile-history {
        grid-column: 3;
        grid-row: 1;
        text-align: left;
    }

    .code-type-legacy-grid .table thead th {
        text-align: center;
        background: #f4f7fa;
    }

    .code-type-legacy-grid .table .legacy-omission-line {
        display: block;
        white-space: nowrap;
    }

    .code-type-legacy-grid .table .legacy-omission-line + .legacy-omission-line {
        margin-top: 2px;
    }
}

@media (max-width: 380px) {
    .code-type-legacy-grid .table tr {
        grid-template-columns: minmax(78px, .82fr) minmax(112px, 1.2fr) minmax(0, 2.25fr);
    }

    .code-type-legacy-grid .table tr > * {
        padding-right: 4px;
        padding-left: 4px;
        font-size: 11px;
    }
}
CSS
);
?>
<section class="ssc-static-yl-index wrapper site-min-height">
    <!-- page start-->
    <section class="panel">
        <header class="panel-heading">
            <?= Html::encode($this->title) ?>
            <?php include(dirname(__FILE__).'/index_tab.php'); ?>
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

                <div class="table-responsive code-type-legacy-grid">
                <?= GridView::widget([
                    'dataProvider' => $dataProvider,
                    //'filterModel' => $searchModel,
                    'tableOptions' => ['class' => 'table table-striped table-bordered'],
                    'columns' => [
                        ['class' => 'yii\grid\SerialColumn','headerOptions'=>['width'=>'3%']],

                        //'id',
                        //'val',
                        ['attribute' => 'val','headerOptions'=>['width'=>'6%'],'label'=>'号码',
                            'format'=>'raw',
                            'value' => function($model) {
                                $txt = \backend\service\SscDataService::getStaticNameByType($model->val);
                                $options = [
                                    'class' => 'code_val',
                                    'data-val' => $txt,
                                    'data-type' => Yii::$app->request->queryParams['SscStaticYl']['type'],
                                    'data-lottery_type' => Yii::$app->request->queryParams['SscStaticYl']['lottery_type'],
                                ];
                                return Html::a($txt, 'javascript:;', $options);
                            }
                        ],
                        //'current_miss',
                        ['attribute' => 'current_miss','headerOptions'=>['width'=>'6%'],'label'=>'当前遗漏',
                            'value' => function($model) {
                                return $model->current_miss;
                            }
                        ],
                        [
                            'label' => '遗漏',
                            'format' => 'raw',
                            'headerOptions' => ['class' => 'legacy-mobile-omission'],
                            'contentOptions' => ['class' => 'legacy-mobile-omission'],
                            'value' => function ($model) {
                                $lines = [
                                    '当前：' . $model->current_miss,
                                    '上次：' . $model->last_time_miss,
                                    '区间最大：' . $model->max_miss,
                                    '历史最大：' . $model->history_max_miss,
                                    '组数：' . $model->count,
                                ];
                                return implode('', array_map(static function ($line) {
                                    return Html::tag('span', Html::encode($line), ['class' => 'legacy-omission-line']);
                                }, $lines));
                            },
                        ],
                        // 上次/最大/历史都是短数字，合并成一列，把宽度让给遗漏记录
                        [
                            'label'=>'上次/最大/历史',
                            'headerOptions'=>['width'=>'10%','title'=>'依次为：上次遗漏 / 区间最大遗漏 / 历史最大遗漏'],
                            'value'=>function($model){
                                return $model->last_time_miss.' / '.$model->max_miss.' / '.$model->history_max_miss;
                            }
                        ],
                        //'last_time_miss',
                        //'max_miss',
                        //'max_range',
                        //'history_max_miss',
                        //'codes_hz',
                        ['attribute' => 'codes_hz','headerOptions'=>['width'=>'3%'],'label'=>'和值',
                            'value' => function($model) {
                                return $model->codes_hz;
                            }
                        ],
                        ['attribute' => 'type_2b','headerOptions'=>['width'=>'3%'],'label'=>'兄弟',
                            'value' => function($model) {
                                return $model->type_2b;
                            }
                        ],
                        ['attribute' => 'type_2','headerOptions'=>['width'=>'3%'],'label'=>'双重',
                            'value' => function($model) {
                                return $model->type_2;
                            }
                        ],
                        //'type_3b',
                        ['attribute' => 'type_3b','headerOptions'=>['width'=>'3%'],'label'=>'三兄',
                            'value' => function($model) {
                                return $model->type_3b;
                            }
                        ],
                        ['attribute' => 'type_4b','headerOptions'=>['width'=>'3%'],'label'=>'四兄',
                            'value' => function($model) {
                                return $model->type_4b;
                            }
                        ],
                        //'type_3',
                        ['attribute' => 'type_3','headerOptions'=>['width'=>'3%'],'label'=>'三重',
                            'value' => function($model) {
                                return $model->type_3;
                            }
                        ],
                        //'type_4',
                        ['attribute' => 'type_4','headerOptions'=>['width'=>'3%'],'label'=>'四重',
                            'value' => function($model) {
                                return $model->type_4;
                            }
                        ],
                        //'type_22',
                        ['attribute' => 'type_22','headerOptions'=>['width'=>'3%'],'label'=>'双双',
                            'value' => function($model) {
                                return $model->type_22;
                            }
                        ],
                        //'type_4ds',
                        ['attribute' => 'type_4ds','headerOptions'=>['width'=>'3%'],'label'=>'单双',
                            'value' => function($model) {
                                return $model->type_4ds;
                            }
                        ],
                        //'count',
                        ['attribute' => 'count','headerOptions'=>['width'=>'3%'],'label'=>'组数',
                            'value' => function($model) {
                                return $model->count;
                            }
                        ],
                        //'static_nums',
                        //'theory_nums_perdate',
                        //'today_nums',
                        //'ytd_nums',
                        //'lottery_type',
                        //'status',
                        //'created_at',
                        //'updated_at',
                        //'update_time',
                        ['attribute' => 'update_time','headerOptions'=>['width'=>'7%'],'label'=>'更新时间',
                            'value' => function($model) {
                                return substr($model->update_time, 10, 9);
                            }
                        ],
                        ['attribute'=>'yl_records','label'=>'遗漏记录','format'=>'raw',# 'yl_records:ntext',
                            'headerOptions'=>['class'=>'legacy-mobile-history'],
                            'contentOptions'=>['class'=>'legacy-mobile-history'],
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

<script src="/chat_statics/js/jquery-1.8.0.min.js"></script>
<script>
$(function () {
    $('.code_val').click(function () {
        val = $(this).data('val');
        type = $(this).data('type');
        lottery_type = $(this).data('lottery_type');
        console.log(val, type, lottery_type);
        $.post('/forum/ssc-static-yl/get-val-static', {val:val,type:type,lottery_type:lottery_type}, function(rst) {
            $('#tip_msg_rst').html('<strong>号码：</strong>'+val + "<br>" +'<strong>当前：</strong>'+ rst.current_times + "<br>" + '<strong>历史最大：</strong>'+ rst.max_miss + "<br>" + "<strong>遗漏记录（最新 → 更早）：</strong>" + renderMissHistory(rst.current_times, rst.yl_str))
            $('#rstTipModal').modal('show');
        });
    });
})
</script>
