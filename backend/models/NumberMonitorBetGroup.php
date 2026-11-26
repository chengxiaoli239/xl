<?php

namespace backend\models;

class NumberMonitorBetGroup extends \yii\db\ActiveRecord
{
    const STATUS_ACTIVE = 1;
    const STATUS_PAUSED = 0;

    public static function tableName()
    {
        return '{{%number_monitor_bet_groups}}';
    }

    public function rules()
    {
        return [
            [['uid', 'lottery_type', 'status', 'created_at', 'updated_at'], 'integer'],
            [['batch_token'], 'string', 'max' => 64],
            [['settings_hash'], 'string', 'max' => 64],
            [['name'], 'string', 'max' => 180],
            [['pause_reason'], 'string', 'max' => 255],
            [['stop_profit', 'stop_loss'], 'number'],
            [['uid', 'lottery_type', 'batch_token', 'name'], 'required'],
        ];
    }
}
