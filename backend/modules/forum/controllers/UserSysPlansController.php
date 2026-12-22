<?php

namespace backend\modules\forum\controllers;

use backend\models\ImportPlanCodes;
use backend\models\BettingRecords;
use backend\models\PlanPeriodProfits;
use backend\models\PlanStaticProfits;
use backend\models\TzSystems;
use backend\models\TzSystemsAuth;
use backend\models\TzSystemsUsers;
use backend\service\BetService;
use backend\service\HN0898Service;
use backend\service\numbers\DynamicFilterService;
use backend\service\NumService;
use backend\service\PlanCopyService;
use backend\service\StaticService;
use backend\service\TzService;
use backend\service\UserService;
use backend\service\UserSysPlansService;
use backend\service\PlanProfitStatGroupService;
use common\service\CommonService;
use common\models\AdminModel;
use common\service\jobs\plan\UserPlanBetJob;
use common\service\ssc\filterCode\FenLiShu;
use common\service\ssc\QihaoService;
use common\tools\Tool_Common;
use Yii;
use backend\models\UserSysPlans;
use backend\models\searchs\UserSysPlans as UserSysPlansSearch;
use backend\controllers\BaseController;
use yii\helpers\ArrayHelper;
use yii\helpers\Json;
use yii\web\NotFoundHttpException;
use yii\filters\VerbFilter;
use yii\web\Response;
use yii\data\ActiveDataProvider;

/**
 * UserSysPlansController implements the CRUD actions for UserSysPlans model.
 */
class UserSysPlansController extends BaseController
{
    private const COPY_SESSION_KEY = 'user-sys-plans.copy-preview';

    public function beforeAction($action)
    {
        if ($action->id === 'copy-plan') {
            Yii::$app->request->enableCsrfValidation = true;
        }

        return parent::beforeAction($action);
    }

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
                    'create-profit-stat-group' => ['POST'],
                    'delete-profit-stat-group' => ['POST'],
                    'assign-profit-stat-group' => ['POST'],
                    'remove-plan-profit-stat-group' => ['POST'],
                    'copy-plan' => ['POST'],
                ],
            ],
        ];
    }

    /**
     * Lists all UserSysPlans models.
     * @return mixed
     */
    public function actionIndex()
    {
        $searchModel = new UserSysPlansSearch();
        $queryParams = Yii::$app->request->queryParams;

        $lottery_types = UserSysPlansService::getMyLotteryTypes($this->_user_id);

        /*
        if(!$queryParams['UserSysPlans']['lottery_type']){
            $lottery_type = $lottery_types[0]['lottery_type'];
        }else{
            $lottery_type = $queryParams['UserSysPlans']['lottery_type'];
        }
        */

        $lottery_type = CommonService::getIndexLotteryType($this->_user_id, $queryParams);

        $queryParams['UserSysPlans']['lottery_type'] = $lottery_type;

        if($this->_user_id !== 1){ # 超级管理员
            $queryParams['UserSysPlans']['uid'] = $this->_user_id;
        }
        $dataProvider = $searchModel->search($queryParams);

        // Calculate total profits
        $totalProfits = 0;
        foreach ($dataProvider->models as $model) {
            // Get profits from PlanStaticProfits table
            $currentProfits = PlanStaticProfits::find()
                ->select(['cut_profits'])
                ->where(['plan_id' => $model->id])
                ->scalar() ?: 0.00;
            $totalProfits += $currentProfits;
            Tool_Common::log('/plan/'.__FUNCTION__, 'INFO', '计划统计利润', [
                'uid'=>$this->_user_id,
                'plan_id'=>$model->id,
                'currentProfits'=>$currentProfits,
                'totalProfits'=>$totalProfits,
            ]);
        }

        $myTzTypes = UserSysPlansService::getMyTzTypes($this->_user_id, $lottery_type);
        $tipTxt = '';

        $TzSystemsUsers = TzSystemsUsers::find()
            ->where(['uid' => $this->_user_id, 'status' => 1])
            ->andWhere(['>', 'expire_time', 0])
            ->orderBy(['expire_time' => SORT_ASC])
            ->one();
        if(!empty($TzSystemsUsers) && $TzSystemsUsers->uid != 1 and $TzSystemsUsers->expire_time<(time()+1800)){
            $tipTxt = "<div >你账号即将过期，为了不影响使用，请提前续费[".date('Y-m-d H:i', $TzSystemsUsers->expire_time)."]</font></div>";
        }

        //$view = $this->_user_id !== 1 ? 'index' : 'index_admin';
        $statOwnerUid = PlanProfitStatGroupService::resolveStatOwnerUid($this->_user_id, $searchModel->account ?: null);
        $profitStatGroupsUi = [];
        $statGroupOptions = [];
        $currentIdsNorm = '';
        if (!empty($queryParams['UserSysPlans']['ids'])) {
            $currentIdsNorm = PlanProfitStatGroupService::normalizeIdsString($queryParams['UserSysPlans']['ids']);
        }
        if ($statOwnerUid !== null) {
            foreach (PlanProfitStatGroupService::getGroups($statOwnerUid, $lottery_type) as $g) {
                $pids = PlanProfitStatGroupService::getGroupPlanIds($g->id);
                $idsNorm = PlanProfitStatGroupService::normalizeIdsString(implode(',', $pids));
                $statGroupOptions[$g->id] = $g->name . ' (' . count($pids) . '/' . PlanProfitStatGroupService::MAX_PLANS_PER_GROUP . ')';
                $profitStatGroupsUi[] = [
                    'id' => $g->id,
                    'name' => $g->name,
                    'plan_count' => count($pids),
                    'total_profit' => PlanProfitStatGroupService::sumCutProfitsForPlans($pids),
                    'ids_normalized' => $idsNorm,
                    'filter_active' => $currentIdsNorm !== '' && $currentIdsNorm === $idsNorm,
                ];
            }
        }
        $planGroupUiByPlanId = [];
        if ($statOwnerUid !== null && $dataProvider->models) {
            $planIdsPage = [];
            foreach ($dataProvider->models as $m) {
                $planIdsPage[] = (int) $m->id;
            }
            $pgMap = PlanProfitStatGroupService::getPlanGroupMap($statOwnerUid, $lottery_type, $planIdsPage);
            $groupIdsNorm = [];
            foreach ($profitStatGroupsUi as $row) {
                $groupIdsNorm[$row['id']] = $row['ids_normalized'];
            }
            foreach ($pgMap as $pid => $info) {
                $gid = $info['id'];
                $planGroupUiByPlanId[$pid] = [
                    'name' => $info['name'],
                    'group_id' => $gid,
                    'ids_normalized' => $groupIdsNorm[$gid] ?? '',
                ];
            }
        }
        $statIndexBase = ['/forum/user-sys-plans/index', 'UserSysPlans[lottery_type]' => $lottery_type];
        if ($searchModel->account !== null && $searchModel->account !== '') {
            $statIndexBase['UserSysPlans[account]'] = $searchModel->account;
        }

        $copyTargetAccounts = [];
        if ((int)$this->_user_id === 1) {
            $copyTargetAccounts = ArrayHelper::map(
                AdminModel::find()
                    ->select(['id', 'username'])
                    ->where(['status' => AdminModel::STATUS_ACTIVE])
                    ->andWhere(['<>', 'id', 1])
                    ->orderBy(['username' => SORT_ASC])
                    ->asArray()
                    ->all(),
                'id',
                'username'
            );
        }

        $data = [
            'lottery_types' => $lottery_types,
            'lottery_type' => $lottery_type,
            'searchModel' => $searchModel,
            'dataProvider' => $dataProvider,
            'myTzTypes' => $myTzTypes,
            'all_profits' => $totalProfits, // Pass total profits to view
            'ids' => $queryParams['UserSysPlans']['ids']??'',
            'tipTxt' => $tipTxt,
            'statOwnerUid' => $statOwnerUid,
            'profitStatGroupsUi' => $profitStatGroupsUi,
            'statGroupOptions' => $statGroupOptions,
            'statIndexBase' => $statIndexBase,
            'planGroupUiByPlanId' => $planGroupUiByPlanId,
            'currentIdsNorm' => $currentIdsNorm,
            'copyTargetAccounts' => $copyTargetAccounts,
        ];

        return $this->render('index', $data);
    }

    public function actionCopyPlan()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        if ((int)Yii::$app->user->id !== 1) {
            Yii::$app->response->statusCode = 403;
            return ['status' => 403, 'message' => '仅超级管理员可以复制计划'];
        }

        try {
            $request = Yii::$app->request;
            $session = Yii::$app->session;
            // 保留旧的单条 API 调用兼容性，后台页面使用预检/确认流程。
            if (!$request->post('step') && $request->post('source_plan_id')) {
                $copy = PlanCopyService::copyPlan(
                    (int)$request->post('source_plan_id'),
                    (int)$request->post('target_uid')
                );
                return [
                    'status' => 200,
                    'message' => '计划复制成功，新计划为关闭的测试计划',
                    'data' => [
                        'plan_id' => (int)$copy->id,
                        'account' => (string)$copy->account,
                        'status' => (int)$copy->status,
                    ],
                ];
            }
            if ($request->post('step') === 'preview') {
                $ids = $request->post('source_plan_ids');
                $targetUid = PlanCopyService::validateId($request->post('target_uid'));
                if (!is_array($ids) || $targetUid === null) {
                    throw new \DomainException('请选择源计划和目标账号');
                }
                $preview = PlanCopyService::previewPlans($ids, $targetUid);
                if ($preview['errors']) {
                    return ['status' => 400, 'message' => implode('；', $preview['errors'])];
                }
                $token = Yii::$app->security->generateRandomString();
                $session->set(self::COPY_SESSION_KEY, [
                    'token' => $token,
                    'expires' => time() + 600,
                    'ids' => $ids,
                    'target_uid' => $targetUid,
                    'preview' => $preview,
                ]);
                return ['status' => 200, 'data' => $preview + ['token' => $token]];
            }

            $token = $request->post('token');
            $pending = $session->get(self::COPY_SESSION_KEY);
            if ($request->post('step') !== 'confirm' || !is_string($token) || !$pending
                || $pending['expires'] <= time() || !hash_equals($pending['token'], $token)) {
                throw new \DomainException('预检已失效，请重新预检');
            }
            if (isset($pending['result'])) {
                return $pending['result'];
            }

            $copies = PlanCopyService::copyPlans($pending['ids'], $pending['target_uid'], $pending['preview']);
            $plans = [];
            foreach ($copies as $sourceId => $copy) {
                $plans[] = ['source_plan_id' => $sourceId, 'plan_id' => (int)$copy->id];
            }
            $pending['result'] = [
                'status' => 200,
                'message' => '已复制 ' . count($plans) . ' 条计划，新计划均为关闭的测试计划',
                'data' => [
                    'account' => $pending['preview']['account'],
                    'plans' => $plans,
                ],
            ];
            if (count($plans) === 1) {
                $pending['result']['data']['plan_id'] = $plans[0]['plan_id'];
            }
            $session->set(self::COPY_SESSION_KEY, $pending);
            return $pending['result'];
        } catch (\Throwable $e) {
            Yii::warning([
                'exception' => get_class($e->getPrevious() ?? $e),
                'target_uid' => $pending['target_uid'] ?? $targetUid ?? null,
            ], __METHOD__);
            return [
                'status' => 400,
                'message' => $e instanceof \DomainException ? $e->getMessage() : '计划复制失败，请稍后重试',
            ];
        }
    }

    /**
     * Displays a single UserSysPlans model.
     * @param string $id
     * @return mixed
     * @throws NotFoundHttpException if the model cannot be found
     */
    public function actionView($id)
    {
        return $this->render('view', [
            'model' => $this->findModel($id, \Yii::$app->user->id),
        ]);
    }

    /**
     * @desc 三定的tz_type跟
     * Creates a new UserSysPlans model.
     * If creation is successful, the browser will be redirected to the 'view' page.
     * @return mixed
     */
    public function actionCreate($tz_type='')
    {
        $model = new UserSysPlans();
        $queryParams = \Yii::$app->request->queryParams;

        $playway = BetService::getPlaywayByTzType($tz_type);

        $lottery_types = UserSysPlansService::getMyLotteryTypes($this->_user_id);
        if($this->_post){
            $this->_post['UserSysPlans']['lottery_type'] = $queryParams['lottery_type'];
        }

        UserSysPlansService::preOpData($this->_post, $this->_user_id);
        if ($model->load($this->_post) && $this->savePlanWithAccountValidation($model)) {
            if(in_array($model->tz_type, \Yii::$app->params['IMPORT_CODES_TYPES']) && $model->id){ # 导入号码保存
                $codesSaved = UserSysPlansService::saveImportCodesTxt($model->id, $this->_post['UserSysPlans']['import_codes_txts'], (int)($this->_post['UserSysPlans']['change_per'][0] ?? 0), $this->_user_id);
                if(!$codesSaved){
                    throw_info('导入号码保存失败，计划ID：'.$model->id);
                }
            }
            if($model->status == 1) {
                UserSysPlansService::enableAutoLoginForRealPlan($model);
                if((int)$model->is_batch_simulate === 0){
                    list($currentKjQiHao, $qiHao) = QihaoService::getKjQiHao($model->lottery_type); # 期号数据
                    push_queue_fast(UserPlanBetJob::class, ['plan_id' => $model->id, 'qiHao' => $qiHao, 'business_id' => $model->id, 'msg' => '创建计划']);
                }
            }
            return $this->redirect(['index', 'UserSysPlans[lottery_type]'=>$queryParams['lottery_type']]);
        }
        $tz_sites_Arr = TzService::getTzSites($this->_user_id);
        $plan_types = TzService::getTzPlanTypes();

        ############################ 排除参数开始 #############################
        # 1、排除前x期
        $model->is_filter = 0;
        $model->filter_xQ_before = ''; # x期
        $model->filter_pos1 = []; # 位置选项
        $model->filter_pos2 = []; # 位置选项

        # 2、排除前x天同期
        $model->is_filter_date = 0;
        $model->filter_xD_before = ''; # x天
        $model->filter_date_pos1 = []; # 位置选项
        $model->filter_date_pos2 = []; # 位置选项

        # 3、排除前期号
        $model->is_filter_qihao = 0;

        # 5、动态过滤
        $model->is_filter_dynamic = 0;
        # 分离数
        $model->fenli_shu_code = [0=>'']; #
        $model->fenli_shu_sel = [current(FenLiShu::getTypeOptions((int)$playway))];
        ############################ 排除参数结束 #############################

        $model->nums = UserSysPlansService::getDefaultTzNums($tz_type);
        $model->status = $model->status ? 1 : 0;
        $model->playway = $playway;
        $model->is_test = 0;
        $model->take_profits = 100000;
        $model->stop_loss = 100000;
        $model->single = in_array($tz_type, [27, 30, 17, 36, 37]) ? 1 : 0.1;
        $model->tz_type = $tz_type;
        $model->buy_type = 0;
        $model->plan_type = 0;
        $defaultSiteId = UserService::getUserDefaultSite($this->_user_id);
        $model->tz_sites = [$defaultSiteId];
        $model->start_qihao = HN0898Service::getQihao($queryParams['lottery_type']);

        $is_filters = [1=>'是'];
        $filter_pos1 = NumService::$pos_to_desc;
        $filter_pos2 = NumService::$pos_to_desc;
        $code_filter_types = NumService::get_code_filter_types();
        $filter_dynamic_typesArr = NumService::getDynamicType($playway);  # 动态过滤1
        $data =  [
            'model' => $model,
            'tz_type' => $tz_type,
            'lottery_type' => $queryParams['lottery_type'],
            'playway' => $playway,
            'plan_types' => $plan_types,
            'tz_sites_Arr' => $tz_sites_Arr,

            ############################ 排除参数开始 #############################
            # 1、排除前x期
            'is_filters' => $is_filters,
            'filter_pos1' => $filter_pos1,
            'filter_pos2' => $filter_pos2,

            # 2、排除前x天内同期
            'is_filter_dates' => $is_filters,
            'filter_date_pos1' => $filter_pos1,
            'filter_date_pos2' => $filter_pos2,
            'lottery_types' => $lottery_types,

            # 4、动态过滤
            'is_filter_dynamic' => $is_filters,
            'filter_dynamic_typesArr' => $filter_dynamic_typesArr,
            'filter_dynamic_types2' => DynamicFilterService::DYNAMIC_FILTER_TYPES,

            'code_filter_types' => $code_filter_types, # 排除类型

            # 2、排除前x天内同期
            'is_filter_qihaos' => $is_filters,
            ############################ 排除参数结束 #############################
        ];
        $data = array_merge($data, UserSysPlansService::getSysPlansTypeDatas($playway, $tz_type));
        //p($data);

        return $this->render('create',$data);
    }

    /**
     * 更新备注
     * @return
     */
    public function actionUpdateDesc()
    {
        \Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
        $model = UserSysPlans::findOne($this->_post['id']);
        if(!empty($model)){
            $attrs = [
                'remark' => $this->_post['remark'],
                'updated_at' => time(),
            ];
            $model->setAttributes($attrs, false);
            if(!$model->save()){
                //p($model->getErrors());
            }
        }

        return ['status'=>200, 'msg'=>'操作成功'];
    }

    /**
     * Updates an existing UserSysPlans model.
     * If update is successful, the browser will be redirected to the 'view' page.
     * @param string $id
     * @return mixed
     * @throws NotFoundHttpException if the model cannot be found
     */
    public function actionUpdate($id)
    {
        $model = $this->findModel($id, \Yii::$app->user->id);

        UserSysPlansService::preOpData($this->_post, $this->_user_id, $id);
        $this->_post['update_time'] = date('Y-m-d H:i:s');
        //p([$this->_post, $model->load($this->_post), $model->attributes, $model->save()]);
        if ($model->load($this->_post) && $this->savePlanWithAccountValidation($model)) {
            //p([$this->_post, $model->load($this->_post), \Yii::$app->params['IMPORT_CODES_TYPES'], $model->attributes], 0);
            if(in_array($model->tz_type, \Yii::$app->params['IMPORT_CODES_TYPES']) && $model->id){ # 导入号码保存
                $codesSaved = UserSysPlansService::saveImportCodesTxt($model->id, $this->_post['UserSysPlans']['import_codes_txts'], (int)($this->_post['UserSysPlans']['change_per'][0] ?? 0), $this->_user_id);
                if(!$codesSaved){
                    throw_info('导入号码保存失败，计划ID：'.$model->id);
                }
            }
            if((int)$model->is_batch_simulate === 1){
                # 重跑历史回测时只清理回测记录，保留真实和连续模拟记录。
                $deleteWhere = [
                    'plan_id'=>(int)$model->id,
                    'is_simulate'=>1,
                    'is_batch_simulate'=>1,
                ];
                $rst_delete = BettingRecords::deleteAll($deleteWhere);
                Tool_Common::log('/data/'.__FUNCTION__, 'INFO', '历史回测重置', ['plan_id'=>$model->id, 'delete_where'=>$deleteWhere, 'rst_delete'=>$rst_delete]);
            }

            if($model->status == 1){
                UserSysPlansService::enableAutoLoginForRealPlan($model);
                if((int)$model->is_batch_simulate === 0){
                    list($currentKjQiHao, $qiHao) = QihaoService::getKjQiHao($model->lottery_type); # 期号数据
                    push_queue_fast(UserPlanBetJob::class, ['plan_id'=>$model->id, 'qiHao'=>$qiHao, 'business_id'=>$model->id, 'msg'=>'创建计划']);
                }
            }
            return $this->redirect(['index', 'UserSysPlans[lottery_type]'=>$model->lottery_type]);
        }
        $tz_sites_Arr = TzService::getTzSites($this->_user_id);
        $modelTzSites = array_values(array_filter(array_map('trim', explode(',', (string)$model->tz_sites)), 'strlen'));
        $missingTzSites = array_diff($modelTzSites, array_keys($tz_sites_Arr));
        if(!empty($missingTzSites)){
            $sites = TzSystems::find()->select(['id', 'name'])->where(['id'=>$missingTzSites, 'status'=>1])->asArray()->all();
            foreach($sites as $site){
                $tz_sites_Arr[$site['id']] = $site['name'];
            }
        }
        $model->tz_sites = $modelTzSites;
        if(in_array($model->tz_type, [22])){ # 和值、四定单双
            $model->hz_Arr = explode(',', $model->hz_Arr);
            /*
        }elseif (in_array($model->tz_type, [28])){
            if($model->hz_Arr){
                $jsons = json_decode($model->hz_Arr, true);
                foreach ($jsons as $key=>$v){
                    $model->$key = $v;
                }
            }
            */
        }elseif (in_array($model->tz_type, \Yii::$app->params['IS_XIAN'])){
            $hz_Arr_Data = json_decode($model->hz_Arr, true);
            $model->hz_Arr = $hz_Arr_Data['codes'];
        }elseif (in_array($model->tz_type, [18, 19, 20, 25, 27, 28, 29, 30, 31, 32, 33, 34])){
            $hz_Arr_Data = json_decode($model->hz_Arr, true);
            $where = ['plan_id'=>$model->id, 'status'=>1];
            if($this->_user_id != 1){
                $where['uid'] = $this->_user_id;
            }

            ############################ 排除参数开始 #############################
            # 1、排除前x期
            if(isset($hz_Arr_Data['filters'])){
                $filters=$hz_Arr_Data['filters'];
                $model->is_filter = $filters['is_filter'];
                $model->filter_xQ_before = $filters['filter_xQ_before'];
                $model->filter_pos1 = $filters['filter_pos1']; # 位置选项
                $model->start_qihao = $hz_Arr_Data['filters']['start_qihao'] ? : ''; # 模拟起始起始期号
                $model->filter_pos2 = $filters['filter_pos2']; # 位置选项
            }
            # 动态排除同位置号码
            if(isset($hz_Arr_Data['filters']['filter_type'])){
                $model->filter_type = $hz_Arr_Data['filters']['filter_type'];
                $model->filter_nums = $hz_Arr_Data['filters']['filter_nums'];
                $model->playway = $hz_Arr_Data['filters']['playway'];
                $model->filter_poses = $hz_Arr_Data['filters']['filter_poses'];
                $model->test_period_days = $hz_Arr_Data['filters']['test_period_days'] ? : '';
                $model->start_qihao = $hz_Arr_Data['filters']['start_qihao'] ? : '';
            }
            unset($hz_Arr_Data['filters']);

            # 动态过滤1
            if(isset($hz_Arr_Data['is_filter_dynamic'])){
                $model->is_filter_dynamic = (int)$hz_Arr_Data['is_filter_dynamic'];
                $model->filter_dynamic_types = $hz_Arr_Data['filter_dynamic_types'];
            }
            # 动态过滤2
            if(!empty($hz_Arr_Data['filter_dynamic_types2'])){
                $model->filter_dynamic_types2 = DynamicFilterService::getDynamicTypesForForm($hz_Arr_Data['filter_dynamic_types2']);
                $filter_dynamic_type2 = array_replace(DynamicFilterService::DYNAMIC_FILTER_TYPES, $model->filter_dynamic_types2);
                unset($hz_Arr_Data['filter_dynamic_types2']);
            }

            # 动态排除前x位号码

            # 2、排除前x天同期
            if(isset($hz_Arr_Data['filter_dates'])){
                $filter_dates=$hz_Arr_Data['filter_dates'];
                $model->is_filter_date = $filter_dates['is_filter_date'];
                $model->filter_xD_before = $filter_dates['filter_xD_before'];
                $model->filter_date_pos1 = $filter_dates['filter_date_pos1']; # 位置选项
                $model->filter_date_pos2 = $filter_dates['filter_date_pos2']; # 位置选项
            }
            unset($hz_Arr_Data['filter_dates']);

            # 3、排除期号为定位的，比如：058期，二定则排除：58XX
            if(isset($hz_Arr_Data['filter_qihaos'])){
                $filter_qihaos = $hz_Arr_Data['filter_qihaos'];
                $model->is_filter_qihao = $filter_qihaos['is_filter_qihao'];
            }
            unset($hz_Arr_Data['filter_qihaos']);
            ############################ 排除参数结束 #############################

            $model->change_per = [];
            //$codes = ImportPlanCodes::findAll($where)->codes;
            $ImportPlanCodes = ImportPlanCodes::find()->where($where)->asArray()->all();
            //p($ImportPlanCodes);
            if(!empty($ImportPlanCodes)){
                //$codes = ArrayHelper::getColumn($ImportPlanCodes, 'codes');
                foreach ($ImportPlanCodes as $k=>$ImportPlanCodesData){
                    $codes[$ImportPlanCodesData['plan_id_sort_key']] = str_replace('@', ' ', str_replace(',', '', $ImportPlanCodesData['codes']));
                }
                $model->change_per = $hz_Arr_Data['change_per'] ? [$hz_Arr_Data['change_per']] : [];
                $model->import_codes_txts = $codes;
            }
            foreach ($hz_Arr_Data as $key=>$val){
                switch (true){
                    case in_array($key, [
                        'hefen_pos1', 'hefen_pos2', 'hefen_pos3', 'hefen_pos4',
                        'no_fix_henfen_pos', 'no_fix_hefen_pos_2', 'no_fix_hefen_pos_3', 'fixed_sel_pos',
                        'fixed_pos_sel', 'ps_sel', 'log_sel', 'type_log', 'type_2log',
                        'type_2', 'type_3', 'type_4', 'type_22', 'type_2b', 'type_3b', 'type_4b', 'type_22b', 'type_3n_2b',
                        'arise_in_sel', 'odd_sel', 'even_sel', 'big_sel', 'small_sel',
                        'odd_pos', 'even_pos', 'big_pos', 'small_pos'
                    ]):
                        $model->$key = explode(',', $val);
                        break;
                    case $key == 'fenli_shu': # 分离数
                        $flsCodes = [];
                        $flsSels = [];
                        foreach ($hz_Arr_Data['fenli_shu']?:[] as $index=>$fls){
                            $flsCodes[] = $fls['code'];
                            $flsSels[] = $fls['type'];
                            $model->{"fenli_shu_sel_".$index} = $fls['type'];
                        }
                        $model->fenli_shu_sel = $flsCodes;
                        $model->fenli_shu_code = $flsCodes;
                        break;
                    default:
                        if($model->canSetProperty($key)){
                            $model->$key = $val;
                        }
                        //if(in_array($key, ['hz', 'p1', 'p2', 'p3', 'p4', 'p5', 'bet_while_miss', 'status_val', 'type_4ds', 'code1', 'code2', 'arise', 'type_4d', 'type_4s', 'hefen', 'no_fix_hefen', 'arise_in', 'xhenfen','singles_key', 'ps_1', 'ps_2'])){
                        break;

                }
            }
        }
        $plan_types = TzService::getTzPlanTypes();

        $is_filters = [1=>'是'];
        $filter_pos1 = NumService::$pos_to_desc;
        $filter_pos2 = NumService::$pos_to_desc;
        $code_filter_types = NumService::get_code_filter_types();
        $data =  [
            'model' => $model,
            'tz_type' => $model->tz_type,
            'playway' => $model->playway,
            'lottery_type' => $model->lottery_type,
            'plan_types' => $plan_types,
            'tz_sites_Arr' => $tz_sites_Arr,

            # 1、排除前x期
            'is_filters' => $is_filters,
            'filter_pos1' => $filter_pos1,
            'filter_pos2' => $filter_pos2,

            # 2、排除前x天内同期
            'is_filter_dates' => $is_filters,
            'filter_date_pos1' => $filter_pos1,
            'filter_date_pos2' => $filter_pos2,

            # 4、动态过滤
            'is_filter_dynamic' => $is_filters,
            'filter_dynamic_typesArr' => NumService::getDynamicType($model->playway), # 动态过滤1
            'filter_dynamic_types2' => $filter_dynamic_type2??DynamicFilterService::DYNAMIC_FILTER_TYPES, # 动态过滤2

            'code_filter_types' => $code_filter_types, # 排除类型
            # 2、排除前x天内同期
            'is_filter_qihaos' => $is_filters,
        ];
        $data = array_merge($data, UserSysPlansService::getSysPlansTypeDatas($model->playway, $model->tz_type));

        return $this->render('update',$data);
    }

    /**
     * 批量更新计划类型
     * @return array
     */
    public function actionBatchUpdatePlanType()
    {
        Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
        $post = Yii::$app->request->post();

        try {
            $ids = $post['ids'];
            $newPlanType = $post['newPlanType'];
            $newSingles = $post['newSingles'];

            foreach (UserSysPlans::find()->select(['id', 'hz_Arr'])->where(['id' => $ids])->each() as $selected) {
                if ((int)($post['betOpToWp'] ?? 0) === UserSysPlans::BET_DIRECT_F
                    && \backend\service\BetService::usesRecentPermutations($selected->hz_Arr)) {
                    return ['status' => 300, 'message' => '包含全倒过滤计划，不能将打盘口方向改为反'];
                }
                if (\backend\service\plans\ThreeIndefiniteTriggerRuntime::enabled($selected)) {
                    return ['status' => 300, 'message' => '包含三不定合单期入选计划，请单独编辑该计划的类型和梯度'];
                }
            }

            foreach ($ids as $id) {
                $model = UserSysPlans::findOne($id);
                if ($model) {
                    $codeHz = Json::decode($model->hz_Arr);
                    if($post['betOpToWp'] == UserSysPlans::BET_DIRECT_F){
                        $codeHz['bet_op_to_wp'] = UserSysPlans::BET_DIRECT_F;
                    }else{
                        $codeHz['bet_op_to_wp'] = UserSysPlans::BET_DIRECT_Z;
                    }
                    // 批量修改倍数
                    $codeHz['bet_op_to_wp_singles'] = isset($post['betOpToWpSingles']) && $post['betOpToWpSingles'] !== '' ? $post['betOpToWpSingles'] : '1';
                    $model->plan_type = $newPlanType;
                    $model->singles = $newSingles;
                    $model->hz_Arr = Json::encode($codeHz);
                    $model->save();
                }
            }

            return ['status' => 200, 'message' => '操作成功'];
        } catch (\Exception $e) {
            return ['status' => 500, 'message' => $e->getMessage()];
        }
    }

    /**
     * 获取计划的bet_op_to_wp_singles值
     * @return array
     */
    public function actionGetPlanBetOpToWpSingles()
    {
        Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
        $id = Yii::$app->request->post('id');

        try {
            $model = UserSysPlans::findOne($id);
            if ($model && $model->hz_Arr) {
                $codeHz = Json::decode($model->hz_Arr);
                $bet_op_to_wp_singles = isset($codeHz['bet_op_to_wp_singles']) ? $codeHz['bet_op_to_wp_singles'] : '1';
                return ['status' => 200, 'bet_op_to_wp_singles' => $bet_op_to_wp_singles];
            }
            return ['status' => 200, 'bet_op_to_wp_singles' => '1'];
        } catch (\Exception $e) {
            return ['status' => 500, 'bet_op_to_wp_singles' => '1', 'message' => $e->getMessage()];
        }
    }

    /**
     * @desc
     * @return string
     */
    public function actionNewQuickBet(){
        $model = new usersysplans();
        $queryParams = \yii::$app->request->queryParams;

        $lottery_types = UserSysPlansService::getMyLotteryTypes($this->_user_id);
        $playway = betservice::getplaywaybytztype($tz_type=38);

        if($this->_post){
            $this->_post['UserSysPlans']['lottery_type'] = $queryParams['lottery_type'];
        }
        $lottery_type = CommonService::getIndexLotteryType($this->_user_id, $queryParams);

        UserSysPlansService::preopdata($this->_post, $this->_user_id);
        if ($model->load($this->_post) && $model->save()) {
            if(in_array($tz_type, \yii::$app->params['import_codes_types']) && $model->id){ # 导入号码保存
                UserSysPlansService::saveimportcodestxt($model->id, $this->_post['usersysplans']['import_codes_txts'], (int)$this->_post['UserSysPlans']['change_per'][0], $this->_user_id);
            }
            return $this->redirect(['index', 'UserSysPlans[lottery_type]'=>$queryParams['lottery_type']]);
        }
        $tz_sites_arr = TzService::getTzSites($this->_user_id);
        $plan_types = TzService::getTzPlanTypes();

        ############################ 排除参数开始 #############################
        # 1、排除前x期
        $model->is_filter = 0;
        $model->filter_xQ_before = ''; # x期
        $model->filter_pos1 = []; # 位置选项
        $model->filter_pos2 = []; # 位置选项

        # 2、排除前x天同期
        $model->is_filter_date = 0;
        $model->filter_xD_before = ''; # x天
        $model->filter_date_pos1 = []; # 位置选项
        $model->filter_date_pos2 = []; # 位置选项

        ########### 新过滤快打 start #############
        UserSysPlansService::newKuaiDa($tz_type, $model, $lottery_type, $this->_user_id);
        ########### 新过滤快打 end #############

        # 2、排除前期号
        $model->is_filter_qihao = 0;

        # 5、动态过滤
        $model->is_filter_dynamic = 0;
        ############################ 排除参数结束 #############################

        $model->nums = usersysplansservice::getdefaulttznums($tz_type);
        $model->status = $model->status ? 1 : 0;
        $model->playway = $playway;
        $model->is_test = 0;
        $model->single = in_array($tz_type, [27, 30, 17, 36, 37]) ? 1 : 0.1;
        $model->tz_type = $tz_type;
        $model->buy_type = 0;
        $model->plan_type = 0;
        $model->tz_sites = userservice::getuserdefaultsite($this->_user_id);

        $is_filters = [1=>'是'];
        $filter_pos1 = NumService::$pos_to_desc;
        $filter_pos2 = NumService::$pos_to_desc;
        $data =  [
            'model' => $model,
            'tz_type' => $tz_type,
            'playway' => $playway,
            'plan_types' => $plan_types,
            'tz_sites_arr' => $tz_sites_arr,

            ############################ 排除参数开始 #############################
            # 1、排除前x期
            'is_filters' => $is_filters,
            'filter_pos1' => $filter_pos1,
            'filter_pos2' => $filter_pos2,

            # 2、排除前x天内同期
            'is_filter_dates' => $is_filters,
            'filter_date_pos1' => $filter_pos1,
            'filter_date_pos2' => $filter_pos2,
            'filter_dynamic_typesArr' => NumService::getDynamicType($playway),
            'lottery_types' => $lottery_types,
            'lottery_type' => $lottery_type,

            # 2、排除前x天内同期
            //'is_filter_qihaos' => $is_filters,
            ############################ 排除参数结束 #############################
        ];
        $data = array_merge($data, UserSysPlansService::getSysPlansTypeDatas($playway, $tz_type));
        return $this->render('create',$data);

    }

    /**
     * @desc 更新投注状态
     * @param $id
     * @param $status
     * @return \yii\web\Response
     */
    public function actionSwitchStatus($id,$status){
        \Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
        $rst = HN0898Service::updateSysPlansStatus($id, $status, $this->_user_id);
        if(($rst['status'] ?? 200) != 200){
            \Yii::$app->session->setFlash('error', $rst['msg'] ?? '计划状态更新失败');
        }

        return $this->redirect(['index', 'UserSysPlans[lottery_type]'=>$rst['lottery_type']]);
    }

    /**
     * @desc 批量更新状态
     * @param $id
     * @param $status
     * @return array
     */
    public function actionBatchSwitchStatus(): array
    {
        \Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
        $post = \Yii::$app->request->post();

        try {
            if($post['field'] == 'status'){
                foreach ($post['ids'] as $id){
                    $rst = HN0898Service::updateSysPlansStatus($id, $post['val'], $this->_user_id);
                    if(($rst['status'] ?? 200) != 200){
                        throw_info($rst['msg'] ?? '计划状态更新失败');
                    }
                }
            }else{
                $plansToEnableAutoLogin = [];
                if($post['field'] === 'is_test' && (int)$post['val'] === 0){
                    foreach ((array)$post['ids'] as $id){
                        $plan = $this->findModel($id, $this->_user_id);
                        $plan->is_test = 0;
                        $accountValidation = UserSysPlansService::validateRealPlanAccounts($plan);
                        if((int)($accountValidation['status'] ?? 300) !== 200){
                            throw_info('计划'.$plan->id.'：'.$accountValidation['msg']);
                        }
                        $plansToEnableAutoLogin[] = $plan;
                    }
                }
                HN0898Service::batchSwitchStatus($post['ids'], '\backend\models\UserSysPlans', $post['field'], $post['val'], $this->_user_id);
                foreach ($plansToEnableAutoLogin as $plan){
                    UserSysPlansService::enableAutoLoginForRealPlan($plan);
                }
            }
        }catch (\Exception $e){
            return ['status'=>300, 'msg'=>$e->getMessage()];
        }

        return ['status'=>200, 'msg'=>'操作成功'];
    }

    /**
     * @desc 计划列表 - 立即投注
     * @param $id
     * @return \yii\web\Response
     */
    public function actionTzNow($id){
        //\Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;

        $rst = BetService::userSysPlansTzNow($id, $this->_user_id);
        Tool_Common::log('actionTzNow', 'INFO', '计划列表 - 立即投注', ['rst'=>$rst]);

        return $this->redirect(['/forum/betting-records/index', 'BettingRecords[lottery_type]'=>$rst['lottery_type']]);
    }

    /**
     * @desc 计划列表 - 立即投注
     * @param $id
     * @return \yii\web\Response
     */
    public function actionChangeIp(){
        if($this->_user_id==1){
            $rst = BetService::changPoxyIp();
            Tool_Common::log('ChangeIp', 'INFO', '更换代理ip', ['rst'=>$rst]);
        }

        return $this->redirect(['/forum/user-sys-plans/index']);
    }


    /**
     * @desc 更新投注 购买方向
     * @param $id
     * @param $status
     * @return \yii\web\Response
     */
    public function actionSwitchBuyType($id,$status){
        \Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
        try {
            BetService::updateSysPlansBuyType($id, $status, $this->_account);
        } catch (\InvalidArgumentException $exception) {
            \Yii::$app->session->setFlash('error', $exception->getMessage());
        }

        return $this->redirect(['index']);
    }

    public function actionSwitchTest($id, $status){
        \Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
        $plan = $this->findModel($id, $this->_user_id);
        $newIsTest = (int)$plan->is_test === 1 ? 0 : 1;
        $plan->is_test = $newIsTest;
        $accountValidation = UserSysPlansService::validateRealPlanAccounts($plan);
        if((int)($accountValidation['status'] ?? 300) !== 200){
            \Yii::$app->session->setFlash('error', $accountValidation['msg']);
            return $this->redirect(['index', 'UserSysPlans[lottery_type]'=>$plan->lottery_type]);
        }

        try {
            $rst = HN0898Service::updateStatus($id, '\backend\models\UserSysPlans', 'is_test', $newIsTest);
        } catch (\InvalidArgumentException | \RuntimeException $exception) {
            $rst = ['status' => 300, 'msg' => $exception->getMessage()];
        }
        if((int)($rst['status'] ?? 300) !== 200){
            \Yii::$app->session->setFlash('error', $rst['msg'] ?? '计划类型更新失败');
        }elseif($newIsTest === 0){
            UserSysPlansService::enableAutoLoginForRealPlan($plan);
        }

        return $this->redirect(['index', 'UserSysPlans[lottery_type]'=>$plan->lottery_type]);
    }

    /**
     * @desc 更新投注 购买方向
     * @param $status
     * @return \yii\web\Response
     */
    public function actionOpenPlanBetStatus(){ # open-plan-bet-status
        \Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
        $post = \Yii::$app->request->post();
        $id = $post['id'];
        $rst = UserSysPlansService::openPlanBetStatus($id, $this->_user_id);

        return $rst;
    }
    /**
     * @desc 重新计算止盈止损计划盈利点
     * @param $id
     * @param $type 1某个计划盈利归零2所有下注就盈利归零
     * @return \yii\web\Response|array
     */
    public function actionReCalculateProfits($id='', $type=1){
        \Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;

        if($type==2){
            $rst = BetService::reCalculateAllBettingRecords($this->_user_id);
            $rstIndex = ['index'];
        }else{
            $rst = BetService::reCalculateProfits($id, $this->_user_id);
            $rstIndex = ['index', 'UserSysPlans[lottery_type]'=>$rst['lottery_type']];
        }
        $TzSystemsUsers = TzSystemsUsers::findOne(['uid'=>$this->_user_id]);
        list($code, $current_profits) = UserService::updateUserProfits($TzSystemsUsers);
        if($type==2){
            return ['status'=>200, 'msg'=>'操作成功'];
        }

        return $this->redirect($rstIndex);
    }

    /**
     * @desc 表单页，遗漏、利润功能查询
     * @return array
     */
    public function actionQuickBet(){
        \Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
        $post = \Yii::$app->request->post();
        $rst = UserSysPlansService::newQuickBet($post, $this->_user_id, $post['code_type']);

        return $rst;
    }

    /**
     * Deletes an existing UserSysPlans model.
     * If deletion is successful, the browser will be redirected to the 'index' page.
     * @param string $id
     * @return mixed
     * @throws NotFoundHttpException if the model cannot be found
     */
    public function actionDelete($id)
    {
        $plan = $this->findModel($id, \Yii::$app->user->id);
        $transaction = UserSysPlans::getDb()->beginTransaction();
        try {
            if ($plan->delete() === false || !UserSysPlansService::deleteOnePlanDatas((int)$plan->id, (int)$plan->uid)) {
                throw new \RuntimeException('计划删除失败，请刷新后重试');
            }
            $transaction->commit();
        } catch (\Throwable $exception) {
            $transaction->rollBack();
            throw $exception;
        }

        if (Yii::$app->request->isAjax) {
            Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
            return ['success' => true];
        }
        return $this->redirect(['index']);
    }

    /**
     * Finds the UserSysPlans model based on its primary key value.
     * If the model is not found, a 404 HTTP exception will be thrown.
     * @param string $id
     * @return UserSysPlans the loaded model
     * @throws NotFoundHttpException if the model cannot be found
     */
    protected function findModel($id, $uid)
    {
        if($uid == 1){
            $where = ['id'=>$id];
        }else{
            $where = ['id'=>$id, 'uid'=>$this->_user_id];
        }
        if (($model = UserSysPlans::findOne($where)) !== null) {
            return $model;
        }

        throw new NotFoundHttpException(Yii::t('app', 'The requested page does not exist.'));
    }

    private function savePlanWithAccountValidation(UserSysPlans $model): bool
    {
        $accountValidation = UserSysPlansService::validateRealPlanAccounts($model);
        if((int)($accountValidation['status'] ?? 300) !== 200){
            $model->addError('tz_sites', $accountValidation['msg']);
            return false;
        }

        $oldHz = json_decode((string)$model->getOldAttribute('hz_Arr'), true) ?: [];
        if (!$model->isNewRecord && (\backend\service\plans\ThreeIndefiniteTriggerRuntime::enabled($model)
            || isset($oldHz[\backend\service\plans\ThreeIndefiniteTriggerService::STATE_KEY]))) {
            if (!$model->validate()) {
                return false;
            }
            try {
                return \backend\service\plans\ThreeIndefiniteTriggerRuntime::saveMutation($model);
            } catch (\InvalidArgumentException | \RuntimeException $exception) {
                $model->addError('hz_Arr', $exception->getMessage());
                return false;
            }
        }
        return $model->save();
    }

    /**
     * 计划每期盈利记录（分页）
     * @param string $id 计划id
     * @return string
     */
    public function actionPeriodProfits($id)
    {
        $plan = $this->findModel($id, \Yii::$app->user->id);
        $query = PlanPeriodProfits::find()
            ->where(['plan_id' => $plan->id])
            ->orderBy(['id' => SORT_DESC]);
        $dataProvider = new ActiveDataProvider([
            'query' => $query,
            'pagination' => [
                'pageSize' => 20,
                'pageParam' => 'page',
                'pageSizeParam' => 'per-page',
            ],
        ]);
        $currentProfits = PlanStaticProfits::find()
            ->select(['cut_profits'])
            ->where(['plan_id' => $plan->id])
            ->scalar();
        $currentProfits = $currentProfits !== null && $currentProfits !== '' ? (float) $currentProfits : 0.00;
        return $this->render('period-profits', [
            'plan' => $plan,
            'dataProvider' => $dataProvider,
            'currentProfits' => $currentProfits,
        ]);
    }

    public function actionCreateFromSuggestion()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;

        try {
            $suggestion = Yii::$app->request->post();

            $model = new UserSysPlans();
            $model->attributes = $suggestion;
            $model->uid = Yii::$app->user->id;
            if(trim((string)$model->tz_sites) === ''){
                $model->tz_sites = UserService::getUserDefaultSite($model->uid);
            }

            if ($model->save()) {
                return [
                    'status' => 200,
                    'message' => '计划创建成功'
                ];
            }

            return [
                'status' => 400,
                'message' => '计划创建失败：' . implode(', ', $model->getErrorSummary(true))
            ];
        } catch (\Exception $e) {
            return [
                'status' => 500,
                'message' => $e->getMessage()
            ];
        }
    }

    public function actionCreateProfitStatGroup()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        try {
            $account = Yii::$app->request->post('account');
            $owner = PlanProfitStatGroupService::resolveStatOwnerUid($this->_user_id, $account ?: null);
            if ($owner === null) {
                return ['status' => 400, 'message' => '请先选择账号后再创建分组（管理员）'];
            }
            $lotteryType = (int) Yii::$app->request->post('lottery_type');
            $name = (string) Yii::$app->request->post('name', '');
            PlanProfitStatGroupService::createGroup($owner, $lotteryType, $name);
            return ['status' => 200, 'message' => '已创建分组'];
        } catch (\Throwable $e) {
            return ['status' => 400, 'message' => $e->getMessage()];
        }
    }

    public function actionDeleteProfitStatGroup()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        try {
            $account = Yii::$app->request->post('account');
            $owner = PlanProfitStatGroupService::resolveStatOwnerUid($this->_user_id, $account ?: null);
            if ($owner === null) {
                return ['status' => 400, 'message' => '请先选择账号'];
            }
            $id = (int) Yii::$app->request->post('id');
            PlanProfitStatGroupService::deleteGroup($id, $owner);
            return ['status' => 200, 'message' => '已删除分组'];
        } catch (\Throwable $e) {
            return ['status' => 400, 'message' => $e->getMessage()];
        }
    }

    public function actionAssignProfitStatGroup()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        try {
            $account = Yii::$app->request->post('account');
            $owner = PlanProfitStatGroupService::resolveStatOwnerUid($this->_user_id, $account ?: null);
            if ($owner === null) {
                return ['status' => 400, 'message' => '请先选择账号后再操作（管理员）'];
            }
            $groupId = (int) Yii::$app->request->post('group_id');
            $ids = Yii::$app->request->post('plan_ids', []);
            if (!is_array($ids)) {
                $ids = [];
            }
            PlanProfitStatGroupService::assignPlansToGroup($groupId, $owner, $ids);
            return ['status' => 200, 'message' => '已加入分组'];
        } catch (\Throwable $e) {
            return ['status' => 400, 'message' => $e->getMessage()];
        }
    }

    public function actionRemovePlanProfitStatGroup()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        try {
            $account = Yii::$app->request->post('account');
            $owner = PlanProfitStatGroupService::resolveStatOwnerUid($this->_user_id, $account ?: null);
            if ($owner === null) {
                return ['status' => 400, 'message' => '请先选择账号'];
            }
            $planId = (int) Yii::$app->request->post('plan_id');
            PlanProfitStatGroupService::removePlanFromGroup($planId, $owner);
            return ['status' => 200, 'message' => '已移出分组'];
        } catch (\Throwable $e) {
            return ['status' => 400, 'message' => $e->getMessage()];
        }
    }
}
