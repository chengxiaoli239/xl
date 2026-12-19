<?php

use yii\db\Migration;

class m261218_000002_add_monitor_previous_streak extends Migration
{
    const TABLE = '{{%number_monitor_schemes}}';

    public function up()
    {
        if (isset($this->db->schema->getTableSchema(self::TABLE, true)->columns['previous_streak_count'])) {
            return;
        }
        // Only an instant metadata change is acceptable on the active monitor table.
        $timeout = (int)$this->db->createCommand('SELECT @@session.lock_wait_timeout')->queryScalar();
        try {
            $this->execute('SET SESSION lock_wait_timeout = 3');
            $this->execute('ALTER TABLE '.self::TABLE.' ADD COLUMN previous_streak_count INT NOT NULL DEFAULT 0 COMMENT \'上一段连续中或错的期数，0代表未知\', ALGORITHM=INSTANT');
            $this->db->schema->refreshTableSchema(self::TABLE);
        } finally {
            $this->execute('SET SESSION lock_wait_timeout = '.$timeout);
        }
    }

    public function down()
    {
        if (!isset($this->db->schema->getTableSchema(self::TABLE, true)->columns['previous_streak_count'])) {
            return;
        }
        $timeout = (int)$this->db->createCommand('SELECT @@session.lock_wait_timeout')->queryScalar();
        try {
            $this->execute('SET SESSION lock_wait_timeout = 3');
            $this->execute('ALTER TABLE '.self::TABLE.' DROP COLUMN previous_streak_count, ALGORITHM=INSTANT');
            $this->db->schema->refreshTableSchema(self::TABLE);
        } finally {
            $this->execute('SET SESSION lock_wait_timeout = '.$timeout);
        }
    }
}
