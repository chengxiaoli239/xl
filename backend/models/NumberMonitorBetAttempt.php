<?php

namespace backend\models;

class NumberMonitorBetAttempt extends \yii\db\ActiveRecord
{
    const STATUS_WAITING = 0;
    const STATUS_SIMULATED = 1;
    const STATUS_QUEUED = 2;
    const STATUS_SKIPPED_CAP = 3;
    const STATUS_FAILED = 4;
    const STATUS_SETTLED = 5;
    const STATUS_EXECUTED = 6;
    const STATUS_UNKNOWN = 7;

    public static function tableName()
    {
        return '{{%number_monitor_bet_attempts}}';
    }

    public function rules()
    {
        return [
            [['uid', 'lottery_type', 'scheme_id', 'step', 'is_test', 'status', 'code_count', 'bet_task_id', 'created_at', 'updated_at'], 'integer'],
            [['planned_amount'], 'number'],
            [['qihao'], 'string', 'max' => 24],
            [['message'], 'string', 'max' => 255],
            [['uid', 'lottery_type', 'scheme_id', 'qihao'], 'required'],
        ];
    }
}
