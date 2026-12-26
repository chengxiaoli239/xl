<?php

namespace backend\modules\forum\controllers;

use backend\controllers\BaseController;
use backend\service\clients\ClientLogService;
use common\models\AdminModel;
use Yii;
use yii\web\ForbiddenHttpException;
use yii\web\MethodNotAllowedHttpException;

class ClientLogController extends BaseController
{
    public function allowAction()
    {
        return ['index'];
    }

    public function actionIndex()
    {
        Yii::$app->response->headers->set('Cache-Control', 'private, no-store');
        $user = Yii::$app->user->identity;
        if (!$user || (int)$user->id !== 1 || (int)$user->status !== AdminModel::STATUS_ACTIVE
            || !isset($user->user_type) || (int)$user->user_type !== AdminModel::USER_TYPE_SUPER_ADMIN) {
            throw new ForbiddenHttpException('仅超级管理员可查看客户端日志');
        }
        if (!Yii::$app->request->isGet) {
            throw new MethodNotAllowedHttpException('请使用 GET');
        }
        $filters = array_fill_keys(['uid', 'level', 'date', 'q', 'before'], '');
        $error = '';
        foreach ($filters as $key => $_) {
            $value = Yii::$app->request->get($key, '');
            if (!is_string($value) || mb_strlen($value) > 80) {
                $error = '请检查筛选条件，关键词最多 80 字。';
                break;
            }
            $filters[$key] = trim($value);
        }
        $date = $filters['date'];
        if (($filters['uid'] !== '' && !ctype_digit($filters['uid']))
            || ($filters['before'] !== '' && !ctype_digit($filters['before']))
            || ($filters['level'] !== '' && !isset(ClientLogService::LEVELS[$filters['level']]))
            || ($date !== '' && (!preg_match('/^\d{4}-\d\d-\d\d$/D', $date) || date('Y-m-d', strtotime($date)) !== $date))) {
            $error = '请检查 UID、日志级别和日期。';
        }
        $rows = [];
        $more = false;
        if ($error === '') {
            try {
                [$rows, $more] = ClientLogService::search($filters);
            } catch (\Throwable $e) {
                $error = '日志存储暂不可用，请稍后刷新。';
                Yii::$app->response->statusCode = 503;
            }
        }
        return $this->render('index', compact('rows', 'more', 'filters', 'error'));
    }
}
