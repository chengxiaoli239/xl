<?php

namespace backend\models;

class NumberMonitorBetDrawEvent extends \yii\db\ActiveRecord
{
    const STATUS_PENDING = 0;
    const STATUS_QUEUED = 1;
    const STATUS_DONE = 2;

    public static function tableName()
    {
        return '{{%number_monitor_bet_draw_events}}';
    }

    public function rules()
    {
        return [
            [['lottery_type', 'draw_id', 'status', 'attempts', 'created_at', 'updated_at'], 'integer'],
            [['qihao'], 'string', 'max' => 24],
            [['lottery_type', 'draw_id', 'qihao'], 'required'],
        ];
    }
}
