<?php

use yii\grid\GridView;
use yii\helpers\Html;

$isFiveAllReverse = (int)$combo_type === \backend\service\statics\yl\FiveAllReverseYlService::TYPE;
$isFiveCombo = (int)$combo_type === \backend\service\statics\yl\FiveComboYlService::TYPE;
$isThreeDistinct = (int)$combo_type === \backend\service\statics\yl\ThreeDistinctYlService::TYPE;
$isThreeIndefinite = (int)$combo_type === \backend\service\statics\yl\ThreeIndefiniteYlService::TYPE;
$isThreeBrothers = (int)$combo_type === \backend\service\statics\yl\ThreeBrothersYlService::TYPE;
$isFourSame = (int)$combo_type === \backend\service\statics\yl\FourSameYlService::TYPE;
$isTwoCombo = (int)$combo_type === \backend\service\statics\yl\TwoComboYlService::TYPE;
$comboLength = $isTwoCombo ? 2 : ($isFiveCombo || $isFiveAllReverse ? 5 : 3);
$comboName = $isFourSame ? '四重' : ($isTwoCombo ? '二字复式' : ($isFiveAllReverse ? '五字全倒' : ($isFiveCombo ? '五字复式' : ($isThreeBrothers ? '三兄弟' : ($isThreeIndefinite ? '三不定合' : ($isThreeDistinct ? '三字不重复' : '三字复式'))))));
$codeExample = $isFourSame ? '0000' : ($isTwoCombo ? '01' : ($comboLength === 5 ? '01234' : '012'));
$hitDescription = $isFourSame ? '前四位与所选四重号码完全相同即命中；' : ($isFiveAllReverse ? '前四位为所选五个数字中的四个不同数字，顺序不限；' : ($isThreeBrothers ? '前四位去重后包含所选三个相邻数字即命中，0和9首尾相邻；' : ($isThreeDistinct ? '前四位包含所选三个不同数字即命中，顺序不限；' : '前四位都属于所选'.$comboLength.'个数字即命中；')));
if ((int)$combo_type === \backend\service\statics\yl\ThreeSameYlService::TYPE) {
    $comboName = '三重';
    $codeExample = '000';
    $hitDescription = '前四位中所选数字至少出现3次即命中，包含四重，顺序不限；';
}
if ($isThreeIndefinite) {
    $hitDescription = '前四位任取三个位置求和，和值尾数命中所选三个数字之一即命中；';
}
if ((int)$combo_type === \backend\service\statics\yl\DoublePairYlService::TYPE) {
    $comboName = '双双重';
    $codeExample = '0011';
    $hitDescription = '前四位为所选两个不同数字各出现2次即命中，顺序不限，不含三重、四重；';
}
$this->title = $comboName.'遗漏';
$this->params['breadcrumbs'][] = $this->title;
$historyPeriods = $isThreeIndefinite
    ? \backend\service\statics\yl\ThreeIndefiniteYlService::getHistoryPeriods((int)$periods)
    : (int)$periods;
?>
<section class="ssc-static-yl-index wrapper site-min-height">
    <section class="panel">
        <header class="panel-heading">
            <?php include __DIR__.'/index_tab.php'; ?>
            <?= Html::encode($this->title) ?>，统计最近 <?= (int)$periods ?> 期<?= $isThreeIndefinite ? '，遗漏记录查看最近 '.(int)$historyPeriods.' 期' : '' ?>
        </header>
        <div class="panel-body">
            <?php include __DIR__.'/code_type_tab.php'; ?>
            <?php include __DIR__.'/_miss_history_assets.php'; ?>

            <?= Html::beginForm(['index'], 'get', ['class' => 'form-inline', 'style' => 'margin-bottom:15px;']) ?>
            <?= Html::hiddenInput('SscStaticYl[lottery_type]', $lottery_type) ?>
            <?= Html::hiddenInput('SscStaticYl[type]', $combo_type) ?>
            <?= Html::hiddenInput('SscStaticYl[code_type]', $code_type) ?>
            <div class="form-group">
                <?= Html::label('统计期数', 'three-combo-periods') ?>
                <?= Html::input('number', 'periods', $periods, [
                    'id' => 'three-combo-periods',
                    'class' => 'form-control',
                    'min' => 1,
                    'max' => 10000,
                    'style' => 'width:120px;',
                ]) ?>
            </div>
            <div class="form-group">
                <?= Html::label('号码', 'three-combo-code') ?>
                <?= Html::textInput('code', $codeFilter, [
                    'id' => 'three-combo-code',
                    'class' => 'form-control',
                    'placeholder' => '如 '.$codeExample.'，多个用逗号',
                ]) ?>
            </div>
            <?= Html::submitButton('查询', ['class' => 'btn btn-primary']) ?>
            <span class="help-block" style="display:inline-block;margin:0 0 0 10px;"><?= Html::encode($hitDescription) ?>统计期数最大10000。</span>
            <?= Html::endForm() ?>

            <div class="table-responsive">
                <?= GridView::widget([
                    'dataProvider' => $dataProvider,
                    'tableOptions' => ['class' => 'table table-striped table-bordered'],
                    'columns' => [
                        ['class' => 'yii\grid\SerialColumn'],
                        ['attribute' => 'code', 'label' => '号码'],
                        [
                            'attribute' => 'current_miss',
                            'label' => '当前遗漏',
                            'format' => 'raw',
                            'value' => static function ($row) use ($periods, $isThreeIndefinite) {
                                $display = !empty($row['is_window_limit']) ? '≥'.$periods : (string)$row['current_miss'];
                                return \backend\helpers\MissHistoryFormatter::renderValue($row['current_miss'], $display, $isThreeIndefinite ? 5 : null);
                            },
                        ],
                        [
                            'attribute' => 'last_time_miss', 'label' => '上次遗漏', 'format' => 'raw',
                            'value' => static fn($row) => \backend\helpers\MissHistoryFormatter::renderValue($row['last_time_miss'], (string)$row['last_time_miss'], $isThreeIndefinite ? 5 : null),
                        ],
                        [
                            'attribute' => 'max_miss', 'label' => '区间最大遗漏', 'format' => 'raw',
                            'value' => static fn($row) => \backend\helpers\MissHistoryFormatter::renderValue($row['max_miss'], (string)$row['max_miss'], $isThreeIndefinite ? 5 : null),
                        ],
                        ['attribute' => 'hit_count', 'label' => '命中次数'],
                        [
                            'attribute' => 'yl_records',
                            'label' => '遗漏记录',
                            'format' => 'raw',
                            'value' => static function ($row) use ($periods, $isThreeIndefinite) {
                                $display = !empty($row['is_window_limit']) ? '≥'.$periods : (string)$row['current_miss'];
                                return \backend\helpers\MissHistoryFormatter::render($row['current_miss'], $row['yl_records'], $display, false, $isThreeIndefinite ? 5 : null);
                            },
                        ],
                    ],
                ]) ?>
            </div>
        </div>
    </section>
</section>
