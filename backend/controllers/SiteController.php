<?php
namespace backend\controllers;

use backend\service\UserService;
use backend\service\AdminAccessLogService;
use Yii;
use yii\web\Controller;
use yii\filters\VerbFilter;
use yii\filters\AccessControl;
use backend\models\LoginForm;

/**
 * Site controller
 */
class SiteController extends Controller
{
    /**
     * @inheritdoc
     */
    public function behaviors()
    {
        return [
            'access' => [
                'class' => AccessControl::className(),
                'rules' => [
                    [
                        'actions' => ['login', 'error'],
                        'allow' => true,
                    ],
                    [
                        'actions' => ['logout', 'index'],
                        'allow' => true,
                        'roles' => ['@'],
                    ],
                ],
            ],
            'verbs' => [
                'class' => VerbFilter::className(),
                'actions' => [
                    'logout' => ['post'],
                ],
            ],
        ];
    }

    /**
     * @inheritdoc
     */
    public function actions()
    {
        return [
            'error' => [
                'class' => 'yii\web\ErrorAction',
            ],
        ];
    }

    public function actionIndex()
    {
        return $this->render('index');
    }

    public function actionLogin()
    {
        $this->layout = 'login.php';
        if (!Yii::$app->user->isGuest) {
            return $this->goHome();
        }

        $model = new LoginForm();
        if ($model->load(Yii::$app->request->post())) {
            if ($model->login()) {
                $identity = Yii::$app->user->identity;
                AdminAccessLogService::recordLogin(
                    'success',
                    (int)$identity->id,
                    (string)$identity->username,
                    (string)$identity->email
                );
                UserService::setUserLoginInfo(\Yii::$app->user->id);

                return $this->goBack();
            }

            $auditIdentity = $model->getLoginAuditIdentity();
            AdminAccessLogService::recordLogin(
                'failure',
                $auditIdentity['id'],
                $auditIdentity['username'],
                $auditIdentity['email']
            );
        }

        return $this->render('login', [
            'model' => $model,
        ]);
    }

    public function actionUpdatePassword()
    {
        $model = new LoginForm();
        $model->setScenario('updatePassword');
        if ($model->load(Yii::$app->request->post()) && $model->login()) {
            p('kjkjkkkk');
            //UserService::setUserLoginInfo(\Yii::$app->user->id);
            //return $this->goBack();
        }

        return $this->renderAjax('update_password', [
            'model' => $model,
        ]);
    }

    public function actionLogout()
    {
        $identity = Yii::$app->user->identity;
        if ($identity) {
            AdminAccessLogService::recordLogout(
                (int)$identity->id,
                (string)$identity->username,
                (string)$identity->email
            );
        }

        Yii::$app->user->logout();

        return $this->goHome();
    }
}
