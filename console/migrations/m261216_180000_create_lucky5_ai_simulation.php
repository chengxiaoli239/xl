<?php

use yii\db\Migration;

class m261216_180000_create_lucky5_ai_simulation extends Migration
{
    public function safeUp()
    {
        $options = $this->db->driverName === 'mysql' ? 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : null;
        // A single experiment slot keeps the trial bounded to one explicitly selected account.
        $this->createTable('{{%lucky5_ai_simulation}}', [
            'id' => $this->primaryKey(),
            'uid' => $this->integer()->notNull(),
            'started_at' => $this->integer()->notNull(),
            'ends_at' => $this->integer()->notNull(),
        ], $options);
        $this->createTable('{{%lucky5_ai_simulation_period}}', [
            'run_started_at' => $this->integer()->notNull(),
            'qihao' => $this->string(24)->notNull(),
            'source' => $this->string(40)->null(),
            'model' => $this->string(128)->null(),
            'coverage_size' => $this->tinyInteger()->null(),
            'positions' => $this->text()->null(),
            'baseline' => $this->text()->null(),
            'hit' => $this->tinyInteger()->null(),
            'baseline_hit' => $this->tinyInteger()->null(),
            'settled_at' => $this->integer()->null(),
            'PRIMARY KEY (run_started_at, qihao)',
        ], $options);
    }

    public function safeDown()
    {
        $this->dropTable('{{%lucky5_ai_simulation_period}}');
        $this->dropTable('{{%lucky5_ai_simulation}}');
    }
}
