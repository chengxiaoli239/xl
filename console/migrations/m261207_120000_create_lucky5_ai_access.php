<?php

use yii\db\Migration;

/**
 * Add closed-by-default Lucky5 AI feature and per-user entitlement controls.
 * This migration stores access metadata only; it does not call a model or charge users.
 */
class m261207_120000_create_lucky5_ai_access extends Migration
{
    public function safeUp()
    {
        $isMysql = $this->db->driverName === 'mysql';
        $tableOptions = $isMysql
            ? 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT="Lucky5 AI服务总开关"'
            : null;
        $describe = static function ($column, string $comment) use ($isMysql) {
            return $isMysql ? $column->comment($comment) : $column;
        };
        $this->createTable('{{%lucky5_ai_settings}}', [
            'id' => $this->primaryKey(),
            'enabled' => $describe($this->tinyInteger()->notNull()->defaultValue(0), '服务总开关，默认关闭'),
            'simulation_enabled' => $describe($this->tinyInteger()->notNull()->defaultValue(0), '模拟预测持续跟进开关'),
            'provider' => $this->string(32)->notNull()->defaultValue('openai_compatible'),
            'protocol' => $this->string(32)->notNull()->defaultValue('responses'),
            'base_url' => $describe($this->string(255)->notNull()->defaultValue('https://api.openai.com'), '兼容中转API地址'),
            'model' => $this->string(128)->notNull()->defaultValue('gpt-6.3-astra'),
            'api_key_ciphertext' => $describe($this->text()->null(), '加密后的API Key'),
            'timeout_seconds' => $this->integer()->notNull()->defaultValue(20),
            'coverage_size' => $this->tinyInteger()->notNull()->defaultValue(8),
            'updated_by' => $this->integer()->notNull()->defaultValue(0),
            'updated_at' => $this->integer()->notNull()->defaultValue(0),
        ], $tableOptions);
        $this->insert('{{%lucky5_ai_settings}}', [
            'id' => 1,
            'enabled' => 0,
            'simulation_enabled' => 0,
            'provider' => 'openai_compatible',
            'protocol' => 'responses',
            'base_url' => 'https://api.openai.com',
            'model' => 'gpt-6.3-astra',
            'timeout_seconds' => 20,
            'coverage_size' => 8,
            'updated_by' => 0,
            'updated_at' => time(),
        ]);

        $uidColumn = $this->integer()->notNull()->append('PRIMARY KEY');
        $userEnabledColumn = $this->tinyInteger()->notNull()->defaultValue(0);
        $billingModeColumn = $this->tinyInteger()->notNull()->defaultValue(0);
        if ($isMysql) {
            $uidColumn->comment('客户UID');
            $userEnabledColumn->comment('用户级授权，默认关闭');
            $billingModeColumn->comment('0免费1收费标记，不接入扣费');
        }
        $this->createTable('{{%lucky5_ai_access}}', [
            'uid' => $uidColumn,
            'enabled' => $userEnabledColumn,
            'billing_mode' => $billingModeColumn,
            'note' => $this->string(255)->notNull()->defaultValue(''),
            'updated_by' => $this->integer()->notNull()->defaultValue(0),
            'updated_at' => $this->integer()->notNull()->defaultValue(0),
        ], $tableOptions);
    }

    public function safeDown()
    {
        $this->dropTable('{{%lucky5_ai_access}}');
        $this->dropTable('{{%lucky5_ai_settings}}');
    }
}
