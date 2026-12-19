<?php

namespace backend\models;

/** Per-customer Lucky5 AI entitlement; no payment credentials or balances stored. */
class Lucky5AiAccess extends \common\models\base\BaseModel
{
    public const BILLING_FREE = 0;
    public const BILLING_PAID = 1;

    public static function tableName()
    {
        return '{{%lucky5_ai_access}}';
    }

    public function behaviors()
    {
        return [[
            'class' => \yii\behaviors\TimestampBehavior::class,
            'createdAtAttribute' => false,
        ]];
    }

    public function rules()
    {
        return [
            [['uid', 'enabled', 'billing_mode', 'updated_by', 'updated_at'], 'integer'],
            [['note'], 'string', 'max' => 255],
        ];
    }
}
