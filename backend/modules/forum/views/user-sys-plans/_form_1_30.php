<?php

use yii\helpers\Html;
use yii\widgets\ActiveForm;

/* @var $this yii\web\View */
/* @var $model backend\models\UserSysPlans */
/* @var $form yii\widgets\ActiveForm */
?>

<style>
    .form-control{
        padding: 0px 1px;
    }
</style>
<div class="user-sys-plans-form row">
    <div class="col-lg-12">
        <section class="panel">
            <header class="panel-heading">
                <?= Html::encode($this->title).'[快选-二字定]' ?>
            </header>
            <div class="panel-body">
                <?php $form = ActiveForm::begin(); ?>
                <?php include __DIR__.'/real_bet_window.php'; ?>
                    <!--?= $form->field($model, 'uid')->textInput(['maxlength' => true]) ?-->

                    <!--?= $form->field($model, 'account')->textInput(['maxlength' => true]) ?-->

                <input type="hidden" value="<?=$tz_type?>" name="UserSysPlans[tz_type]">
                <div class="row">
                    <div class="col-lg-2 col-xs-4">
                        <?= $form->field($model, 'playway')->radioList([
                        '1'=>'二字定',
                        //'2'=>'三字定',
                        //'3'=>'四字定',
                    ])->label('投注方式') ?>
                    </div>
                    <div class="col-lg-2 col-xs-4">
                    <!--?= $form->field($model, 'status')->textInput() ?-->
                    <?= $form->field($model, 'status')->radioList([
                        '0'=>'关闭',
                        '1'=>'开启',
                    ])->label('投注状态') ?>
                    </div>
                    <div class="col-lg-2 col-xs-4">
                        <?= $form->field($model, 'is_test')->radioList([
                            '0'=>'真',
                            '1'=>'模拟',
                        ])->label('真/模拟') ?>
                    </div>
                    <div class="col-lg-2 col-xs-6">
                        <?= $form->field($model, 'single')->textInput() ?>
                    </div>
                </div>
                <!--排除、上奖模板引入-->
                <?php include(dirname(__FILE__).'/arise_or_not.php');?>

                <!--固定位置模板引入-->
                <?php include(dirname(__FILE__).'/fixed_positions.php');?>

                <!--配数表单引入-->
                <?php include(dirname(__FILE__).'/peishu_form.php'); ?>

                <!--定位合分模板引入-->
                <?php include(dirname(__FILE__).'/dw_hefen_form.php');?>

                <div class="row">
                    <div class="col-lg-2 col-xs-4">
                        <?= $form->field($model, 'no_fix_hefen_pos_2')->checkboxList(
                            [1=>'两数'],
                            [
                                'item' => function ($index, $label, $name, $checked, $value) {
                                    $options = [
                                        'class' => 'checkbox-item',
                                        'label' => $label,
                                        'value' => $value,
                                        'checked' => $checked,
                                    ];

                                    return Html::checkbox($name, $checked, $options);
                                }
                            ]
                        )->label('不定位合分') ?>
                    </div>
                    <div class="col-lg-2 col-xs-6">
                        <?= $form->field($model, 'no_fix_hefen2')->textInput()->label('两数不定位合分:值')?>
                    </div>
                </div>

                <div class="row">
                    <div class="col-lg-3 col-xs-4">
                        <!--?= $form->field($model, 'hz_Arr')->textInput()->label('上奖号码(四个数字一组)，多组英文逗号隔开') ?-->
                    <?= $form->field($model, 'type_2')->checkBoxList([
                        0=>'除',
                        1=>'取'
                    ])->label('双重') ?>
                    </div>
                    <div class="col-lg-3 col-xs-4">
                    <?= $form->field($model, 'type_2b')->checkBoxList([
                        0=>'除',
                        1=>'取'
                    ])->label('两兄弟') ?>
                    </div>
                    <div class="col-lg-3 col-xs-4">
                    <?= $form->field($model, 'type_log')->checkBoxList([
                        //0=>'非四单四双',
                        0=>'除',
                        1=>'取',
                    ])->label('对数') ?>
                    </div>
                </div>

                <!--对数表单引入-->
                <?php include(dirname(__FILE__).'/log_form.php'); ?>

                <!--大小、单双模板引入-->
                <?php include(dirname(__FILE__).'/dx_ds.php');?>

                <!--分离数数表单引入-->
                <?php //include(dirname(__FILE__).'/fenli_shu_form.php'); ?>

                <div class="row">
                    <div class="col-lg-6 col-xs-6">
                        <?= $form->field($model, 'hz')->checkboxList($hzArr)->label('投注类型(和值)') ?>
                    </div>
                    <div class="col-lg-3 col-xs-6">
                        <?= $form->field($model, 'singles')->textInput()->label('倍数梯度[元],如:1-3-7-15-31-62-125-251') ?>
                    </div>
                    <div class="col-lg-3 col-xs-6">
                        <?= $form->field($model, 'bet_while_miss')->textInput()->label('遗漏x期投,如:10') ?>
                    </div>
                </div>

                <!--动态过滤号码-->
                <?php include(dirname(__FILE__).'/filter_dynamic.php'); # 动态过滤号码 ?>

                <!--止盈止损-->
                <?php include(dirname(__FILE__).'/take_or_stop_profits.php'); ?>

                <?= $form->field($model, 'tz_sites')->checkboxList($tz_sites_Arr)->label('投注站点') ?>

                <!--?= $form->field($model, 'created_at')->textInput() ?-->

                <!--?= $form->field($model, 'updated_at')->textInput() ?-->

                <!--?= $form->field($model, 'update_time')->textInput() ?-->

                <?php include __DIR__.'/act-button.php'; ?>
                <?php ActiveForm::end(); ?>
            </div>
        </section>
    </div>
</div>
<div class="modal fade" id="rstTipModal" tabindex="-1" role="dialog" aria-labelledby="twod-query-title" aria-hidden="true">
    <div class="modal-dialog" role="document" style="max-width:720px;width:94%;margin:40px auto;">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="关闭"><span aria-hidden="true">×</span></button>
                <h4 class="modal-title" id="twod-query-title">二定遗漏查询</h4>
            </div>
            <div class="modal-body"><div id="twod-query-result" style="white-space:pre-wrap;overflow-wrap:anywhere;max-height:60vh;overflow:auto"></div></div>
            <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">关闭</button></div>
        </div>
    </div>
</div>
<div class="modal fade" id="modalTable" tabindex="-1" role="dialog" aria-labelledby="profits-query-title" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document" style="max-width:900px;width:96%;margin:40px auto;">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="关闭"><span aria-hidden="true">×</span></button>
                <h4 class="modal-title" id="profits-query-title">利润统计</h4>
            </div>
            <div class="modal-body" style="overflow:auto;max-height:65vh">
                <p id="modalTable-title"></p>
                <table class="table table-bordered table-hover">
                    <thead><tr><th>#</th><th>时间</th><th>盈亏</th><th>中期数</th><th>总期数</th><th>总组数</th></tr></thead>
                    <tbody id="twod-profits-rows"></tbody>
                </table>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">关闭</button></div>
        </div>
    </div>
</div>
<!-- 页面布局已加载 jQuery，无需重复加载 -->
<script>
$(function () {
    $('.id-query').on('click', function () {
        var $button = $(this);
        var $result = $('#twod-query-result');
        var $form = $button.closest('form');
        $button.prop('disabled', true);
        $result.text('正在按当前填写条件查询，请稍候…');
        $('#rstTipModal').modal('show');
        $.ajax({
            url: '/forum/ssc-static-yl/query',
            method: 'POST',
            dataType: 'json',
            data: $form.serialize() + '&type=' + encodeURIComponent($button.data('type'))
        }).done(function (rst) {
            if (!rst || Number(rst.status) >= 400) {
                $result.text((rst && rst.msg) || '查询失败，请检查筛选条件后重试。');
                return;
            }
            var queryLines = [
                '号码：' + (rst.code_desc || '当前筛选结果'),
                '组数：' + (rst.counts == null ? 0 : rst.counts),
                '当前遗漏：' + (rst.current_times == null ? 0 : rst.current_times),
                '本周最大遗漏：' + (rst.week_max_miss == null ? 0 : rst.week_max_miss) + ' 次；最大连中：' + (rst.week_max_hit == null ? 0 : rst.week_max_hit) + ' 次',
                '本月最大遗漏：' + (rst.month_max_miss == null ? 0 : rst.month_max_miss) + ' 次；最大连中：' + (rst.month_max_hit == null ? 0 : rst.month_max_hit) + ' 次',
                '遗漏记录：' + (rst.yl_str || '暂无记录')
            ];
            $result.text(queryLines.join('\n'));
        }).fail(function () {
            $result.text('查询请求失败，请稍后重试。');
        }).always(function () {
            $button.prop('disabled', false);
        });
    });

    $('.id-query-profits').on('click', function () {
        var $button = $(this);
        var $rows = $('#twod-profits-rows').empty();
        var $form = $button.closest('form');
        $button.prop('disabled', true);
        $('#modalTable-title').text('正在按当前填写条件统计…');
        $('#modalTable').modal('show');
        $.ajax({
            url: '/forum/ssc-static-yl/query-profits',
            method: 'POST',
            dataType: 'json',
            data: $form.serialize() + '&static_type=' + encodeURIComponent($button.data('static-type'))
        }).done(function (rst) {
            if (!rst || Number(rst.status) >= 400 || !$.isArray(rst.datas)) {
                $('#modalTable-title').text((rst && rst.msg) || '利润统计失败，请检查条件后重试。');
                return;
            }
            $('#modalTable-title').text(rst.code_desc || '当前筛选结果');
            $.each(rst.datas, function (index, row) {
                var $tr = $('<tr>');
                var values = [index + 1, row.time, row.profits, row.zj_qishus, row.all_qishus, row.counts];
                for (var i = 0; i < values.length; i++) {
                    $tr.append($('<td>').text(values[i] == null ? '' : values[i]));
                }
                $rows.append($tr);
            });
        }).fail(function () {
            $('#modalTable-title').text('利润统计请求失败，请稍后重试。');
        }).always(function () {
            $button.prop('disabled', false);
        });
    });

    $('.checkbox-item').click(function() {
        var name = $(this).attr('name');
        $('input[name="' + name + '"]').not(this).prop('checked', false);
    });
    // 动态过滤按钮事件已在 filter_dynamic.php 中统一处理
});
</script>
