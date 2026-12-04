<?php

use yii\db\Migration;

class m261128_000002_add_number_monitor_account_scheme_limit extends Migration
{
    /** MySQL ALTER TABLE implicitly commits, so keep this migration outside a transaction. */
    public function up()
    {
        $table = $this->db->schema->getTableSchema('{{%number_monitor_user_settings}}', true);
        if ($table === null) {
            throw new \RuntimeException('号码监控账号设置表不存在，请先应用投注功能迁移');
        }
        if (!isset($table->columns['max_scheme_count'])) {
            $this->addColumn('{{%number_monitor_user_settings}}', 'max_scheme_count',
                $this->integer()->unsigned()->notNull()->defaultValue(200)->comment('账号号码监控方案上限'));
        }
        return true;
    }

    public function down()
    {
        $table = $this->db->schema->getTableSchema('{{%number_monitor_user_settings}}', true);
        if ($table !== null && isset($table->columns['max_scheme_count'])) {
            $this->dropColumn('{{%number_monitor_user_settings}}', 'max_scheme_count');
        }
        return true;
    }
}
