<?php

use yii\db\Migration;

class m261128_000001_create_number_monitor_account_metrics extends Migration
{
    /** MySQL CREATE TABLE implicitly commits, so this migration must not use safeUp(). */
    public function up()
    {
        $table = $this->db->getTableSchema('{{%number_monitor_account_metrics}}', true);
        if ($table !== null) {
            $requiredColumns = [
                'uid', 'lottery_type', 'monitor_qihao', 'monitor_scheme_count', 'monitor_hit_count',
                'monitor_compute_ms', 'monitor_total_ms', 'monitor_queue_class', 'monitor_queue_name',
                'monitor_processed_at', 'bet_qihao', 'bet_scheme_count', 'bet_processing_ms',
                'bet_total_ms', 'bet_queue_class', 'bet_queue_name', 'bet_processed_at',
                'server_bet_qihao', 'server_bet_duration_ms', 'server_bet_job_class',
                'server_bet_queue_name', 'server_bet_processed_at', 'updated_at',
            ];
            $missingColumns = array_diff($requiredColumns, array_keys($table->columns));
            if ($missingColumns) {
                throw new \RuntimeException('号码监控性能表已存在但字段不完整：' . implode(',', $missingColumns));
            }
            if (!$table->primaryKey) {
                $this->addPrimaryKey(
                    'pk_number_monitor_account_metrics',
                    '{{%number_monitor_account_metrics}}',
                    ['uid', 'lottery_type']
                );
            } elseif ($table->primaryKey !== ['uid', 'lottery_type']) {
                throw new \RuntimeException('号码监控性能表主键与预期不一致');
            }
            return true;
        }

        $this->createTable('{{%number_monitor_account_metrics}}', [
            'uid' => $this->integer()->notNull(),
            'lottery_type' => $this->smallInteger()->notNull(),
            'monitor_qihao' => $this->string(24)->null(),
            'monitor_scheme_count' => $this->integer()->unsigned()->notNull()->defaultValue(0),
            'monitor_hit_count' => $this->integer()->unsigned()->notNull()->defaultValue(0),
            'monitor_compute_ms' => $this->integer()->unsigned()->notNull()->defaultValue(0),
            'monitor_total_ms' => $this->integer()->unsigned()->notNull()->defaultValue(0),
            'monitor_queue_class' => $this->string(160)->notNull()->defaultValue(''),
            'monitor_queue_name' => $this->string(32)->notNull()->defaultValue(''),
            'monitor_processed_at' => $this->integer()->unsigned()->null(),
            'bet_qihao' => $this->string(24)->null(),
            'bet_scheme_count' => $this->integer()->unsigned()->notNull()->defaultValue(0),
            'bet_processing_ms' => $this->integer()->unsigned()->notNull()->defaultValue(0),
            'bet_total_ms' => $this->integer()->unsigned()->notNull()->defaultValue(0),
            'bet_queue_class' => $this->string(160)->notNull()->defaultValue(''),
            'bet_queue_name' => $this->string(32)->notNull()->defaultValue(''),
            'bet_processed_at' => $this->integer()->unsigned()->null(),
            'server_bet_qihao' => $this->string(24)->null(),
            'server_bet_duration_ms' => $this->integer()->unsigned()->notNull()->defaultValue(0),
            'server_bet_job_class' => $this->string(160)->notNull()->defaultValue(''),
            'server_bet_queue_name' => $this->string(32)->notNull()->defaultValue(''),
            'server_bet_processed_at' => $this->integer()->unsigned()->null(),
            'updated_at' => $this->integer()->unsigned()->notNull()->defaultValue(0),
            'PRIMARY KEY(uid, lottery_type)',
        ], 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT="号码监控账号最新处理性能摘要"');
        return true;
    }

    public function down()
    {
        if ($this->db->getTableSchema('{{%number_monitor_account_metrics}}', true) !== null) {
            $this->dropTable('{{%number_monitor_account_metrics}}');
        }
        return true;
    }
}
