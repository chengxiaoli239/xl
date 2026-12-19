<?php

namespace backend\service;

use backend\models\NumberMonitorCursor;
use backend\models\NumberMonitorBetAttempt;
use backend\models\NumberMonitorBetDrawEvent;
use backend\models\NumberMonitorBetGroup;
use backend\models\NumberMonitorAccountMetric;
use backend\models\BetErrorPlansTask;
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
    const DEFAULT_SCHEMES_PER_USER = 200;
    const MAX_SCHEMES_PER_USER = 800;
    const PLACE_BET_LOCK_SECONDS = 120;
    const PLACE_BET_QUEUE_LOCK_SECONDS = 125;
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

    public static function canAddAccountSchemes(int $currentCount, int $incomingCount, int $accountLimit = self::DEFAULT_SCHEMES_PER_USER): bool
    {
        return $currentCount >= 0 && $incomingCount > 0
            && $accountLimit >= 1 && $accountLimit <= self::MAX_SCHEMES_PER_USER
            && $currentCount + $incomingCount <= $accountLimit;
    }

    public static function normalizeAccountSchemeLimit(int $limit): int
    {
        if ($limit < 1 || $limit > self::MAX_SCHEMES_PER_USER) {
            throw new \InvalidArgumentException(sprintf('号码监控方案上限必须在 1 到 %d 套之间', self::MAX_SCHEMES_PER_USER));
        }
        return $limit;
    }

    public static function schemeLimitForUser(int $uid): int
    {
        if ($uid <= 0) {
            return self::DEFAULT_SCHEMES_PER_USER;
        }
        $setting = NumberMonitorUserSetting::findOne(['uid' => $uid]);
        $limit = $setting ? (int)$setting->max_scheme_count : self::DEFAULT_SCHEMES_PER_USER;
        return $limit >= 1 && $limit <= self::MAX_SCHEMES_PER_USER
            ? $limit : self::DEFAULT_SCHEMES_PER_USER;
    }

    public static function setAccountSchemeLimit(int $uid, int $limit): int
    {
        if ($uid <= 0 || !AdminModel::find()->where(['id' => $uid])->exists()) {
            throw new \InvalidArgumentException('账号不存在');
        }
        $limit = self::normalizeAccountSchemeLimit($limit);
        $lockName = self::acquireAccountSchemeImportLock($uid);
        try {
            $now = time();
            if (Yii::$app->db->driverName === 'mysql') {
                Yii::$app->db->createCommand()->upsert(NumberMonitorUserSetting::tableName(), [
                    'uid' => $uid,
                    'real_period_cap' => NumberMonitorBetConfig::DEFAULT_REAL_PERIOD_CAP,
                    'max_scheme_count' => $limit,
                    'updated_at' => $now,
                ], [
                    'max_scheme_count' => $limit,
                    'updated_at' => $now,
                ])->execute();
            } else {
                $setting = NumberMonitorUserSetting::findOne(['uid' => $uid]);
                if (!$setting) {
                    $setting = new NumberMonitorUserSetting();
                    $setting->uid = $uid;
                    $setting->real_period_cap = NumberMonitorBetConfig::DEFAULT_REAL_PERIOD_CAP;
                }
                $setting->max_scheme_count = $limit;
                $setting->updated_at = $now;
                if (!$setting->save(false)) {
                    throw new \RuntimeException('无法保存账号号码监控方案上限');
                }
            }
        } finally {
            self::releaseAccountSchemeImportLock($lockName);
        }
        return $limit;
    }

    public static function schemeCapacityForUsers(array $uids): array
    {
        $uids = array_values(array_unique(array_filter(array_map('intval', $uids), static function ($uid) {
            return $uid > 0;
        })));
        if (!$uids) {
            return [];
        }
        $counts = (new Query())->select([
            'uid' => 'f.uid',
            'scheme_count' => new Expression('COUNT(*)'),
        ])->from(['s' => NumberMonitorScheme::tableName()])
            ->innerJoin(['f' => NumberMonitorFile::tableName()], 'f.id = s.file_id')
            ->where(['f.uid' => $uids])->groupBy(['f.uid'])->all();
        $settings = NumberMonitorUserSetting::find()->select(['uid', 'max_scheme_count'])
            ->where(['uid' => $uids])->indexBy('uid')->asArray()->all();
        $result = [];
        foreach ($uids as $uid) {
            $setting = $settings[$uid] ?? null;
            $limit = $setting ? (int)$setting['max_scheme_count'] : self::DEFAULT_SCHEMES_PER_USER;
            if ($limit < 1 || $limit > self::MAX_SCHEMES_PER_USER) {
                $limit = self::DEFAULT_SCHEMES_PER_USER;
            }
            $result[$uid] = ['scheme_count' => 0, 'scheme_limit' => $limit];
        }
        foreach ($counts as $count) {
            $uid = (int)$count['uid'];
            if (isset($result[$uid])) {
                $result[$uid]['scheme_count'] = (int)$count['scheme_count'];
            }
        }
        return $result;
    }

    public static function accountSchemeImportLockName(int $uid): string
    {
        return 'number-monitor-import-' . max(0, $uid);
    }

    private static function acquireAccountSchemeImportLock(int $uid): string
    {
        if (Yii::$app->db->driverName !== 'mysql') {
            return '';
        }
        $lockName = self::accountSchemeImportLockName($uid);
        $acquired = Yii::$app->db->createCommand('SELECT GET_LOCK(:name, 10)', [':name' => $lockName])->queryScalar();
        if ((int)$acquired !== 1) {
            throw new \RuntimeException('该账号正在导入其他监控方案，请稍后重试');
        }
        return $lockName;
    }

    private static function releaseAccountSchemeImportLock(string $lockName): void
    {
        if ($lockName === '') {
            return;
        }
        try {
            Yii::$app->db->createCommand('SELECT RELEASE_LOCK(:name)', [':name' => $lockName])->queryScalar();
        } catch (\Throwable $exception) {
            Yii::warning('释放号码监控导入锁失败：' . $exception->getMessage(), 'number-monitor-import');
        }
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
            throw new \InvalidArgumentException('单个文件不能超过 ' . number_format(NumberSchemeParser::MAX_PATTERNS_PER_FILE) . ' 组号码');
        }

        $importLock = self::acquireAccountSchemeImportLock($uid);
        $transaction = null;
        try {
            $transaction = Yii::$app->db->beginTransaction();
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

            $schemeCount = (int)(new Query())->from(NumberMonitorScheme::tableName() . ' s')
                ->innerJoin(NumberMonitorFile::tableName() . ' f', 'f.id = s.file_id')
                ->where(['f.uid' => $uid])->count();
            $schemeLimit = self::schemeLimitForUser($uid);
            if (!self::canAddAccountSchemes($schemeCount, count($schemes), $schemeLimit)) {
                throw new \InvalidArgumentException(sprintf(
                    '该账号的号码监控上限为 %d 套，当前已有 %d 套，本次需要 %d 套',
                    $schemeLimit,
                    $schemeCount,
                    count($schemes)
                ));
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
            // Legacy columns have no capacity flag. Only the batch that started a column
            // may extend it past 15. Older partial columns still fill left to right to 15.
            $batchColumns = NumberMonitorScheme::find()->select('file_id')->where([
                'uid' => $uid, 'lottery_type' => $lotteryType, 'batch_token' => $batchToken, 'line_no' => 1,
            ]);
            foreach ($schemes as $index => $scheme) {
                if ($fillExisting) {
                    $file = NumberMonitorFile::find()
                        ->where(['uid' => $uid, 'lottery_type' => $lotteryType])
                        ->andWhere(['<', 'scheme_count', NumberSchemeParser::MAX_SCHEMES_PER_FILE])
                        ->andWhere(['or', ['<>', 'scheme_count', 15], ['in', 'id', $batchColumns]])
                        ->orderBy(['id' => SORT_ASC])->one();
                }
                if (!$file) {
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
            if ($transaction && $transaction->isActive) {
                $transaction->rollBack();
            }
            throw $exception;
        } finally {
            self::releaseAccountSchemeImportLock($importLock);
        }
    }

    public static function betSettingsForScheme(int $uid, int $schemeId): array
    {
        $scheme = NumberMonitorScheme::find()->where(['id' => $schemeId, 'uid' => $uid])->one();
        if (!$scheme || (int)$scheme->bet_mode !== 1) {
            throw new \InvalidArgumentException('该方案没有可修改的遗漏投注设置');
        }
        $settings = json_decode((string)$scheme->bet_config, true);
        if (!is_array($settings)) {
            throw new \RuntimeException('方案设置数据无效，请联系管理员');
        }
        $group = NumberMonitorBetGroup::findOne(['id' => (int)$scheme->bet_group_id, 'uid' => $uid]);
        $settings['group_stop_profit'] = $group ? $group->stop_profit : null;
        $settings['group_stop_loss'] = $group ? $group->stop_loss : null;
        $settings['real_period_cap'] = self::realPeriodCap($uid);
        $attempts = NumberMonitorBetAttempt::find()->select([
            'qihao', 'step', 'is_test', 'status', 'planned_amount', 'code_count', 'message', 'created_at', 'updated_at',
        ])->where(['scheme_id' => (int)$scheme->id])->orderBy(['created_at' => SORT_DESC, 'id' => SORT_DESC])
            ->limit(12)->asArray()->all();
        return [
            'id' => (int)$scheme->id,
            'file_id' => (int)$scheme->file_id,
            'title' => (string)$scheme->title,
            'pattern_count' => (int)$scheme->pattern_count,
            'fixed_count' => (int)$scheme->fixed_count,
            'bet_state' => (int)$scheme->bet_state,
            'bet_step' => (int)$scheme->bet_step,
            'bet_plan_id' => (int)$scheme->bet_plan_id,
            'bet_target_qihao' => (string)$scheme->bet_target_qihao,
            'streak_count' => (int)$scheme->streak_count,
            'recent_attempts' => $attempts,
            'settings' => $settings,
        ];
    }

    public static function updateBetSettings(int $uid, int $schemeId, array $input, bool $confirmRealMode = false): array
    {
        $transaction = Yii::$app->db->beginTransaction();
        try {
            $scheme = NumberMonitorScheme::findBySql(
                'SELECT * FROM ' . NumberMonitorScheme::tableName() . ' WHERE id = :id AND uid = :uid FOR UPDATE',
                [':id' => $schemeId, ':uid' => $uid]
            )->one();
            if (!$scheme || (int)$scheme->bet_mode !== 1) {
                throw new \InvalidArgumentException('该方案没有可修改的遗漏投注设置');
            }
            if ((int)$scheme->bet_state === NumberMonitorScheme::BET_STATE_ACTIVE) {
                throw new \InvalidArgumentException('该方案正在执行投注梯度，请等本轮投注完成后再修改，避免中途改变金额或筛选条件');
            }
            $file = NumberMonitorFile::findOne(['id' => (int)$scheme->file_id, 'uid' => $uid]);
            $group = NumberMonitorBetGroup::findBySql(
                'SELECT * FROM ' . NumberMonitorBetGroup::tableName() . ' WHERE id = :id AND uid = :uid FOR UPDATE',
                [':id' => (int)$scheme->bet_group_id, ':uid' => $uid]
            )->one();
            $plan = UserSysPlans::findBySql(
                'SELECT * FROM ' . UserSysPlans::tableName() . ' WHERE id = :id AND uid = :uid AND is_number_monitor = 1 FOR UPDATE',
                [':id' => (int)$scheme->bet_plan_id, ':uid' => $uid]
            )->one();
            if (!$file || !$group || !$plan) {
                throw new \RuntimeException('方案关联数据不完整，无法保存设置');
            }
            if ((int)$group->status !== NumberMonitorBetGroup::STATUS_ACTIVE) {
                throw new \InvalidArgumentException('该方案所在分组已暂停，不能修改投注设置');
            }

            $existingSettings = json_decode((string)$scheme->bet_config, true);
            $existingSettings = is_array($existingSettings) ? $existingSettings : [];
            $settings = NumberMonitorBetConfig::normalize($input, [['fixed_count' => (int)$scheme->fixed_count]]);
            if ($settings['mode'] !== NumberMonitorBetConfig::MODE_BET) {
                throw new \InvalidArgumentException('已导入的投注方案不能切换为仅监控；如需停止投注，请暂停或清除该方案');
            }
            if ((int)($existingSettings['is_test'] ?? 1) === 1 && (int)$settings['is_test'] === 0 && !$confirmRealMode) {
                throw new \InvalidArgumentException('切换为真实投注前，请确认真实投注提示');
            }
            if ((int)$scheme->bet_step > count($settings['ladder'])) {
                throw new \InvalidArgumentException('新梯度期数不能少于当前已进行的梯度进度');
            }
            if ((string)$scheme->bet_target_qihao !== '') {
                $pendingAttempt = NumberMonitorBetAttempt::find()->where([
                    'scheme_id' => $schemeId,
                    'qihao' => (string)$scheme->bet_target_qihao,
                    'status' => [NumberMonitorBetAttempt::STATUS_WAITING, NumberMonitorBetAttempt::STATUS_QUEUED],
                ])->exists();
                if ($pendingAttempt) {
                    throw new \InvalidArgumentException('该方案当前期已有待执行投注，请本期处理完成后再修改');
                }
            }

            $pattern = (string)NumberMonitorPattern::find()->select('pattern')
                ->where(['scheme_id' => $schemeId])->orderBy(['id' => SORT_ASC])->scalar();
            if ($pattern === '') {
                throw new \RuntimeException('方案号码已缺失，无法更新筛选设置');
            }
            $playway = [2 => 1, 3 => 2, 4 => 3][(int)$scheme->fixed_count] ?? 0;
            if (!$playway) {
                throw new \InvalidArgumentException('方案定数无效');
            }
            $hz = self::buildHiddenBetPlanHz($settings, $pattern, $playway, (int)$scheme->lottery_type);

            $plan->single = (float)$settings['ladder'][0];
            $plan->singles = implode('-', $settings['ladder']);
            $plan->bet_direct = (int)$settings['bet_direct'];
            $plan->is_test = (int)$settings['is_test'];
            $plan->real_bet_start_time = (int)$settings['is_test'] === 0 ? $settings['real_bet_start_time'] : null;
            $plan->real_bet_end_time = (int)$settings['is_test'] === 0 ? $settings['real_bet_end_time'] : null;
            $plan->hz_Arr = json_encode($hz, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $plan->updated_at = time();
            $plan->update_time = date('Y-m-d H:i:s');
            if (!$plan->save(false)) {
                throw new \RuntimeException('隐藏投注计划设置保存失败');
            }

            $settingsJson = json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $scheme->bet_config = $settingsJson;
            $scheme->bet_updated_at = time();
            $scheme->updated_at = time();
            if (!$scheme->save(false)) {
                throw new \RuntimeException('监控方案设置保存失败');
            }
            $group->stop_profit = $settings['group_stop_profit'];
            $group->stop_loss = $settings['group_stop_loss'];
            $group->updated_at = time();
            if (!$group->save(false)) {
                throw new \RuntimeException('投注分组止盈止损保存失败');
            }
            self::saveUserRealPeriodCap($uid, (int)$settings['real_period_cap']);
            $savedSettings = self::betSettingsForScheme($uid, $schemeId);
            $transaction->commit();
            return $savedSettings;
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
                $reset = ['started_draw_id' => $latestDrawId, 'last_draw_id' => $latestDrawId,
                    'last_qihao' => null, 'current_status' => NumberMonitorScheme::STATUS_NONE,
                    'streak_count' => 0, 'updated_at' => time()];
                if (self::supportsPreviousStreak()) {
                    $reset['previous_streak_count'] = 0;
                }
                NumberMonitorScheme::updateAll($reset, ['file_id' => $file->id]);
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

    private static function supportsPreviousStreak(): bool
    {
        return isset(NumberMonitorScheme::getTableSchema()->columns['previous_streak_count']);
    }

    public static function dashboardData(int $uid, int $lotteryType): array
    {
        $files = NumberMonitorFile::find()->select(['id', 'name', 'status', 'scheme_count', 'lottery_type'])
            ->where(['uid' => $uid, 'lottery_type' => $lotteryType])
            ->orderBy(['id' => SORT_ASC])->asArray()->all();
        $fileIds = array_column($files, 'id');
        $supportsPreviousStreak = self::supportsPreviousStreak();
        $columns = ['id', 'file_id', 'bet_mode', 'bet_config', 'bet_state', 'bet_step', 'bet_pause_reason', 'bet_plan_id', 'bet_target_qihao', 'line_no', 'title', 'fixed_count', 'pattern_count', 'sample',
            'last_qihao', 'current_status', 'streak_count', 'updated_at'];
        if ($supportsPreviousStreak) {
            $columns[] = 'previous_streak_count';
        }
        $schemes = $fileIds ? NumberMonitorScheme::find()->select($columns)
            ->where(['file_id' => $fileIds])
            ->orderBy(['file_id' => SORT_ASC, 'line_no' => SORT_ASC])->asArray()->all() : [];
        $betPlanIds = array_values(array_filter(array_unique(array_map(static function ($scheme) {
            return (int)($scheme['bet_plan_id'] ?? 0);
        }, $schemes))));
        $betPlans = $betPlanIds ? UserSysPlans::find()->select(['id', 'is_test'])->where(['id' => $betPlanIds])
            ->indexBy('id')->asArray()->all() : [];
        $schemesByFile = [];
        foreach ($schemes as $scheme) {
            $plan = $betPlans[(int)($scheme['bet_plan_id'] ?? 0)] ?? null;
            $scheme['bet_is_test'] = $plan ? (int)$plan['is_test'] : 1;
            $settings = json_decode((string)($scheme['bet_config'] ?? ''), true);
            $ladder = is_array($settings) ? ($settings['ladder'] ?? []) : [];
            $scheme['bet_sound_misses'] = (int)($settings['sound_misses']
                ?? $settings['trigger_misses']
                ?? 3);
            $targetStep = max(0, (int)$scheme['bet_step'] - 1);
            $hasCurrentStep = (int)$scheme['bet_mode'] === 1
                && in_array((int)$scheme['bet_state'], [NumberMonitorScheme::BET_STATE_ACTIVE, NumberMonitorScheme::BET_STATE_PAUSED], true)
                && (int)$scheme['bet_step'] > 0
                && (string)$scheme['bet_target_qihao'] !== '';
            $scheme['bet_current_amount'] = $hasCurrentStep
                ? (string)($ladder[$targetStep] ?? '') : '';
            unset($scheme['bet_config']);
            $schemesByFile[$scheme['file_id']][] = $scheme;
        }
        foreach ($files as &$file) {
            $file['schemes'] = $schemesByFile[$file['id']] ?? [];
        }
        unset($file);

        $draws = SscKjData::find()->select(['id', 'index_id', 'qihao', 'kj_code', 'code_4n_str', 'date', 'created_at'])
            ->where(['lottery_type' => $lotteryType])->orderBy(['id' => SORT_DESC])->limit(30)->asArray()->all();
        $cursor = NumberMonitorCursor::find()->where(['lottery_type' => $lotteryType])->asArray()->one();
        $accountSchemeCount = $uid > 0
            ? (int)(new Query())->from(['s' => NumberMonitorScheme::tableName()])
                ->innerJoin(['f' => NumberMonitorFile::tableName()], 'f.id = s.file_id')
                ->where(['f.uid' => $uid])->count()
            : 0;
        $performance = $uid > 0
            ? NumberMonitorAccountMetric::find()->where(['uid' => $uid, 'lottery_type' => $lotteryType])->asArray()->one()
            : null;
        return [
            'files' => $files,
            'supports_previous_streak' => $supportsPreviousStreak,
            'draws' => $draws,
            'processed_draw_id' => (int)($cursor['last_draw_id'] ?? 0),
            'latest_draw_id' => (int)($draws[0]['id'] ?? 0),
            'updated_at' => (int)($cursor['updated_at'] ?? 0),
            'server_now' => time(),
            'account_scheme_count' => $accountSchemeCount,
            'account_scheme_limit' => self::schemeLimitForUser($uid),
            'account_performance' => $performance ?: null,
        ];
    }

    public static function heartbeatData(int $lotteryType): array
    {
        $draw = SscKjData::find()->select(['id'])
            ->where(['lottery_type' => $lotteryType])
            ->orderBy(['id' => SORT_DESC])->asArray()->one();
        $cursor = NumberMonitorCursor::find()->select(['last_draw_id'])
            ->where(['lottery_type' => $lotteryType])->asArray()->one();

        return [
            'latest_draw_id' => (int)($draw['id'] ?? 0),
            'processed_draw_id' => (int)($cursor['last_draw_id'] ?? 0),
            'server_now' => time(),
        ];
    }

    public static function monitorOwners(int $lotteryType): array
    {
        $accountSchemeCounts = (new Query())->select([
            'uid' => 'sf.uid',
            'account_scheme_count' => new Expression('COUNT(*)'),
        ])->from(['s' => NumberMonitorScheme::tableName()])
            ->innerJoin(['sf' => NumberMonitorFile::tableName()], 'sf.id = s.file_id')
            ->groupBy(['sf.uid']);
        return (new Query())->from(['f' => NumberMonitorFile::tableName()])
            ->leftJoin(['a' => AdminModel::tableName()], 'a.id = f.uid')
            ->leftJoin(['sc' => $accountSchemeCounts], 'sc.uid = f.uid')
            ->leftJoin(['us' => NumberMonitorUserSetting::tableName()], 'us.uid = f.uid')
            ->leftJoin(['m' => NumberMonitorAccountMetric::tableName()], 'm.uid = f.uid AND m.lottery_type = f.lottery_type')
            ->select([
                'uid' => 'f.uid',
                'username' => 'a.username',
                'file_count' => new Expression('COUNT(*)'),
                'scheme_count' => new Expression('SUM(f.scheme_count)'),
                'active_file_count' => new Expression('SUM(CASE WHEN f.status = 1 THEN 1 ELSE 0 END)'),
                'account_scheme_count' => new Expression('MAX(COALESCE(sc.account_scheme_count, 0))'),
                'account_scheme_limit' => new Expression('MAX(COALESCE(us.max_scheme_count, ' . self::DEFAULT_SCHEMES_PER_USER . '))'),
                'monitor_qihao' => new Expression('MAX(m.monitor_qihao)'),
                'monitor_scheme_count' => new Expression('MAX(m.monitor_scheme_count)'),
                'monitor_hit_count' => new Expression('MAX(m.monitor_hit_count)'),
                'monitor_compute_ms' => new Expression('MAX(m.monitor_compute_ms)'),
                'monitor_total_ms' => new Expression('MAX(m.monitor_total_ms)'),
                'monitor_queue_class' => new Expression('MAX(m.monitor_queue_class)'),
                'monitor_queue_name' => new Expression('MAX(m.monitor_queue_name)'),
                'monitor_processed_at' => new Expression('MAX(m.monitor_processed_at)'),
                'bet_qihao' => new Expression('MAX(m.bet_qihao)'),
                'bet_scheme_count' => new Expression('MAX(m.bet_scheme_count)'),
                'bet_processing_ms' => new Expression('MAX(m.bet_processing_ms)'),
                'bet_total_ms' => new Expression('MAX(m.bet_total_ms)'),
                'bet_queue_class' => new Expression('MAX(m.bet_queue_class)'),
                'bet_queue_name' => new Expression('MAX(m.bet_queue_name)'),
                'bet_processed_at' => new Expression('MAX(m.bet_processed_at)'),
                'server_bet_qihao' => new Expression('MAX(m.server_bet_qihao)'),
                'server_bet_duration_ms' => new Expression('MAX(m.server_bet_duration_ms)'),
                'server_bet_job_class' => new Expression('MAX(m.server_bet_job_class)'),
                'server_bet_queue_name' => new Expression('MAX(m.server_bet_queue_name)'),
                'server_bet_processed_at' => new Expression('MAX(m.server_bet_processed_at)'),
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
                'business_id' => 'nmd-' . (int)$event->id,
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
                    'business_id' => \common\service\jobs\number_monitor\PlaceNumberMonitorBetJob::buildBusinessId(
                        (int)$scheme->id,
                        (string)$scheme->bet_target_qihao
                    ),
                ])) {
                Yii::$app->cache->set($lockKey, 1, self::PLACE_BET_QUEUE_LOCK_SECONDS);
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
                self::settleCompletedBetAttemptsBeforeDraw($event);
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
        $betDrawStartedAt = microtime(true);
        $eventId = (int)$event->id;
        if ((int)$event->lottery_type !== CommonLotteryService::LOTTERY_TYPE_LUCKY5) {
            $event->status = NumberMonitorBetDrawEvent::STATUS_DONE;
            $event->updated_at = time();
            $event->save(false);
            return 0;
        }

        // The scheme streak already reflects the latest processed draw, so only the newest event
        // can safely trigger a new placement after a queue backlog.
        if (self::completeIfSupersededBetDrawEvent($event)) {
            self::settleCompletedBetAttemptsBeforeDraw($event);
            return 0;
        }

        self::recoverExpiredFailedBetSchemes($event);

        $schemes = NumberMonitorScheme::find()->alias('s')
            ->innerJoin(NumberMonitorFile::tableName() . ' f', 'f.id = s.file_id')
            ->innerJoin(NumberMonitorBetGroup::tableName() . ' g', 'g.id = s.bet_group_id')
            ->where(['f.lottery_type' => (int)$event->lottery_type, 'f.status' => 1,
                's.bet_mode' => 1, 's.bet_state' => [NumberMonitorScheme::BET_STATE_WAITING, NumberMonitorScheme::BET_STATE_ACTIVE],
                'g.status' => NumberMonitorBetGroup::STATUS_ACTIVE])
            ->andWhere(['<', 's.last_bet_draw_id', (int)$event->draw_id])
            ->orderBy(['s.uid' => SORT_ASC, 's.id' => SORT_ASC])->all();
        $processed = 0;
        $drawNextQihao = self::nextBetQihaoAfterDraw((int)$event->lottery_type, (string)$event->qihao);
        $profitCache = ['scheme' => [], 'group' => []];
        $accountMetrics = [];
        $currentUid = 0;
        $currentAccountStartedAt = 0.0;
        $currentAccountSchemeCount = 0;
        $finishAccountMetric = static function () use (
            &$accountMetrics,
            &$currentUid,
            &$currentAccountStartedAt,
            &$currentAccountSchemeCount
        ) {
            if ($currentUid <= 0) {
                return;
            }
            $accountMetrics[] = [
                'uid' => $currentUid,
                'scheme_count' => $currentAccountSchemeCount,
                'processing_ms' => max(0, (int)round((microtime(true) - $currentAccountStartedAt) * 1000)),
            ];
        };
        foreach ($schemes as $scheme) {
            $uid = (int)$scheme->uid;
            if ($uid !== $currentUid) {
                $finishAccountMetric();
                $currentUid = $uid;
                $currentAccountStartedAt = microtime(true);
                $currentAccountSchemeCount = 0;
            }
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
                self::advanceBetState(
                    $lockedScheme,
                    $profitCache,
                    $drawNextQihao
                );
                $transaction->commit();
                $processed++;
                $currentAccountSchemeCount++;
            } catch (\Throwable $exception) {
                $transaction->rollBack();
                throw $exception;
            }
        }
        self::settleCompletedBetAttemptsBeforeDraw($event);
        $event->status = NumberMonitorBetDrawEvent::STATUS_DONE;
        $event->updated_at = time();
        $event->save(false);
        $finishAccountMetric();
        $totalBetProcessingMs = max(0, (int)round((microtime(true) - $betDrawStartedAt) * 1000));
        try {
            self::recordBetStateProcessingMetrics(
                (int)$event->lottery_type,
                (string)$event->qihao,
                $accountMetrics,
                $totalBetProcessingMs
            );
        } catch (\Throwable $exception) {
            Yii::warning('保存号码监控投注状态耗时摘要失败：' . $exception->getMessage(), 'number-monitor-performance');
        }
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

    private static function settleCompletedBetAttemptsBeforeDraw(NumberMonitorBetDrawEvent $event): void
    {
        $attemptIds = (new Query())->select(['a.id'])
            ->distinct()
            ->from(['a' => NumberMonitorBetAttempt::tableName()])
            ->innerJoin(['d' => SscKjData::tableName()],
                'd.lottery_type = a.lottery_type AND d.qihao = a.qihao')
            ->where([
                'a.lottery_type' => (int)$event->lottery_type,
                'a.status' => [NumberMonitorBetAttempt::STATUS_SIMULATED, NumberMonitorBetAttempt::STATUS_EXECUTED],
            ])
            ->andWhere(['<', 'd.id', (int)$event->draw_id])
            ->orderBy(['a.id' => SORT_ASC])
            ->column();

        // Keep the candidate read lock-free and update only small primary-key batches.
        // A broad UPDATE with an IN subquery over every historical draw holds range locks
        // on the attempts table and can block new attempt INSERTs for an entire period.
        foreach (array_chunk(array_map('intval', $attemptIds), 200) as $attemptIdBatch) {
            NumberMonitorBetAttempt::updateAll([
                'status' => NumberMonitorBetAttempt::STATUS_SETTLED,
                'updated_at' => time(),
            ], [
                'id' => $attemptIdBatch,
                'status' => [NumberMonitorBetAttempt::STATUS_SIMULATED, NumberMonitorBetAttempt::STATUS_EXECUTED],
            ]);
        }
    }

    public static function syncBetTaskResult(int $taskId, ?int $serverQueueDurationMs = null): void
    {
        $task = \backend\models\BetErrorPlansTask::findOne($taskId);
        if (!$task || (int)$task->lottery_type !== CommonLotteryService::LOTTERY_TYPE_LUCKY5) {
            return;
        }
        $plan = UserSysPlans::findOne([
            'id' => (int)$task->plan_id,
            'uid' => (int)$task->uid,
            'is_number_monitor' => 1,
        ]);
        if (!$plan || (int)$plan->number_monitor_scheme_id <= 0) {
            return;
        }
        $attempt = NumberMonitorBetAttempt::findOne([
            'scheme_id' => (int)$plan->number_monitor_scheme_id,
            'qihao' => (string)$task->qihao,
        ]);
        if ($attempt && (int)$attempt->is_test === 0 && $serverQueueDurationMs !== null) {
            self::recordServerBetQueueMetric($task, $serverQueueDurationMs);
        }
        if (!$attempt || (int)$attempt->is_test !== 0
            || !in_array((int)$attempt->status, [NumberMonitorBetAttempt::STATUS_QUEUED, NumberMonitorBetAttempt::STATUS_EXECUTED], true)) {
            return;
        }

        $tasks = \backend\models\BetErrorPlansTask::find()->select(['status', 'post_desc'])
            ->where([
                'uid' => (int)$task->uid,
                'plan_id' => (int)$task->plan_id,
                'lottery_type' => (int)$task->lottery_type,
                'qihao' => (string)$task->qihao,
            ])->asArray()->all();
        if (!$tasks) {
            return;
        }
        $pending = false;
        $allSucceeded = true;
        $hasUnknownResult = false;
        $failureMessage = '';
        foreach ($tasks as $taskRow) {
            $status = (int)$taskRow['status'];
            if (in_array($status, [\backend\models\BetErrorPlansTask::STATUS_WAIT, 1], true)) {
                $pending = true;
                $allSucceeded = false;
                continue;
            }
            if ($status !== \backend\models\BetErrorPlansTask::STATUS_SUCCESS) {
                $allSucceeded = false;
                $decoded = json_decode((string)$taskRow['post_desc'], true);
                $message = is_array($decoded) ? (string)($decoded['msg'] ?? $decoded['message'] ?? '') : '';
                $definitelyNotSent = self::isBetTaskDefinitelyNotSent($status, $message);
                if (!$definitelyNotSent
                    && (($status === \backend\models\BetErrorPlansTask::STATUS_CAN_NOT_RE_PUSH)
                        || stripos($message, '超时') !== false
                        || stripos($message, 'timeout') !== false
                        || stripos($message, '网络') !== false
                        || stripos($message, 'unknown') !== false)) {
                    $hasUnknownResult = true;
                }
                if ($failureMessage === '' && $message !== '') {
                    $failureMessage = $message;
                }
            }
        }
        if ($pending) {
            $attempt->message = '盘口任务分批处理中（' . count(array_filter($tasks, static function ($row) {
                return (int)$row['status'] === \backend\models\BetErrorPlansTask::STATUS_SUCCESS;
            })) . '/' . count($tasks) . ' 批完成）';
            $attempt->updated_at = time();
            $attempt->save(false);
            return;
        }
        if ($allSucceeded) {
            $attempt->status = NumberMonitorBetAttempt::STATUS_EXECUTED;
            $attempt->message = '盘口确认成功（' . count($tasks) . ' 批）';
        } elseif ($hasUnknownResult) {
            $attempt->status = NumberMonitorBetAttempt::STATUS_UNKNOWN;
            $attempt->message = '盘口执行结果不确定，请核对异常监控后再继续';
        } else {
            $attempt->status = NumberMonitorBetAttempt::STATUS_FAILED;
            $attempt->message = '盘口未成功接单：' . mb_substr($failureMessage ?: '请查看异常监控详情', 0, 190, 'UTF-8');
        }
        $attempt->updated_at = time();
        $attempt->save(false);
    }

    public static function isBetTaskDefinitelyNotSent(int $taskStatus, string $message): bool
    {
        if ($taskStatus === \backend\models\BetErrorPlansTask::STATUS_CAN_NOT_RE_PUSH
            && strpos($message, '未开盘或者已关盘') !== false) {
            return true;
        }

        return in_array($taskStatus, [
            \backend\models\BetErrorPlansTask::STATUS_FAIL,
            \backend\models\BetErrorPlansTask::STATUS_CAN_NOT_RE_PUSH,
        ], true) && (strpos($message, '本任务未发送盘口请求') !== false
            || strpos($message, '未发送盘口请求') !== false);
    }

    /**
     * Resume schemes paused by a task/record write error or an uncertain execution result
     * after its period ends. The old period is never replayed; only future periods continue.
     */
    private static function recoverExpiredFailedBetSchemes(NumberMonitorBetDrawEvent $event): int
    {
        $writeFailurePrefix = '投注任务未生成：号码监控任务与游戏记录未写入：';
        $unknownResultReason = '盘口执行结果不确定，请核对异常监控后再继续';
        $candidates = NumberMonitorScheme::find()->alias('s')
            ->innerJoin(NumberMonitorFile::tableName() . ' f', 'f.id = s.file_id')
            ->innerJoin(NumberMonitorBetGroup::tableName() . ' g', 'g.id = s.bet_group_id')
            ->where([
                'f.lottery_type' => (int)$event->lottery_type,
                'f.status' => 1,
                'g.status' => NumberMonitorBetGroup::STATUS_ACTIVE,
                's.bet_mode' => 1,
                's.bet_state' => NumberMonitorScheme::BET_STATE_PAUSED,
            ])
            ->andWhere(['<', 's.last_bet_draw_id', (int)$event->draw_id])
            ->andWhere(['or',
                ['like', 's.bet_pause_reason', $writeFailurePrefix],
                ['s.bet_pause_reason' => $unknownResultReason],
            ])->orderBy(['s.uid' => SORT_ASC, 's.id' => SORT_ASC])->limit(1000)->all();

        $recovered = 0;
        foreach ($candidates as $candidate) {
            $targetQihao = trim((string)$candidate->bet_target_qihao);
            if ($targetQihao === '' || !self::hasDrawnBetPeriod((int)$event->lottery_type, $targetQihao)) {
                continue;
            }

            $transaction = Yii::$app->db->beginTransaction();
            try {
                $scheme = NumberMonitorScheme::findBySql(
                    'SELECT * FROM ' . NumberMonitorScheme::tableName()
                    . ' WHERE id = :id AND bet_state = :state FOR UPDATE',
                    [':id' => (int)$candidate->id, ':state' => NumberMonitorScheme::BET_STATE_PAUSED]
                )->one();
                if (!$scheme || (string)$scheme->bet_target_qihao !== $targetQihao
                    || (int)$scheme->lottery_type !== (int)$event->lottery_type
                    || !self::hasDrawnBetPeriod((int)$event->lottery_type, $targetQihao)) {
                    $transaction->rollBack();
                    continue;
                }

                $file = NumberMonitorFile::findBySql(
                    'SELECT * FROM ' . NumberMonitorFile::tableName()
                    . ' WHERE id = :id AND uid = :uid AND lottery_type = :lottery_type AND status = 1 FOR UPDATE',
                    [':id' => (int)$scheme->file_id, ':uid' => (int)$scheme->uid,
                        ':lottery_type' => (int)$event->lottery_type]
                )->one();
                $group = NumberMonitorBetGroup::findBySql(
                    'SELECT * FROM ' . NumberMonitorBetGroup::tableName()
                    . ' WHERE id = :id AND uid = :uid AND status = :status FOR UPDATE',
                    [':id' => (int)$scheme->bet_group_id, ':uid' => (int)$scheme->uid,
                        ':status' => NumberMonitorBetGroup::STATUS_ACTIVE]
                )->one();
                if (!$file || !$group) {
                    $transaction->rollBack();
                    continue;
                }

                $pauseReason = (string)$scheme->bet_pause_reason;
                $isWriteFailure = strpos($pauseReason, $writeFailurePrefix) === 0;
                if (!$isWriteFailure && $pauseReason !== $unknownResultReason) {
                    $transaction->rollBack();
                    continue;
                }

                $attempt = NumberMonitorBetAttempt::findBySql(
                    'SELECT * FROM ' . NumberMonitorBetAttempt::tableName()
                    . ' WHERE scheme_id = :scheme_id AND qihao = :qihao FOR UPDATE',
                    [':scheme_id' => (int)$scheme->id, ':qihao' => $targetQihao]
                )->one();
                if (!$attempt || !in_array((int)$attempt->status, [
                    NumberMonitorBetAttempt::STATUS_FAILED,
                    NumberMonitorBetAttempt::STATUS_UNKNOWN,
                ], true)) {
                    $transaction->rollBack();
                    continue;
                }

                $taskRows = BetErrorPlansTask::find()->select(['status'])->where([
                    'uid' => (int)$scheme->uid,
                    'plan_id' => (int)$scheme->bet_plan_id,
                    'lottery_type' => (int)$scheme->lottery_type,
                    'qihao' => $targetQihao,
                ])->asArray()->all();
                // This period is already closed. Keep its task rows for local/cloud
                // diagnostics, but never replay them; their executor has its own expired
                // period guard. Do not let stale waiting rows block future periods.
                $attempt->status = NumberMonitorBetAttempt::STATUS_FAILED;
                $attempt->message = '目标期号已结束，保留历史结果且不补投；后续期继续';
                $attempt->updated_at = time();
                if (!$attempt->save(false)) {
                    throw new \RuntimeException('无法更新已过期投注状态');
                }
                $scheme->bet_state = NumberMonitorScheme::BET_STATE_ACTIVE;
                $scheme->bet_target_qihao = null;
                $scheme->bet_pause_reason = '旧期已结束并跳过，不补投；等待后续期继续';
                $scheme->bet_updated_at = time();
                if (!$scheme->save(false)) {
                    throw new \RuntimeException('无法恢复后续监控投注状态');
                }
                $transaction->commit();
                $recovered++;
            } catch (\Throwable $exception) {
                if ($transaction->isActive) {
                    $transaction->rollBack();
                }
                Yii::warning('号码监控恢复已过期投注方案失败：' . $exception->getMessage(), 'number-monitor-bet');
            }
        }

        return $recovered;
    }

    private static function advanceBetState(NumberMonitorScheme $scheme, array &$profitCache, string $drawNextQihao = ''): void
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

        $failedStep = null;
        if ((int)$scheme->bet_state === NumberMonitorScheme::BET_STATE_ACTIVE
            && (string)$scheme->bet_target_qihao !== '') {
            $activeAttempt = NumberMonitorBetAttempt::findOne([
                'scheme_id' => (int)$scheme->id,
                'qihao' => (string)$scheme->bet_target_qihao,
            ]);
            if ($activeAttempt && (int)$activeAttempt->is_test === 0) {
                if (self::isPendingRealBetAttemptStatus((int)$activeAttempt->is_test, (int)$activeAttempt->status)) {
                    $scheme->bet_updated_at = time();
                    $scheme->save(false);
                    return;
                }
                if ((int)$activeAttempt->status === NumberMonitorBetAttempt::STATUS_UNKNOWN) {
                    // Keep this period's ambiguous task for review, but allow future periods.
                    $failedStep = max(0, (int)$scheme->bet_step - 1);
                }
                if ((int)$activeAttempt->status === NumberMonitorBetAttempt::STATUS_FAILED) {
                    $failedStep = max(0, (int)$scheme->bet_step - 1);
                }
            }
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

        $step = $failedStep ?? (int)$scheme->bet_step;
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

        $targetQihao = $drawNextQihao !== '' ? $drawNextQihao : self::activeBetQihao((int)$scheme->lottery_type);
        if ($targetQihao === '') {
            return;
        }
        $scheme->bet_state = NumberMonitorScheme::BET_STATE_ACTIVE;
        $scheme->bet_step = $step + 1;
        $scheme->bet_target_qihao = $targetQihao;
        $scheme->bet_pause_reason = null;
        $scheme->bet_updated_at = time();
        $scheme->save(false);
    }

    private static function activeBetQihao(int $lotteryType): string
    {
        try {
            list($currentDraw, $activeQihao) = \common\service\ssc\QihaoService::getKjQiHao($lotteryType);
            $activeQihao = (string)$activeQihao;
            for ($attempt = 0; $attempt < 5 && $activeQihao !== ''; $attempt++) {
                if (!self::hasDrawnBetPeriod($lotteryType, $activeQihao)) {
                    return $activeQihao;
                }
                $nextQihao = (string)\common\tools\KjDataGet::getNextQihaoByQihao($activeQihao, $lotteryType);
                $activeQihao = self::resolveBetPeriodAfterDraw($activeQihao, true, $nextQihao);
            }
            return $activeQihao !== '' && !self::hasDrawnBetPeriod($lotteryType, $activeQihao) ? $activeQihao : '';
        } catch (\Throwable $exception) {
            Yii::warning('号码监控投注获取当前期号失败：' . $exception->getMessage(), 'number-monitor-bet');
            return '';
        }
    }

    private static function nextBetQihaoAfterDraw(int $lotteryType, string $drawQihao): string
    {
        $drawQihao = trim($drawQihao);
        if ($lotteryType <= 0 || $drawQihao === '') {
            return self::activeBetQihao($lotteryType);
        }
        try {
            $period = $drawQihao;
            for ($attempt = 0; $attempt < 5; $attempt++) {
                $nextQihao = (string)\common\tools\KjDataGet::getNextQihaoByQihao($period, $lotteryType);
                $hasDrawn = self::hasDrawnBetPeriod($lotteryType, $nextQihao);
                if (!$hasDrawn) {
                    return $nextQihao;
                }
                $followingQihao = (string)\common\tools\KjDataGet::getNextQihaoByQihao($nextQihao, $lotteryType);
                $period = self::resolveBetPeriodAfterDraw($nextQihao, true, $followingQihao);
                if ($period === '') {
                    return '';
                }
            }
            return '';
        } catch (\Throwable $exception) {
            Yii::warning('号码监控开奖后计算下一开放期失败：' . $exception->getMessage(), 'number-monitor-bet');
            return '';
        }
    }

    public static function placeBet(int $schemeId, string $qihao, int $step, string $amount, int $isTest): array
    {
        $lockKey = 'number-monitor-place-bet:' . $schemeId . ':' . $qihao;
        if (!Yii::$app->cache->add($lockKey, 1, self::PLACE_BET_LOCK_SECONDS)) {
            return ['status' => 'busy', 'busy_reason' => 'scheme_lock'];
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
            if ($existing && (int)$existing->status === NumberMonitorBetAttempt::STATUS_WAITING) {
                $existing->status = NumberMonitorBetAttempt::STATUS_FAILED;
                $existing->message = '方案状态或期号已变化，本期投注未提交';
                $existing->updated_at = time();
                $existing->save(false);
            }
            return ['status' => 'stale'];
        }
        $periodState = self::betPeriodState((int)$scheme->lottery_type, $qihao);
        if ($periodState !== 'active') {
            if ($periodState === 'expired') {
                self::skipBetPeriod($schemeId, $qihao, $step, $isTest, '目标期号已开奖，按 5 分钟期规则跳过，不补投');
            }
            return ['status' => $periodState === 'expired' ? 'expired' : 'not_open'];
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
            return ['status' => 'busy', 'busy_reason' => 'period_budget_lock'];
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
            if (self::hasDrawnBetPeriod((int)$scheme->lottery_type, $qihao)) {
                $attempt->status = NumberMonitorBetAttempt::STATUS_FAILED;
                $attempt->message = '目标期号已开奖，按 5 分钟期规则跳过，不补投';
                $attempt->updated_at = time();
                $attempt->save(false);
                return ['status' => 'expired', 'attempt_id' => (int)$attempt->id];
            }
        } finally {
            Yii::$app->cache->delete($budgetLockKey);
        }

        $periodState = self::betPeriodState((int)$scheme->lottery_type, $qihao);
        if ($periodState !== 'active') {
            if ($periodState === 'expired') {
                self::skipBetPeriod($schemeId, $qihao, $step, $isTest, '目标期号已开奖，按 5 分钟期规则跳过，不补投');
                return ['status' => 'expired', 'attempt_id' => (int)$attempt->id];
            }
            return ['status' => 'not_open', 'attempt_id' => (int)$attempt->id];
        }

        // Persist the normal game record and real-bet task first. Cloud login is
        // checked by the task executor after these records exist.
        $result = \backend\service\BetService::insertRecord((int)$plan->id, $qihao, 1, $codes);
        if (is_array($result) && isset($result['monitor_period_state'])) {
            if ($result['monitor_period_state'] === 'expired') {
                self::skipBetPeriod($schemeId, $qihao, $step, $isTest, '目标期号已开奖，按 5 分钟期规则跳过，不补投');
                return ['status' => 'expired', 'attempt_id' => (int)$attempt->id];
            }
            return ['status' => 'not_open', 'attempt_id' => (int)$attempt->id];
        }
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
        $resultMessage = is_string($result) ? $result : (is_array($result)
            ? (string)($result['err_msg'] ?? $result['msg'] ?? '已提交') : '已提交');
        if ($attempt->refresh()) {
            $alreadyHandled = in_array((int)$attempt->status, [
                NumberMonitorBetAttempt::STATUS_FAILED,
                NumberMonitorBetAttempt::STATUS_SETTLED,
                NumberMonitorBetAttempt::STATUS_SKIPPED_CAP,
            ], true);
            if (!$alreadyHandled) {
                $attempt->status = $task ? NumberMonitorBetAttempt::STATUS_QUEUED
                    : ($record ? NumberMonitorBetAttempt::STATUS_SIMULATED : NumberMonitorBetAttempt::STATUS_FAILED);
                $attempt->bet_task_id = $task ? (int)$task->id : null;
                $attempt->message = mb_substr($resultMessage, 0, 250, 'UTF-8');
                $attempt->updated_at = time();
                $attempt->save(false);
            }
        }
        if (!$task && !$record && self::hasDrawnBetPeriod((int)$scheme->lottery_type, $qihao)) {
            $attempt->status = NumberMonitorBetAttempt::STATUS_FAILED;
            $attempt->message = '目标期号已开奖，按 5 分钟期规则跳过，不补投';
            $attempt->updated_at = time();
            $attempt->save(false);
            return ['status' => 'expired', 'attempt_id' => (int)$attempt->id];
        }
        if (!$task && !$record) {
            self::pauseBetScheme($scheme, '投注任务未生成：' . mb_substr($resultMessage, 0, 180, 'UTF-8'));
        }
        return ['status' => $task ? 'queued' : ($record ? 'simulated' : 'failed'), 'attempt_id' => (int)$attempt->id];
    }

    public static function hasDrawnBetPeriod(int $lotteryType, string $qihao): bool
    {
        if ($lotteryType <= 0 || trim($qihao) === '') {
            return false;
        }
        return SscKjData::find()->where(['lottery_type' => $lotteryType, 'qihao' => trim($qihao)])->exists();
    }

    public static function classifyBetPeriodState(string $targetQihao, string $activeQihao, bool $hasDrawn): string
    {
        $targetQihao = trim($targetQihao);
        $activeQihao = trim($activeQihao);
        if ($targetQihao === '' || $activeQihao === '') {
            return 'unknown';
        }
        if ($hasDrawn || strcmp($targetQihao, $activeQihao) < 0) {
            return 'expired';
        }
        return $targetQihao === $activeQihao ? 'active' : 'future';
    }

    public static function resolveBetPeriodAfterDraw(string $activeQihao, bool $hasDrawn, string $nextQihao): string
    {
        $activeQihao = trim($activeQihao);
        $nextQihao = trim($nextQihao);
        if ($activeQihao === '') {
            return '';
        }
        if (!$hasDrawn) {
            return $activeQihao;
        }
        return $nextQihao !== '' && $nextQihao !== $activeQihao ? $nextQihao : '';
    }

    public static function betPeriodState(int $lotteryType, string $targetQihao): string
    {
        if ($lotteryType <= 0 || trim($targetQihao) === '') {
            return 'unknown';
        }
        if (self::hasDrawnBetPeriod($lotteryType, $targetQihao)) {
            return 'expired';
        }
        try {
            $periods = \common\service\ssc\QihaoService::getKjQiHao($lotteryType);
            $activeQihao = (string)($periods[1] ?? '');
        } catch (\Throwable $exception) {
            Yii::warning('号码监控读取当前开放期失败：' . $exception->getMessage(), 'number-monitor-bet');
            return 'unknown';
        }
        return self::classifyBetPeriodState($targetQihao, $activeQihao, false);
    }

    public static function skipBetPeriod(int $schemeId, string $qihao, int $step, int $isTest, string $reason): bool
    {
        $scheme = NumberMonitorScheme::findOne(['id' => $schemeId, 'bet_mode' => 1]);
        if (!$scheme || (string)$scheme->bet_target_qihao !== $qihao) {
            return false;
        }
        $attempt = NumberMonitorBetAttempt::findOne(['scheme_id' => $schemeId, 'qihao' => $qihao]);
        if (!$attempt) {
            $attempt = new NumberMonitorBetAttempt();
            $attempt->setAttributes([
                'uid' => (int)$scheme->uid,
                'lottery_type' => (int)$scheme->lottery_type,
                'scheme_id' => $schemeId,
                'qihao' => $qihao,
                'step' => max(0, $step),
                'is_test' => (int)$isTest,
                'planned_amount' => 0,
                'code_count' => 0,
                'created_at' => time(),
            ], false);
        } elseif ((int)$attempt->status !== NumberMonitorBetAttempt::STATUS_WAITING) {
            return false;
        }
        $attempt->status = NumberMonitorBetAttempt::STATUS_FAILED;
        $attempt->message = mb_substr($reason, 0, 250, 'UTF-8');
        $attempt->updated_at = time();
        return $attempt->save(false);
    }

    public static function ensureRealBetLogin(NumberMonitorScheme $scheme, UserSysPlans $plan, NumberMonitorBetAttempt $attempt): ?array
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
        if (!self::isRealBetLoginSuccessful($loginResult)) {
            $reason = (string)($loginResult['msg'] ?? $loginResult['err_msg'] ?? '自动登录盘口失败');
            return [
                'status' => 'retry',
                'retryable' => true,
                'attempt_id' => (int)$attempt->id,
                'message' => '盘口暂未登录，真实注单已保留待执行：' . mb_substr($reason, 0, 150, 'UTF-8'),
            ];
        }

        return null;
    }

    public static function isRealBetLoginSuccessful($loginResult): bool
    {
        if (!is_array($loginResult)) {
            return false;
        }
        if ((int)($loginResult['status'] ?? 0) === 200) {
            return true;
        }

        // BaseService wraps the positive "already logged in" signal as a non-200 exception result.
        return trim((string)($loginResult['msg'] ?? '')) === '已经是登录状态';
    }

    public static function shouldEnsureRealBetLoginAtExecution(bool $isMonitorPlan, int $isLocalBet): bool
    {
        return $isMonitorPlan && $isLocalBet === BetsBackend::BET_TYPE_SERVER_API;
    }

    private static function failRealBetLogin(NumberMonitorScheme $scheme, NumberMonitorBetAttempt $attempt, string $reason): array
    {
        $message = '盘口未登录，真实注单未发送：' . mb_substr($reason, 0, 170, 'UTF-8');
        $attempt->status = NumberMonitorBetAttempt::STATUS_FAILED;
        $attempt->message = $message;
        $attempt->updated_at = time();
        $attempt->save(false);

        return ['status' => 'login_failed', 'attempt_id' => (int)$attempt->id, 'message' => $message];
    }

    public static function pauseBetPlan(int $schemeId, string $qihao, string $reason): void
    {
        $scheme = NumberMonitorScheme::findOne(['id' => $schemeId, 'bet_mode' => 1]);
        if (!$scheme || ((string)$scheme->bet_target_qihao !== '' && (string)$scheme->bet_target_qihao !== $qihao)) {
            return;
        }
        NumberMonitorBetAttempt::updateAll([
            'status' => NumberMonitorBetAttempt::STATUS_FAILED,
            'message' => mb_substr($reason, 0, 250, 'UTF-8'),
            'updated_at' => time(),
        ], [
            'scheme_id' => $schemeId,
            'qihao' => $qihao,
            'status' => NumberMonitorBetAttempt::STATUS_WAITING,
        ]);
        self::pauseBetScheme($scheme, $reason);
    }

    public static function isPendingRealBetAttemptStatus(int $isTest, int $status): bool
    {
        return $isTest === 0 && in_array($status, [
            NumberMonitorBetAttempt::STATUS_WAITING,
            NumberMonitorBetAttempt::STATUS_QUEUED,
        ], true);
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

        $drawStartedAt = microtime(true);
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
            ->orderBy(['s.uid' => SORT_ASC, 's.id' => SORT_ASC])
            ->asArray()->all();
        $updates = [];
        $accountMetrics = [];
        $currentUid = 0;
        $currentAccountStartedAt = 0.0;
        $currentAccountSchemeCount = 0;
        $currentAccountHitCount = 0;
        $finishAccountMetric = static function () use (
            &$accountMetrics,
            &$currentUid,
            &$currentAccountStartedAt,
            &$currentAccountSchemeCount,
            &$currentAccountHitCount
        ) {
            if ($currentUid <= 0) {
                return;
            }
            $accountMetrics[] = [
                'uid' => $currentUid,
                'scheme_count' => $currentAccountSchemeCount,
                'hit_count' => $currentAccountHitCount,
                'compute_ms' => max(0, (int)round((microtime(true) - $currentAccountStartedAt) * 1000)),
            ];
        };
        foreach ($schemes as $scheme) {
            $id = (int)$scheme['id'];
            $uid = (int)$scheme['uid'];
            if ($uid !== $currentUid) {
                $finishAccountMetric();
                $currentUid = $uid;
                $currentAccountStartedAt = microtime(true);
                $currentAccountSchemeCount = 0;
                $currentAccountHitCount = 0;
            }
            $currentAccountSchemeCount++;
            if (isset($hitLookup[$id])) {
                $currentAccountHitCount++;
            }
            list($status, $streak) = NumberSchemeParser::advance(
                (int)$scheme['current_status'],
                (int)$scheme['streak_count'],
                isset($hitLookup[$id])
            );
            $previous = (int)$scheme['current_status'] === $status
                ? (int)($scheme['previous_streak_count'] ?? 0) : (int)$scheme['streak_count'];
            $updates[] = [$id, $status, $streak, (int)$draw->id, (string)$draw->qihao, time(), $previous];
        }
        $finishAccountMetric();

        foreach (array_chunk($updates, self::UPDATE_BATCH_SIZE) as $chunk) {
            $ids = array_column($chunk, 0);
            $statusCase = self::caseExpression($chunk, 0, 1);
            $streakCase = self::caseExpression($chunk, 0, 2);
            $drawIdCase = self::caseExpression($chunk, 0, 3);
            $qihaoCase = self::caseExpression($chunk, 0, 4, true);
            $updatedCase = self::caseExpression($chunk, 0, 5);
            $attributes = [
                'current_status' => new Expression($statusCase),
                'streak_count' => new Expression($streakCase),
                'last_draw_id' => new Expression($drawIdCase),
                'last_qihao' => new Expression($qihaoCase),
                'updated_at' => new Expression($updatedCase),
            ];
            if (self::supportsPreviousStreak()) {
                $attributes['previous_streak_count'] = new Expression(self::caseExpression($chunk, 0, 6));
            }
            NumberMonitorScheme::updateAll($attributes, ['id' => $ids]);
        }
        $totalProcessingMs = max(0, (int)round((microtime(true) - $drawStartedAt) * 1000));
        try {
            self::recordMonitorProcessingMetrics($lotteryType, (string)$draw->qihao, $accountMetrics, $totalProcessingMs);
        } catch (\Throwable $exception) {
            Yii::warning('保存号码监控账号耗时摘要失败：' . $exception->getMessage(), 'number-monitor-performance');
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

    public static function recordMonitorProcessingMetrics(int $lotteryType, string $qihao, array $accountMetrics, int $totalMs): void
    {
        $rows = [];
        $now = time();
        foreach ($accountMetrics as $metric) {
            $uid = (int)($metric['uid'] ?? 0);
            if ($uid <= 0) {
                continue;
            }
            $rows[] = [
                'uid' => $uid,
                'lottery_type' => $lotteryType,
                'monitor_qihao' => $qihao,
                'monitor_scheme_count' => max(0, (int)($metric['scheme_count'] ?? 0)),
                'monitor_hit_count' => max(0, (int)($metric['hit_count'] ?? 0)),
                'monitor_compute_ms' => max(0, (int)($metric['compute_ms'] ?? 0)),
                'monitor_total_ms' => max(0, $totalMs),
                'monitor_queue_class' => \common\service\jobs\number_monitor\ProcessNumberMonitorDrawJob::class,
                'monitor_queue_name' => 'queue_monitor',
                'monitor_processed_at' => $now,
                'updated_at' => $now,
            ];
        }
        self::upsertAccountMetrics($rows, [
            'uid', 'lottery_type', 'monitor_qihao', 'monitor_scheme_count', 'monitor_hit_count',
            'monitor_compute_ms', 'monitor_total_ms', 'monitor_queue_class', 'monitor_queue_name',
            'monitor_processed_at', 'updated_at',
        ], [
            'monitor_qihao', 'monitor_scheme_count', 'monitor_hit_count', 'monitor_compute_ms',
            'monitor_total_ms', 'monitor_queue_class', 'monitor_queue_name', 'monitor_processed_at', 'updated_at',
        ]);
    }

    public static function recordBetStateProcessingMetrics(int $lotteryType, string $qihao, array $accountMetrics, int $totalMs): void
    {
        $rows = [];
        $now = time();
        foreach ($accountMetrics as $metric) {
            $uid = (int)($metric['uid'] ?? 0);
            if ($uid <= 0) {
                continue;
            }
            $rows[] = [
                'uid' => $uid,
                'lottery_type' => $lotteryType,
                'bet_qihao' => $qihao,
                'bet_scheme_count' => max(0, (int)($metric['scheme_count'] ?? 0)),
                'bet_processing_ms' => max(0, (int)($metric['processing_ms'] ?? 0)),
                'bet_total_ms' => max(0, $totalMs),
                'bet_queue_class' => \common\service\jobs\number_monitor\ProcessNumberMonitorBetDrawJob::class,
                'bet_queue_name' => 'queue_monitor',
                'bet_processed_at' => $now,
                'updated_at' => $now,
            ];
        }
        self::upsertAccountMetrics($rows, [
            'uid', 'lottery_type', 'bet_qihao', 'bet_scheme_count', 'bet_processing_ms', 'bet_total_ms',
            'bet_queue_class', 'bet_queue_name', 'bet_processed_at', 'updated_at',
        ], [
            'bet_qihao', 'bet_scheme_count', 'bet_processing_ms', 'bet_total_ms', 'bet_queue_class',
            'bet_queue_name', 'bet_processed_at', 'updated_at',
        ]);
    }

    private static function recordServerBetQueueMetric(BetErrorPlansTask $task, int $durationMs): void
    {
        $now = time();
        self::upsertAccountMetrics([[
            'uid' => (int)$task->uid,
            'lottery_type' => (int)$task->lottery_type,
            'server_bet_qihao' => (string)$task->qihao,
            'server_bet_duration_ms' => max(0, $durationMs),
            'server_bet_job_class' => \common\service\jobs\plan\UserTaskBetDispatchJob::class,
            'server_bet_queue_name' => 'queue_fast',
            'server_bet_processed_at' => $now,
            'updated_at' => $now,
        ]], [
            'uid', 'lottery_type', 'server_bet_qihao', 'server_bet_duration_ms',
            'server_bet_job_class', 'server_bet_queue_name', 'server_bet_processed_at', 'updated_at',
        ], [
            'server_bet_qihao', 'server_bet_duration_ms', 'server_bet_job_class',
            'server_bet_queue_name', 'server_bet_processed_at', 'updated_at',
        ]);
    }

    private static function upsertAccountMetrics(array $rows, array $columns, array $updateColumns): void
    {
        if (!$rows) {
            return;
        }
        foreach (array_chunk($rows, 400) as $chunkIndex => $chunk) {
            $values = [];
            $params = [];
            foreach ($chunk as $rowIndex => $row) {
                $placeholders = [];
                foreach ($columns as $column) {
                    $name = ':m' . $chunkIndex . '_' . $rowIndex . '_' . $column;
                    $placeholders[] = $name;
                    $params[$name] = $row[$column] ?? null;
                }
                $values[] = '(' . implode(', ', $placeholders) . ')';
            }
            $columnSql = implode(', ', array_map(static function ($column) {
                return '`' . $column . '`';
            }, $columns));
            $updates = implode(', ', array_map(static function ($column) {
                return '`' . $column . '` = VALUES(`' . $column . '`)';
            }, $updateColumns));
            Yii::$app->db->createCommand(
                'INSERT INTO ' . NumberMonitorAccountMetric::tableName() . ' (' . $columnSql . ') VALUES '
                . implode(', ', $values) . ' ON DUPLICATE KEY UPDATE ' . $updates,
                $params
            )->execute();
        }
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

        $hz = self::buildHiddenBetPlanHz($settings, (string)reset($sourceScheme['patterns']), $playway, $lotteryType);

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

    public static function filterImportedPatterns(array $patterns, int $fixedCount, array $filters, int $lotteryType): array
    {
        if (!$patterns) {
            return [];
        }
        $playway = [2 => 1, 3 => 2, 4 => 3][$fixedCount] ?? 0;
        if (!$playway) {
            throw new \InvalidArgumentException('仅支持二定、三定和四定号码');
        }
        $settings = NumberMonitorBetConfig::normalize([
            'mode' => NumberMonitorBetConfig::MODE_BET,
            'ladder' => $fixedCount === 2 ? '1' : '0.1',
            'filters' => $filters,
        ], [['fixed_count' => $fixedCount]]);
        $filterHz = self::buildHiddenBetPlanHz($settings, (string)reset($patterns), $playway, $lotteryType);
        $uniquePatterns = array_values(array_unique(array_map(static function ($pattern) {
            return strtoupper(str_replace(',', '', trim((string)$pattern)));
        }, $patterns)));
        $filtered = NumService::getCodesKuaiXuan($filterHz, $fixedCount, $uniquePatterns, $lotteryType);
        $allowed = [];
        foreach ((array)$filtered as $pattern) {
            $allowed[strtoupper(str_replace(',', '', (string)$pattern))] = true;
        }

        // Preserve source order and duplicate occurrences, matching the existing monitor filters.
        return array_values(array_filter($patterns, static function ($pattern) use ($allowed) {
            return isset($allowed[strtoupper(str_replace(',', '', trim((string)$pattern)))]);
        }));
    }

    public static function buildHiddenBetPlanHz(array $settings, string $pattern, int $playway, int $lotteryType): array
    {
        $filters = $settings['filters'] ?? [];
        $fixedPositions = [];
        foreach (str_split($pattern) as $index => $digit) {
            if ($digit !== 'X') {
                $fixedPositions[] = (string)($index + 1);
            }
        }
        $hz = [
            'bet_op_to_wp' => (int)$settings['bet_direct'],
            'bet_op_to_wp_singles' => '1',
            'monitor_bet_config' => 1,
            'change_per' => 0,
            'turn_key' => 0,
        ];
        foreach (($filters['position_limits'] ?? []) as $position => $digits) {
            $hz['p' . (int)$position] = $digits;
        }
        if (!empty($filters['position_limits'])) {
            $hz['fixed_pos_sel'] = \backend\service\NumService::OBTAIN;
        }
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
        foreach ([['odd_sel', 'odd_pos'], ['even_sel', 'even_pos'], ['big_sel', 'big_pos'], ['small_sel', 'small_pos']] as $positionFilter) {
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
            $hz['filters'] = [
                'is_filter' => 1,
                'filter_xQ_before' => '1~' . (int)$filters['recent_draws'],
                'filter_pos1' => array_map('intval', $fixedPositions),
                'filter_pos2' => [],
                'playway' => $playway,
                'lottery_type' => $lotteryType,
            ];
        }
        return $hz;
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
