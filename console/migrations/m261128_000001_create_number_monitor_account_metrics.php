<?php

use yii\db\Migration;

class m261128_000001_create_number_monitor_account_metrics extends Migration
{
    public function safeUp()
    {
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
        ], 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT="号码监控账号最新处理性能摘要"');
        $this->addPrimaryKey(
            'pk_number_monitor_account_metrics',
            '{{%number_monitor_account_metrics}}',
            ['uid', 'lottery_type']
        );
    }

    public function safeDown()
    {
        $this->dropTable('{{%number_monitor_account_metrics}}');
    }
}
