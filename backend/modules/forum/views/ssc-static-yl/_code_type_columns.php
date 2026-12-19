<?php

use yii\helpers\Html;

$this->registerCss(<<<'CSS'
.code-type-grid .code-type-mobile-summary,
.code-type-grid .code-type-mobile-draw { display: none; }
@media (max-width: 767px) {
    .code-type-grid .type-detail { display: block; color: #586675; font-weight: 400; margin-top: 3px; }
    .code-type-grid .table { display: block; }
    .code-type-grid .table thead, .code-type-grid .table tbody { display: block; }
    .code-type-grid .table th.hidden-xs, .code-type-grid .table td.hidden-xs { display: none !important; }
    .code-type-grid .table tr {
        display: grid;
        grid-template-columns: minmax(0, 1fr) minmax(0, 1.38fr) minmax(0, 1.12fr);
    }
    .code-type-grid .table tr > :first-child:not(:only-child) { display: none; }
    .code-type-grid .table tr > :nth-child(2) { grid-column: 1; grid-row: 1; }
    .code-type-grid .table tr > :nth-child(3) { grid-column: 1; grid-row: 2; }
    .code-type-grid .table tr > .code-type-mobile-summary { display: table-cell; grid-column: 2; grid-row: 1 / 3; }
    .code-type-grid .table tr > .code-type-mobile-draw { display: table-cell; grid-column: 3; grid-row: 1 / 3; }
    .code-type-grid .table tr > .code-type-mobile-history { grid-column: 1 / -1; }
    .code-type-grid .table > thead > tr > .code-type-mobile-history {
        grid-column: 1 / -1;
        grid-row: 3;
        padding: 6px 8px;
        text-align: left;
        background-color: #f4f7fa;
    }
    .code-type-grid .table > thead > tr > th,
    .code-type-grid .table > tbody > tr > td {
        width: auto; min-width: 0; padding: 4px; text-align: center;
        font-size: 12px; line-height: 1.45; align-content: center;
    }
    .code-type-grid .table > tbody > tr > td:last-child {
        padding: 6px 8px; text-align: left; font-size: 13px;
    }
    .code-type-grid .table > tbody > tr > .code-type-mobile-history { padding: 6px 8px; text-align: left; font-size: 13px; }
}
CSS
);

return [
    [
        'header' => '上次/最大/历史<span class="type-detail">组数 / 理论次/天</span>',
        'headerOptions' => ['class' => 'visible-xs code-type-mobile-summary', 'title' => '上次遗漏 / 区间最大遗漏 / 历史最大遗漏'],
        'contentOptions' => ['class' => 'visible-xs code-type-mobile-summary'],
        'format' => 'raw',
        'value' => static function ($model) {
            return Html::encode($model->last_time_miss . ' / ' . $model->max_miss . ' / ' . $model->history_max_miss)
                . Html::tag('span', Html::encode($model->count . '组 / ' . $model->theory_nums_perdate . '次'), ['class' => 'type-detail']);
        },
    ],
    [
        'header' => '今出 / 昨出(次)<span class="type-detail">更新时间</span>',
        'headerOptions' => ['class' => 'visible-xs code-type-mobile-draw'],
        'contentOptions' => ['class' => 'visible-xs code-type-mobile-draw'],
        'format' => 'raw',
        'value' => static function ($model) {
            return Html::encode($model->today_nums . ' / ' . $model->ytd_nums)
                . Html::tag('span', Html::encode(substr((string)$model->update_time, 11, 8)), ['class' => 'type-detail']);
        },
    ],
];
