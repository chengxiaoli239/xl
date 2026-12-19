<?php

use yii\db\Migration;

/** Add the prediction timestamp without touching existing experiment rows. */
class m261216_180001_add_predicted_at_to_lucky5_ai_simulation extends Migration
{
    public function safeUp()
    {
        $table = $this->db->getTableSchema('{{%lucky5_ai_simulation_period}}', true);
        if ($table === null || isset($table->columns['predicted_at'])) {
            return true;
        }

        $this->addColumn(
            '{{%lucky5_ai_simulation_period}}',
            'predicted_at',
            $this->integer()->null()
        );
        return true;
    }

    public function safeDown()
    {
        $table = $this->db->getTableSchema('{{%lucky5_ai_simulation_period}}', true);
        if ($table !== null && isset($table->columns['predicted_at'])) {
            $this->dropColumn('{{%lucky5_ai_simulation_period}}', 'predicted_at');
        }
        return true;
    }
}
