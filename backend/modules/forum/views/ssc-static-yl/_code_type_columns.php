<?php

use yii\helpers\Html;

$this->registerCss(<<<'CSS'
.code-type-grid .code-type-mobile-omission { display: none; }

@media (max-width: 767px) {
    .code-type-grid {
        margin-right: -8px;
        margin-left: -8px;
    }

    .code-type-grid .table {
        display: block;
        table-layout: fixed;
        width: 100%;
    }

    .code-type-grid .table thead,
    .code-type-grid .table tbody {
        display: block;
    }

    .code-type-grid .table tr {
        display: grid;
        grid-template-columns: minmax(0, .88fr) minmax(128px, 1.2fr) minmax(0, 2.5fr);
        align-items: stretch;
    }

    .code-type-grid .table tr > .code-type-mobile-serial {
        display: none !important;
    }

    .code-type-grid .table tr > :nth-child(2) {
        grid-column: 1;
        grid-row: 1;
    }

    .code-type-grid .table tr > .code-type-mobile-omission {
        display: block !important;
        grid-column: 2;
        grid-row: 1;
        text-align: left;
    }

    .code-type-grid .table tr > .code-type-mobile-history {
        display: block !important;
        grid-column: 3;
        grid-row: 1;
        text-align: left;
        word-break: break-word;
    }

    .code-type-grid .table th,
    .code-type-grid .table td {
        width: auto;
        min-width: 0;
        padding: 5px 6px;
        font-size: 12px;
        line-height: 1.45;
        vertical-align: middle;
        overflow-wrap: anywhere;
    }

    .code-type-grid .table thead th {
        text-align: center;
        background-color: #f4f7fa;
        white-space: nowrap;
    }

    .code-type-grid .table tbody td:nth-child(2) {
        text-align: center;
        font-weight: 600;
    }

    .code-type-grid .table .code-type-mobile-omission .omission-line {
        display: block;
        white-space: nowrap;
    }

    .code-type-grid .table .code-type-mobile-omission .omission-line + .omission-line {
        margin-top: 2px;
    }

    .code-type-grid .table .code-type-mobile-history {
        padding: 6px 8px;
        font-size: 13px;
    }
}

@media (max-width: 380px) {
    .code-type-grid .table tr {
        grid-template-columns: minmax(0, .78fr) minmax(120px, 1.16fr) minmax(0, 2.35fr);
    }

    .code-type-grid .table th,
    .code-type-grid .table td {
        padding-right: 4px;
        padding-left: 4px;
        font-size: 11px;
    }
}
CSS
);

return [
    [
        'label' => '遗漏',
        'headerOptions' => ['class' => 'visible-xs code-type-mobile-omission'],
        'contentOptions' => ['class' => 'visible-xs code-type-mobile-omission'],
        'format' => 'raw',
        'value' => static function ($model) {
            $lines = [
                '当前：' . $model->current_miss,
                '上次：' . $model->last_time_miss,
                '区间最大：' . $model->max_miss,
                '历史最大：' . $model->history_max_miss,
                '组数：' . $model->count . ' · 理论次/天：' . $model->theory_nums_perdate,
                '今出：' . $model->today_nums . ' · 昨出：' . $model->ytd_nums,
                '更新：' . substr((string)$model->update_time, 11, 8),
            ];
            return implode('', array_map(static function ($line) {
                return Html::tag('span', Html::encode($line), ['class' => 'omission-line']);
            }, $lines));
        },
    ],
];
