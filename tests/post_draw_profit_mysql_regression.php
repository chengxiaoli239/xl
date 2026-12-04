<?php

namespace backend\service {
    class SscDataService
    {
        public static function calTzTotalMoney($codes, $single, $playway)
        {
            return count(array_filter(explode('@', $codes))) * $single;
        }
    }

    class PlanType13Service
    {
        public static function syncBetRecord($record): void
        {
        }
    }
}

namespace common\service {
    class CommonService
    {
        public static function getAwardNumberByQihao($qihao, $lotteryType)
        {
            return '1,2,3,4,5';
        }

        public static function getOdds($playway, $uid = '')
        {
            return 1000;
        }
    }
}

namespace common\framework {
    class Redis
    {
        public static function lock($key, $ttl): bool
        {
            return true;
        }
    }
}

namespace common\tools {
    class Tool_Common
    {
        public static function log(...$args): void
        {
        }
    }
}

namespace {
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
    $dsn = getenv('NUMBER_MONITOR_TEST_DSN') ?: '';
    if (!preg_match('/(?:^|;)dbname=monitor_test(?:;|$)/', $dsn)) {
        fwrite(STDERR, "Set NUMBER_MONITOR_TEST_DSN to an isolated monitor_test database.\n");
        exit(2);
    }

    require dirname(__DIR__) . '/vendor/autoload.php';
    require dirname(__DIR__) . '/vendor/yiisoft/yii2/Yii.php';
    require dirname(__DIR__) . '/common/config/bootstrap.php';

    $app = new \yii\console\Application([
        'id' => 'post-draw-profit-mysql-regression',
        'basePath' => dirname(__DIR__) . '/console',
        'runtimePath' => sys_get_temp_dir(),
        'components' => [
            'cache' => [
                'class' => \yii\caching\ArrayCache::class,
            ],
            'db' => [
                'class' => \yii\db\Connection::class,
                'dsn' => $dsn,
                'username' => getenv('NUMBER_MONITOR_TEST_USER') ?: 'root',
                'password' => getenv('NUMBER_MONITOR_TEST_PASSWORD') ?: '',
                'tablePrefix' => 'pdr_',
                'charset' => 'utf8mb4',
            ],
        ],
    ]);

    $app->db->createCommand()->createTable('{{%betting_records}}', [
        'id' => 'INT NOT NULL AUTO_INCREMENT PRIMARY KEY',
        'uid' => 'INT NOT NULL',
        'member_id' => 'INT NOT NULL DEFAULT 0',
        'plan_id' => 'INT NOT NULL',
        'lottery_type' => 'SMALLINT NOT NULL',
        'qihao' => 'VARCHAR(24) NOT NULL',
        'status' => 'TINYINT NOT NULL DEFAULT 0',
        'cancel_status' => 'TINYINT NOT NULL DEFAULT 0',
        'is_area_profits' => 'TINYINT NOT NULL DEFAULT 1',
        'is_batch_simulate' => 'TINYINT NOT NULL DEFAULT 0',
        'is_simulate' => 'TINYINT NOT NULL DEFAULT 0',
        'is_profits_record' => 'TINYINT NOT NULL DEFAULT 1',
        'sn' => 'VARCHAR(255) NOT NULL DEFAULT "synthetic"',
        'snid' => 'VARCHAR(255) NOT NULL DEFAULT "synthetic-order"',
        'post_desc' => 'TEXT NULL',
        'playway' => 'INT NOT NULL',
        'tz_type' => 'INT NOT NULL DEFAULT 0',
        'account' => 'VARCHAR(255) NOT NULL DEFAULT "synthetic"',
        'playway_name' => 'VARCHAR(32) NOT NULL DEFAULT "四定"',
        'buy_type' => 'TINYINT NOT NULL DEFAULT 1',
        'codes' => 'TEXT NOT NULL',
        'single' => 'DECIMAL(12,2) NOT NULL',
        'betting_money' => 'DECIMAL(12,2) NOT NULL',
        'tz_system_id' => 'INT NOT NULL DEFAULT 9',
        'lotteryclass' => 'VARCHAR(10) NOT NULL DEFAULT "ssc"',
        'order_type' => 'INT NOT NULL DEFAULT 1',
        'bonus' => 'DECIMAL(12,2) NOT NULL DEFAULT 0',
        'profits' => 'DECIMAL(12,2) NOT NULL DEFAULT 0',
        'position' => 'VARCHAR(128) NOT NULL DEFAULT ""',
        'kj_codes' => 'VARCHAR(24) NULL',
        'createtime' => 'INT NOT NULL DEFAULT 0',
        'create_time' => 'VARCHAR(32) NOT NULL DEFAULT ""',
        'created_at' => 'INT NOT NULL DEFAULT 0',
        'updated_at' => 'INT NOT NULL DEFAULT 0',
    ])->execute();

    foreach ([
        ['uid' => 9124, 'plan_id' => 501, 'codes' => '1,2,3,4', 'expected_bonus' => 100.00, 'expected_profit' => 99.90],
        ['uid' => 9125, 'plan_id' => 502, 'codes' => '8,8,8,8', 'expected_bonus' => 0.00, 'expected_profit' => -0.10],
    ] as $fixture) {
        $app->db->createCommand()->insert('{{%betting_records}}', [
            'uid' => $fixture['uid'],
            'plan_id' => $fixture['plan_id'],
            'lottery_type' => 8,
            'qihao' => '20990101001',
            'status' => 0,
            'is_batch_simulate' => 0,
            'is_simulate' => 0,
            'is_profits_record' => 1,
            'sn' => 'synthetic-real-record',
            'playway' => 3,
            'codes' => $fixture['codes'],
            'single' => 0.10,
            'betting_money' => 0.10,
        ])->execute();
    }

    $result = \backend\service\OpKjService::opSscKjData(8);
    if (($result['status'] ?? 0) !== 200) {
        throw new \RuntimeException('ordinary post-draw record settlement returned an error');
    }

    $records = \backend\models\BettingRecords::find()->orderBy(['plan_id' => SORT_ASC])->all();
    if (count($records) !== 2) {
        throw new \RuntimeException('post-draw settlement did not load both synthetic plan records');
    }
    foreach ($records as $index => $record) {
        $fixture = $index === 0
            ? ['bonus' => 100.00, 'profits' => 99.90]
            : ['bonus' => 0.00, 'profits' => -0.10];
        if ((int)$record->status !== 1
            || round((float)$record->bonus, 2) !== $fixture['bonus']
            || round((float)$record->profits, 2) !== $fixture['profits']
            || (string)$record->kj_codes !== '1,2,3,4,5') {
            throw new \RuntimeException(sprintf(
                'post-draw settlement stored an unexpected result for synthetic plan %d (status=%d, bonus=%s, profit=%s, draw=%s, pipeline=%s)',
                (int)$record->plan_id,
                (int)$record->status,
                (string)$record->bonus,
                (string)$record->profits,
                (string)$record->kj_codes,
                json_encode($result['data'] ?? [])
            ));
        }
    }

    echo "post_draw_profit_mysql_regression: OK (win/loss game records settled and profit stored)\n";
}
