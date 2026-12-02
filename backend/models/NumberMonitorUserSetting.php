<?php

namespace backend\models;

class NumberMonitorUserSetting extends \yii\db\ActiveRecord
{
    public static function tableName()
    {
        return '{{%number_monitor_user_settings}}';
    }

    public function rules()
    {
        return [
            [['uid', 'real_period_cap', 'max_scheme_count', 'updated_at'], 'integer'],
            [['uid', 'real_period_cap', 'max_scheme_count'], 'required'],
        ];
    }
}
