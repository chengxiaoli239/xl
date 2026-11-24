<?php
namespace backend\models;

use backend\service\AccountExpiryService;
use common\models\AdminModel;
use Yii;
use yii\base\Model;

/**
 * Login form
 */
class LoginForm extends Model
{
    public $username;
    public $password;
    public $re_password;
    public $rememberMe = true;

    private $_user;


    /**
     * @inheritdoc
     */
    public function rules()
    {
        return [
            // username and password are both required
            [['username', 'password'], 'required'],
            // rememberMe must be a boolean value
            ['rememberMe', 'boolean'],
            // password is validated by validatePassword()
            ['password', 'validatePassword'],
            [['password', 're_password'], 'string', 'max' => 20, 'on'=>'updatePassword'],
            ['password', 'compare', 'compareAttribute' => 're_password', 'message' => '请再正确输入重复密码', 'on'=>'updatePassword'],
        ];
    }

    /**
     * Validates the password.
     * This method serves as the inline validation for password.
     *
     * @param string $attribute the attribute currently being validated
     * @param array $params the additional name-value pairs given in the rule
     */
    public function validatePassword($attribute, $params)
    {
        if (!$this->hasErrors()) {
            $user = $this->getUser();
            if (!$user || !$user->validatePassword($this->password)) {
                $this->addError($attribute, Yii::t('login', 'Incorrect username or password.'));
            }
        }
    }

    /**
     * Logs in a user using the provided username and password.
     *
     * @return boolean whether the user is logged in successfully
     */
    public function login()
    {
        if ($this->validate()) {
            return Yii::$app->user->login($this->getUser(), $this->rememberMe ? 3600 * 24 * 30 : 0);
        } else {
            return false;
        }
    }

    public function getLoginAuditIdentity(): array
    {
        return [
            'id' => $this->_user ? (int)$this->_user->id : 0,
            'username' => $this->_user ? (string)$this->_user->username : (string)$this->username,
            'email' => $this->_user ? (string)$this->_user->email : '',
        ];
    }

    public function attributeLabels(){
        return [
            'username' => Yii::t('common', 'username'),
            'password' => Yii::t('common', 'password'),
            'rememberMe' => Yii::t('login', 'rememberMe'),
        ];
    }

    /**
     * Finds user by [[username]]
     *
     * @return User|null
     */
    protected function getUser()
    {
        if ($this->_user === null) {
            $user = AdminModel::findByUsername($this->username);
            if ($user !== null) {
                AccountExpiryService::expireUser((int)$user->id);
                $user = AdminModel::findByUsername($this->username);
            }
            $this->_user = $user;
        }

        return $this->_user;
    }
}
