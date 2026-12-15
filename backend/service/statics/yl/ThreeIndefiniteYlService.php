<?php

namespace backend\service\statics\yl;

/**
 * 三不定合遗漏：从 0-9 选择 3 个不同数字，共 120 组；
 * 开奖前四位中包含所选三个数字即命中，位置不限。
 *
 * 该口径与“三字不重复”一致，单独提供业务名称和统计类型，避免改变既有入口。
 */
class ThreeIndefiniteYlService extends ThreeDistinctYlService
{
    public const TYPE = 20;
    public const ROW_VAL = 'three_indefinite';
}
