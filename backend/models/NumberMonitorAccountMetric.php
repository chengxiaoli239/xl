<?php

namespace backend\models;

class NumberMonitorAccountMetric extends \yii\db\ActiveRecord
{
    public static function tableName()
    {
        return '{{%number_monitor_account_metrics}}';
    }

    public function rules()
    {
        return [
            [['uid', 'lottery_type', 'monitor_scheme_count', 'monitor_hit_count', 'monitor_compute_ms',
                'monitor_total_ms', 'monitor_processed_at', 'bet_scheme_count', 'bet_processing_ms',
                'bet_total_ms', 'bet_processed_at', 'server_bet_duration_ms', 'server_bet_processed_at', 'updated_at'], 'integer'],
            [['monitor_qihao', 'bet_qihao', 'server_bet_qihao'], 'string', 'max' => 24],
            [['monitor_queue_class', 'bet_queue_class', 'server_bet_job_class'], 'string', 'max' => 160],
            [['monitor_queue_name', 'bet_queue_name', 'server_bet_queue_name'], 'string', 'max' => 32],
            [['uid', 'lottery_type'], 'required'],
        ];
    }
}
