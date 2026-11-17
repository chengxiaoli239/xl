<?php

namespace backend\controllers;

use Yii;
use izyue\admin\controllers\LogController as BaseAdminLogController;
use izyue\admin\models\searchs\Log as LogSearch;
use yii\web\ForbiddenHttpException;
use yii\web\Response;

class AdminLogController extends BaseAdminLogController
{
    public function allowAction()
    {
        return ['params'];
    }

    public function beforeAction($action)
    {
        if ($action->id === 'params'
            && (Yii::$app->user->isGuest || !Yii::$app->user->can('/admin/log/view'))) {
            throw new ForbiddenHttpException('无权查看操作日志参数');
        }
        return parent::beforeAction($action);
    }

    public function actionIndex()
    {
        $searchModel = new LogSearch();
        $dataProvider = $searchModel->search(Yii::$app->request->getQueryParams());

        return $this->render('@backend/views/admin-log/index', [
            'dataProvider' => $dataProvider,
            'searchModel' => $searchModel,
        ]);
    }

    public function actionParams($id = 0, $type = 'gets')
    {
        if (!in_array($type, ['gets', 'posts'], true)) {
            Yii::$app->response->statusCode = 400;
            Yii::$app->response->format = Response::FORMAT_JSON;
            return ['success' => false, 'message' => '参数类型无效'];
        }

        $model = $this->findModel((int)$id);
        Yii::$app->response->format = Response::FORMAT_JSON;
        return ['success' => true, 'content' => (string)$model->$type];
    }
}
