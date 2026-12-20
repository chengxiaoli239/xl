<?php

error_reporting(E_ALL & ~E_DEPRECATED);
define('YII_ENABLE_ERROR_HANDLER', false);
require dirname(__DIR__).'/vendor/autoload.php';
require dirname(__DIR__).'/vendor/yiisoft/yii2/Yii.php';
Yii::setAlias('@backend', dirname(__DIR__).'/backend');
Yii::setAlias('@common', dirname(__DIR__).'/common');

use backend\models\UserSysPlans;
use backend\service\plans\ThreeIndefiniteTriggerService as Trigger;
use backend\service\plans\ThreeIndefiniteTriggerRuntime as Runtime;
use backend\service\statics\yl\ThreeIndefiniteYlService;

function throw_info($message) { throw new RuntimeException($message); }
function push_queue_fast($class, $payload) { $GLOBALS['synthetic_pushes'][] = $payload; return true; }

function commonRedis()
{
    static $redis;
    return $redis ??= new class {
        public function get($key) { return false; }
        public function setex($key, $ttl, $value) { return true; }
    };
}

function assertTrigger($expected, $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message.' expected='.json_encode($expected).' actual='.json_encode($actual));
    }
}

new yii\console\Application([
    'id' => 'synthetic-three-indefinite-trigger', 'basePath' => dirname(__DIR__),
    'components' => ['db' => ['class' => yii\db\Connection::class, 'dsn' => 'sqlite::memory:'], 'cache' => ['class' => yii\caching\ArrayCache::class]],
]);
$db = Yii::$app->db;
foreach ([
    'CREATE TABLE user_sys_plans (id INTEGER PRIMARY KEY, uid INTEGER, lottery_type INTEGER, plan_type INTEGER, tz_type INTEGER, playway INTEGER, buy_type INTEGER, single NUMERIC, singles TEXT, is_test INTEGER, status INTEGER DEFAULT 0, is_number_monitor INTEGER DEFAULT 0, is_batch_simulate INTEGER DEFAULT 0, hz_Arr TEXT)',
    'CREATE TABLE betting_records (id INTEGER PRIMARY KEY, plan_id INTEGER, uid INTEGER, lottery_type INTEGER, qihao TEXT, status INTEGER, bonus NUMERIC, cancel_status INTEGER DEFAULT 0, is_simulate INTEGER, post_desc TEXT)',
    'CREATE TABLE bet_error_plans_task (id INTEGER PRIMARY KEY, plan_id INTEGER, uid INTEGER, lottery_type INTEGER, qihao TEXT, status INTEGER, bet_started_at INTEGER DEFAULT 0, is_local_bet INTEGER DEFAULT 0)',
    'CREATE TABLE ssc_kj_data (id INTEGER PRIMARY KEY, index_id INTEGER, lottery_type INTEGER, qihao TEXT, code1 INTEGER, code2 INTEGER, code3 INTEGER, code4 INTEGER)',
    'CREATE TABLE data_deal_status (id INTEGER PRIMARY KEY, lottery_type INTEGER, qihao TEXT, next_qihao TEXT, status INTEGER)',
] as $sql) {
    $db->createCommand($sql)->execute();
}
$draws = [];
for ($i = 1; $i <= 50; $i++) {
    $digits = str_split(str_pad((string)(($i * 7919) % 10000), 4, '0', STR_PAD_LEFT));
    $draws[] = ['qihao' => (string)(1000 + $i), 'code1' => (int)$digits[0], 'code2' => (int)$digits[1], 'code3' => (int)$digits[2], 'code4' => (int)$digits[3]];
    $db->createCommand()->insert('ssc_kj_data', array_merge($draws[$i - 1], ['id' => $i, 'index_id' => $i, 'lottery_type' => 8]))->execute();
}
$db->createCommand()->insert('data_deal_status', ['id' => 1, 'lottery_type' => 8, 'qihao' => '1050', 'next_qihao' => '1051', 'status' => 2])->execute();
// 另一个彩种与尚未处理的未来开奖不应影响候选。
$db->createCommand()->insert('ssc_kj_data', ['id' => 60, 'index_id' => 60, 'lottery_type' => 7, 'qihao' => '1050', 'code1' => 0, 'code2' => 0, 'code3' => 0, 'code4' => 0])->execute();
$db->createCommand()->insert('ssc_kj_data', ['id' => 61, 'index_id' => 61, 'lottery_type' => 8, 'qihao' => '1051', 'code1' => 9, 'code2' => 9, 'code3' => 9, 'code4' => 9])->execute();
$ranking = Runtime::ranking(8, '1050');
$expected = ThreeIndefiniteYlService::calculate(array_reverse($draws));
$actualByCode = array_column($ranking, 'current_miss', 'code');
foreach ($expected as $row) {
    assertTrigger((int)$row['current_miss'], $actualByCode[$row['code']], '运行态与遗漏页算法一致 '.$row['code']);
}
assertTrigger([], Runtime::ranking(8, '9999'), '找不到源开奖应跳过');
usort($ranking, static fn($a, $b) => ($b['current_miss'] <=> $a['current_miss']) ?: strcmp($a['code'], $b['code']));
$miss = (int)$ranking[0]['current_miss'];
if ($miss < 1 || !empty($ranking[0]['is_window_limit'])) {
    throw new RuntimeException('合成开奖样本必须包含可精确触发的第一名');
}
$attrs = ['id' => 1, 'uid' => 700001, 'lottery_type' => 8, 'plan_type' => 9, 'tz_type' => 25, 'playway' => 3, 'buy_type' => 1, 'single' => '0.1', 'singles' => '0.1-0.2-0.3', 'is_test' => 1];
$hz = ['filter_dynamic_types2' => [['type' => 53, 'params' => ['x' => 1, 'y' => $miss]]]];
$hz[Trigger::STATE_KEY] = Trigger::savedState($hz, $attrs);
$db->createCommand()->insert('user_sys_plans', array_merge($attrs, ['hz_Arr' => json_encode($hz)]))->execute();
$plan = UserSysPlans::findOne(1);
$selection = Runtime::selection($plan, '1050');
assertTrigger((string)$ranking[0]['code'], $selection['code'], '排名第1选对组合');
$all = array_map(static fn($i) => str_pad((string)$i, 4, '0', STR_PAD_LEFT), range(0, 9999));
$candidates = Runtime::filter($plan, $all, '1051');
assertTrigger(7599, count($candidates), '合格时仅保留对应组合');
assertTrigger($candidates, Runtime::filter($plan, $all, '1051'), '同一期重试候选稳定');
assertTrigger([], Runtime::filter($plan, $all, '1052'), '禁止补投其他期号');
$db->createCommand()->update('data_deal_status', ['status' => 0], ['id' => 1])->execute();
assertTrigger([], Runtime::filter($plan, $all), '开奖处理未完成时不生成任务');
$db->createCommand()->update('data_deal_status', ['status' => 2], ['id' => 1])->execute();
$record = ['id' => 1, 'plan_id' => 1, 'uid' => 700001, 'lottery_type' => 8, 'qihao' => '1051', 'status' => 0, 'bonus' => 0, 'is_simulate' => 1, 'post_desc' => $plan->hz_Arr];
$db->createCommand()->insert('betting_records', $record)->execute();
assertTrigger([], Runtime::filter($plan, $all), '上一笔未结算必须等待');
assertTrigger(true, Runtime::settlePlan($plan, '1051'), '新规则接管旧遗漏倍投');
assertTrigger('0.1', (string)UserSysPlans::findOne(1)->single, '未结算不升档');
$db->createCommand()->update('betting_records', ['status' => 1, 'bonus' => 0.5], ['id' => 1])->execute();
Runtime::settlePlan(UserSysPlans::findOne(1), '1051');
$plan = UserSysPlans::findOne(1);
assertTrigger('0.2', (string)$plan->single, '中奖后下一档');
Runtime::settlePlan($plan, '1051');
assertTrigger('0.2', (string)UserSysPlans::findOne(1)->single, '重复结算不重复升档');
$record['id'] = 2;
$record['qihao'] = '1052';
$record['post_desc'] = $plan->hz_Arr;
$record['status'] = 1;
$db->createCommand()->insert('betting_records', $record)->execute();
Runtime::settlePlan($plan, '1052');
assertTrigger('0.1', (string)UserSysPlans::findOne(1)->single, '未中奖回第一档');
// 一个真实计划，模拟结果不推进，真实分批未全部成功不推进。
$realAttrs = array_merge($attrs, ['id' => 2, 'is_test' => 0]);
$realHz = $hz;
$realHz[Trigger::STATE_KEY] = Trigger::savedState($realHz, $realAttrs);
$db->createCommand()->insert('user_sys_plans', array_merge($realAttrs, ['hz_Arr' => json_encode($realHz)]))->execute();
$real = UserSysPlans::findOne(2);
$realRecord = array_merge($record, ['id' => 3, 'plan_id' => 2, 'status' => 1, 'bonus' => 9, 'post_desc' => $real->hz_Arr]);
$db->createCommand()->insert('betting_records', $realRecord)->execute();
Runtime::settlePlan(UserSysPlans::findOne(2), '1052');
assertTrigger('0.1', (string)UserSysPlans::findOne(2)->single, '真实计划忽略模拟结果');
$db->createCommand()->update('betting_records', ['is_simulate' => 0], ['id' => 3])->execute();
Runtime::settlePlan(UserSysPlans::findOne(2), '1052');
assertTrigger('0.1', (string)UserSysPlans::findOne(2)->single, '没有成功请求证据不推进');
foreach ([[1, 2], [2, 0]] as [$id, $status]) {
    $db->createCommand()->insert('bet_error_plans_task', ['id' => $id, 'plan_id' => 2, 'uid' => 700001, 'lottery_type' => 8, 'qihao' => '1052', 'status' => $status])->execute();
}
Runtime::settlePlan(UserSysPlans::findOne(2), '1052');
assertTrigger('0.1', (string)UserSysPlans::findOne(2)->single, '分批尚未全部成功不推进');
$db->createCommand()->update('bet_error_plans_task', ['status' => 2], ['id' => 2])->execute();
Runtime::settlePlan(UserSysPlans::findOne(2), '1053');
assertTrigger('0.2', (string)UserSysPlans::findOne(2)->single, '真实任务全部成功且中奖才能升档');
assertTrigger(false, isset(Runtime::hz(UserSysPlans::findOne(2))[Trigger::STATE_KEY]['waiting_reason']), '迟到回执补结算后清除等待原因');
// 列表真模拟切换、启停和并发编辑只操作合成计划。
$plan = UserSysPlans::findOne(1);
$oldGeneration = Runtime::hz($plan)[Trigger::STATE_KEY]['generation'];
$plan->is_test = 0;
Runtime::saveMutation($plan);
assertTrigger('0.1', (string)UserSysPlans::findOne(1)->single, '切换真实回首档');
assertTrigger(false, $oldGeneration === Runtime::hz($plan)[Trigger::STATE_KEY]['generation'], '真模拟切换开启新代次');
$plan->is_test = 1;
Runtime::saveMutation($plan);
$beforeReset = Runtime::hz($plan)[Trigger::STATE_KEY]['generation'];
Runtime::saveMutation($plan, true);
assertTrigger(false, $beforeReset === Runtime::hz($plan)[Trigger::STATE_KEY]['generation'], '启停重置开启新代次');
$stale = UserSysPlans::findOne(1);
Runtime::saveMutation($plan, true);
try {
    Runtime::saveMutation($stale, true);
    throw new RuntimeException('并发编辑必须拒绝');
} catch (RuntimeException $exception) {
    assertTrigger('计划状态已更新，请刷新后重试', $exception->getMessage(), 'CAS保护新代次');
}
$plan->buy_type = 0;
try {
    Runtime::saveMutation($plan);
    throw new RuntimeException('新规则必须拒绝反买');
} catch (InvalidArgumentException $exception) {
    assertTrigger(1, (int)UserSysPlans::findOne(1)->buy_type, '非法模式不落库');
}
// 全部云端任务明确未发送才消费为未下注，部分成功或结果未知均明确等待。
$real = UserSysPlans::findOne(2);
$nextRecord = array_merge($realRecord, ['id' => 4, 'qihao' => '1054', 'post_desc' => $real->hz_Arr, 'is_simulate' => 0]);
$db->createCommand()->insert('betting_records', $nextRecord)->execute();
$db->createCommand()->insert('bet_error_plans_task', ['id' => 4, 'plan_id' => 2, 'uid' => 700001, 'lottery_type' => 8, 'qihao' => '1054', 'status' => 3, 'bet_started_at' => 0])->execute();
Runtime::settlePlan($real, '1055');
assertTrigger('0.1', (string)UserSysPlans::findOne(2)->single, '明确未发送回第一档等待');
assertTrigger(4, Runtime::hz(UserSysPlans::findOne(2))[Trigger::STATE_KEY]['last_record_id'], '明确未发送不永久阻塞');
$real = UserSysPlans::findOne(2);
$nextRecord['id'] = 5;
$nextRecord['qihao'] = '1055';
$nextRecord['post_desc'] = $real->hz_Arr;
$db->createCommand()->insert('betting_records', $nextRecord)->execute();
foreach ([[5, 2], [6, 3]] as [$id, $status]) {
    $db->createCommand()->insert('bet_error_plans_task', ['id' => $id, 'plan_id' => 2, 'uid' => 700001, 'lottery_type' => 8, 'qihao' => '1055', 'status' => $status, 'bet_started_at' => 1])->execute();
}
Runtime::settlePlan($real, '1056');
assertTrigger(4, Runtime::hz(UserSysPlans::findOne(2))[Trigger::STATE_KEY]['last_record_id'], '部分成功不能按全中升档或重投');
assertTrigger(true, isset(Runtime::hz(UserSysPlans::findOne(2))[Trigger::STATE_KEY]['waiting_reason']), '部分失败必须展示等待原因');
$blocked = UserSysPlans::findOne(2);
$blockedGeneration = Runtime::hz($blocked)[Trigger::STATE_KEY]['generation'];
$blocked->status = 0;
Runtime::saveMutation($blocked, true);
assertTrigger($blockedGeneration, Runtime::hz($blocked)[Trigger::STATE_KEY]['generation'], '有未知回执关闭仍保留代次');
$blocked->status = 1;
Runtime::saveMutation($blocked, true);
assertTrigger($blockedGeneration, Runtime::hz($blocked)[Trigger::STATE_KEY]['generation'], '重新开启仍保留待核实代次');
assertTrigger(null, Runtime::selection($blocked, '1050'), '重新开启不能绕过未核实记录');
$blocked->status = 0;
$blocked->is_test = 1;
try {
    Runtime::saveMutation($blocked);
    throw new RuntimeException('未知回执不得通过模式切换绕过');
} catch (InvalidArgumentException $exception) {
    assertTrigger(true, str_contains($exception->getMessage(), '未核实'), '切换模式仍有安全阻塞');
}
$stale = UserSysPlans::findOne(2);
$db->createCommand()->update('bet_error_plans_task', ['status' => 2], ['id' => 6])->execute();
Runtime::settlePlan(UserSysPlans::findOne(2), '1057');
try {
    Runtime::settlePlan($stale, '1057');
    throw new RuntimeException('重复并发结算必须拒绝');
} catch (RuntimeException $exception) {
    assertTrigger('三不定合单期入选结算遇到并发更新，等待重试', $exception->getMessage(), '并发结算CAS');
}
assertTrigger('0.2', (string)UserSysPlans::findOne(2)->single, '并发结算仅升档一次');
// 真正调用列表服务入口，启停只用模拟计划与内存队列桩。
Yii::$app->set('user', (object)['identity' => ['user_type' => \common\models\AdminModel::USER_TYPE_SUPER_ADMIN]]);
$result = \backend\service\HN0898Service::updateSysPlansStatus(1, 0, 1);
assertTrigger(200, $result['status'], '关闭新规则计划');
$generation = Runtime::hz(UserSysPlans::findOne(1))[Trigger::STATE_KEY]['generation'];
$result = \backend\service\HN0898Service::updateSysPlansStatus(1, 1, 1);
assertTrigger(200, $result['status'], '重新开启新规则模拟计划');
assertTrigger('0.1', (string)UserSysPlans::findOne(1)->single, '重新开启回首档');
assertTrigger(false, $generation === Runtime::hz(UserSysPlans::findOne(1))[Trigger::STATE_KEY]['generation'], '启停入口重置独立代次');
assertTrigger(1, count($GLOBALS['synthetic_pushes']), '只创建内存测试桩任务');
$result = \backend\service\HN0898Service::batchSwitchStatus([1], UserSysPlans::class, 'is_test', 0, 1);
assertTrigger(200, $result['status'], '批量真实入口');
assertTrigger(0, (int)UserSysPlans::findOne(1)->is_test, '批量模式落库');
assertTrigger(true, Runtime::selection(UserSysPlans::findOne(1), '1050') !== null, '批量切换后可以再次入选');
try {
    \backend\service\HN0898Service::batchSwitchStatus([1], UserSysPlans::class, 'buy_type', 0, 1);
    throw new RuntimeException('批量反买必须拒绝');
} catch (RuntimeException $exception) {
    assertTrigger(true, str_contains($exception->getMessage(), '仅支持'), '批量反买友好错误');
}
assertTrigger(1, (int)UserSysPlans::findOne(1)->buy_type, '批量非法操作事务回滚');
// 正常计划的自动和重复入列共用持久化原子占位，旧快照也不能二次占位。
$normal = UserSysPlans::findOne(1);
$normal->plan_type = 0;
Runtime::saveMutation($normal);
$staleNormal = UserSysPlans::findOne(1);
assertTrigger(true, Runtime::claim($normal, '1060'), '正常计划首次触发占位');
$editDuringCreation = UserSysPlans::findOne(1);
$editDuringCreation->is_test = 1;
try {
    Runtime::saveMutation($editDuringCreation);
    throw new RuntimeException('创建窗口不得切换模式');
} catch (InvalidArgumentException $exception) {
    assertTrigger(true, str_contains($exception->getMessage(), '未核实'), '创建窗口模式切换被阻止');
}
assertTrigger(false, Runtime::claim(UserSysPlans::findOne(1), '1061'), '创建未完成不能进入下一期');
assertTrigger(false, Runtime::claim($staleNormal, '1060'), '并发旧快照不能重复触发');
assertTrigger(false, Runtime::claim(UserSysPlans::findOne(1), '1060'), '新请求也不能重复触发');
$normalRecord = array_merge($record, ['id' => 6, 'plan_id' => 1, 'qihao' => '1060', 'is_simulate' => 0, 'post_desc' => $normal->hz_Arr]);
$db->createCommand()->insert('betting_records', $normalRecord)->execute();
$db->createCommand()->insert('bet_error_plans_task', ['id' => 7, 'plan_id' => 1, 'uid' => 700001, 'lottery_type' => 8, 'qihao' => '1060', 'status' => 0])->execute();
Runtime::finishCreation($normal, '1060');
$normal = UserSysPlans::findOne(1);
Runtime::saveMutation($normal, true);
assertTrigger(false, Runtime::claim($normal, '1060'), '启停重置也不能重复本期');
assertTrigger(true, Runtime::claim($normal, '1061'), '下次触发允许新期');
assertTrigger(300, \backend\service\BetService::tzByPlanId(1, 0)['status'], '新规则拒绝立即下注入口');
// 任务或游戏记录缺失时保留独立未知状态，不能让新一期重复触发或模式切换绕过。
$unknownAttrs = array_merge($attrs, ['id' => 3, 'status' => 1, 'is_test' => 0, 'plan_type' => 0]);
$unknownHz = $hz;
$unknownHz[Trigger::STATE_KEY] = Trigger::savedState($unknownHz, $unknownAttrs);
$db->createCommand()->insert('user_sys_plans', array_merge($unknownAttrs, ['hz_Arr' => json_encode($unknownHz)]))->execute();
$unknown = UserSysPlans::findOne(3);
assertTrigger(true, Runtime::claim($unknown, '1062'), '未知写入前创建期占位');
Runtime::finishCreation($unknown, '1062');
$unknown = UserSysPlans::findOne(3);
assertTrigger('1062', Runtime::hz($unknown)[Trigger::STATE_KEY]['pending_unknown_qihao'], '任务记录缺失进入未知待核实状态');
assertTrigger(null, Runtime::selection($unknown, '1050'), '未知结果暂停后续入选');
$unknown->is_test = 1;
try {
    Runtime::saveMutation($unknown);
    throw new RuntimeException('未知结果必须阻止模式切换');
} catch (InvalidArgumentException $exception) {
    assertTrigger(true, str_contains($exception->getMessage(), '未核实'), '未知结果不能通过切换模式抹除');
}
// 真实计划在真实下注时间窗外只写模拟记录，不应误锁住后续真实触发。
$outsideAttrs = array_merge($attrs, ['id' => 4, 'status' => 1, 'is_test' => 0, 'plan_type' => 9]);
$outsideHz = $hz;
$outsideHz[Trigger::STATE_KEY] = Trigger::savedState($outsideHz, $outsideAttrs);
$db->createCommand()->insert('user_sys_plans', array_merge($outsideAttrs, ['hz_Arr' => json_encode($outsideHz)]))->execute();
$outside = UserSysPlans::findOne(4);
assertTrigger(true, Runtime::claim($outside, '1063'), '真实计划的时间窗外模拟期也占位防重复');
$outsideRecord = array_merge($record, ['id' => 7, 'plan_id' => 4, 'qihao' => '1063', 'is_simulate' => 1, 'post_desc' => $outside->hz_Arr]);
$db->createCommand()->insert('betting_records', $outsideRecord)->execute();
Runtime::finishCreation($outside, '1063');
$outside = UserSysPlans::findOne(4);
assertTrigger(false, isset(Runtime::hz($outside)[Trigger::STATE_KEY]['creating_qihao']), '时间窗外模拟记录释放创建锁');
assertTrigger(false, isset(Runtime::hz($outside)[Trigger::STATE_KEY]['pending_unknown_qihao']), '时间窗外模拟记录不标为真实回执未知');
assertTrigger(true, Runtime::claim($outside, '1064'), '时间窗外模拟记录不阻塞之后真实期');
// 真实记录或任务只有一边写入时标记为待核实，不留下无法解释的创建中锁。
$partialAttrs = array_merge($attrs, ['id' => 5, 'status' => 1, 'is_test' => 0, 'plan_type' => 0]);
$partialHz = $hz;
$partialHz[Trigger::STATE_KEY] = Trigger::savedState($partialHz, $partialAttrs);
$db->createCommand()->insert('user_sys_plans', array_merge($partialAttrs, ['hz_Arr' => json_encode($partialHz)]))->execute();
$partial = UserSysPlans::findOne(5);
assertTrigger(true, Runtime::claim($partial, '1065'), '部分记录场景先创建占位');
$partialRecord = array_merge($record, ['id' => 8, 'plan_id' => 5, 'qihao' => '1065', 'is_simulate' => 0, 'post_desc' => $partial->hz_Arr]);
$db->createCommand()->insert('betting_records', $partialRecord)->execute();
Runtime::finishCreation($partial, '1065');
$partial = UserSysPlans::findOne(5);
assertTrigger(false, isset(Runtime::hz($partial)[Trigger::STATE_KEY]['creating_qihao']), '部分真实记录转为明确待核实状态');
assertTrigger('1065', Runtime::hz($partial)[Trigger::STATE_KEY]['pending_unknown_qihao'], '部分真实记录保留期号供核实');
assertTrigger(false, Runtime::claim($partial, '1066'), '部分真实记录阻止后续重复触发');
// 旧计划不读统计，也不改变候选。
$legacy = (object)['id' => 99, 'hz_Arr' => '{}'];
assertTrigger(['0123'], Runtime::filter($legacy, ['0123']), '旧计划保持原样');
assertTrigger(false, Runtime::settlePlan($legacy), '旧计划交回旧结算');
foreach ([(object)[], (object)['hz_Arr' => '1234'], (object)['hz_Arr' => '{"filter_dynamic_types2":""}']] as $old) {
    assertTrigger(false, Runtime::enabled($old), '旧格式不触发新规则');
}
$source = $attrs;
$source['single'] = '0.3';
$source['is_test'] = 0;
$copyHz = $hz;
$copyHz[Trigger::STATE_KEY]['next_index'] = 2;
$copyHz[Trigger::STATE_KEY]['pending_unknown_qihao'] = '1000';
$source['hz_Arr'] = json_encode($copyHz);
$copy = \backend\service\PlanCopyService::preparePlanAttributes($source, 700002, 'synthetic', '1', 1234);
$copyState = Runtime::hz((object)$copy)[Trigger::STATE_KEY];
assertTrigger([0, 1, '0.1', 0], [$copy['status'], $copy['is_test'], (string)$copy['single'], $copyState['next_index']], '复制单期入选计划必须关闭、模拟、回首档');
assertTrigger(false, $copyState['generation'] === $copyHz[Trigger::STATE_KEY]['generation'] || isset($copyState['pending_unknown_qihao']), '复制计划不能继承原计划代次或待核实记录');
// 错误参数只影响一个计划，异常不能向外传播。
$invalid = clone $plan;
$invalid->hz_Arr = json_encode(['filter_dynamic_types2' => [['type' => 53, 'params' => ['x' => '、', 'y' => 5]]]]);
assertTrigger([], Runtime::filter($invalid, $all), '无效配置只跳过本计划');
assertTrigger(['0123'], Runtime::filter($legacy, ['0123']), '其他计划继续');
echo "three_indefinite_trigger_integration: OK (SQLite memory, synthetic data only)\n";
