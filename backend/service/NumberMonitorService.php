<?php

namespace backend\service;

use backend\models\NumberMonitorCursor;
use backend\models\NumberMonitorBetAttempt;
use backend\models\NumberMonitorBetDrawEvent;
use backend\models\NumberMonitorBetGroup;
use backend\models\NumberMonitorFile;
use backend\models\NumberMonitorPattern;
use backend\models\NumberMonitorScheme;
use backend\models\NumberMonitorUserSetting;
use backend\models\SscKjData;
use backend\models\SystemConfig;
use backend\models\ImportPlanCodes;
use backend\models\TzSystemsUsers;
use backend\models\thirdD\BetsBackend;
use backend\models\UserSysPlans;
use backend\service\BaseService;
use backend\service\Lucky5\Lucky5Service;
use backend\service\plans\PlanBetWindowService;
use common\models\AdminModel;
use common\service\lottery\CommonLotteryService;
use common\service\numberMonitor\NumberMonitorBetConfig;
use common\service\numberMonitor\NumberSchemeParser;
use Yii;
use yii\db\Expression;
use yii\db\Query;
use yii\helpers\StringHelper;

class NumberMonitorService
{
    const MAX_FILES_PER_USER = 100;
    const MAX_SCHEMES_PER_USER = 2000;
    const MAX_PATTERNS_PER_USER = 2000000;
    const MAX_ACTIVE_SCHEMES_PER_LOTTERY = 10000;
    const PROCESS_BATCH_SIZE = 1;
    const UPDATE_BATCH_SIZE = 400;
    const DEFAULT_HISTORY_RETENTION_DAYS = 90;
    const MIN_HISTORY_RETENTION_DAYS = 1;
    const MAX_HISTORY_RETENTION_DAYS = 3650;
    const HISTORY_RETENTION_CONFIG_KEY = 'number_monitor_history_retention_days';
    const SUPPORTED_LOTTERY_TYPES = [
        CommonLotteryService::LOTTERY_TYPE_LUCKY5,
        CommonLotteryService::LOTTERY_TYPE_AOZHOU5,
    ];

    public static function supportedLotteryType($lotteryType): bool
    {
        return in_array((int)$lotteryType, self::SUPPORTED_LOTTERY_TYPES, true);
    }

    public static function lotteryTypeOptions(): array
    {
        return array_intersect_key(CommonLotteryService::LOTTERY_TYPE_OPTIONS, array_flip(self::SUPPORTED_LOTTERY_TYPES));
    }

    public static function historyRetentionDays(): int
    {
        $config = SystemConfig::find()->where([
            'key' => self::HISTORY_RETENTION_CONFIG_KEY,
            'status' => SystemConfig::STATUS_ACTIVE,
        ])->orderBy(['id' => SORT_ASC])->one();
        $days = $config ? (int)$config->value : self::DEFAULT_HISTORY_RETENTION_DAYS;
        return $days >= self::MIN_HISTORY_RETENTION_DAYS && $days <= self::MAX_HISTORY_RETENTION_DAYS
            ? $days : self::DEFAULT_HISTORY_RETENTION_DAYS;
    }

    public static function realPeriodCap(int $uid): int
    {
        if ($uid <= 0) {
            return NumberMonitorBetConfig::DEFAULT_REAL_PERIOD_CAP;
        }
        $setting = NumberMonitorUserSetting::findOne(['uid' => $uid]);
        $cap = $setting ? (int)$setting->real_period_cap : NumberMonitorBetConfig::DEFAULT_REAL_PERIOD_CAP;
        return $cap > 0 ? min($cap, NumberMonitorBetConfig::MAX_REAL_PERIOD_CAP) : NumberMonitorBetConfig::DEFAULT_REAL_PERIOD_CAP;
    }

    public static function setHistoryRetentionDays(int $days): int
    {
        if ($days < self::MIN_HISTORY_RETENTION_DAYS || $days > self::MAX_HISTORY_RETENTION_DAYS) {
            throw new \InvalidArgumentException('留存天数必须在 1 到 3650 天之间');
        }
        $config = SystemConfig::find()->where(['key' => self::HISTORY_RETENTION_CONFIG_KEY])
            ->orderBy(['id' => SORT_ASC])->one();
        if (!$config) {
            $config = new SystemConfig();
            $config->created_at = time();
        }
        $config->name = '号码监控历史留存天数';
        $config->key = self::HISTORY_RETENTION_CONFIG_KEY;
        $config->value = (string)$days;
        $config->desc = '号码监控历史列表可查看的天数';
        $config->status = SystemConfig::STATUS_ACTIVE;
        $config->updated_at = time();
        if (!$config->save(false)) {
            throw new \RuntimeException('无法保存号码监控历史留存设置');
        }
        return $days;
    }

    public static function createFile(
        int $uid,
        int $lotteryType,
        string $name,
        array $schemes,
        bool $fillExisting = false,
        array $betSettings = [],
        string $batchToken = '',
        string $sourceContent = ''
    ): array
    {
        if ($uid <= 0 || !self::supportedLotteryType($lotteryType)) {
            throw new \InvalidArgumentException('彩种参数无效');
        }
        if (!$schemes || count($schemes) > NumberSchemeParser::MAX_SCHEMES_PER_FILE) {
            throw new \InvalidArgumentException('文件方案数量无效');
        }
        $name = trim(basename(str_replace('\\', '/', $name)));
        if ($name === '' || strlen($name) > 180) {
            $name = '号码方案.txt';
        }
        $betSettings = NumberMonitorBetConfig::normalize($betSettings, $schemes);
        if ($betSettings['mode'] === NumberMonitorBetConfig::MODE_BET && $lotteryType !== CommonLotteryService::LOTTERY_TYPE_LUCKY5) {
            throw new \InvalidArgumentException('号码监控投注目前仅支持幸运五');
        }
        if ($batchToken === '') {
            $batchToken = bin2hex(random_bytes(24));
        }
        if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $batchToken)) {
            throw new \InvalidArgumentException('导入批次标识无效，请重新选择文件');
        }

        $totalPatterns = 0;
        foreach ($schemes as $index => $scheme) {
            if (empty($scheme['patterns']) || !is_array($scheme['patterns'])
                || count($scheme['patterns']) > NumberSchemeParser::MAX_PATTERNS_PER_SCHEME) {
                throw new \InvalidArgumentException('文件中包含无效方案');
            }
            $fixedCount = null;
            $normalizedPatterns = [];
            $patternCounts = [];
            $samplePatterns = array_slice($scheme['patterns'], 0, 8);
            foreach ($scheme['patterns'] as $pattern) {
                if (!is_string($pattern) || !preg_match('/^[0-9X]{4}$/', strtoupper($pattern))) {
                    throw new \InvalidArgumentException('文件中包含无效号码');
                }
                $pattern = strtoupper($pattern);
                $patternFixedCount = strlen(str_replace('X', '', $pattern));
                if ($patternFixedCount < 2) {
                    throw new \InvalidArgumentException('仅支持二定、三定和四定号码');
                }
                if ($fixedCount !== null && $fixedCount !== $patternFixedCount) {
                    throw new \InvalidArgumentException('每套方案中的号码需要使用相同定数');
                }
                $fixedCount = $patternFixedCount;
                if (!isset($patternCounts[$pattern])) {
                    $normalizedPatterns[] = $pattern;
                    $patternCounts[$pattern] = 0;
                }
                $patternCounts[$pattern]++;
            }
            $patternEntryCount = count($scheme['patterns']);
            $schemes[$index]['original_patterns'] = $scheme['patterns'];
            $schemes[$index]['patterns'] = $normalizedPatterns;
            $schemes[$index]['pattern_counts'] = $patternCounts;
            $schemes[$index]['sample_patterns'] = $samplePatterns;
            $schemes[$index]['pattern_count'] = $patternEntryCount;
            $totalPatterns += $patternEntryCount;
        }
        if ($totalPatterns > NumberSchemeParser::MAX_PATTERNS_PER_FILE) {
            throw new \InvalidArgumentException('单个文件不能超过 150,000 组号码');
        }

        $transaction = Yii::$app->db->beginTransaction();
        try {
            $sourceHash = hash('sha256', $sourceContent !== '' ? $sourceContent : json_encode($schemes, JSON_UNESCAPED_UNICODE));
            $settingsJson = json_encode($betSettings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $settingsHash = hash('sha256', $settingsJson);
            $group = null;
            if ($betSettings['mode'] === NumberMonitorBetConfig::MODE_BET) {
                $group = NumberMonitorBetGroup::find()->where([
                    'uid' => $uid,
                    'lottery_type' => $lotteryType,
                    'batch_token' => $batchToken,
                ])->one();
                if ($group && !hash_equals((string)$group->settings_hash, $settingsHash)) {
                    throw new \InvalidArgumentException('该导入批次已保存其他投注设置，请重新选择文件后再提交');
                }
            }
            $schemeSourceHashes = [];
            foreach ($schemes as $index => $scheme) {
                $schemeSourceHashes[$index] = hash('sha256', $sourceHash . ':' . ($index + 1));
            }
            $existingSchemes = NumberMonitorScheme::find()->where([
                'uid' => $uid,
                'lottery_type' => $lotteryType,
                'batch_token' => $batchToken,
                'source_hash' => array_values($schemeSourceHashes),
            ])->all();
            if (count($existingSchemes) === count($schemes)) {
                $expectedBetMode = $betSettings['mode'] === NumberMonitorBetConfig::MODE_BET ? 1 : 0;
                foreach ($existingSchemes as $existingScheme) {
                    if ((int)$existingScheme->bet_mode !== $expectedBetMode) {
                        throw new \InvalidArgumentException('该导入批次已使用其他运行方式，请重新选择文件后再提交');
                    }
                    if ($expectedBetMode === 1 && (!$group || (int)$existingScheme->bet_group_id !== (int)$group->id
                        || (string)$existingScheme->bet_config !== $settingsJson)) {
                        throw new \InvalidArgumentException('该导入批次已保存其他投注设置，请重新选择文件后再提交');
                    }
                }
                $transaction->commit();
                return [
                    'id' => (int)$existingSchemes[0]->file_id,
                    'scheme_count' => count($existingSchemes),
                    'pattern_count' => $totalPatterns,
                    'already_imported' => true,
                ];
            }
            if ($existingSchemes) {
                throw new \RuntimeException('导入批次号码状态不完整');
            }

            if ($betSettings['mode'] === NumberMonitorBetConfig::MODE_BET && !$group) {
                $group = new NumberMonitorBetGroup();
                $group->setAttributes([
                    'uid' => $uid,
                    'lottery_type' => $lotteryType,
                    'batch_token' => $batchToken,
                    'settings_hash' => $settingsHash,
                    'name' => $fillExisting ? $name : $name,
                    'status' => NumberMonitorBetGroup::STATUS_ACTIVE,
                    'stop_profit' => $betSettings['group_stop_profit'],
                    'stop_loss' => $betSettings['group_stop_loss'],
                    'created_at' => time(),
                    'updated_at' => time(),
                ], false);
                if (!$group->save(false)) {
                    throw new \RuntimeException('无法保存号码监控投注分组');
                }
            }
            if ($betSettings['mode'] === NumberMonitorBetConfig::MODE_BET) {
                self::saveUserRealPeriodCap($uid, $betSettings['real_period_cap']);
            }
            $latestDrawId = self::latestDrawId($lotteryType);
            $cursor = self::lockOrCreateCursor($lotteryType, $latestDrawId);
            if (!self::hasActiveFile($lotteryType) && (int)$cursor->last_draw_id < $latestDrawId) {
                $cursor->last_draw_id = $latestDrawId;
                $cursor->updated_at = time();
                $cursor->save(false);
            }

            $fileCount = (int)NumberMonitorFile::find()->where(['uid' => $uid])->count();
            $schemeCount = (int)(new Query())->from(NumberMonitorScheme::tableName() . ' s')
                ->innerJoin(NumberMonitorFile::tableName() . ' f', 'f.id = s.file_id')
                ->where(['f.uid' => $uid])->count();
            $patternCount = (int)NumberMonitorScheme::find()->where(['uid' => $uid])->sum('pattern_count');
            if ($schemeCount + count($schemes) > self::MAX_SCHEMES_PER_USER) {
                throw new \InvalidArgumentException('账号最多支持 2,000 套监控方案');
            }
            if ($patternCount + $totalPatterns > self::MAX_PATTERNS_PER_USER) {
                throw new \InvalidArgumentException('账号监控号码累计不能超过 2,000,000 组');
            }
            $activeSchemeCount = (int)(new Query())->from(NumberMonitorScheme::tableName() . ' s')
                ->innerJoin(NumberMonitorFile::tableName() . ' f', 'f.id = s.file_id')
                ->where(['f.lottery_type' => $lotteryType, 'f.status' => 1])->count();
            $now = time();
            $patternRows = [];
            // Bound each SQL statement; repeated numbers have already been aggregated per scheme.
            $insertPatternBatch = function () use (&$patternRows) {
                if (!$patternRows) {
                    return;
                }
                Yii::$app->db->createCommand()->batchInsert(
                    NumberMonitorPattern::tableName(),
                    ['scheme_id', 'pattern', 'occurrence_count'],
                    $patternRows
                )->execute();
                $patternRows = [];
            };
            $file = null;
            $activeAdded = 0;
            foreach ($schemes as $index => $scheme) {
                if ($fillExisting) {
                    $file = NumberMonitorFile::find()
                        ->where(['uid' => $uid, 'lottery_type' => $lotteryType])
                        ->andWhere(['<', 'scheme_count', NumberSchemeParser::MAX_SCHEMES_PER_FILE])
                        ->orderBy(['id' => SORT_ASC])->one();
                }
                if (!$file) {
                    if ($fileCount >= self::MAX_FILES_PER_USER) {
                        throw new \InvalidArgumentException('账号最多支持 100 个监控文件');
                    }
                    $fileCount++;
                    $file = new NumberMonitorFile();
                    $file->setAttributes([
                        'uid' => $uid,
                        'lottery_type' => $lotteryType,
                        'name' => $name,
                        'status' => 1,
                        'scheme_count' => 0,
                        'created_at' => $now,
                    ], false);
                }
                if ((int)$file->status === 1) {
                    $activeAdded++;
                    if ($activeAdded + $activeSchemeCount > self::MAX_ACTIVE_SCHEMES_PER_LOTTERY) {
                        throw new \InvalidArgumentException('该彩种的监控方案数量已达上限');
                    }
                }
                $file->scheme_count++;
                $file->updated_at = $now;
                if (!$file->save(false)) {
                    throw new \RuntimeException('无法保存监控列');
                }
                $firstPattern = reset($scheme['patterns']);
                $fixedCount = strlen(str_replace('X', '', $firstPattern));
                $lineNo = (int)$file->scheme_count;
                $title = $fillExisting ? trim((string)($scheme['title'] ?? '')) : '';
                if ($title === '') {
                    $title = '方案 ' . $lineNo . ' · ' . $fixedCount . ' 定';
                }
                $model = new NumberMonitorScheme();
                $model->setAttributes([
                    'file_id' => $file->id,
                    'bet_group_id' => $group ? $group->id : null,
                    'source_hash' => $schemeSourceHashes[$index],
                    'batch_token' => $batchToken,
                    'bet_mode' => $betSettings['mode'] === NumberMonitorBetConfig::MODE_BET ? 1 : 0,
                    'bet_config' => $betSettings['mode'] === NumberMonitorBetConfig::MODE_BET ? $settingsJson : null,
                    'bet_state' => $betSettings['mode'] === NumberMonitorBetConfig::MODE_BET ? NumberMonitorScheme::BET_STATE_WAITING : NumberMonitorScheme::BET_STATE_OFF,
                    'bet_step' => 0,
                    'bet_updated_at' => $now,
                    'uid' => $uid,
                    'lottery_type' => $lotteryType,
                    'line_no' => $lineNo,
                    'title' => StringHelper::truncate($title, 70),
                    'sample' => implode(' ', $scheme['sample_patterns']) . ($scheme['pattern_count'] > 8 ? ' …' : ''),
                    'fixed_count' => $fixedCount,
                    'pattern_count' => $scheme['pattern_count'],
                    'started_draw_id' => $latestDrawId,
                    'last_draw_id' => $latestDrawId,
                    'current_status' => NumberMonitorScheme::STATUS_NONE,
                    'streak_count' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], false);
                if (!$model->save(false)) {
                    throw new \RuntimeException('无法保存监控方案');
                }
                if ($group) {
                    $model->bet_plan_id = self::createHiddenBetPlan($uid, $lotteryType, $model, $scheme, $betSettings);
                    $model->save(false);
                }
                if ($betSettings['mode'] === NumberMonitorBetConfig::MODE_BET) {
                    self::saveImportedBetCodes((int)$model->bet_plan_id, $uid, $scheme['original_patterns']);
                }
                foreach ($scheme['patterns'] as $pattern) {
                    $patternRows[] = [$model->id, strtoupper($pattern), $scheme['pattern_counts'][$pattern]];
                    if (count($patternRows) >= 500) {
                        $insertPatternBatch();
                    }
                }
            }
            $insertPatternBatch();

            $transaction->commit();
            // A draw can arrive while the first file is being imported, before its queue hook sees it.
            try {
                if (self::hasPendingDraws($lotteryType)) {
                    push_queue_monitor(\common\service\jobs\number_monitor\ProcessNumberMonitorDrawJob::class, [
                        'lotteryType' => $lotteryType,
                        'business_id' => 'import-' . $file->id,
                    ]);
                }
            } catch (\Throwable $queueException) {
                Yii::warning('号码监控导入后补发队列失败：' . $queueException->getMessage(), 'number-monitor');
            }
            return ['id' => (int)$file->id, 'scheme_count' => count($schemes), 'pattern_count' => $totalPatterns];
        } catch (\Throwable $exception) {
            $transaction->rollBack();
            throw $exception;
        }
    }

    public static function setFileStatus(int $uid, int $fileId, bool $active): bool
    {
        $transaction = Yii::$app->db->beginTransaction();
        try {
            $file = NumberMonitorFile::find()->where(['id' => $fileId, 'uid' => $uid])->one();
            if (!$file) {
                throw new \InvalidArgumentException('监控文件不存在');
            }
            $latestDrawId = self::latestDrawId((int)$file->lottery_type);
            $cursor = self::lockOrCreateCursor((int)$file->lottery_type, $latestDrawId);
            $statusChanged = (int)$file->status !== ($active ? 1 : 0);
            if ($active && (int)$file->status === 0) {
                if (!self::hasActiveFile((int)$file->lottery_type) && (int)$cursor->last_draw_id < $latestDrawId) {
                    $cursor->last_draw_id = $latestDrawId;
                    $cursor->updated_at = time();
                    $cursor->save(false);
                }
                NumberMonitorScheme::updateAll(['started_draw_id' => $latestDrawId, 'last_draw_id' => $latestDrawId,
                    'last_qihao' => null, 'current_status' => NumberMonitorScheme::STATUS_NONE,
                    'streak_count' => 0, 'updated_at' => time()], ['file_id' => $file->id]);
            }
            if ($statusChanged) {
                $schemeIds = NumberMonitorScheme::find()->select('id')->where([
                    'file_id' => (int)$file->id,
                    'bet_mode' => 1,
                ])->column();
                NumberMonitorScheme::updateAll([
                    'bet_state' => NumberMonitorScheme::BET_STATE_WAITING,
                    'bet_step' => 0,
                    'bet_target_qihao' => null,
                    'bet_pause_reason' => $active ? null : '监控文件已暂停，未提交的投注已跳过',
                    'bet_updated_at' => time(),
                ], [
                    'file_id' => (int)$file->id,
                    'bet_mode' => 1,
                    'bet_state' => [NumberMonitorScheme::BET_STATE_WAITING, NumberMonitorScheme::BET_STATE_ACTIVE],
                ]);
                if (!$active && $schemeIds) {
                    NumberMonitorBetAttempt::updateAll([
                        'status' => NumberMonitorBetAttempt::STATUS_FAILED,
                        'message' => '监控文件已暂停，本期未提交投注已跳过',
                        'updated_at' => time(),
                    ], [
                        'scheme_id' => $schemeIds,
                        'status' => NumberMonitorBetAttempt::STATUS_WAITING,
                    ]);
                }
            }
            $file->status = $active ? 1 : 0;
            $file->updated_at = time();
            $file->save(false);
            $transaction->commit();
            return true;
        } catch (\Throwable $exception) {
            $transaction->rollBack();
            throw $exception;
        }
    }

    public static function deleteFile(int $uid, int $fileId): bool
    {
        $transaction = Yii::$app->db->beginTransaction();
        try {
            $file = NumberMonitorFile::findOne(['id' => $fileId, 'uid' => $uid]);
            if (!$file) {
                throw new \InvalidArgumentException('监控文件不存在');
            }
            self::lockOrCreateCursor((int)$file->lottery_type, self::latestDrawId((int)$file->lottery_type));
            $schemeIds = NumberMonitorScheme::find()->select('id')->where(['file_id' => $fileId])->column();
            if ($schemeIds) {
                NumberMonitorBetAttempt::updateAll([
                    'status' => NumberMonitorBetAttempt::STATUS_FAILED,
                    'message' => '监控文件已删除，本期未提交投注已跳过',
                    'updated_at' => time(),
                ], [
                    'scheme_id' => $schemeIds,
                    'status' => NumberMonitorBetAttempt::STATUS_WAITING,
                ]);
                UserSysPlans::updateAll(['status' => 0], [
                    'is_number_monitor' => 1,
                    'number_monitor_scheme_id' => $schemeIds,
                ]);
                NumberMonitorPattern::deleteAll(['scheme_id' => $schemeIds]);
                NumberMonitorScheme::deleteAll(['id' => $schemeIds]);
            }
            $file->delete();
            $transaction->commit();
            return true;
        } catch (\Throwable $exception) {
            $transaction->rollBack();
            throw $exception;
        }
    }

    public static function deleteScheme(int $uid, int $schemeId): bool
    {
        $transaction = Yii::$app->db->beginTransaction();
        try {
            $scheme = NumberMonitorScheme::findOne(['id' => $schemeId, 'uid' => $uid]);
            $file = $scheme ? NumberMonitorFile::findOne(['id' => $scheme->file_id, 'uid' => $uid]) : null;
            if (!$file) {
                throw new \InvalidArgumentException('监控方案不存在');
            }
            self::lockOrCreateCursor((int)$file->lottery_type, self::latestDrawId((int)$file->lottery_type));
            $scheme = NumberMonitorScheme::findOne(['id' => $schemeId, 'uid' => $uid, 'file_id' => $file->id]);
            if (!$scheme) {
                throw new \InvalidArgumentException('监控方案不存在');
            }
            NumberMonitorBetAttempt::updateAll([
                'status' => NumberMonitorBetAttempt::STATUS_FAILED,
                'message' => '监控方案已删除，本期未提交投注已跳过',
                'updated_at' => time(),
            ], [
                'scheme_id' => $schemeId,
                'status' => NumberMonitorBetAttempt::STATUS_WAITING,
            ]);
            NumberMonitorPattern::deleteAll(['scheme_id' => $schemeId]);
            if ((int)$scheme->bet_plan_id > 0) {
                UserSysPlans::updateAll(['status' => 0], [
                    'id' => (int)$scheme->bet_plan_id,
                    'uid' => $uid,
                    'is_number_monitor' => 1,
                ]);
            }
            $scheme->delete();
            $remaining = NumberMonitorScheme::find()->where(['file_id' => $file->id])
                ->orderBy(['line_no' => SORT_ASC, 'id' => SORT_ASC])->all();
            if (!$remaining) {
                $file->delete();
            } else {
                foreach ($remaining as $index => $item) {
                    $lineNo = $index + 1;
                    if ((int)$item->line_no !== $lineNo) {
                        $defaultTitle = '方案 ' . $item->line_no . ' · ' . $item->fixed_count . ' 定';
                        if ($item->title === $defaultTitle) {
                            $item->title = '方案 ' . $lineNo . ' · ' . $item->fixed_count . ' 定';
                        }
                        $item->line_no = $lineNo;
                        $item->save(false);
                    }
                }
                $file->scheme_count = count($remaining);
                $file->updated_at = time();
                $file->save(false);
            }
            $transaction->commit();
            return true;
        } catch (\Throwable $exception) {
            $transaction->rollBack();
            throw $exception;
        }
    }

    public static function dashboardData(int $uid, int $lotteryType): array
    {
        $files = NumberMonitorFile::find()->select(['id', 'name', 'status', 'scheme_count', 'lottery_type'])
            ->where(['uid' => $uid, 'lottery_type' => $lotteryType])
            ->orderBy(['id' => SORT_ASC])->asArray()->all();
        $fileIds = array_column($files, 'id');
        $schemes = $fileIds ? NumberMonitorScheme::find()
            ->select(['id', 'file_id', 'bet_mode', 'bet_state', 'bet_step', 'bet_pause_reason', 'line_no', 'title', 'fixed_count', 'pattern_count', 'sample',
                'last_qihao', 'current_status', 'streak_count', 'updated_at'])
            ->where(['file_id' => $fileIds])
            ->orderBy(['file_id' => SORT_ASC, 'line_no' => SORT_ASC])->asArray()->all() : [];
        $schemesByFile = [];
        foreach ($schemes as $scheme) {
            $schemesByFile[$scheme['file_id']][] = $scheme;
        }
        foreach ($files as &$file) {
            $file['schemes'] = $schemesByFile[$file['id']] ?? [];
        }
        unset($file);

        $draws = SscKjData::find()->select(['id', 'index_id', 'qihao', 'kj_code', 'code_4n_str', 'date', 'created_at'])
            ->where(['lottery_type' => $lotteryType])->orderBy(['id' => SORT_DESC])->limit(30)->asArray()->all();
        $cursor = NumberMonitorCursor::find()->where(['lottery_type' => $lotteryType])->asArray()->one();
        return [
            'files' => $files,
            'draws' => $draws,
            'processed_draw_id' => (int)($cursor['last_draw_id'] ?? 0),
            'latest_draw_id' => (int)($draws[0]['id'] ?? 0),
            'updated_at' => (int)($cursor['updated_at'] ?? 0),
            'server_now' => time(),
        ];
    }

    public static function monitorOwners(int $lotteryType): array
    {
        return (new Query())->from(['f' => NumberMonitorFile::tableName()])
            ->leftJoin(['a' => AdminModel::tableName()], 'a.id = f.uid')
            ->select([
                'uid' => 'f.uid',
                'username' => 'a.username',
                'file_count' => new Expression('COUNT(*)'),
                'scheme_count' => new Expression('SUM(f.scheme_count)'),
                'active_file_count' => new Expression('SUM(CASE WHEN f.status = 1 THEN 1 ELSE 0 END)'),
            ])
            ->where(['f.lottery_type' => $lotteryType])
            ->groupBy(['f.uid', 'a.username'])
            ->orderBy(['f.uid' => SORT_ASC])->all();
    }

    public static function schemeOwnerUid(int $schemeId): int
    {
        return (int)(new Query())->from(['s' => NumberMonitorScheme::tableName()])
            ->innerJoin(['f' => NumberMonitorFile::tableName()], 'f.id = s.file_id')
            ->select('f.uid')->where(['s.id' => $schemeId])->scalar();
    }

    public static function schemePatterns(int $uid, int $schemeId, int $page, int $pageSize = 400): array
    {
        if ($uid <= 0 || $schemeId <= 0 || $page < 1 || !in_array($pageSize, [100, 200, 400, 1000], true)) {
            throw new \InvalidArgumentException('监控方案或页码无效');
        }
        $scheme = (new Query())->from(NumberMonitorScheme::tableName() . ' s')
            ->innerJoin(NumberMonitorFile::tableName() . ' f', 'f.id = s.file_id')
            ->select(['s.id', 's.title', 's.pattern_count'])
            ->where(['s.id' => $schemeId, 'f.uid' => $uid])->one();
        if (!$scheme) {
            throw new \InvalidArgumentException('监控方案不存在');
        }

        $totalUnique = (int)NumberMonitorPattern::find()->where(['scheme_id' => $schemeId])->count();
        $totalPages = max(1, (int)ceil($totalUnique / $pageSize));
        if ($page > $totalPages) {
            throw new \InvalidArgumentException('页码超出范围');
        }
        $patterns = NumberMonitorPattern::find()->select(['pattern', 'occurrence_count'])
            ->where(['scheme_id' => $schemeId])->orderBy(['id' => SORT_ASC])
            ->offset(($page - 1) * $pageSize)->limit($pageSize + 1)->asArray()->all();
        $hasMore = count($patterns) > $pageSize;
        if ($hasMore) {
            array_pop($patterns);
        }
        return [
            'id' => (int)$scheme['id'],
            'title' => $scheme['title'],
            'pattern_count' => (int)$scheme['pattern_count'],
            'page' => $page,
            'page_size' => $pageSize,
            'total_unique' => $totalUnique,
            'total_pages' => $totalPages,
            'has_more' => $hasMore,
            'patterns' => $patterns,
        ];
    }

    public static function schemeHistory(int $uid, int $schemeId, int $beforeDrawId = 0): array
    {
        if ($uid <= 0 || $schemeId <= 0 || $beforeDrawId < 0) {
            throw new \InvalidArgumentException('监控方案或历史游标无效');
        }
        $scheme = (new Query())->from(NumberMonitorScheme::tableName() . ' s')
            ->innerJoin(NumberMonitorFile::tableName() . ' f', 'f.id = s.file_id')
            ->select(['s.id', 's.title', 's.lottery_type', 's.started_draw_id', 's.last_draw_id'])
            ->where(['s.id' => $schemeId, 'f.uid' => $uid])->one();
        if (!$scheme) {
            throw new \InvalidArgumentException('监控方案不存在');
        }
        $retentionDays = self::historyRetentionDays();
        if ((int)$scheme['last_draw_id'] <= (int)$scheme['started_draw_id']) {
            return ['title' => (string)$scheme['title'], 'has_more' => false,
                'next_before_id' => 0, 'retention_days' => $retentionDays, 'records' => []];
        }

        $historyCutoff = time() - ($retentionDays * 86400);
        $drawQuery = SscKjData::find()->select(['id', 'qihao', 'code_4n_str', 'created_at'])
            ->where(['lottery_type' => (int)$scheme['lottery_type']])
            ->andWhere(['>', 'id', (int)$scheme['started_draw_id']])
            ->andWhere(['<=', 'id', (int)$scheme['last_draw_id']])
            ->andWhere(['>=', 'created_at', $historyCutoff]);
        if ($beforeDrawId > 0) {
            $drawQuery->andWhere(['<', 'id', $beforeDrawId]);
        }
        $draws = $drawQuery->orderBy(['id' => SORT_DESC])->limit(51)->asArray()->all();
        $hasMore = count($draws) > 50;
        if ($hasMore) {
            array_pop($draws);
        }

        $candidatePatterns = [];
        foreach ($draws as $draw) {
            $code = preg_replace('/\D/', '', (string)$draw['code_4n_str']);
            if (preg_match('/^[0-9]{4}$/', $code)) {
                foreach (self::candidatePatterns($code) as $pattern) {
                    $candidatePatterns[$pattern] = true;
                }
            }
        }
        $matchedPatterns = $candidatePatterns ? NumberMonitorPattern::find()
            ->select('pattern')
            ->where(['scheme_id' => $schemeId, 'pattern' => array_keys($candidatePatterns)])
            ->column() : [];
        $matchedLookup = array_fill_keys($matchedPatterns, true);
        $records = [];
        foreach ($draws as $draw) {
            $code = preg_replace('/\D/', '', (string)$draw['code_4n_str']);
            $validCode = preg_match('/^[0-9]{4}$/', $code) === 1;
            $hit = false;
            if ($validCode) {
                foreach (self::candidatePatterns($code) as $pattern) {
                    if (isset($matchedLookup[$pattern])) {
                        $hit = true;
                        break;
                    }
                }
            }
            $records[] = [
                'id' => (int)$draw['id'],
                'qihao' => (string)$draw['qihao'],
                'created_at' => (int)($draw['created_at'] ?? 0),
                'code' => $validCode ? $code : '',
                'status' => $validCode ? ($hit ? NumberMonitorScheme::STATUS_HIT : NumberMonitorScheme::STATUS_MISS) : 0,
            ];
        }

        return [
            'title' => (string)$scheme['title'],
            'has_more' => $hasMore,
            'next_before_id' => $records ? (int)end($records)['id'] : 0,
            'retention_days' => $retentionDays,
            'records' => $records,
        ];
    }

    public static function processPendingDraws(int $lotteryType): int
    {
        if (!self::supportedLotteryType($lotteryType)) {
            return 0;
        }
        $transaction = Yii::$app->db->beginTransaction();
        try {
            $latestDrawId = self::latestDrawId($lotteryType);
            $cursor = self::lockOrCreateCursor($lotteryType, $latestDrawId);
            if (!self::hasActiveFile($lotteryType)) {
                $cursor->last_draw_id = $latestDrawId;
                $cursor->updated_at = time();
                $cursor->save(false);
                $transaction->commit();
                return 0;
            }
            $draws = SscKjData::find()->where(['lottery_type' => $lotteryType])
                ->andWhere(['>', 'id', $cursor->last_draw_id])->orderBy(['id' => SORT_ASC])
                ->limit(self::PROCESS_BATCH_SIZE)->all();
            foreach ($draws as $draw) {
                self::processDraw($lotteryType, $draw);
                $cursor->last_draw_id = $draw->id;
                $cursor->updated_at = time();
                $cursor->save(false);
            }
            $transaction->commit();
            return count($draws);
        } catch (\Throwable $exception) {
            $transaction->rollBack();
            throw $exception;
        }
    }

    public static function queuePendingBetDrawEvents(int $limit = 1): int
    {
        $now = time();
        $events = NumberMonitorBetDrawEvent::find()->where([
            'OR',
            ['AND', ['status' => NumberMonitorBetDrawEvent::STATUS_PENDING], ['<', 'updated_at', $now - 5]],
            ['AND', ['status' => NumberMonitorBetDrawEvent::STATUS_QUEUED], ['<', 'updated_at', $now - 180]],
        ])->orderBy(['draw_id' => SORT_ASC, 'id' => SORT_ASC])->limit(max(1, min(50, $limit)))->all();
        $queued = 0;
        foreach ($events as $event) {
            $claimedAt = time();
            $claimed = NumberMonitorBetDrawEvent::updateAll([
                'status' => NumberMonitorBetDrawEvent::STATUS_QUEUED,
                // The attempts column is an unsigned TINYINT, so stop incrementing at its limit.
                'attempts' => new Expression('LEAST(attempts + 1, 255)'),
                'updated_at' => $claimedAt,
            ], [
                'id' => (int)$event->id,
                'status' => (int)$event->status,
                'updated_at' => (int)$event->updated_at,
            ]);
            if ($claimed !== 1) {
                continue;
            }
            if (!push_queue_monitor(\common\service\jobs\number_monitor\ProcessNumberMonitorBetDrawJob::class, [
                'event_id' => (int)$event->id,
                'business_id' => 'number-monitor-bet-draw-' . $event->id,
            ])) {
                NumberMonitorBetDrawEvent::updateAll([
                    'status' => NumberMonitorBetDrawEvent::STATUS_PENDING,
                    'updated_at' => time(),
                ], [
                    'id' => (int)$event->id,
                    'status' => NumberMonitorBetDrawEvent::STATUS_QUEUED,
                    'updated_at' => $claimedAt,
                ]);
                continue;
            }
            $queued++;
        }
        return $queued;
    }

    public static function queuePendingBetPlacements(int $limit = 50): array
    {
        $schemes = NumberMonitorScheme::find()->alias('s')
            ->select('s.*')
            ->innerJoin(NumberMonitorFile::tableName() . ' f', 'f.id = s.file_id')
            ->innerJoin(NumberMonitorBetGroup::tableName() . ' g', 'g.id = s.bet_group_id')
            ->where([
                's.bet_mode' => 1,
                's.bet_state' => NumberMonitorScheme::BET_STATE_ACTIVE,
                'f.status' => 1,
                'g.status' => NumberMonitorBetGroup::STATUS_ACTIVE,
            ])->andWhere(['IS NOT', 's.bet_target_qihao', null])
            ->andWhere(['<>', 's.bet_target_qihao', ''])
            ->orderBy(['s.bet_updated_at' => SORT_ASC, 's.id' => SORT_ASC])
            ->limit(max(1, min(200, $limit)))->all();
        $result = [
            'candidates' => count($schemes),
            'queued' => 0,
            'existing_attempt' => 0,
            'locked' => 0,
            'invalid_ladder' => 0,
            'push_failed' => 0,
        ];
        foreach ($schemes as $scheme) {
            $attempt = NumberMonitorBetAttempt::find()->where([
                'scheme_id' => (int)$scheme->id,
                'qihao' => (string)$scheme->bet_target_qihao,
            ])->one();
            if ($attempt && (int)$attempt->status !== NumberMonitorBetAttempt::STATUS_WAITING) {
                $result['existing_attempt']++;
                continue;
            }
            $lockKey = 'number-monitor-bet-queue:' . (int)$scheme->id . ':' . (string)$scheme->bet_target_qihao;
            if (!Yii::$app->cache->add($lockKey, 1, 20)) {
                $result['locked']++;
                continue;
            }
            $settings = json_decode((string)$scheme->bet_config, true);
            $ladder = is_array($settings) ? ($settings['ladder'] ?? []) : [];
            $step = $attempt ? (int)$attempt->step : (int)$scheme->bet_step - 1;
            if (!isset($ladder[$step])) {
                Yii::$app->cache->delete($lockKey);
                self::pauseBetScheme($scheme, '投注梯度状态无效，请检查设置');
                $result['invalid_ladder']++;
                continue;
            }
            if (push_queue_monitor(\common\service\jobs\number_monitor\PlaceNumberMonitorBetJob::class, [
                    'scheme_id' => (int)$scheme->id,
                    'qihao' => (string)$scheme->bet_target_qihao,
                    'step' => $step,
                    'amount' => (string)$ladder[$step],
                    'is_test' => (int)($settings['is_test'] ?? 1),
                    'business_id' => 'number-monitor-bet-' . $scheme->id . '-' . $scheme->bet_target_qihao,
                ])) {
                Yii::$app->cache->set($lockKey, 1, 90);
                $result['queued']++;
            } else {
                Yii::$app->cache->delete($lockKey);
                $result['push_failed']++;
            }
        }
        return $result;
    }

    public static function processBetDrawEvent(int $eventId): int
    {
        $event = NumberMonitorBetDrawEvent::findOne($eventId);
        if (!$event || (int)$event->status === NumberMonitorBetDrawEvent::STATUS_DONE) {
            return 0;
        }
        $lotteryLockKey = 'number-monitor-bet-draw-lottery:' . (int)$event->lottery_type;
        if (!Yii::$app->cache->add($lotteryLockKey, 1, 120)) {
            self::retryBetDrawEvent($eventId);
            return 0;
        }
        try {
            $event = NumberMonitorBetDrawEvent::findOne($eventId);
            if (!$event || (int)$event->status === NumberMonitorBetDrawEvent::STATUS_DONE) {
                return 0;
            }
            if (self::completeIfSupersededBetDrawEvent($event)) {
                return 0;
            }
            $earlierEventExists = NumberMonitorBetDrawEvent::find()->where([
                'lottery_type' => (int)$event->lottery_type,
                'status' => [NumberMonitorBetDrawEvent::STATUS_PENDING, NumberMonitorBetDrawEvent::STATUS_QUEUED],
            ])->andWhere(['<', 'draw_id', (int)$event->draw_id])->exists();
            if ($earlierEventExists) {
                self::retryBetDrawEvent($eventId);
                return 0;
            }
            $dataStatus = \backend\service\BetService::getDataDealStatus(
                \common\helpers\LotteryType::LUCKY_5,
                (string)$event->qihao,
                'opProfitsPlans_status'
            );
            if ((int)$dataStatus !== 2) {
                self::retryBetDrawEvent($eventId);
                return 0;
            }
            return self::processBetDrawEventLocked($event);
        } finally {
            Yii::$app->cache->delete($lotteryLockKey);
        }
    }

    private static function completeIfSupersededBetDrawEvent(NumberMonitorBetDrawEvent $event): bool
    {
        if ((int)$event->draw_id >= self::processedDrawIdForLottery((int)$event->lottery_type)) {
            return false;
        }

        $event->status = NumberMonitorBetDrawEvent::STATUS_DONE;
        $event->updated_at = time();
        $event->save(false);
        return true;
    }

    private static function processBetDrawEventLocked(NumberMonitorBetDrawEvent $event): int
    {
        $eventId = (int)$event->id;
        if ((int)$event->lottery_type !== CommonLotteryService::LOTTERY_TYPE_LUCKY5) {
            $event->status = NumberMonitorBetDrawEvent::STATUS_DONE;
            $event->updated_at = time();
            $event->save(false);
            return 0;
        }

        NumberMonitorBetAttempt::updateAll([
            'status' => NumberMonitorBetAttempt::STATUS_SETTLED,
            'updated_at' => time(),
        ], [
            'AND',
            ['=', 'lottery_type', (int)$event->lottery_type],
            ['IN', 'qihao', (new Query())->select('qihao')->from(SscKjData::tableName())
                ->where(['lottery_type' => (int)$event->lottery_type])->andWhere(['<', 'id', (int)$event->draw_id])],
            ['IN', 'status', [NumberMonitorBetAttempt::STATUS_WAITING, NumberMonitorBetAttempt::STATUS_SIMULATED,
                NumberMonitorBetAttempt::STATUS_QUEUED, NumberMonitorBetAttempt::STATUS_FAILED]],
        ]);

        // The scheme streak already reflects the latest processed draw, so only the newest event
        // can safely trigger a new placement after a queue backlog.
        if (self::completeIfSupersededBetDrawEvent($event)) {
            return 0;
        }

        $schemes = NumberMonitorScheme::find()->alias('s')
            ->innerJoin(NumberMonitorFile::tableName() . ' f', 'f.id = s.file_id')
            ->innerJoin(NumberMonitorBetGroup::tableName() . ' g', 'g.id = s.bet_group_id')
            ->where(['f.lottery_type' => (int)$event->lottery_type, 'f.status' => 1,
                's.bet_mode' => 1, 's.bet_state' => [NumberMonitorScheme::BET_STATE_WAITING, NumberMonitorScheme::BET_STATE_ACTIVE],
                'g.status' => NumberMonitorBetGroup::STATUS_ACTIVE])
            ->andWhere(['<', 's.last_bet_draw_id', (int)$event->draw_id])
            ->orderBy(['s.uid' => SORT_ASC, 's.id' => SORT_ASC])->all();
        $processed = 0;
        $profitCache = ['scheme' => [], 'group' => []];
        foreach ($schemes as $scheme) {
            $transaction = Yii::$app->db->beginTransaction();
            try {
                $lockedScheme = NumberMonitorScheme::findBySql(
                    'SELECT * FROM ' . NumberMonitorScheme::tableName() . ' WHERE id = :id FOR UPDATE',
                    [':id' => (int)$scheme->id]
                )->one();
                if (!$lockedScheme || (int)$lockedScheme->last_bet_draw_id >= (int)$event->draw_id
                    || (int)$lockedScheme->last_draw_id < (int)$event->draw_id) {
                    $transaction->rollBack();
                    continue;
                }
                $lockedScheme->last_bet_draw_id = (int)$event->draw_id;
                $lockedScheme->save(false);
                self::advanceBetState($lockedScheme, $profitCache);
                $transaction->commit();
                $processed++;
            } catch (\Throwable $exception) {
                $transaction->rollBack();
                throw $exception;
            }
        }
        $event->status = NumberMonitorBetDrawEvent::STATUS_DONE;
        $event->updated_at = time();
        $event->save(false);
        return $processed;
    }

    public static function retryBetDrawEvent(int $eventId): void
    {
        NumberMonitorBetDrawEvent::updateAll([
            'status' => NumberMonitorBetDrawEvent::STATUS_PENDING,
            'updated_at' => time(),
        ], ['id' => $eventId, 'status' => NumberMonitorBetDrawEvent::STATUS_QUEUED]);
    }

    public static function canPlaceBetPlan(int $planId, int $uid, string $qihao): bool
    {
        if ($planId <= 0 || $uid <= 0 || $qihao === '') {
            return false;
        }

        return NumberMonitorScheme::find()->alias('s')
            ->innerJoin(NumberMonitorFile::tableName() . ' f', 'f.id = s.file_id')
            ->innerJoin(NumberMonitorBetGroup::tableName() . ' g', 'g.id = s.bet_group_id')
            ->where([
                's.bet_plan_id' => $planId,
                's.uid' => $uid,
                's.bet_mode' => 1,
                's.bet_state' => NumberMonitorScheme::BET_STATE_ACTIVE,
                's.bet_target_qihao' => $qihao,
                'f.status' => 1,
                'g.status' => NumberMonitorBetGroup::STATUS_ACTIVE,
            ])->exists();
    }

    public static function markBetTaskNotSent(int $planId, string $qihao, int $taskId, string $reason): void
    {
        $schemeId = (int)UserSysPlans::find()->select('number_monitor_scheme_id')->where([
            'id' => $planId,
            'is_number_monitor' => 1,
        ])->scalar();
        if ($schemeId <= 0) {
            return;
        }

        NumberMonitorBetAttempt::updateAll([
            'status' => NumberMonitorBetAttempt::STATUS_FAILED,
            'message' => mb_substr($reason, 0, 250, 'UTF-8'),
            'updated_at' => time(),
        ], [
            'scheme_id' => $schemeId,
            'qihao' => $qihao,
            'bet_task_id' => $taskId,
            'status' => NumberMonitorBetAttempt::STATUS_QUEUED,
        ]);
    }

    private static function advanceBetState(NumberMonitorScheme $scheme, array &$profitCache): void
    {
        $settings = json_decode((string)$scheme->bet_config, true);
        $settings = is_array($settings) ? $settings : [];
        $group = NumberMonitorBetGroup::findOne(['id' => (int)$scheme->bet_group_id, 'status' => NumberMonitorBetGroup::STATUS_ACTIVE]);
        if (!$group) {
            self::pauseBetScheme($scheme, '投注分组已暂停，请先检查止盈止损提示');
            return;
        }
        $plan = UserSysPlans::findOne(['id' => (int)$scheme->bet_plan_id, 'is_number_monitor' => 1]);
        if ($plan && self::checkStopLimits($scheme, $group, $plan, $settings, $profitCache)) {
            return;
        }
        $ladder = $settings['ladder'] ?? [];
        if (!$ladder) {
            $scheme->bet_state = NumberMonitorScheme::BET_STATE_PAUSED;
            $scheme->bet_pause_reason = '投注梯度缺失，请重新设置';
            $scheme->bet_updated_at = time();
            $scheme->save(false);
            return;
        }

        $hasAnyBetAttempt = NumberMonitorBetAttempt::find()->where([
            'scheme_id' => (int)$scheme->id,
        ])->exists();
        if (!$hasAnyBetAttempt
            && (int)$scheme->bet_state === NumberMonitorScheme::BET_STATE_WAITING
            && in_array((string)$scheme->bet_pause_reason, [
                '梯度走完仍未中，等待重新累计遗漏期数',
                '梯度走完仍未中，等待重新达到遗漏期数',
            ], true)) {
            $scheme->bet_step = 0;
            $scheme->bet_wait_until_streak = 0;
            $scheme->bet_pause_reason = null;
        }

        if ((int)$scheme->current_status === NumberMonitorScheme::STATUS_HIT) {
            $scheme->bet_state = NumberMonitorScheme::BET_STATE_WAITING;
            $scheme->bet_step = 0;
            $scheme->bet_wait_until_streak = 0;
            $scheme->bet_pause_reason = null;
            $scheme->bet_updated_at = time();
            $scheme->save(false);
            return;
        }

        $step = (int)$scheme->bet_step;
        if ((int)$scheme->bet_state === NumberMonitorScheme::BET_STATE_ACTIVE) {
            $previousAttempt = $scheme->bet_target_qihao !== null && (string)$scheme->bet_target_qihao !== ''
                ? NumberMonitorBetAttempt::find()->where([
                    'scheme_id' => (int)$scheme->id,
                    'qihao' => (string)$scheme->bet_target_qihao,
                ])->exists()
                : false;
            if (!$previousAttempt) {
                $step = $hasAnyBetAttempt ? max(0, $step - 1) : 0;
            }
        }
        if ((int)$scheme->bet_state === NumberMonitorScheme::BET_STATE_ACTIVE && $step >= count($ladder)) {
            if (empty($settings['continue_after_ladder'])) {
                $scheme->bet_state = NumberMonitorScheme::BET_STATE_WAITING;
                $scheme->bet_step = 0;
                $scheme->bet_wait_until_streak = (int)$scheme->streak_count + (int)($settings['trigger_misses'] ?? 1);
                $scheme->bet_pause_reason = '梯度走完仍未中，等待重新累计遗漏期数';
                $scheme->bet_updated_at = time();
                $scheme->save(false);
                return;
            }
            $step = 0;
        }

        if ((int)$scheme->bet_state === NumberMonitorScheme::BET_STATE_WAITING
            && (int)$scheme->streak_count < max((int)($settings['trigger_misses'] ?? 1), (int)$scheme->bet_wait_until_streak)) {
            $scheme->bet_updated_at = time();
            $scheme->save(false);
            return;
        }
        if ((int)$scheme->bet_state === NumberMonitorScheme::BET_STATE_WAITING) {
            $step = 0;
            $scheme->bet_wait_until_streak = 0;
        }
        if ($step >= count($ladder)) {
            if (!empty($settings['continue_after_ladder'])) {
                $step = 0;
            } else {
                $scheme->bet_state = NumberMonitorScheme::BET_STATE_WAITING;
                $scheme->bet_step = 0;
                $scheme->bet_pause_reason = '梯度走完仍未中，等待重新达到遗漏期数';
                $scheme->bet_updated_at = time();
                $scheme->save(false);
                return;
            }
        }

        $scheme->bet_state = NumberMonitorScheme::BET_STATE_ACTIVE;
        $scheme->bet_step = $step + 1;
        $scheme->bet_target_qihao = self::activeBetQihao((int)$scheme->lottery_type);
        $scheme->bet_pause_reason = null;
        $scheme->bet_updated_at = time();
        $scheme->save(false);
    }

    private static function activeBetQihao(int $lotteryType): string
    {
        try {
            list($currentDraw, $activeQihao) = \common\service\ssc\QihaoService::getKjQiHao($lotteryType);
            return (string)$activeQihao;
        } catch (\Throwable $exception) {
            Yii::warning('号码监控投注获取当前期号失败：' . $exception->getMessage(), 'number-monitor-bet');
            return '';
        }
    }

    public static function placeBet(int $schemeId, string $qihao, int $step, string $amount, int $isTest): array
    {
        $lockKey = 'number-monitor-place-bet:' . $schemeId . ':' . $qihao;
        if (!Yii::$app->cache->add($lockKey, 1, 120)) {
            return ['status' => 'busy'];
        }
        try {
            return self::placeBetLocked($schemeId, $qihao, $step, $amount, $isTest);
        } finally {
            Yii::$app->cache->delete($lockKey);
        }
    }

    private static function placeBetLocked(int $schemeId, string $qihao, int $step, string $amount, int $isTest): array
    {
        $scheme = NumberMonitorScheme::find()->alias('s')->select('s.*')
            ->innerJoin(NumberMonitorFile::tableName() . ' f', 'f.id = s.file_id')
            ->innerJoin(NumberMonitorBetGroup::tableName() . ' g', 'g.id = s.bet_group_id')
            ->where([
                's.id' => $schemeId,
                's.bet_mode' => 1,
                'f.status' => 1,
                'g.status' => NumberMonitorBetGroup::STATUS_ACTIVE,
            ])->one();
        if (!$scheme) {
            return ['status' => 'inactive'];
        }
        $existing = NumberMonitorBetAttempt::findOne(['scheme_id' => $schemeId, 'qihao' => $qihao]);
        if ($existing && (int)$existing->status !== NumberMonitorBetAttempt::STATUS_WAITING) {
            return ['status' => 'duplicate', 'attempt_id' => (int)$existing->id];
        }
        $plan = UserSysPlans::findOne(['id' => (int)$scheme->bet_plan_id, 'uid' => (int)$scheme->uid, 'is_number_monitor' => 1]);
        if (!$plan) {
            self::pauseBetScheme($scheme, '关联投注计划不存在');
            return ['status' => 'paused'];
        }
        if ((int)$scheme->current_status === NumberMonitorScheme::STATUS_HIT
            || (int)$scheme->bet_state !== NumberMonitorScheme::BET_STATE_ACTIVE
            || (string)$scheme->bet_target_qihao !== $qihao) {
            return ['status' => 'stale'];
        }

        $plan->single = (float)$amount;
        if (!$plan->save(false)) {
            self::pauseBetScheme($scheme, '无法保存当前梯度金额');
            return ['status' => 'paused'];
        }
        $codes = \backend\service\BetService::getCodesByPlan($plan);
        $codesArr = $codes === '' ? [] : explode('@', $codes);
        if (!$codesArr) {
            self::pauseBetScheme($scheme, '筛选后没有可投注号码');
            return ['status' => 'empty'];
        }
        $expectedAmount = round(count($codesArr) * (float)$amount, 2);
        if ($expectedAmount <= 0 || $expectedAmount > 9999999999.99) {
            self::pauseBetScheme($scheme, '本期投注金额超出系统可记录范围');
            return ['status' => 'amount_limit'];
        }
        $willPlaceRealBet = (int)$isTest === 0 && (int)$scheme->uid !== 1
            && PlanBetWindowService::isWithin($plan->real_bet_start_time, $plan->real_bet_end_time);
        $budgetLockKey = 'number-monitor-budget:' . (int)$scheme->uid . ':' . (int)$scheme->lottery_type . ':' . $qihao;
        if (!Yii::$app->cache->add($budgetLockKey, 1, 30)) {
            return ['status' => 'busy'];
        }
        try {
            if (!$existing && $willPlaceRealBet && !self::reserveBetPeriodAmount((int)$scheme->uid, (int)$scheme->lottery_type, $qihao, $expectedAmount, $scheme, $codesArr, $step)) {
                $scheme->bet_state = NumberMonitorScheme::BET_STATE_ACTIVE;
                $scheme->bet_step = $step;
                $scheme->bet_target_qihao = null;
                $scheme->bet_pause_reason = '超过账号每期真实投注上限，本期跳过，下一期继续';
                $scheme->bet_updated_at = time();
                $scheme->save(false);
                return ['status' => 'cap'];
            }
            $attempt = $existing;
            if (!$attempt) {
                $attempt = new NumberMonitorBetAttempt();
                $attempt->setAttributes([
                    'uid' => (int)$scheme->uid,
                    'lottery_type' => (int)$scheme->lottery_type,
                    'scheme_id' => (int)$scheme->id,
                    'qihao' => $qihao,
                    'step' => $step,
                    'is_test' => $willPlaceRealBet ? 0 : 1,
                    'status' => NumberMonitorBetAttempt::STATUS_WAITING,
                    'planned_amount' => $expectedAmount,
                    'code_count' => count($codesArr),
                    'created_at' => time(),
                    'updated_at' => time(),
                ], false);
                if (!$attempt->save(false)) {
                    return ['status' => 'duplicate'];
                }
            } else {
                $existingTask = \backend\models\BetErrorPlansTask::find()->where([
                    'uid' => (int)$scheme->uid,
                    'lottery_type' => (int)$scheme->lottery_type,
                    'qihao' => $qihao,
                    'plan_id' => (int)$plan->id,
                ])->orderBy(['id' => SORT_DESC])->one();
                $existingRecord = $existingTask ? null : \backend\models\BettingRecords::find()->where([
                    'uid' => (int)$scheme->uid,
                    'lottery_type' => (int)$scheme->lottery_type,
                    'qihao' => $qihao,
                    'plan_id' => (int)$plan->id,
                ])->one();
                if ($existingTask || $existingRecord) {
                    $attempt->status = $existingTask ? NumberMonitorBetAttempt::STATUS_QUEUED : NumberMonitorBetAttempt::STATUS_SIMULATED;
                    $attempt->bet_task_id = $existingTask ? (int)$existingTask->id : null;
                    $attempt->message = '从已存在的投注任务恢复状态';
                    $attempt->updated_at = time();
                    $attempt->save(false);
                    return ['status' => $existingTask ? 'queued' : 'simulated', 'attempt_id' => (int)$attempt->id];
                }
            }
        } finally {
            Yii::$app->cache->delete($budgetLockKey);
        }

        if ($willPlaceRealBet) {
            $loginFailure = self::ensureRealBetLogin($scheme, $plan, $attempt);
            if ($loginFailure !== null) {
                return $loginFailure;
            }
        }

        $result = \backend\service\BetService::insertRecord((int)$plan->id, $qihao, 1);
        $task = \backend\models\BetErrorPlansTask::find()->where([
            'uid' => (int)$scheme->uid,
            'lottery_type' => (int)$scheme->lottery_type,
            'qihao' => $qihao,
            'plan_id' => (int)$plan->id,
        ])->orderBy(['id' => SORT_DESC])->one();
        $record = $task ? null : \backend\models\BettingRecords::find()->where([
            'uid' => (int)$scheme->uid,
            'lottery_type' => (int)$scheme->lottery_type,
            'qihao' => $qihao,
            'plan_id' => (int)$plan->id,
        ])->one();
        $attempt->status = $task ? NumberMonitorBetAttempt::STATUS_QUEUED
            : ($record ? NumberMonitorBetAttempt::STATUS_SIMULATED : NumberMonitorBetAttempt::STATUS_FAILED);
        $attempt->bet_task_id = $task ? (int)$task->id : null;
        $resultMessage = is_string($result) ? $result : (is_array($result)
            ? (string)($result['err_msg'] ?? $result['msg'] ?? '已提交') : '已提交');
        $attempt->message = mb_substr($resultMessage, 0, 250, 'UTF-8');
        $attempt->updated_at = time();
        $attempt->save(false);
        if (!$task && !$record) {
            self::pauseBetScheme($scheme, '投注任务未生成：' . mb_substr($resultMessage, 0, 180, 'UTF-8'));
        }
        return ['status' => $task ? 'queued' : ($record ? 'simulated' : 'failed'), 'attempt_id' => (int)$attempt->id];
    }

    private static function ensureRealBetLogin(NumberMonitorScheme $scheme, UserSysPlans $plan, NumberMonitorBetAttempt $attempt): ?array
    {
        $site = TzSystemsUsers::findOne([
            'uid' => (int)$scheme->uid,
            'tz_system_id' => (int)$plan->tz_sites,
            'status' => 1,
        ]);
        if (!$site) {
            return self::failRealBetLogin($scheme, $attempt, '找不到已启用的盘口账号');
        }

        if ((int)$site->is_local_bet !== BetsBackend::BET_TYPE_SERVER_API) {
            return null;
        }

        $balance = Lucky5Service::getBalance((int)$scheme->uid, (int)$site->tz_system_id, 4);
        if (is_numeric($balance)) {
            return null;
        }
        if ((int)$site->is_auto_login !== 1) {
            return self::failRealBetLogin($scheme, $attempt, '云端盘口账号未开启自动登录');
        }

        $loginResult = BaseService::login((int)$site->id);
        if ((int)($loginResult['status'] ?? 0) !== 200) {
            $reason = (string)($loginResult['msg'] ?? $loginResult['err_msg'] ?? '自动登录盘口失败');
            return self::failRealBetLogin($scheme, $attempt, $reason);
        }

        return null;
    }

    private static function failRealBetLogin(NumberMonitorScheme $scheme, NumberMonitorBetAttempt $attempt, string $reason): array
    {
        $message = '盘口未登录，真实注单未发送：' . mb_substr($reason, 0, 170, 'UTF-8');
        $attempt->status = NumberMonitorBetAttempt::STATUS_FAILED;
        $attempt->message = $message;
        $attempt->updated_at = time();
        $attempt->save(false);
        self::pauseBetScheme($scheme, $message);

        return ['status' => 'login_failed', 'attempt_id' => (int)$attempt->id, 'message' => $message];
    }

    public static function pauseBetPlan(int $schemeId, string $qihao, string $reason): void
    {
        $scheme = NumberMonitorScheme::findOne(['id' => $schemeId, 'bet_mode' => 1]);
        if (!$scheme || ((string)$scheme->bet_target_qihao !== '' && (string)$scheme->bet_target_qihao !== $qihao)) {
            return;
        }
        self::pauseBetScheme($scheme, $reason);
    }

    private static function reserveBetPeriodAmount(int $uid, int $lotteryType, string $qihao, float $amount, NumberMonitorScheme $scheme, array $codes, int $step): bool
    {
        $transaction = Yii::$app->db->beginTransaction();
        try {
            $setting = NumberMonitorUserSetting::findBySql(
                'SELECT * FROM ' . NumberMonitorUserSetting::tableName() . ' WHERE uid = :uid FOR UPDATE',
                [':uid' => $uid]
            )->one();
            if (!$setting) {
                $setting = new NumberMonitorUserSetting();
                $setting->setAttributes(['uid' => $uid, 'real_period_cap' => NumberMonitorBetConfig::DEFAULT_REAL_PERIOD_CAP,
                    'updated_at' => time()], false);
                $setting->save(false);
                $setting = NumberMonitorUserSetting::findBySql(
                    'SELECT * FROM ' . NumberMonitorUserSetting::tableName() . ' WHERE uid = :uid FOR UPDATE',
                    [':uid' => $uid]
                )->one();
            }
            $used = (float)NumberMonitorBetAttempt::find()->where([
                'uid' => $uid, 'lottery_type' => $lotteryType, 'qihao' => $qihao,
                'is_test' => 0, 'status' => [NumberMonitorBetAttempt::STATUS_WAITING, NumberMonitorBetAttempt::STATUS_QUEUED],
            ])->sum('planned_amount');
            if ($used + $amount > (int)$setting->real_period_cap) {
                $attempt = new NumberMonitorBetAttempt();
                $attempt->setAttributes([
                    'uid' => $uid, 'lottery_type' => $lotteryType, 'scheme_id' => (int)$scheme->id,
                    'qihao' => $qihao, 'step' => $step, 'is_test' => 0,
                    'status' => NumberMonitorBetAttempt::STATUS_SKIPPED_CAP,
                    'planned_amount' => $amount, 'code_count' => count($codes),
                    'message' => '超过账号每期真实投注上限 ' . (int)$setting->real_period_cap . ' 元，本期已跳过',
                    'created_at' => time(), 'updated_at' => time(),
                ], false);
                $attempt->save(false);
                $scheme->bet_pause_reason = $attempt->message;
                $scheme->bet_updated_at = time();
                $scheme->save(false);
                $transaction->commit();
                return false;
            }
            $transaction->commit();
            return true;
        } catch (\Throwable $exception) {
            $transaction->rollBack();
            throw $exception;
        }
    }

    private static function pauseBetScheme(NumberMonitorScheme $scheme, string $reason): void
    {
        $scheme->bet_state = NumberMonitorScheme::BET_STATE_PAUSED;
        $scheme->bet_pause_reason = $reason;
        $scheme->bet_updated_at = time();
        $scheme->save(false);
    }

    private static function checkStopLimits(
        NumberMonitorScheme $scheme,
        NumberMonitorBetGroup $group,
        UserSysPlans $plan,
        array $settings,
        array &$profitCache
    ): bool {
        $singleStopProfit = (float)($settings['stop_profit'] ?? 0);
        $singleStopLoss = (float)($settings['stop_loss'] ?? 0);
        if ($singleStopProfit > 0 || $singleStopLoss > 0) {
            $planId = (int)$plan->id;
            if (!array_key_exists($planId, $profitCache['scheme'])) {
                $profitCache['scheme'][$planId] = (float)\backend\service\SscDataService::getPlanProfits($plan);
            }
            $schemeProfit = $profitCache['scheme'][$planId];
            if (($singleStopProfit > 0 && $schemeProfit >= $singleStopProfit)
                || ($singleStopLoss > 0 && $schemeProfit <= 0 - $singleStopLoss)) {
                $reason = $singleStopProfit > 0 && $schemeProfit >= $singleStopProfit
                    ? '单套号码达到止盈金额，投注已暂停，监控继续'
                    : '单套号码达到止损金额，投注已暂停，监控继续';
                self::pauseBetScheme($scheme, $reason);
                return true;
            }
        }

        $groupStopProfit = (float)($group->stop_profit ?? 0);
        $groupStopLoss = (float)($group->stop_loss ?? 0);
        if ($groupStopProfit <= 0 && $groupStopLoss <= 0) {
            return false;
        }
        $groupId = (int)$group->id;
        if (!array_key_exists($groupId, $profitCache['group'])) {
            $schemeIds = NumberMonitorScheme::find()->select('id')->where(['bet_group_id' => $groupId])->column();
            $planIds = $schemeIds ? NumberMonitorScheme::find()->select('bet_plan_id')->where(['id' => $schemeIds])
                ->andWhere(['>', 'bet_plan_id', 0])->column() : [];
            $profitCache['group'][$groupId] = $planIds ? (float)\backend\models\BettingRecords::find()->where([
                'plan_id' => $planIds,
                'uid' => (int)$group->uid,
                'lottery_type' => (int)$group->lottery_type,
                'is_profits_record' => 1,
            ])->andWhere([
                'OR',
                ['is_simulate' => 0],
                ['AND', ['is_simulate' => 1], ['sn' => \backend\service\BetService::$test_true_sn]],
            ])->sum('profits') : 0.0;
        }
        $groupProfit = $profitCache['group'][$groupId];
        if (($groupStopProfit > 0 && $groupProfit >= $groupStopProfit)
            || ($groupStopLoss > 0 && $groupProfit <= 0 - $groupStopLoss)) {
            $reason = $groupStopProfit > 0 && $groupProfit >= $groupStopProfit
                ? '文件整体达到止盈金额，投注已暂停，监控继续'
                : '文件整体达到止损金额，投注已暂停，监控继续';
            $group->status = NumberMonitorBetGroup::STATUS_PAUSED;
            $group->pause_reason = $reason;
            $group->updated_at = time();
            $group->save(false);
            $schemeIds = NumberMonitorScheme::find()->select('id')->where(['bet_group_id' => $groupId])->column();
            if ($schemeIds) {
                NumberMonitorScheme::updateAll([
                    'bet_state' => NumberMonitorScheme::BET_STATE_PAUSED,
                    'bet_pause_reason' => $reason,
                    'bet_updated_at' => time(),
                ], ['id' => $schemeIds]);
            }
            return true;
        }
        return false;
    }

    public static function hasActiveMonitoringFiles(int $lotteryType): bool
    {
        return self::supportedLotteryType($lotteryType) && self::hasActiveFile($lotteryType);
    }

    public static function latestDrawIdForLottery(int $lotteryType): int
    {
        return self::supportedLotteryType($lotteryType) ? self::latestDrawId($lotteryType) : 0;
    }

    public static function processedDrawIdForLottery(int $lotteryType): int
    {
        $cursor = NumberMonitorCursor::find()->select('last_draw_id')
            ->where(['lottery_type' => $lotteryType])->scalar();
        return $cursor === false ? 0 : (int)$cursor;
    }

    public static function hasPendingDraws(int $lotteryType): bool
    {
        $cursor = NumberMonitorCursor::find()->where(['lottery_type' => $lotteryType])->one();
        if (!$cursor) {
            return false;
        }
        return SscKjData::find()->where(['lottery_type' => $lotteryType])
            ->andWhere(['>', 'id', $cursor->last_draw_id])->exists();
    }

    private static function processDraw(int $lotteryType, SscKjData $draw): void
    {
        $drawCode = preg_replace('/\D/', '', (string)$draw->code_4n_str);
        if (!preg_match('/^[0-9]{4}$/', $drawCode)) {
            return;
        }

        $candidatePatterns = self::candidatePatterns($drawCode);
        $hitSchemeIds = (new Query())->select('p.scheme_id')
            ->distinct()
            ->from(NumberMonitorPattern::tableName() . ' p')
            ->innerJoin(NumberMonitorScheme::tableName() . ' s', 's.id = p.scheme_id')
            ->innerJoin(NumberMonitorFile::tableName() . ' f', 'f.id = s.file_id')
            ->where(['f.lottery_type' => $lotteryType, 'f.status' => 1, 'p.pattern' => $candidatePatterns])
            ->andWhere(['<', 's.started_draw_id', $draw->id])
            ->column();
        $hitLookup = array_fill_keys(array_map('intval', $hitSchemeIds), true);

        $schemes = NumberMonitorScheme::find()->alias('s')
            ->innerJoin(NumberMonitorFile::tableName() . ' f', 'f.id = s.file_id')
            ->select('s.*')
            ->where(['f.lottery_type' => $lotteryType, 'f.status' => 1])
            ->andWhere(['<', 's.started_draw_id', $draw->id])
            ->asArray()->all();
        $updates = [];
        foreach ($schemes as $scheme) {
            $id = (int)$scheme['id'];
            list($status, $streak) = NumberSchemeParser::advance(
                (int)$scheme['current_status'],
                (int)$scheme['streak_count'],
                isset($hitLookup[$id])
            );
            $updates[] = [$id, $status, $streak, (int)$draw->id, (string)$draw->qihao, time()];
        }

        foreach (array_chunk($updates, self::UPDATE_BATCH_SIZE) as $chunk) {
            $ids = array_column($chunk, 0);
            $statusCase = self::caseExpression($chunk, 0, 1);
            $streakCase = self::caseExpression($chunk, 0, 2);
            $drawIdCase = self::caseExpression($chunk, 0, 3);
            $qihaoCase = self::caseExpression($chunk, 0, 4, true);
            $updatedCase = self::caseExpression($chunk, 0, 5);
            NumberMonitorScheme::updateAll([
                'current_status' => new Expression($statusCase),
                'streak_count' => new Expression($streakCase),
                'last_draw_id' => new Expression($drawIdCase),
                'last_qihao' => new Expression($qihaoCase),
                'updated_at' => new Expression($updatedCase),
            ], ['id' => $ids]);
        }

        if ($lotteryType === CommonLotteryService::LOTTERY_TYPE_LUCKY5
            && NumberMonitorScheme::find()->alias('s')
                ->innerJoin(NumberMonitorFile::tableName() . ' f', 'f.id = s.file_id')
                ->innerJoin(NumberMonitorBetGroup::tableName() . ' g', 'g.id = s.bet_group_id')
                ->where(['f.lottery_type' => $lotteryType, 'f.status' => 1, 'g.status' => NumberMonitorBetGroup::STATUS_ACTIVE])
                ->andWhere(['s.bet_mode' => 1])->exists()) {
            Yii::$app->db->createCommand(
                'INSERT IGNORE INTO {{%number_monitor_bet_draw_events}} '
                . '(lottery_type, draw_id, qihao, status, attempts, created_at, updated_at) '
                . 'VALUES (:lotteryType, :drawId, :qihao, :status, 0, :now, :now)',
                [
                    ':lotteryType' => $lotteryType,
                    ':drawId' => (int)$draw->id,
                    ':qihao' => (string)$draw->qihao,
                    ':status' => NumberMonitorBetDrawEvent::STATUS_PENDING,
                    ':now' => time(),
                ]
            )->execute();
        }
    }

    private static function caseExpression(array $updates, int $keyIndex, int $valueIndex, bool $quoteString = false): string
    {
        $parts = ['CASE id'];
        foreach ($updates as $update) {
            $id = (int)$update[$keyIndex];
            $value = $quoteString ? Yii::$app->db->quoteValue((string)$update[$valueIndex]) : (string)(int)$update[$valueIndex];
            $parts[] = 'WHEN ' . $id . ' THEN ' . $value;
        }
        $parts[] = 'END';
        return implode(' ', $parts);
    }

    private static function candidatePatterns(string $draw): array
    {
        $patterns = [];
        for ($mask = 1; $mask < 16; $mask++) {
            if (substr_count(decbin($mask), '1') < 2) {
                continue;
            }
            $pattern = '';
            for ($position = 0; $position < 4; $position++) {
                $pattern .= ($mask & (1 << $position)) ? $draw[$position] : 'X';
            }
            $patterns[] = $pattern;
        }
        return $patterns;
    }

    private static function latestDrawId(int $lotteryType): int
    {
        return (int)SscKjData::find()->where(['lottery_type' => $lotteryType])->max('id');
    }

    private static function saveUserRealPeriodCap(int $uid, int $cap): void
    {
        Yii::$app->db->createCommand()->upsert(NumberMonitorUserSetting::tableName(), [
            'uid' => $uid,
            'real_period_cap' => $cap,
            'updated_at' => time(),
        ], [
            'real_period_cap' => $cap,
            'updated_at' => time(),
        ])->execute();
    }

    private static function createHiddenBetPlan(int $uid, int $lotteryType, NumberMonitorScheme $scheme, array $sourceScheme, array $settings): int
    {
        if ($lotteryType !== CommonLotteryService::LOTTERY_TYPE_LUCKY5) {
            throw new \InvalidArgumentException('号码监控投注目前仅支持幸运五');
        }
        $allowedSiteIds = array_map('intval', array_keys(TzService::getTzSites($uid)));
        if (!$allowedSiteIds) {
            throw new \InvalidArgumentException('个人信息中没有配置幸运五盘口账号');
        }
        $site = TzSystemsUsers::find()->where(['uid' => $uid, 'status' => 1, 'tz_system_id' => $allowedSiteIds])
            ->orderBy(['id' => SORT_ASC])->one();
        if (!$site) {
            throw new \InvalidArgumentException('个人信息中未找到可用的幸运五盘口账号');
        }
        $identity = AdminModel::findOne($uid);
        if (!$identity) {
            throw new \InvalidArgumentException('号码监控账号不存在');
        }

        $playway = [2 => 1, 3 => 2, 4 => 3][(int)$scheme->fixed_count] ?? 0;
        $tzType = [2 => 27, 3 => 19, 4 => 34][(int)$scheme->fixed_count] ?? 0;
        if (!$playway || !$tzType) {
            throw new \InvalidArgumentException('号码定数无效，无法建立投注计划');
        }

        $filters = $settings['filters'] ?? [];
        $fixedPositions = [];
        foreach (str_split((string)reset($sourceScheme['patterns'])) as $index => $digit) {
            if ($digit !== 'X') {
                $fixedPositions[] = (string)($index + 1);
            }
        }
        $hz = [
            'bet_op_to_wp' => (int)$settings['bet_direct'],
            'bet_op_to_wp_singles' => '1',
            'monitor_bet_config' => 1,
        ];
        foreach (($filters['position_limits'] ?? []) as $position => $digits) {
            $hz['p' . (int)$position] = $digits;
        }
        if (!empty($filters['position_limits'])) {
            $hz['fixed_pos_sel'] = \backend\service\NumService::OBTAIN;
        }
        $hz['change_per'] = 0;
        $hz['turn_key'] = 0;
        if (!empty($filters['include_digits'])) {
            $hz['arise_in'] = $filters['include_digits'];
            $hz['arise_in_sel'] = 2;
        }
        if (!empty($filters['exclude_digits'])) {
            $hz['exclude_codes'] = $filters['exclude_digits'];
        }
        if ($filters['sum_min'] !== null || $filters['sum_max'] !== null) {
            $min = $filters['sum_min'] === null ? 0 : (int)$filters['sum_min'];
            $max = $filters['sum_max'] === null ? 36 : (int)$filters['sum_max'];
            $hz['hz'] = range($min, $max);
        }
        foreach ([
            ['odd_sel', 'odd_pos'],
            ['even_sel', 'even_pos'],
            ['big_sel', 'big_pos'],
            ['small_sel', 'small_pos'],
        ] as $positionFilter) {
            list($modeKey, $positionKey) = $positionFilter;
            if ($filters[$modeKey] === null) {
                continue;
            }
            $selectedPositions = array_map('trim', explode(',', (string)$filters[$positionKey]));
            $applicablePositions = array_values(array_intersect($selectedPositions, $fixedPositions));
            if ($applicablePositions) {
                $hz[$modeKey] = (int)$filters[$modeKey];
                $hz[$positionKey] = implode(',', $applicablePositions);
            }
        }
        foreach (['type_2', 'type_3', 'type_4', 'type_22', 'type_2b', 'type_22b', 'type_3b', 'type_4b', 'type_3n_2b', 'type_4s'] as $typeKey) {
            if ($filters[$typeKey] !== null) {
                $hz[$typeKey] = (int)$filters[$typeKey];
            }
        }
        if ((int)$filters['recent_draws'] > 0) {
            $fixedPositionNumbers = array_map('intval', $fixedPositions);
            $hz['filters'] = [
                'is_filter' => 1,
                'filter_xQ_before' => '1~' . (int)$filters['recent_draws'],
                'filter_pos1' => $fixedPositionNumbers,
                'filter_pos2' => [],
                'playway' => $playway,
                'lottery_type' => $lotteryType,
            ];
        }

        $plan = new UserSysPlans();
        $plan->setAttributes([
            'is_parent' => 0,
            'uid' => $uid,
            'account' => (string)$identity->username,
            'playway' => $playway,
            'status' => 0,
            'single' => (float)$settings['ladder'][0],
            'singles' => implode('-', $settings['ladder']),
            'tz_type' => $tzType,
            'bet_direct' => (int)$settings['bet_direct'],
            'buy_type' => 1,
            'tz_sites' => (string)$site->tz_system_id,
            'hz_Arr' => json_encode($hz, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'nums' => 0,
            'is_test' => (int)$settings['is_test'],
            'is_batch_simulate' => 0,
            'is_profits_record' => 1,
            'is_area_profits' => 0,
            'lottery_type' => $lotteryType,
            'take_profits' => 0,
            'stop_loss' => 0,
            'current_profits' => 0,
            'real_bet_start_time' => (int)$settings['is_test'] === 0 ? $settings['real_bet_start_time'] : null,
            'real_bet_end_time' => (int)$settings['is_test'] === 0 ? $settings['real_bet_end_time'] : null,
            'plan_type' => 0,
            'tz_sort' => (int)$site->tz_sort,
            'is_number_monitor' => 1,
            'number_monitor_scheme_id' => (int)$scheme->id,
            'created_at' => time(),
            'updated_at' => time(),
            'update_time' => date('Y-m-d H:i:s'),
        ], false);
        if (!$plan->save(false)) {
            throw new \RuntimeException('无法创建号码监控隐藏投注计划');
        }
        return (int)$plan->id;
    }

    private static function saveImportedBetCodes(int $planId, int $uid, array $patterns): void
    {
        $codes = array_map(static function ($pattern) {
            return implode(',', str_split(strtoupper((string)$pattern)));
        }, $patterns);
        $model = new ImportPlanCodes();
        $model->setAttributes([
            'uid' => $uid,
            'plan_id' => $planId,
            'plan_id_sort_key' => '0',
            'codes' => implode('@', $codes),
            'status' => 1,
            'created_at' => time(),
            'updated_at' => time(),
            'update_time' => date('Y-m-d H:i:s'),
        ]);
        if (!$model->save()) {
            throw new \RuntimeException('无法保存号码监控投注号码');
        }
    }

    private static function hasActiveFile(int $lotteryType): bool
    {
        return NumberMonitorFile::find()->where(['lottery_type' => $lotteryType, 'status' => 1])->exists();
    }

    private static function lockOrCreateCursor(int $lotteryType, int $initialDrawId): NumberMonitorCursor
    {
        Yii::$app->db->createCommand(
            'INSERT INTO {{%number_monitor_cursors}} (lottery_type, last_draw_id, updated_at) '
            . 'VALUES (:lotteryType, :drawId, :updatedAt) ON DUPLICATE KEY UPDATE id = id',
            [':lotteryType' => $lotteryType, ':drawId' => $initialDrawId, ':updatedAt' => time()]
        )->execute();
        // The upsert holds the cursor row lock until the caller commits.
        $cursor = NumberMonitorCursor::find()->where(['lottery_type' => $lotteryType])->one();
        if (!$cursor) {
            throw new \RuntimeException('无法锁定号码监控开奖游标');
        }
        return $cursor;
    }
}
