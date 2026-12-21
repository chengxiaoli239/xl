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

$this->registerCss(<<<'CSS'
.combo-yl-grid .combo-mobile-omission {
    display: none;
}

/* Keep the history column inside the desktop table instead of letting the
 * long history value disappear off the right edge of the viewport. */
@media (min-width: 768px) {
    .combo-yl-grid .table {
        width: 100%;
        table-layout: fixed;
    }

    .combo-yl-grid .table th,
    .combo-yl-grid .table td {
        min-width: 0;
        overflow-wrap: anywhere;
        word-break: break-word;
    }

    .combo-yl-grid .table th:nth-child(1),
    .combo-yl-grid .table td:nth-child(1) {
        width: 5%;
    }

    .combo-yl-grid .table th:nth-child(2),
    .combo-yl-grid .table td:nth-child(2) {
        width: 13%;
    }

    .combo-yl-grid .table th:nth-child(3),
    .combo-yl-grid .table td:nth-child(3),
    .combo-yl-grid .table th:nth-child(4),
    .combo-yl-grid .table td:nth-child(4),
    .combo-yl-grid .table th:nth-child(5),
    .combo-yl-grid .table td:nth-child(5),
    .combo-yl-grid .table th:nth-child(6),
    .combo-yl-grid .table td:nth-child(6) {
        width: 9%;
        text-align: center;
    }

    .combo-yl-grid .table th:nth-child(8),
    .combo-yl-grid .table td:nth-child(8) {
        width: 37%;
        text-align: left;
    }
}

@media (max-width: 767px) {
    .combo-yl-grid {
        margin-right: -8px;
        margin-left: -8px;
    }

    .combo-yl-grid .table {
        display: block;
        table-layout: fixed;
        width: 100%;
    }

    .combo-yl-grid .table thead,
    .combo-yl-grid .table tbody {
        display: block;
    }

    .combo-yl-grid .table tr {
        display: grid;
        grid-template-columns: minmax(0, .88fr) minmax(112px, 1.2fr) minmax(0, 2.5fr);
        align-items: stretch;
    }

    .combo-yl-grid .table tr > .combo-mobile-serial {
        display: none;
    }

    .combo-yl-grid .table tr > :nth-child(2) {
        grid-column: 1;
        grid-row: 1;
    }

    .combo-yl-grid .table tr > .combo-mobile-omission {
        display: table-cell !important;
        grid-column: 2;
        grid-row: 1;
    }

    .combo-yl-grid .table tr > .combo-mobile-history {
        display: table-cell !important;
        grid-column: 3;
        grid-row: 1;
    }

    .combo-yl-grid .table th,
    .combo-yl-grid .table td {
        min-width: 0;
        width: auto;
        padding: 5px 6px;
        font-size: 12px;
        line-height: 1.45;
        vertical-align: middle;
        overflow-wrap: anywhere;
    }

    .combo-yl-grid .table thead th {
        text-align: center;
        background: #f4f7fa;
    }

    .combo-yl-grid .table tbody td:nth-child(2) {
        text-align: center;
        font-weight: 600;
    }

    .combo-yl-grid .table .combo-mobile-omission {
        text-align: left;
    }

    .combo-yl-grid .table .combo-mobile-omission .omission-line {
        display: block;
        white-space: nowrap;
    }

    .combo-yl-grid .table .combo-mobile-omission .omission-line + .omission-line {
        margin-top: 2px;
    }

    .combo-yl-grid .table .combo-mobile-history {
        text-align: left;
        word-break: break-word;
    }
}

@media (max-width: 380px) {
    .combo-yl-grid .table tr {
        grid-template-columns: minmax(0, .78fr) minmax(108px, 1.16fr) minmax(0, 2.35fr);
    }

    .combo-yl-grid .table th,
    .combo-yl-grid .table td {
        padding-right: 4px;
        padding-left: 4px;
        font-size: 11px;
    }
}
CSS
);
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

            <div class="table-responsive combo-yl-grid">
                <?= GridView::widget([
                    'dataProvider' => $dataProvider,
                    'tableOptions' => ['class' => 'table table-striped table-bordered'],
                    'columns' => [
                        [
                            'class' => 'yii\grid\SerialColumn',
                            'headerOptions' => ['class' => 'combo-mobile-serial'],
                            'contentOptions' => ['class' => 'combo-mobile-serial'],
                        ],
                        ['attribute' => 'code', 'label' => '号码'],
                        [
                            'attribute' => 'current_miss',
                            'label' => '当前遗漏',
                            'headerOptions' => ['class' => 'hidden-xs'],
                            'contentOptions' => ['class' => 'hidden-xs'],
                            'format' => 'raw',
                            'value' => static function ($row) use ($periods, $isThreeIndefinite) {
                                $display = !empty($row['is_window_limit']) ? '≥'.$periods : (string)$row['current_miss'];
                                return \backend\helpers\MissHistoryFormatter::renderValue($row['current_miss'], $display, $isThreeIndefinite ? 5 : null);
                            },
                        ],
                        [
                            'attribute' => 'last_time_miss', 'label' => '上次遗漏', 'format' => 'raw',
                            'headerOptions' => ['class' => 'hidden-xs'],
                            'contentOptions' => ['class' => 'hidden-xs'],
                            'value' => static fn($row) => \backend\helpers\MissHistoryFormatter::renderValue($row['last_time_miss'], (string)$row['last_time_miss'], $isThreeIndefinite ? 5 : null),
                        ],
                        [
                            'attribute' => 'max_miss', 'label' => '区间最大遗漏', 'format' => 'raw',
                            'headerOptions' => ['class' => 'hidden-xs'],
                            'contentOptions' => ['class' => 'hidden-xs'],
                            'value' => static fn($row) => \backend\helpers\MissHistoryFormatter::renderValue($row['max_miss'], (string)$row['max_miss'], $isThreeIndefinite ? 5 : null),
                        ],
                        [
                            'attribute' => 'hit_count',
                            'label' => '命中次数',
                            'headerOptions' => ['class' => 'hidden-xs'],
                            'contentOptions' => ['class' => 'hidden-xs'],
                        ],
                        [
                            'label' => '遗漏',
                            'format' => 'raw',
                            'headerOptions' => ['class' => 'combo-mobile-omission'],
                            'contentOptions' => ['class' => 'combo-mobile-omission'],
                            'value' => static function ($row) use ($periods) {
                                $current = !empty($row['is_window_limit']) ? '≥'.$periods : $row['current_miss'];
                                $lines = [
                                    '当前：' . $current,
                                    '上次：' . $row['last_time_miss'],
                                    '区间最大：' . $row['max_miss'],
                                    '命中次数：' . $row['hit_count'],
                                ];
                                return implode('', array_map(static function ($line) {
                                    return Html::tag('span', Html::encode($line), ['class' => 'omission-line']);
                                }, $lines));
                            },
                        ],
                        [
                            'attribute' => 'yl_records',
                            'label' => '遗漏记录',
                            'format' => 'raw',
                            'headerOptions' => ['class' => 'combo-mobile-history'],
                            'contentOptions' => ['class' => 'combo-mobile-history'],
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
