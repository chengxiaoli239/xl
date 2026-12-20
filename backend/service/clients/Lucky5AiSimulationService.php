<?php

namespace backend\service\clients;

use backend\models\DataDealStatus;
use backend\models\SscKjData;
use common\models\AdminModel;
use GuzzleHttp\ClientInterface;
use Yii;
use yii\db\IntegrityException;
use yii\db\Query;

/** Only writes experiment data. Never creates an executable betting plan. */
final class Lucky5AiSimulationService
{
    private const LOTTERY = 8;
    private const RUN = '{{%lucky5_ai_simulation}}';
    private const PERIOD = '{{%lucky5_ai_simulation_period}}';

    public static function start(int $uid, ?string &$reason = null): bool
    {
        $reason = self::startFailureReason($uid);
        if ($reason !== '') {
            return false;
        }
        $now = time();
        $data = ['uid' => $uid, 'started_at' => $now, 'ends_at' => $now + 86400];
        $db = Yii::$app->db;
        try {
            $db->createCommand()->insert(self::RUN, ['id' => 1] + $data)->execute();
            return true;
        } catch (IntegrityException $exception) {
            $updated = $db->createCommand()->update(self::RUN, $data, ['and', ['id' => 1], ['<=', 'ends_at', $now]])->execute() === 1;
            if (!$updated) $reason = '已有模拟实验运行中，请等待结束。';
            return $updated;
        }
    }

    private static function startFailureReason(int $uid): string
    {
        if (!self::tablesReady()) return '模拟实验数据表尚未就绪。';
        if (!self::isAllowed($uid, $reason)) return $reason;
        if (!Lucky5AiPredictionService::providerConfigured()) return '模型配置不完整，请先保存中转地址、模型和 API Key。';
        return '';
    }

    public static function tick(?ClientInterface $client = null, ?callable $clock = null): string
    {
        if (!self::tablesReady()) {
            return 'migration_required';
        }
        $clock = $clock ?? static function (): int { return time(); };
        $run = self::currentRun();
        if (!$run) {
            return 'no_experiment';
        }
        $started = (int)$run['started_at'];
        self::settle($started);
        if (!self::canPredict($run, $clock())) {
            return 'inactive';
        }

        $history = Lucky5AiPredictionService::recentHistory();
        if (!$history) {
            return 'waiting_for_draw';
        }
        $lastQihao = $history[0]['qihao'];
        $nextQihao = (string)DataDealStatus::find()->select('next_qihao')->where([
            'lottery_type' => self::LOTTERY, 'qihao' => $lastQihao,
        ])->scalar();
        if (!preg_match('/^[0-9]{11}$/D', $nextQihao) || strcmp($nextQihao, $lastQihao) <= 0) {
            return 'waiting_for_next_period';
        }
        $deadline = self::drawDeadline($nextQihao);
        $now = $clock();
        if ($deadline <= $now || $deadline - $now > 300) {
            return 'outside_prediction_window';
        }

        $db = Yii::$app->db;
        $key = ['run_started_at' => $started, 'qihao' => $nextQihao];
        if (self::draw($nextQihao)) {
            return 'already_drawn';
        }
        try {
            $db->createCommand()->insert(self::PERIOD, $key)->execute();
        } catch (IntegrityException $exception) {
            if (self::periods($started)->andWhere(['qihao' => $nextQihao])->exists()) {
                return 'already_processed';
            }
            throw $exception;
        }

        $settings = Lucky5AiPredictionService::getSettings();
        $prediction = Lucky5AiPredictionService::predictFromHistory($history, (int)$settings->coverage_size, $client, $settings);
        $now = $clock();
        if ($now >= $deadline || !self::canPredict($run, $now) || self::draw($nextQihao)) {
            $db->createCommand()->update(self::PERIOD, ['source' => 'skipped'], $key)->execute();
            return 'skipped';
        }

        $db->createCommand()->update(self::PERIOD, [
            'source' => $prediction['source'],
            'model' => $prediction['source'] === 'model' ? (string)$settings->model : null,
            'coverage_size' => $prediction['coverage'],
            'positions' => json_encode($prediction['positions'], JSON_THROW_ON_ERROR),
            'baseline' => json_encode($prediction['baseline'], JSON_THROW_ON_ERROR),
            'predicted_at' => $now,
        ], $key)->execute();
        return 'recorded';
    }

    public static function overview(): array
    {
        if (!self::tablesReady()) {
            return ['ready' => false];
        }
        $run = self::currentRun();
        if (!$run) {
            return ['ready' => true, 'run' => null];
        }
        $periods = self::periods((int)$run['started_at']);
        $comparisons = (clone $periods)->select([
            'model', 'coverage_size', 'sample_count' => 'COUNT(*)', 'hits' => 'SUM(hit)', 'baseline_hits' => 'SUM(baseline_hit)',
        ])->andWhere(['source' => 'model'])->andWhere(['not', ['settled_at' => null]])
            ->groupBy(['model', 'coverage_size'])->all();
        return [
            'ready' => true, 'run' => $run, 'comparisons' => $comparisons,
            'active' => (int)$run['ends_at'] > time(),
            'periods' => $periods->orderBy(['qihao' => SORT_DESC])->limit(24)->all(),
        ];
    }

    private static function currentRun(): ?array
    {
        return (new Query())->from(self::RUN)->where(['id' => 1])->one() ?: null;
    }

    private static function tablesReady(): bool
    {
        return Yii::$app->db->getTableSchema(self::RUN) !== null
            && Yii::$app->db->getTableSchema(self::PERIOD)?->getColumn('predicted_at') !== null;
    }

    private static function drawDeadline(string $qihao): int
    {
        // Lucky5 has 288 five-minute periods, starting at 00:05 Shanghai time.
        $date = substr($qihao, 0, 8);
        $period = (int)substr($qihao, 8);
        $midnight = \DateTimeImmutable::createFromFormat('!Ymd', $date, new \DateTimeZone('Asia/Shanghai'));
        if (!$midnight || $midnight->format('Ymd') !== $date || $period < 1 || $period > 288) {
            return 0;
        }
        return $midnight->getTimestamp() + $period * 300;
    }

    private static function canPredict(array $run, int $now): bool
    {
        return (int)$run['ends_at'] > $now && self::isAllowed((int)$run['uid']);
    }

    private static function isAllowed(int $uid, ?string &$reason = null): bool
    {
        $settings = Lucky5AiPredictionService::getSettings();
        if ((int)$settings->enabled !== 1) {
            $reason = '请先开启并保存 AI 服务总开关。';
        } elseif ((int)$settings->simulation_enabled !== 1) {
            $reason = '请在 AI 分析设置中勾选「允许模拟实验持续跟进」，并点击「保存模型配置」。';
        } elseif ($uid <= 0 || AdminModel::findIdentity($uid) === null) {
            $reason = '请填写有效且正常启用的账号 UID。';
        } elseif (!Lucky5AiAccessService::getUserAccess($uid)['enabled']) {
            $reason = '该账号尚未开通 AI 授权。';
        } else {
            return true;
        }
        return false;
    }

    private static function periods(int $started): Query
    {
        return (new Query())->from(self::PERIOD)->where(['run_started_at' => $started]);
    }

    private static function draw(string $qihao): ?array
    {
        return SscKjData::find()->select(['code_4n_str', 'code_str'])
            ->where(['lottery_type' => self::LOTTERY, 'qihao' => $qihao])->asArray()->one() ?: null;
    }

    private static function settle(int $started): void
    {
        $rows = self::periods($started)->andWhere(['settled_at' => null])
            ->andWhere(['not', ['positions' => null]])->orderBy(['qihao' => SORT_ASC])->limit(100)->all();
        foreach ($rows as $row) {
            $draw = self::draw($row['qihao']);
            $code = $draw ? Lucky5AiPredictionService::drawCode($draw) : '';
            if ($code === '') {
                continue;
            }
            Yii::$app->db->createCommand()->update(self::PERIOD, [
                'hit' => (int)self::matches($code, json_decode($row['positions'], true, 512, JSON_THROW_ON_ERROR)),
                'baseline_hit' => (int)self::matches($code, json_decode($row['baseline'], true, 512, JSON_THROW_ON_ERROR)),
                'settled_at' => time(),
            ], ['run_started_at' => $started, 'qihao' => $row['qihao'], 'settled_at' => null])->execute();
        }
    }

    private static function matches(string $code, array $positions): bool
    {
        for ($i = 0; $i < 4; $i++) {
            if (!in_array($code[$i], $positions[$i], true)) {
                return false;
            }
        }
        return true;
    }
}
