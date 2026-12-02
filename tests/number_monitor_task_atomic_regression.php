<?php

// Synthetic dependencies isolate persistence from logins, queues and network requests.
namespace backend\models {
    class SystemConfig
    {
        public static function findOne($where)
        {
            return (object)['value' => $where['key'] === 'need_split_code_uids' ? '9124' : '1'];
        }
    }
    class TzSystemsUsers
    {
        const BET_TYPE_LOCAL_API = 1;
        public static $executionMode = 0;
        public static $missingUrlLookup = false;
        public static $lookupCount = 0;
        public static function findOne($where)
        {
            self::$lookupCount++;
            if (self::$missingUrlLookup && self::$lookupCount === 1) {
                return null;
            }
            return (object)[
                'uid' => 9124, 'ssc_domain' => 'https://test.invalid', 'cookie' => '',
                'user_agent' => '', 'balance' => 0, 'is_local_bet' => self::$executionMode,
            ];
        }
    }
    class UserSysPlans
    {
        const BET_DIRECT_F = 2;
        public static function findOne($id)
        {
            return (object)['tz_type' => 19, 'playway' => 3, 'hz_Arr' => '{}'];
        }
    }
}
namespace backend\service {
    class NumberMonitorService
    {
        public static $state = 'active';
        public static function betPeriodState($lotteryType, $qihao)
        {
            return self::$state;
        }
    }
    class BetService
    {
        public static $recordFailure = false;
        public static $recordResultIsBoolean = false;
        public static function lotteryClass($playway)
        {
            return '合成玩法';
        }
        public static function _logRecords($data)
        {
            if (self::$recordFailure) {
                // A legacy helper may return status=200 without a persisted record id.
                return ['status' => 200, 'msg' => '操作成功'];
            }
            \Yii::$app->db->createCommand()->insert('betting_records', [
                'sn' => (string)$data['sn'], 'snid' => (string)$data['snid'],
                'playway' => (int)$data['playway'], 'tz_type' => (int)$data['tz_type'],
                'account' => (string)$data['account'], 'playway_name' => '合成玩法',
                'uid' => (int)$data['uid'], 'buy_type' => (int)$data['buy_type'],
                'codes' => (string)$data['codes'], 'qihao' => (string)$data['qihao'],
                'plan_id' => (int)$data['plan_id'], 'single' => (float)$data['single'],
                'betting_money' => (float)$data['betting_money'], 'tz_system_id' => (int)$data['tz_system_id'],
                'lotteryclass' => 'ssc', 'is_simulate' => (int)$data['is_simulate'],
                'is_batch_simulate' => 0, 'position' => '', 'order_type' => (int)$data['order_type'],
                'bonus' => 0, 'status' => 0, 'createtime' => time(), 'create_time' => date('Y-m-d H:i:s'),
                'post_desc' => (string)$data['post_desc'],
            ])->execute();
            if (self::$recordResultIsBoolean) {
                return true;
            }
            return [
                'status' => 200,
                'data' => ['record_id' => (int)\Yii::$app->db->getLastInsertID()],
                'msg' => '操作成功',
            ];
        }
    }
    class SscDataService
    {
        public static function calTzTotalMoney($codes, $single, $playway)
        {
            return count(explode('@', $codes)) * $single;
        }
    }
}
namespace backend\service\plans {
    class BetErrorPlansTaskService
    {
        public static $calls = 0;
        public static $failAt = 0;
        public static $lastArgs = [];
        public static function recordPlanTask(...$args)
        {
            self::$calls++;
            self::$lastArgs = $args;
            if (self::$calls === self::$failAt) {
                return ['status' => 300, 'msg' => 'synthetic task failure'];
            }
            \Yii::$app->db->createCommand()->insert('nm_atomic_tasks', ['plan_id' => $args[2]])->execute();
            return (int)\Yii::$app->db->getLastInsertID();
        }
    }
}
namespace backend\service\numbers {
    class NumCodeService
    {
        public static function getRandBetDesc($planId, $qihao)
        {
            return '';
        }
    }
}
namespace common\tools {
    class Tool_Common
    {
        public static function log(...$args)
        {
        }
    }
}
namespace {
    if (!function_exists('is_json')) {
        function is_json($value)
        {
            json_decode((string)$value);
            return json_last_error() === JSON_ERROR_NONE;
        }
    }
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
    $dsn = getenv('NUMBER_MONITOR_TEST_DSN') ?: '';
    if (!preg_match('/(?:^|;)dbname=monitor_test(?:;|$)/', $dsn)) {
        fwrite(STDERR, "An isolated monitor_test database is required.\n");
        exit(2);
    }
    require dirname(__DIR__) . '/vendor/autoload.php';
    require dirname(__DIR__) . '/vendor/yiisoft/yii2/Yii.php';
    require dirname(__DIR__) . '/common/config/bootstrap.php';
    require getenv('NUMBER_MONITOR_LUCKY_SOURCE') ?: dirname(__DIR__) . '/backend/service/Lucky5/Lucky5Service.php';

    function checkMonitorAtomic($condition, $message)
    {
        if (!$condition) {
            throw new \RuntimeException($message);
        }
    }
    function resetMonitorAtomic()
    {
        \Yii::$app->db->createCommand()->delete('nm_atomic_tasks')->execute();
        \Yii::$app->db->createCommand()->delete('betting_records')->execute();
        \backend\service\plans\BetErrorPlansTaskService::$calls = 0;
        \backend\service\plans\BetErrorPlansTaskService::$failAt = 0;
        \backend\service\plans\BetErrorPlansTaskService::$lastArgs = [];
        \backend\service\BetService::$recordFailure = false;
        \backend\service\BetService::$recordResultIsBoolean = false;
        \backend\service\NumberMonitorService::$state = 'active';
        \backend\models\TzSystemsUsers::$missingUrlLookup = false;
        \backend\models\TzSystemsUsers::$lookupCount = 0;
    }
    function monitorAtomicCounts()
    {
        return [
            (int)\Yii::$app->db->createCommand('SELECT COUNT(*) FROM nm_atomic_tasks')->queryScalar(),
            (int)\Yii::$app->db->createCommand('SELECT COUNT(*) FROM betting_records')->queryScalar(),
        ];
    }

    new \yii\console\Application([
        'id' => 'monitor-atomic-regression', 'basePath' => dirname(__DIR__) . '/console',
        'runtimePath' => sys_get_temp_dir(),
        'params' => ['IMPORT_CODES_KUAIYI_UIDS' => [], 'IMPORT_CODES_TYPES' => [], 'IS_XIAN' => []],
        'components' => ['db' => [
            'class' => \yii\db\Connection::class, 'dsn' => $dsn,
            'username' => getenv('NUMBER_MONITOR_TEST_USER') ?: 'root',
            'password' => getenv('NUMBER_MONITOR_TEST_PASSWORD') ?: '',
        ]],
    ]);
    \Yii::$app->db->createCommand()->createTable('nm_atomic_tasks', [
        'id' => 'INT NOT NULL AUTO_INCREMENT PRIMARY KEY', 'plan_id' => 'INT NOT NULL',
    ])->execute();
    \Yii::$app->db->createCommand()->createTable('lt_agent_user_bet_logs', [
        'id' => 'INT NOT NULL AUTO_INCREMENT PRIMARY KEY', 'wp_record_id' => 'INT NOT NULL DEFAULT 0',
    ])->execute();
    \Yii::$app->db->createCommand()->createTable('user_sys_plans', [
        'id' => 'INT NOT NULL PRIMARY KEY', 'tz_type' => 'INT NOT NULL DEFAULT 19',
        'playway' => 'INT NOT NULL DEFAULT 3', 'hz_Arr' => 'TEXT NOT NULL',
    ])->execute();
    \Yii::$app->db->createCommand()->insert('user_sys_plans', [
        'id' => 123, 'tz_type' => 19, 'playway' => 3, 'hz_Arr' => '{"bet_op_to_wp":1}',
    ])->execute();
    $recordColumns = [
        'id' => 'INT NOT NULL AUTO_INCREMENT PRIMARY KEY',
        'sn' => 'VARCHAR(255) NOT NULL DEFAULT ""', 'snid' => 'TEXT NOT NULL',
        'is_profits_record' => 'TINYINT NULL', 'is_area_profits' => 'TINYINT NULL',
        'playway' => 'INT NOT NULL', 'tz_type' => 'INT NOT NULL', 'account' => 'VARCHAR(255) NOT NULL',
        'playway_name' => 'VARCHAR(32) NOT NULL', 'uid' => 'INT NOT NULL', 'buy_type' => 'INT NOT NULL',
        'codes' => 'TEXT NOT NULL', 'qihao' => 'VARCHAR(20) NOT NULL', 'plan_id' => 'INT NOT NULL',
        'single' => 'DECIMAL(12,2) NOT NULL', 'betting_money' => 'DECIMAL(12,2) NOT NULL',
        'tz_system_id' => 'INT NOT NULL', 'lotteryclass' => 'VARCHAR(10) NOT NULL',
        'is_simulate' => 'TINYINT NOT NULL', 'is_batch_simulate' => 'TINYINT NOT NULL DEFAULT 0',
        'position' => 'VARCHAR(128) NOT NULL DEFAULT ""', 'order_type' => 'INT NOT NULL',
        'bonus' => 'DECIMAL(12,2) NOT NULL DEFAULT 0', 'status' => 'TINYINT NOT NULL DEFAULT 0',
        'createtime' => 'INT NOT NULL', 'create_time' => 'VARCHAR(32) NOT NULL',
        'post_desc' => 'TEXT NOT NULL', 'created_at' => 'INT NULL', 'updated_at' => 'INT NULL',
    ];
    \Yii::$app->db->createCommand()->createTable('betting_records', $recordColumns)->execute();
    try {
        $service = (new \ReflectionClass(\backend\service\Lucky5\Lucky5Service::class))->newInstanceWithoutConstructor();
        $service::$user_id = 9124;
        $service::$tz_system_id = 9;
        $plan = (object)[
            'id' => 123, 'uid' => 9124, 'account' => 'synthetic', 'tz_type' => 19,
            'single' => 0.1, 'playway' => 3, 'lottery_type' => 8,
            'hz_Arr' => '{"bet_op_to_wp":1}', 'is_number_monitor' => 1,
        ];
        foreach ([0, 1] as $executionMode) {
            resetMonitorAtomic();
            \backend\models\TzSystemsUsers::$executionMode = $executionMode;
            $result = $service->postBatchBet('20990101001', $plan, '1234@5678');
            checkMonitorAtomic($result['status'] === 200 && monitorAtomicCounts() === [2, 1],
                'both server and local execution must persist tasks and game records without a login');
            checkMonitorAtomic(!\Yii::$app->db->getTransaction(), 'successful transaction must be closed');
        }
        resetMonitorAtomic();
        \backend\models\TzSystemsUsers::$missingUrlLookup = true;
        $result = $service->postBatchBet('20990101001', $plan, '1234@5678');
        checkMonitorAtomic($result['status'] === 200 && monitorAtomicCounts() === [2, 1],
            'a missing bookmaker URL must not block monitor task/game-record persistence');
        checkMonitorAtomic(\backend\service\plans\BetErrorPlansTaskService::$lastArgs[7] === '',
            'a monitor task with a broken URL must be stored for the normal executor to report failure');
        resetMonitorAtomic();
        \backend\service\BetService::$recordResultIsBoolean = true;
        $result = $service->postBatchBet('20990101001', $plan, '1234@5678');
        checkMonitorAtomic($result['status'] === 200 && monitorAtomicCounts() === [2, 1],
            'legacy boolean success from the game-record writer must remain supported');
        resetMonitorAtomic();
        \backend\service\plans\BetErrorPlansTaskService::$failAt = 2;
        $result = $service->postBatchBet('20990101001', $plan, '1234@5678');
        checkMonitorAtomic($result['status'] === 300 && monitorAtomicCounts() === [0, 0],
            'failure of a later task batch must roll back all earlier batches and the game record');
        resetMonitorAtomic();
        \backend\service\BetService::$recordFailure = true;
        $result = $service->postBatchBet('20990101001', $plan, '1234@5678');
        checkMonitorAtomic($result['status'] === 300 && monitorAtomicCounts() === [0, 0],
            'game record failure must roll back all task batches across nested MySQL transactions');
        foreach (['expired', 'future', 'unknown'] as $state) {
            resetMonitorAtomic();
            \backend\service\NumberMonitorService::$state = $state;
            $result = $service->postBatchBet('20990101001', $plan, '1234@5678');
            checkMonitorAtomic(($result['monitor_period_state'] ?? '') === $state && monitorAtomicCounts() === [0, 0],
                'non-active periods must never persist tasks or game records');
        }
        resetMonitorAtomic();
        $plan->is_number_monitor = 0;
        \backend\service\NumberMonitorService::$state = 'expired';
        $result = $service->postBatchBet('20990101001', $plan, '1234@5678');
        checkMonitorAtomic($result['status'] === 200 && monitorAtomicCounts() === [2, 1],
            'ordinary plans must retain their existing behavior');
        echo "number_monitor_task_atomic_regression: OK (server/local persistence, split failure, nested rollback, period guards, ordinary plans)\n";
    } finally {
        foreach (['nm_atomic_tasks', 'betting_records', 'user_sys_plans', 'lt_agent_user_bet_logs'] as $table) {
            \Yii::$app->db->createCommand()->dropTable($table)->execute();
        }
    }
}
