<?php

use yii\db\Migration;
use yii\db\Expression;

class m261125_000001_add_number_monitor_betting extends Migration
{
    public function safeUp()
    {
        if (!$this->tableExists('number_monitor_bet_groups')) {
            $this->createTable('{{%number_monitor_bet_groups}}', [
                'id' => $this->primaryKey()->unsigned(),
                'uid' => $this->integer()->notNull(),
                'lottery_type' => $this->smallInteger()->notNull(),
                'batch_token' => $this->string(64)->notNull(),
                'settings_hash' => $this->char(64)->notNull(),
                'name' => $this->string(180)->notNull(),
                'status' => $this->tinyInteger()->notNull()->defaultValue(1)->comment('1运行0止盈止损暂停'),
                'stop_profit' => $this->decimal(12, 2)->null(),
                'stop_loss' => $this->decimal(12, 2)->null(),
                'pause_reason' => $this->string(255)->null(),
                'created_at' => $this->integer()->notNull(),
                'updated_at' => $this->integer()->notNull(),
            ], 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT="号码监控投注分组"');
        }
        $this->createIndexIfMissing('uq_number_monitor_bet_group_token', 'number_monitor_bet_groups', ['uid', 'lottery_type', 'batch_token'], true);

        $this->addColumnIfMissing('number_monitor_schemes', 'bet_group_id', $this->integer()->unsigned()->null()->after('file_id'));
        $this->addColumnIfMissing('number_monitor_schemes', 'source_hash', $this->char(64)->notNull()->defaultValue('')->after('bet_group_id'));
        $this->addColumnIfMissing('number_monitor_schemes', 'bet_plan_id', $this->integer()->unsigned()->null()->after('bet_group_id'));
        $this->addColumnIfMissing('number_monitor_schemes', 'bet_mode', $this->tinyInteger()->notNull()->defaultValue(0)->after('bet_plan_id')->comment('0仅监控1遗漏投注'));
        $this->addColumnIfMissing('number_monitor_schemes', 'bet_config', $this->text()->null()->after('bet_mode'));
        $this->addColumnIfMissing('number_monitor_schemes', 'bet_state', $this->tinyInteger()->notNull()->defaultValue(0)->after('bet_config')->comment('0关闭1等待2投注中3暂停'));
        $this->addColumnIfMissing('number_monitor_schemes', 'bet_step', $this->smallInteger()->notNull()->defaultValue(0)->after('bet_state'));
        $this->addColumnIfMissing('number_monitor_schemes', 'bet_wait_until_streak', $this->integer()->notNull()->defaultValue(0)->after('bet_step'));
        $this->addColumnIfMissing('number_monitor_schemes', 'last_bet_draw_id', $this->bigInteger()->notNull()->defaultValue(0)->after('bet_wait_until_streak'));
        $this->addColumnIfMissing('number_monitor_schemes', 'bet_target_qihao', $this->string(24)->null()->after('bet_step'));
        $this->addColumnIfMissing('number_monitor_schemes', 'bet_pause_reason', $this->string(255)->null()->after('bet_target_qihao'));
        $this->addColumnIfMissing('number_monitor_schemes', 'bet_updated_at', $this->integer()->notNull()->defaultValue(0)->after('bet_pause_reason'));
        $this->addColumnIfMissing('number_monitor_schemes', 'batch_token', $this->string(64)->notNull()->defaultValue('')->after('bet_updated_at'));
        $this->update('{{%number_monitor_schemes}}', [
            'batch_token' => new Expression("CONCAT('legacy-', id)"),
            'source_hash' => new Expression("SHA2(CONCAT('legacy-', id), 256)"),
        ], ['OR', ['batch_token' => ''], ['source_hash' => '']]);
        $this->createIndexIfMissing('idx_number_monitor_scheme_bet_group', 'number_monitor_schemes', ['bet_group_id', 'bet_mode', 'bet_state']);
        $this->createIndexIfMissing('uq_number_monitor_scheme_batch_hash', 'number_monitor_schemes', ['uid', 'lottery_type', 'batch_token', 'source_hash'], true);
        $this->addColumnIfMissing('user_sys_plans', 'is_number_monitor', $this->tinyInteger()->notNull()->defaultValue(0)->after('plan_type')->comment('号码监控隐藏执行计划'));
        $this->addColumnIfMissing('user_sys_plans', 'number_monitor_scheme_id', $this->integer()->unsigned()->null()->after('is_number_monitor'));
        $this->createIndexIfMissing('uq_user_sys_plans_monitor_scheme', 'user_sys_plans', ['number_monitor_scheme_id'], true);

        if (!$this->tableExists('number_monitor_user_settings')) {
            $this->createTable('{{%number_monitor_user_settings}}', [
                'uid' => $this->integer()->notNull(),
                'real_period_cap' => $this->integer()->unsigned()->notNull()->defaultValue(100000),
                'updated_at' => $this->integer()->notNull(),
            ], 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT="号码监控账号投注限制"');
        }
        if (!$this->primaryKeyExists('number_monitor_user_settings')) {
            $this->addPrimaryKey('pk_number_monitor_user_settings', '{{%number_monitor_user_settings}}', 'uid');
        }

        if (!$this->tableExists('number_monitor_bet_attempts')) {
            $this->createTable('{{%number_monitor_bet_attempts}}', [
                'id' => $this->primaryKey()->unsigned(),
                'uid' => $this->integer()->notNull(),
                'lottery_type' => $this->smallInteger()->notNull(),
                'scheme_id' => $this->integer()->unsigned()->notNull(),
                'qihao' => $this->string(24)->notNull(),
                'step' => $this->smallInteger()->notNull()->defaultValue(0),
                'is_test' => $this->tinyInteger()->notNull()->defaultValue(1),
                'status' => $this->tinyInteger()->notNull()->defaultValue(0)->comment('0等待1模拟2真实任务3超限跳过4执行失败5已结算'),
                'planned_amount' => $this->decimal(12, 2)->notNull()->defaultValue(0),
                'code_count' => $this->integer()->unsigned()->notNull()->defaultValue(0),
                'bet_task_id' => $this->integer()->unsigned()->null(),
                'message' => $this->string(255)->null(),
                'created_at' => $this->integer()->notNull(),
                'updated_at' => $this->integer()->notNull(),
            ], 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT="号码监控投注幂等记录"');
        }
        $this->createIndexIfMissing('uq_number_monitor_bet_attempt_period', 'number_monitor_bet_attempts', ['scheme_id', 'qihao'], true);
        $this->createIndexIfMissing('idx_number_monitor_bet_attempt_user_period', 'number_monitor_bet_attempts', ['uid', 'lottery_type', 'qihao', 'is_test', 'status']);

        if (!$this->tableExists('number_monitor_bet_draw_events')) {
            $this->createTable('{{%number_monitor_bet_draw_events}}', [
                'id' => $this->primaryKey()->unsigned(),
                'lottery_type' => $this->smallInteger()->notNull(),
                'draw_id' => $this->bigInteger()->notNull(),
                'qihao' => $this->string(24)->notNull(),
                'status' => $this->tinyInteger()->notNull()->defaultValue(0)->comment('0待分发1已入列2完成'),
                'attempts' => $this->tinyInteger()->unsigned()->notNull()->defaultValue(0),
                'created_at' => $this->integer()->notNull(),
                'updated_at' => $this->integer()->notNull(),
            ], 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT="号码监控投注开奖事件"');
        }
        $this->createIndexIfMissing('uq_number_monitor_bet_draw_event', 'number_monitor_bet_draw_events', ['lottery_type', 'draw_id'], true);
        $this->createIndexIfMissing('idx_number_monitor_bet_draw_event_status', 'number_monitor_bet_draw_events', ['status', 'id']);
    }

    private function tableExists(string $tableName): bool
    {
        return $this->db->schema->getTableSchema($this->db->tablePrefix . $tableName, true) !== null;
    }

    private function columnExists(string $tableName, string $columnName): bool
    {
        $table = $this->db->schema->getTableSchema($this->db->tablePrefix . $tableName, true);
        return $table !== null && isset($table->columns[$columnName]);
    }

    private function primaryKeyExists(string $tableName): bool
    {
        $table = $this->db->schema->getTableSchema($this->db->tablePrefix . $tableName, true);
        return $table !== null && !empty($table->primaryKey);
    }

    private function createIndexIfMissing(string $indexName, string $tableName, array $columns, bool $unique = false): void
    {
        $table = $this->db->tablePrefix . $tableName;
        foreach ($this->db->schema->getTableIndexes($table, true) as $index) {
            if ($index->name === $indexName) {
                return;
            }
        }
        $this->createIndex($indexName, '{{%' . $tableName . '}}', $columns, $unique);
    }

    private function addColumnIfMissing(string $tableName, string $columnName, $definition): void
    {
        if (!$this->columnExists($tableName, $columnName)) {
            $this->addColumn('{{%' . $tableName . '}}', $columnName, $definition);
        }
    }

    public function safeDown()
    {
        $this->dropTable('{{%number_monitor_bet_draw_events}}');
        $this->dropPrimaryKey('pk_number_monitor_user_settings', '{{%number_monitor_user_settings}}');
        $this->dropTable('{{%number_monitor_bet_attempts}}');
        $this->dropTable('{{%number_monitor_user_settings}}');
        $this->dropIndex('uq_user_sys_plans_monitor_scheme', '{{%user_sys_plans}}');
        $this->dropColumn('{{%user_sys_plans}}', 'number_monitor_scheme_id');
        $this->dropColumn('{{%user_sys_plans}}', 'is_number_monitor');
        $this->dropIndex('idx_number_monitor_scheme_bet_group', '{{%number_monitor_schemes}}');
        $this->dropIndex('uq_number_monitor_scheme_batch_hash', '{{%number_monitor_schemes}}');
        foreach ([
            'bet_updated_at', 'bet_pause_reason', 'bet_target_qihao', 'bet_step',
            'batch_token', 'last_bet_draw_id', 'bet_wait_until_streak', 'bet_state', 'bet_config', 'bet_mode', 'bet_plan_id', 'source_hash', 'bet_group_id',
        ] as $column) {
            $this->dropColumn('{{%number_monitor_schemes}}', $column);
        }
        $this->dropTable('{{%number_monitor_bet_groups}}');
    }
}
