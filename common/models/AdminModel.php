<?php
namespace common\models;

use common\models\base\BaseModel;
use Yii;
use yii\base\NotSupportedException;
use yii\behaviors\TimestampBehavior;
use yii\web\IdentityInterface;

/**
 * AdminModel
 *
 * @property integer $id
 * @property string $username
 * @property string $password_hash
 * @property string $password_reset_token
 * @property string $email
 * @property integer $user_type
 * @property string $auth_key
 * @property integer $status
 * @property integer $created_at
 * @property integer $updated_at
 * @property string $password write-only password
 */
class AdminModel extends BaseModel implements IdentityInterface
{
    public $ssc_domain; // 盘口域名
    public $site_account; //盘口账号
    public $site_password; // 盘口密码
    public $kj_num; // 开奖位数
    public $secure_code; // 安全码
    public $description; // 备注
    public $tz_system_id; // 下注系统

    public $re_password='';
    const STATUS_DELETED = 0;
    const STATUS_ACTIVE = 10;

    // 标记改密后的凭证，避免无版本号的旧会话在改密后被重新接纳。
    const PASSWORD_AUTH_PREFIX = 'pw1_';

    const USER_TYPE_SUPER_ADMIN = 0;
    const USER_TYPE_QX = 1;
    const USER_TYPE_3D_ADMIN = 2;
    const USER_TYPE_3D = 3;
    const USER_TYPE_3D_CHILD = 4;
    const USER_TYPE_GUI = 5;
    const USER_TYPE_GUI_ALL = 6;
    # 用户角色
    const USER_TYPE_OPTIONS = [
        self::USER_TYPE_SUPER_ADMIN => '超级管理员',
        self::USER_TYPE_QX => '七星',
        self::USER_TYPE_3D_ADMIN => '3d总管',
        self::USER_TYPE_3D => '3d代理',
        self::USER_TYPE_3D_CHILD => '3d代理下级',
        self::USER_TYPE_GUI => '龟代理',
        self::USER_TYPE_GUI_ALL => '龟总代',
    ];

    public $password;

    /**
     * @inheritdoc
     */
    public static function tableName()
    {
        return '{{%admin}}';
    }

    /**
     * @inheritdoc
     */
    public function rules()
    {
        return [
            ['username', 'filter', 'filter' => 'trim'],
            ['username', 'required'],
            ['username', 'unique', 'targetClass' => '\common\models\AdminModel', 'message' => Yii::t('signup', 'This username has already been taken')],
            ['username', 'string', 'min' => 2, 'max' => 255],
            ['user_type', 'integer'],

            ['email', 'filter', 'filter' => 'trim'],
            //['email', 'required'],
            ['email', 'email'],
            ['email', 'string', 'max' => 255],
            ['email', 'unique', 'targetClass' => '\common\models\AdminModel', 'message' => Yii::t('signup', 'This email address has already been taken')],

            [['password'], 'required', 'on' => ['create', 'resetPassword']],
            [['password'], 'string', 'min' => 6, 'on' => ['create', 'update']],
            ['re_password', 'compare', 'compareAttribute'=>'password', 'message'=>'两次输入密码不一致', 'on'=>'resetPassword'],

            ['status', 'default', 'value' => self::STATUS_ACTIVE],
            ['status', 'in', 'range' => [self::STATUS_ACTIVE, self::STATUS_DELETED], 'on' => ['create', 'update'], 'when' => function($model) {
                return !empty($model->status);
            }],
        ];
    }

    /**
     * @inheritdoc
     */
    public function attributeLabels(){
        return [
            'username' => Yii::t('common', 'username'),
            'email' => Yii::t('common', 'email'),
            'password' => Yii::t('common', 'password'),
        ];
    }

    /**
     * Signs user up.
     *
     * @return User|null the saved model or null if saving fails
     */
    public function signup()
    {
        if (!$this->validate()) {
            return null;
        }

        $data = \Yii::$app->request->post()['AdminModel'];
        $desc = '账号：'.$data['username'].' 密码：'.$data['password'];
        if($data['password']){
            $this->username = $this->username;
            $this->email = $this->email;
            $this->desc = $desc;
            $this->setPassword($this->password);
            $this->generateAuthKey();
        }

        return $this->save() ? $this : null;
    }

    /**
     * @inheritdoc
     */
    public static function findIdentity($id)
    {
        return static::findOne(['id' => $id, 'status' => self::STATUS_ACTIVE]);
    }

    /**
     * @inheritdoc
     */
    public static function findIdentityByAccessToken($token, $type = null)
    {
        throw new NotSupportedException('"findIdentityByAccessToken" is not implemented.');
    }

    /**
     * Finds user by username
     *
     * @param string $username
     * @return static|null
     */
    public static function findByUsername($username)
    {
        return static::findOne(['username' => $username, 'status' => self::STATUS_ACTIVE]);
    }

    /**
     * Finds user by password reset token
     *
     * @param string $token password reset token
     * @return static|null
     */
    public static function findByPasswordResetToken($token)
    {
        if (!static::isPasswordResetTokenValid($token)) {
            return null;
        }

        return static::findOne([
            'password_reset_token' => $token,
            'status' => self::STATUS_ACTIVE,
        ]);
    }

    /**
     * Finds out if password reset token is valid
     *
     * @param string $token password reset token
     * @return boolean
     */
    public static function isPasswordResetTokenValid($token)
    {
        if (empty($token)) {
            return false;
        }

        $timestamp = (int) substr($token, strrpos($token, '_') + 1);
        $expire = Yii::$app->params['user.passwordResetTokenExpire'];
        return $timestamp + $expire >= time();
    }

    /**
     * @inheritdoc
     */
    public function getId()
    {
        return $this->getPrimaryKey();
    }

    /**
     * @inheritdoc
     */
    public function getAuthKey()
    {
        return $this->auth_key;
    }

    /**
     * @inheritdoc
     */
    public function validateAuthKey($authKey)
    {
        return $this->getAuthKey() === $authKey;
    }

    /**
     * Validates password
     *
     * @param string $password password to validate
     * @return boolean if password provided is valid for current user
     */
    public function validatePassword($password)
    {
        return Yii::$app->security->validatePassword($password, $this->password_hash);
    }

    /**
     * Generates password hash from password and sets it to the model
     *
     * @param string $password
     */
    public function setPassword($password)
    {
        $this->password_hash = Yii::$app->security->generatePasswordHash($password);
    }

    public function beforeSave($insert)
    {
        if (!parent::beforeSave($insert)) {
            return false;
        }
        if (!$insert && $this->hasAttribute('password_hash')
            && $this->isAttributeChanged('password_hash')) {
            // 与密码同一条 UPDATE 保存；失败/回滚时不会撤销其他设备的会话。
            $this->auth_key = self::PASSWORD_AUTH_PREFIX
                . Yii::$app->security->generateRandomString(28);
        }
        return true;
    }

    /**
     * Generates "remember me" authentication key
     */
    public function generateAuthKey()
    {
        $this->auth_key = Yii::$app->security->generateRandomString();
    }

    /**
     * Generates new password reset token
     */
    public function generatePasswordResetToken()
    {
        $this->password_reset_token = Yii::$app->security->generateRandomString() . '_' . time();
    }

    /**
     * Removes password reset token
     */
    public function removePasswordResetToken()
    {
        $this->password_reset_token = null;
    }
}
