<?php

namespace backend\models;

/** Global Lucky5 AI feature switch. Missing settings always mean disabled. */
class Lucky5AiSettings extends \common\models\base\BaseModel
{
    public $api_key;

    public static function tableName()
    {
        return '{{%lucky5_ai_settings}}';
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
            [['id', 'enabled', 'simulation_enabled', 'timeout_seconds', 'coverage_size', 'updated_by', 'updated_at'], 'integer'],
            [['provider', 'protocol', 'base_url', 'model', 'api_key_ciphertext'], 'string'],
            [['timeout_seconds'], 'integer', 'min' => 5, 'max' => 60],
            [['coverage_size'], 'integer', 'min' => 5, 'max' => 9],
        ];
    }
}
