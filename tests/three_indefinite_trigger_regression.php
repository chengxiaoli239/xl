<?php

error_reporting(E_ALL & ~E_DEPRECATED);
require dirname(__DIR__).'/vendor/autoload.php';
require dirname(__DIR__).'/vendor/yiisoft/yii2/Yii.php';
Yii::setAlias('@backend', dirname(__DIR__).'/backend');
Yii::setAlias('@common', dirname(__DIR__).'/common');

use backend\service\plans\ThreeIndefiniteTriggerService as Trigger;
use backend\service\statics\yl\ThreeIndefiniteYlService;

function check($expected, $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message.' expected='.json_encode($expected).' actual='.json_encode($actual));
    }
}

check(null, Trigger::config([]), '旧计划未启用');
$config = Trigger::normalizeParams(['x' => '1', 'y' => '5']);
check(['x' => 1, 'y' => 5], $config, '参数标准化');
foreach ([['x' => '、', 'y' => 5], ['x' => '１', 'y' => 5], ['x' => -1, 'y' => 5], ['x' => 121, 'y' => 5], ['x' => 1, 'y' => 0], ['x' => 1, 'y' => 1001], ['x' => [], 'y' => 5], ['x' => '1.0', 'y' => 5]] as $bad) {
    try {
        Trigger::normalizeParams($bad);
        throw new RuntimeException('错误参数应被拒绝');
    } catch (InvalidArgumentException $expected) {
    }
}
$ranking = [
    ['code' => '678', 'current_miss' => 5],
    ['code' => '236', 'current_miss' => 5],
    ['code' => '012', 'current_miss' => 4],
];
check(['code' => '236', 'current_miss' => 5], Trigger::select($ranking, $config), '并列按号码升序取一个');
check(['code' => '678', 'current_miss' => 5], Trigger::select($ranking, ['x' => 2, 'y' => 5]), '指定第二名');
check(['code' => '012', 'current_miss' => 4], Trigger::select($ranking, ['x' => 0, 'y' => 4]), '任意排名保留前导零');
check(null, Trigger::select($ranking, ['x' => 1, 'y' => 4]), '只看指定名次');
check(null, Trigger::select($ranking, ['x' => 1, 'y' => 6]), '恰好遗漏，未达到不触发');
check(null, Trigger::select([['code' => '012', 'current_miss' => 5, 'is_window_limit' => true]], $config), '统计窗口下界不能当作精确遗漏');
check(null, Trigger::select([['code' => '012', 'current_miss' => 6]], $config), '超过遗漏不追投');
check([], Trigger::filterCodes(['1,2,3,4'], null), '无入选不能回落原号码');

$all = array_map(static fn($number) => str_pad((string)$number, 4, '0', STR_PAD_LEFT), range(0, 9999));
$selected = Trigger::filterCodes($all, ['code' => '123']);
check(7599, count($selected), '三不定合123覆盖7599组');
foreach (['012', '236', '678', '789'] as $code) {
    check(7599, count(Trigger::filterCodes($all, ['code' => $code])), $code.'覆盖率与正确口径一致');
}
check(['0,0,0,1'], Trigger::filterCodes(['0,0,0,1', '9,9,9,9'], ['code' => '123']), '不扩大原池且保持格式');
check(false, ThreeIndefiniteYlService::isHit('123', [9, 9, 9, 9]), '以和值尾数判断');

$state = ['next_index' => 0, 'last_record_id' => 0];
$record = ['id' => 1, 'qihao' => '1001', 'status' => 1, 'bonus' => '1.00', 'profits' => '-2.00', 'cancel_status' => 0];
$one = Trigger::settle($state, $record, 3);
check(1, $one['next_index'], '有奖金即命中，即使整组亏损也进下一档');
check($one, Trigger::settle($one, $record, 3), '重复结算幂等');
$two = Trigger::settle($one, array_merge($record, ['id' => 2, 'qihao' => '1002']), 3);
check(2, $two['next_index'], '第二次命中进第三档');
check(0, Trigger::settle($two, array_merge($record, ['id' => 3]), 3)['next_index'], '最后一档命中回第一档');
check(0, Trigger::settle($two, array_merge($record, ['id' => 3, 'bonus' => 0]), 3)['next_index'], '不中回第一档');
check($two, Trigger::settle($two, array_merge($record, ['id' => 3, 'status' => 0]), 3), '未结算不推进');
check($two, Trigger::settle($two, array_merge($record, ['id' => 3, 'cancel_status' => 1]), 3), '撤单不推进');
check(['0.1', '0.2', '0.3'], Trigger::singles('0.1-0.2-0.3', 0.1), '梯度解析');
foreach (['0.1-0', 'NaN', '-0.1', '0.1-2x'] as $bad) {
    try {
        Trigger::singles($bad, 0.1);
        throw new RuntimeException('无效倍数应拒绝');
    } catch (InvalidArgumentException $expected) {
    }
}
$attributes = ['plan_type' => 9, 'tz_type' => 25, 'playway' => 3, 'lottery_type' => 8, 'is_test' => 1, 'singles' => '0.1-0.2-0.3'];
$hz = ['filter_dynamic_types2' => [['type' => 53, 'params' => $config]]];
$saved = Trigger::savedState($hz, $attributes);
check($saved, Trigger::savedState($hz, $attributes, [Trigger::STATE_KEY => $saved]), '不相关编辑保留梯度');
check(false, $saved['generation'] === Trigger::savedState($hz, array_merge($attributes, ['is_test' => 0]), [Trigger::STATE_KEY => $saved])['generation'], '切换真模拟重建独立代次');
Trigger::validatePlan($attributes);
foreach ([['playway' => 2], ['tz_type' => 22], ['plan_type' => 16], ['buy_type' => 0], ['bet_op_to_wp' => 2], ['is_number_monitor' => 1], ['is_batch_simulate' => 1]] as $bad) {
    try {
        Trigger::validatePlan(array_merge($attributes, $bad));
        throw new RuntimeException('不支持的计划必须拒绝');
    } catch (InvalidArgumentException $expected) {
    }
}
echo "three_indefinite_trigger_regression: OK\n";
