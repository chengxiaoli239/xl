<?php

namespace backend\service\plans;

use backend\models\BettingRecords;
use backend\models\BetErrorPlansTask;
use backend\models\DataDealStatus;
use backend\models\SscKjData;
use backend\models\UserSysPlans;
use backend\service\statics\yl\ThreeIndefiniteYlService;
use common\service\ssc\QihaoService;
use Yii;

/** 读开奖生成单期候选，结算时原子更新独立梯度。生成候选不写计划或投注记录。 */
class ThreeIndefiniteTriggerRuntime
{
    public static function hz(object $plan): array
    {
        $hz = json_decode((string)($plan->hz_Arr ?? ''), true);
        return is_array($hz) ? $hz : [];
    }

    public static function enabled(object $plan): bool
    {
        foreach ((array)(self::hz($plan)['filter_dynamic_types2'] ?? []) as $filter) {
            if ((int)($filter['type'] ?? 0) === ThreeIndefiniteTriggerService::FILTER_TYPE) {
                return true;
            }
        }
        return false;
    }

    public static function attributes(object $plan): array
    {
        return array_merge($plan instanceof UserSysPlans ? $plan->getAttributes() : get_object_vars($plan), [
            'bet_op_to_wp' => self::hz($plan)['bet_op_to_wp'] ?? 1,
        ]);
    }

    /** 列表启停和模式切换也必须同步独立梯度，并防止覆盖并发结算。 */
    public static function saveMutation(UserSysPlans $plan, bool $reset = false): bool
    {
        $oldHz = json_decode((string)$plan->getOldAttribute('hz_Arr'), true) ?: [];
        if (!isset($oldHz[ThreeIndefiniteTriggerService::STATE_KEY]) && !self::enabled($plan)) {
            return $plan->save(false);
        }
        $oldPlan = clone $plan;
        $oldPlan->setAttributes($plan->getOldAttributes(), false);
        if (!self::enabled($plan)) {
            if (isset($oldHz[ThreeIndefiniteTriggerService::STATE_KEY])) {
                if (!empty($oldHz[ThreeIndefiniteTriggerService::STATE_KEY]['creating_qihao']) || self::hasPendingReal($oldPlan)) {
                    throw new \InvalidArgumentException('仍有未核实的三不定合真实记录，暂不能移除入选条件');
                }
                $changes = $plan->getDirtyAttributes();
                if ($changes && UserSysPlans::updateAll($changes, ['id' => (int)$plan->id, 'uid' => (int)$plan->uid, 'hz_Arr' => $plan->getOldAttribute('hz_Arr')]) !== 1) {
                    throw new \RuntimeException('计划状态已更新，请刷新后重试');
                }
                $plan->setOldAttributes($plan->getAttributes());
                return true;
            }
            return $plan->save(false);
        }
        $hz = self::hz($plan);
        $attributes = self::attributes($plan);
        ThreeIndefiniteTriggerService::validatePlan($attributes);
        $oldState = $oldHz[ThreeIndefiniteTriggerService::STATE_KEY] ?? [];
        $willReset = $reset || ($oldState['signature'] ?? '') !== ThreeIndefiniteTriggerService::signature($hz, $attributes);
        if ($willReset && (!empty($oldState['creating_qihao']) || self::hasPendingReal($oldPlan))) {
            if ($plan->getDirtyAttributes(['is_test', 'plan_type', 'singles', 'buy_type'])) {
                throw new \InvalidArgumentException('仍有未核实的三不定合真实记录，请先核实回执并完成结算，再开启或切换模式');
            }
            // 启停均保留代次，重新开启也会被未消费记录阻塞，待后续回执补结算。
            $reset = false;
        }
        $hz[ThreeIndefiniteTriggerService::STATE_KEY] = ThreeIndefiniteTriggerService::savedState($hz, $attributes, $reset ? [] : $oldHz);
        if (isset($oldState['last_trigger_qihao'])) {
            $hz[ThreeIndefiniteTriggerService::STATE_KEY]['last_trigger_qihao'] = (string)$oldState['last_trigger_qihao'];
        }
        $index = (int)$hz[ThreeIndefiniteTriggerService::STATE_KEY]['next_index'];
        if ((int)$plan->plan_type === 9) {
            $singles = ThreeIndefiniteTriggerService::singles((string)$plan->singles, $plan->single);
            $plan->single = $singles[$index];
        }
        $hz['singles_key'] = $index;
        $plan->hz_Arr = json_encode($hz, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $changes = $plan->getDirtyAttributes();
        if (!$changes) {
            return true;
        }
        $updated = UserSysPlans::updateAll($changes, [
            'id' => (int)$plan->id, 'uid' => (int)$plan->uid,
            'hz_Arr' => $plan->getOldAttribute('hz_Arr'),
        ]);
        if ($updated !== 1) {
            throw new \RuntimeException('计划状态已更新，请刷新后重试');
        }
        $plan->setOldAttributes($plan->getAttributes());
        return true;
    }

    public static function hasPendingReal(object $plan): bool
    {
        $state = self::hz($plan)[ThreeIndefiniteTriggerService::STATE_KEY] ?? [];
        return (int)$plan->is_test === 0 && !empty($state['generation'])
            && (!empty($state['creating_qihao']) || !empty($state['pending_unknown_qihao'])
                || ((int)$plan->plan_type === 9 && self::pendingRecords($plan, $state)->exists()));
    }

    /** 持久化单期占位，不依赖浏览器或短期缓存。失败后本期也不重发。 */
    public static function claim(UserSysPlans $plan, string $qihao): bool
    {
        $hz = self::hz($plan);
        $key = ThreeIndefiniteTriggerService::STATE_KEY;
        if (!empty($hz[$key]['creating_qihao']) || !empty($hz[$key]['pending_unknown_qihao'])
            || ($hz[$key]['last_trigger_qihao'] ?? '') === $qihao) {
            return false;
        }
        $hz[$key]['last_trigger_qihao'] = $qihao;
        $hz[$key]['creating_qihao'] = $qihao;
        $encoded = json_encode($hz, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $updated = UserSysPlans::updateAll(['hz_Arr' => $encoded], [
            'id' => (int)$plan->id, 'uid' => (int)$plan->uid, 'status' => 1, 'hz_Arr' => (string)$plan->hz_Arr,
        ]);
        if ($updated !== 1) {
            return false;
        }
        $plan->hz_Arr = $encoded;
        $plan->setOldAttribute('hz_Arr', $encoded);
        return true;
    }

    /** 创建中状态持久保留到任务/游戏记录写完。部分写入不自动当作未下注。 */
    public static function finishCreation(UserSysPlans $claimed, string $qihao): void
    {
        $key = ThreeIndefiniteTriggerService::STATE_KEY;
        $claimedState = self::hz($claimed)[$key];
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $fresh = UserSysPlans::findOne(['id' => (int)$claimed->id, 'uid' => (int)$claimed->uid]);
            if (!$fresh) {
                return;
            }
            $hz = self::hz($fresh);
            $state = $hz[$key] ?? [];
            if (($state['generation'] ?? '') !== $claimedState['generation'] || ($state['creating_qihao'] ?? '') !== $qihao) {
                return;
            }
            $where = ['plan_id' => (int)$claimed->id, 'uid' => (int)$claimed->uid, 'lottery_type' => (int)$claimed->lottery_type, 'qihao' => $qihao];
            $record = BettingRecords::find()->select(['is_simulate'])->where($where)->asArray()->one();
            $task = BetErrorPlansTask::find()->where($where)->exists();
            $isRealPlan = (int)$claimed->is_test === 0;
            $isRealRecord = $record && (int)$record['is_simulate'] === 0;
            $simulationOnly = $record && !$isRealRecord && !$task;
            if (!$isRealPlan || $simulationOnly || ($isRealRecord && $task)) {
                unset($hz[$key]['creating_qihao']);
            } else {
                unset($hz[$key]['creating_qihao']);
                $hz[$key]['pending_unknown_qihao'] = $qihao;
                $hz[$key]['waiting_reason'] = (!$record && !$task)
                    ? '第'.$qihao.'期请求结果缺少任务或游戏记录，已暂停新触发，请人工核实盘口和游戏记录'
                    : '第'.$qihao.'期任务与真实游戏记录未完整生成，已暂停新触发，请核实';
            }
            if (UserSysPlans::updateAll(['hz_Arr' => json_encode($hz, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)], [
                'id' => (int)$fresh->id, 'uid' => (int)$fresh->uid, 'hz_Arr' => (string)$fresh->hz_Arr,
            ]) === 1) {
                return;
            }
        }
        throw new \RuntimeException('单期入选创建状态发生并发更新，保留创建中标记等待核实');
    }

    public static function filter(object $plan, array $codes, string $targetQihao = ''): array
    {
        if (!self::enabled($plan)) {
            return $codes;
        }
        try {
            [$sourceQihao, $nextQihao] = QihaoService::getKjQiHao((int)$plan->lottery_type);
            if (!$sourceQihao || !$nextQihao || ($targetQihao !== '' && (string)$nextQihao !== $targetQihao)
                || !DataDealStatus::find()->where([
                    'lottery_type' => (int)$plan->lottery_type, 'qihao' => (string)$sourceQihao,
                    'next_qihao' => (string)$nextQihao, 'status' => 2,
                ])->exists()) {
                return [];
            }
            return ThreeIndefiniteTriggerService::filterCodes($codes, self::selection($plan, (string)$sourceQihao));
        } catch (\Throwable $exception) {
            // 单计划异常只跳过该计划，禁止空结果回落全量或中断其他客户。
            Yii::error(['plan_id' => (int)$plan->id, 'message' => $exception->getMessage()], 'three-indefinite-trigger');
            return [];
        }
    }

    public static function selection(object $plan, string $sourceQihao): ?array
    {
        $hz = self::hz($plan);
        $config = ThreeIndefiniteTriggerService::config($hz);
        if ($config === null) {
            return null;
        }
        ThreeIndefiniteTriggerService::validatePlan(self::attributes($plan));
        $state = $hz[ThreeIndefiniteTriggerService::STATE_KEY] ?? [];
        if (!empty($state['creating_qihao'])) {
            return null;
        }
        if (!empty($state['pending_unknown_qihao'])) {
            return null;
        }
        if (empty($state['generation']) || ($state['signature'] ?? '') !== ThreeIndefiniteTriggerService::signature($hz, self::attributes($plan))) {
            return null;
        }
        if ((int)$plan->plan_type === 9) {
            $singles = ThreeIndefiniteTriggerService::singles((string)$plan->singles, $plan->single);
            $index = (int)($state['next_index'] ?? 0);
            if (!isset($singles[$index]) || (float)$plan->single !== (float)$singles[$index]) {
                return null;
            }
            // 真实计划的时间窗外模拟记录不推进真实梯度，模拟计划有独立梯度。
            if (self::pendingRecords($plan, $state)->exists()) {
                return null;
            }
        }
        return ThreeIndefiniteTriggerService::select(self::ranking((int)$plan->lottery_type, $sourceQihao), $config);
    }

    /** 以已处理期号为上界，不读取未来开奖。缓存按彩种和开奖索引隔离。 */
    public static function ranking(int $lotteryType, string $sourceQihao): array
    {
        $source = SscKjData::find()->select(['index_id'])->where(['lottery_type' => $lotteryType, 'qihao' => $sourceQihao])->asArray()->one();
        if (!$source) {
            return [];
        }
        $key = ['three-indefinite-trigger-v1', $lotteryType, $sourceQihao, (int)$source['index_id']];
        $cached = Yii::$app->cache->get($key);
        if (is_array($cached)) {
            return $cached;
        }
        $draws = SscKjData::find()->select(['qihao', 'code1', 'code2', 'code3', 'code4'])
            ->where(['lottery_type' => $lotteryType])->andWhere(['<=', 'index_id', (int)$source['index_id']])
            ->orderBy(['index_id' => SORT_DESC])->limit(ThreeIndefiniteYlService::DEFAULT_PERIODS)->asArray()->all();
        if (!$draws || (string)$draws[0]['qihao'] !== $sourceQihao) {
            return [];
        }
        $pending = array_fill_keys(ThreeIndefiniteYlService::getCombinations(), true);
        $ranking = [];
        foreach ($draws as $miss => $draw) {
            $digits = $draw['code1'].$draw['code2'].$draw['code3'].$draw['code4'];
            if (!preg_match('/^[0-9]{4}$/D', $digits)) {
                return [];
            }
            foreach ($pending as $combination => $_) {
                if (ThreeIndefiniteYlService::isHit((string)$combination, str_split($digits))) {
                    $ranking[] = ['code' => (string)$combination, 'current_miss' => $miss, 'is_window_limit' => false];
                    unset($pending[$combination]);
                }
            }
            if (!$pending) {
                break;
            }
        }
        foreach ($pending as $combination => $_) {
            $ranking[] = ['code' => (string)$combination, 'current_miss' => count($draws), 'is_window_limit' => true];
        }
        Yii::$app->cache->set($key, $ranking, 300);
        return $ranking;
    }

    private static function recordQuery(object $plan)
    {
        return BettingRecords::find()->where([
            'plan_id' => (int)$plan->id, 'uid' => (int)$plan->uid, 'lottery_type' => (int)$plan->lottery_type,
            'is_simulate' => (int)$plan->is_test === 0 ? 0 : 1,
        ]);
    }

    private static function belongsToGeneration(array $record, array $state): bool
    {
        $snapshot = json_decode((string)$record['post_desc'], true) ?: [];
        return !empty($state['generation']) && ($snapshot[ThreeIndefiniteTriggerService::STATE_KEY]['generation'] ?? '') === $state['generation'];
    }

    private static function pendingRecords(object $plan, array $state)
    {
        return self::recordQuery($plan)->andWhere(['>', 'id', (int)($state['last_record_id'] ?? 0)])
            ->andWhere(['cancel_status' => 0])->andWhere(['like', 'post_desc', (string)$state['generation']]);
    }

    /** 返回true表示本选项负责结算，调用方必须跳过旧遗漏倍投状态机。 */
    public static function settlePlan(object $plan, string $qihao = ''): bool
    {
        if (!self::enabled($plan)) {
            return false;
        }
        if ((int)$plan->plan_type !== 9) {
            return true;
        }
        $hz = self::hz($plan);
        $state = $hz[ThreeIndefiniteTriggerService::STATE_KEY] ?? [];
        if (empty($state['generation'])) {
            return true;
        }
        // 从本代次最早未消费记录补结算，不能因回执迟到就永久漏掉旧期。
        $record = self::pendingRecords($plan, $state)->orderBy(['id' => SORT_ASC])->asArray()->one();
        if (!$record || !self::belongsToGeneration($record, $state)) {
            return true;
        }
        $reason = '';
        $notSent = false;
        if ((int)$plan->is_test === 0) {
            $tasks = BetErrorPlansTask::find()->select(['status', 'bet_started_at', 'is_local_bet'])->where([
                'plan_id' => (int)$plan->id, 'uid' => (int)$plan->uid,
                'lottery_type' => (int)$plan->lottery_type, 'qihao' => (string)$record['qihao'],
            ])->asArray()->all();
            // 请求失败、结果未知或分批未全部完成时不把理论开奖当成真实中奖推进。
            if (!$tasks || array_filter($tasks, static fn($task) => (int)$task['status'] !== BetErrorPlansTask::STATUS_SUCCESS)) {
                $notSent = $tasks && !array_filter($tasks, static fn($task) =>
                    !in_array((int)$task['status'], [BetErrorPlansTask::STATUS_FAIL, BetErrorPlansTask::STATUS_CAN_NOT_RE_PUSH], true)
                    || (int)$task['is_local_bet'] !== 0
                    || (int)$task['bet_started_at'] !== 0);
                if (!$notSent) {
                    $reason = '第'.$record['qihao'].'期下注回执未全部确认成功，等待核实；暂停新入选';
                }
            }
        }
        $singles = ThreeIndefiniteTriggerService::singles((string)$plan->singles, $plan->single);
        $next = $state;
        if ($reason !== '') {
            $next['waiting_reason'] = $reason;
        } else {
            if ($notSent) {
                // 全部分批均未发送时，按未下注消费本次触发，回首档等待新条件。
                $record['bonus'] = 0;
            }
            $next = ThreeIndefiniteTriggerService::settle($state, $record, count($singles));
            if ((int)($next['last_record_id'] ?? 0) === (int)$record['id']) {
                unset($next['waiting_reason']);
                unset($next['pending_unknown_qihao']);
            }
        }
        if ($next === $state) {
            return true;
        }
        $hz[ThreeIndefiniteTriggerService::STATE_KEY] = $next;
        $hz['singles_key'] = $next['next_index'];
        $updated = UserSysPlans::updateAll([
            'hz_Arr' => json_encode($hz, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'single' => $singles[$next['next_index']],
        ], ['id' => (int)$plan->id, 'uid' => (int)$plan->uid, 'hz_Arr' => (string)$plan->hz_Arr]);
        if ($updated !== 1) {
            throw new \RuntimeException('三不定合单期入选结算遇到并发更新，等待重试');
        }
        return true;
    }
}
