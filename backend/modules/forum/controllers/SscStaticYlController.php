<?php

namespace backend\modules\forum\controllers;

use backend\service\StaticService;
use backend\service\UserSysPlansService;
use backend\service\statics\yl\ThreeComboYlService;
use backend\service\statics\yl\DoublePairYlService;
use backend\service\statics\yl\ThreeSameYlService;
use backend\service\statics\yl\FiveComboYlService;
use backend\service\statics\yl\FiveAllReverseYlService;
use backend\service\statics\yl\ThreeDistinctYlService;
use backend\service\statics\yl\ThreeIndefiniteYlService;
use backend\service\statics\yl\ThreeBrothersYlService;
use backend\service\statics\yl\FourSameYlService;
use backend\service\statics\yl\TwoComboYlService;
use common\service\CommonService;
use Yii;
use backend\models\SscStaticYl;
use backend\models\searchs\SscStaticYl as SscStaticYlSearch;
use backend\controllers\BaseController;
use yii\web\NotFoundHttpException;
use yii\filters\VerbFilter;
use yii\data\ArrayDataProvider;

/**
 * SscStaticYlController implements the CRUD actions for SscStaticYl model.
 */
class SscStaticYlController extends BaseController
{
    /**
     * @inheritdoc
     */
    public function behaviors()
    {
        return [
            'verbs' => [
                'class' => VerbFilter::className(),
                'actions' => [
                    'delete' => ['POST'],
                ],
            ],
        ];
    }

    /**
     * Lists all SscStaticYl models.
     * @return mixed
     */
    public function actionIndex()
    {
        $searchModel = new SscStaticYlSearch();
        $queryParams = Yii::$app->request->queryParams;
        $lottery_type = CommonService::getIndexLotteryType($this->_user_id, $queryParams);
        $queryParams['SscStaticYl']['status'] = 1;
        $type = $queryParams['SscStaticYl']['type'] ?? 2;
        $queryParams['SscStaticYl']['type'] = $type;

        $codeType = $queryParams['SscStaticYl']['code_type'] ?? 1;
        $codeTypeName = CommonService::getCodeTypeName($codeType);
        //p($codeTypeName);
        $lottery_types = UserSysPlansService::getMyLotteryTypes($this->_user_id);
        /*
        if(!$queryParams['SscStaticYl']['lottery_type']){
            $lottery_type = $lottery_types[0]['lottery_type'];
        }else{
            $lottery_type = $queryParams['SscStaticYl']['lottery_type'];
        }
        */
        $queryParams['SscStaticYl']['lottery_type'] = $lottery_type;

        $comboServices = [
            DoublePairYlService::TYPE => DoublePairYlService::class,
            ThreeSameYlService::TYPE => ThreeSameYlService::class,
            ThreeComboYlService::TYPE => ThreeComboYlService::class,
            FiveComboYlService::TYPE => FiveComboYlService::class,
            FiveAllReverseYlService::TYPE => FiveAllReverseYlService::class,
            ThreeDistinctYlService::TYPE => ThreeDistinctYlService::class,
            ThreeIndefiniteYlService::TYPE => ThreeIndefiniteYlService::class,
            ThreeBrothersYlService::TYPE => ThreeBrothersYlService::class,
            FourSameYlService::TYPE => FourSameYlService::class,
            TwoComboYlService::TYPE => TwoComboYlService::class,
        ];
        $comboCodeTypes = [6 => 11, 7 => 12, 8 => 13, 9 => 14, 10 => 15, 11 => 16, 12 => 17, 13 => 18, 14 => 19, 20 => 20];
        if (isset($comboServices[(int)$type])) {
            $comboService = $comboServices[(int)$type];
            $periods = $comboService::normalizePeriods(Yii::$app->request->get('periods', $comboService::DEFAULT_PERIODS));
            $codeFilter = trim((string)Yii::$app->request->get('code', ''));
            $result = $comboService::getStatistics($lottery_type, $periods, $codeFilter);
            $dataProvider = new ArrayDataProvider([
                'allModels' => $result['statistics'],
                'pagination' => false,
                'sort' => [
                    'attributes' => ['code', 'current_miss', 'last_time_miss', 'max_miss', 'hit_count'],
                    'defaultOrder' => ['current_miss' => SORT_DESC],
                ],
            ]);

            return $this->render('three_combo', [
                'lottery_types' => $lottery_types,
                'lottery_type' => $lottery_type,
                'code_type' => $comboCodeTypes[(int)$type],
                'combo_type' => (int)$type,
                'periods' => $result['periods'],
                'codeFilter' => $codeFilter,
                'dataProvider' => $dataProvider,
            ]);
        }

        $dataProvider = $searchModel->search($queryParams);

        $view = $type == 2 ? 'index' : 'indexs';
        //p($view,0);
        return $this->render($view, [
            'lottery_types' => $lottery_types,
            'lottery_type' => $lottery_type,
            'code_type' => $codeType,
            'searchModel' => $searchModel,
            'codeTypeName' => $codeTypeName,
            'dataProvider' => $dataProvider,
        ]);
    }

    /**
     * @desc 单个号码统计
     * @return array|string
     */
    public function actionGetValStatic(){
        \Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
        $post = \Yii::$app->request->post();
        $type = $post['type'] ? $post['type'] : 4;
        $lottery_type = $post['lottery_type'] ? $post['lottery_type'] : 5;

        $rst = StaticService::getValStatic($post['val'], $type, $lottery_type);

        return $rst;
    }

    /**
     * @desc 号码类型统计
     * @return array|string
     */
    public function actionGetCodeTypeStatic(){
        \Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
        $post = \Yii::$app->request->post();
        $lottery_type = $post['lottery_type'] ? $post['lottery_type'] : 5;

        $rst = StaticService::getCodeTypeStatic($post['val'], $lottery_type);

        return $rst;
    }

    /**
     * @desc 表单页，遗漏、利润功能查询
     * @return array
     */
    public function actionQuery(){
        \Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
        $post = \Yii::$app->request->post();
        $rst = StaticService::queryCodeTypeStatic($post, $post['type']);

        return $rst;
    }

    /**
     * @desc 表单页，遗漏、利润功能查询
     * @return array
     */
    public function actionQueryProfits(){
        \Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
        $post = \Yii::$app->request->post();
        $rst = StaticService::queryCodeTypeProfits($post, $post['static_type']);

        return $rst;
    }

    /**
     * Displays a single SscStaticYl model.
     * @param integer $id
     * @return mixed
     * @throws NotFoundHttpException if the model cannot be found
     */
    public function actionView($id)
    {
        return $this->render('view', [
            'model' => $this->findModel($id),
        ]);
    }

    /**
     * Creates a new SscStaticYl model.
     * If creation is successful, the browser will be redirected to the 'view' page.
     * @return mixed
     */
    public function actionCreate()
    {
        $model = new SscStaticYl();

        if ($model->load(Yii::$app->request->post()) && $model->save()) {
            return $this->redirect(['view', 'id' => $model->id]);
        }

        return $this->render('create', [
            'model' => $model,
        ]);
    }

    /**
     * Updates an existing SscStaticYl model.
     * If update is successful, the browser will be redirected to the 'view' page.
     * @param integer $id
     * @return mixed
     * @throws NotFoundHttpException if the model cannot be found
     */
    public function actionUpdate($id)
    {
        $model = $this->findModel($id);

        if ($model->load(Yii::$app->request->post()) && $model->save()) {
            return $this->redirect(['view', 'id' => $model->id]);
        }

        return $this->render('update', [
            'model' => $model,
        ]);
    }

    /**
     * Deletes an existing SscStaticYl model.
     * If deletion is successful, the browser will be redirected to the 'index' page.
     * @param integer $id
     * @return mixed
     * @throws NotFoundHttpException if the model cannot be found
     */
    public function actionDelete($id)
    {
        $this->findModel($id)->delete();

        return $this->redirect(['index']);
    }

    /**
     * Finds the SscStaticYl model based on its primary key value.
     * If the model is not found, a 404 HTTP exception will be thrown.
     * @param integer $id
     * @return SscStaticYl the loaded model
     * @throws NotFoundHttpException if the model cannot be found
     */
    protected function findModel($id)
    {
        if (($model = SscStaticYl::findOne($id)) !== null) {
            return $model;
        }

        throw new NotFoundHttpException('The requested page does not exist.');
    }
}
