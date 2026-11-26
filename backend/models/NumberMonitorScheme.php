<?php

namespace backend\models;

class NumberMonitorScheme extends \yii\db\ActiveRecord
{
    const STATUS_NONE = 0;
    const STATUS_HIT = 1;
    const STATUS_MISS = 2;
    const BET_STATE_OFF = 0;
    const BET_STATE_WAITING = 1;
    const BET_STATE_ACTIVE = 2;
    const BET_STATE_PAUSED = 3;

    public static function tableName()
    {
        return '{{%number_monitor_schemes}}';
    }

    public function rules()
    {
        return [
            [['file_id', 'bet_group_id', 'bet_plan_id', 'bet_mode', 'bet_state', 'bet_step', 'bet_wait_until_streak', 'last_bet_draw_id', 'bet_updated_at', 'uid', 'lottery_type', 'line_no', 'fixed_count', 'pattern_count', 'started_draw_id', 'last_draw_id', 'current_status', 'streak_count', 'created_at', 'updated_at'], 'integer'],
            [['title', 'last_qihao', 'bet_target_qihao'], 'string', 'max' => 80],
            [['sample'], 'string', 'max' => 160],
            [['bet_config'], 'string'],
            [['bet_pause_reason'], 'string', 'max' => 255],
            [['file_id', 'uid', 'lottery_type', 'title'], 'required'],
        ];
    }
}
