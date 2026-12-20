<?php

namespace backend\modules\forum\controllers;

use backend\models\Admin;
use backend\models\TzSystems;
use backend\models\TzSystemsAuth;
use backend\models\thirdD\BetsBackend;
use backend\models\searchs\TzSystemsUsers as TzSystemsUsersSearch;
use backend\models\TzSystemsUsers;
use backend\models\UserSysPlans;
use backend\models\ImportPlanCodes;
use backend\models\PlanStaticProfits;
use backend\models\PlanPeriodProfits;
use backend\models\PlanAbRecord;
use backend\models\PlanProfitStatGroupPlan;
use backend\models\StaticProfits;
use backend\models\BettingRecords;
use backend\models\BetErrorPlansTask;
use backend\service\BaseService;
use backend\service\BetService;
use backend\service\clients\TzSystemUsersService;
use backend\service\PoxyIPService;
use backend\service\UserService;
use backend\service\NumberMonitorService;
use backend\service\UserSysPlansService;
use backend\service\clients\Lucky5AiAccessService;
use backend\service\clients\Lucky5AiPredictionService;
use backend\models\Lucky5AiAccess;
use backend\service\AdminAccessLogService;
use common\models\AdminModel;
use common\service\CommonService;
use common\tools\Util;
use izyue\admin\models\searchs\Assignment as AssignmentSearch;
use Yii;
use backend\models\User;
use backend\models\searchs\Admin as UserSearch;
use backend\controllers\BaseController;
use yii\helpers\Json;
use yii\web\NotFoundHttpException;
use yii\web\ForbiddenHttpException;
use yii\filters\VerbFilter;
use backend\service\HN0898Service;

/**
 * UserController implements the CRUD actions for User model.
 */
class UserController extends BaseController
{
    public $userClassName;
    public $idField = 'id';
    public $usernameField = 'username';
    public $fullnameField;
    public $searchClass;
    public $extraColumns = [];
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
                    'switch-is-local-bet' => ['POST'],
                    'initialize-account' => ['POST'],
                    'set-number-monitor-scheme-limit' => ['POST'],
                    'save-ai-access' => ['POST'],
                    'toggle-ai-access' => ['POST'],
                    'save-ai-settings' => ['POST'],
                    'save-ai-provider' => ['POST'],
                    'start-ai-simulation' => ['POST'],
                    'reveal-tz-credential' => ['POST'],
                ],
            ],
        ];
    }

    public function init()
    {
        parent::init();
        if ($this->userClassName === null) {
            $this->userClassName = Yii::$app->getUser()->identityClass;
            $this->userClassName = $this->userClassName ? : 'common\models\AdminModel';
        }
    }

    /**
     * Lists all User models.
     * @return mixed
     */
    public function actionIndex()
    {
        $searchModel = new UserSearch();
        $queryParams = Yii::$app->request->queryParams;

        $user = \Yii::$app->user->identity;
        $user_type = UserService::getUserType($user, $queryParams, 'Admin');
        $userTypes = UserService::getAdminUserTypes($user, $act=1);
        //p([$userTypes, $user_type]);

        $queryParams['Admin']['user_type'] = $user_type;
        $dataProvider = $searchModel->search($queryParams);
        //$dataProvider['query'] = $queryParams['query']->leftjoin(TzSystemsUsers::tableName().' as t', 't.uid=u.id')->select(['u.*', 't.status as t_status']);

        return $this->render('index', [
            'searchModel' => $searchModel,
            'dataProvider' => $dataProvider,
            'userTypes' => $userTypes,
            'user_type' => $user_type,
        ]);
    }

    public function actionAiAccess(int $id)
    {
        $this->requireLucky5SuperAdmin();
        $targetUser = AdminModel::findIdentity($id);
        if (!$targetUser) {
            throw new NotFoundHttpException('用户不存在');
        }
        $access = Lucky5AiAccess::findOne($id);
        return $this->render('ai-access', [
            'targetUser' => $targetUser,
            'access' => $access,
            'globalEnabled' => Lucky5AiAccessService::isGloballyEnabled(),
        ]);
    }

    public function actionSaveAiAccess(int $id)
    {
        $this->requireLucky5SuperAdmin();
        $this->validateLucky5AiPost();
        if (!AdminModel::findIdentity($id)) {
            throw new NotFoundHttpException('用户不存在');
        }
        $post = Yii::$app->request->post('AiAccess', []);
        $billingMode = (int)($post['billing_mode'] ?? Lucky5AiAccess::BILLING_FREE);
        $ok = Lucky5AiAccessService::saveUserAccess(
            $id,
            (string)($post['enabled'] ?? '0') === '1',
            $billingMode,
            (string)($post['note'] ?? '')
        );
        if ($ok) {
            $identity = Yii::$app->user->identity;
            AdminAccessLogService::recordLucky5AiAdminEvent(
                'user_entitlement_changed', $id,
                ['enabled' => (string)($post['enabled'] ?? '0') === '1', 'billing_mode' => $billingMode],
                (int)$this->_user_id, (string)($identity->email ?? '')
            );
        }
        Yii::$app->session->setFlash($ok ? 'success' : 'error', $ok ? 'AI分析授权已保存' : '保存失败，请重试');
        return $this->redirect(['ai-access', 'id' => $id]);
    }

    public function actionToggleAiAccess(int $id)
    {
        $this->requireLucky5SuperAdmin();
        $this->validateLucky5AiPost();
        $targetUser = AdminModel::findIdentity($id);
        if (!$targetUser) {
            throw new NotFoundHttpException('用户不存在');
        }
        $requested = Yii::$app->request->post('enabled');
        if (!in_array($requested, ['0', '1'], true)) {
            throw new \yii\web\BadRequestHttpException('请选择有效的授权状态');
        }
        $enabled = $requested === '1';
        $identity = Yii::$app->user->identity;
        $changes = ['enabled' => (int)$enabled, 'updated_by' => (int)$identity->id, 'updated_at' => time()];
        $access = Lucky5AiAccess::findOne($id);
        if ($access) {
            $access->updateAttributes($changes);
        } else {
            $access = new Lucky5AiAccess([
                'uid' => $id, 'billing_mode' => Lucky5AiAccess::BILLING_FREE, 'note' => '',
            ] + $changes);
            try {
                $access->insert(false);
            } catch (\yii\db\IntegrityException $error) {
                $access = Lucky5AiAccess::findOne($id);
                if (!$access) {
                    throw $error;
                }
                $access->updateAttributes($changes);
            }
        }
        AdminAccessLogService::recordLucky5AiAdminEvent(
            'user_entitlement_changed', $id,
            ['enabled' => $enabled, 'billing_mode' => (int)$access->billing_mode],
            (int)$identity->id, (string)($identity->email ?? '')
        );
        if (Yii::$app->request->getIsAjax()) {
            Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
            return [
                'status' => 200,
                'msg' => $enabled ? 'AI 授权已开启' : 'AI 授权已关闭',
                'data' => ['id' => $id, 'enabled' => $enabled],
            ];
        }
        return $this->redirect(['view']);
    }

    public function actionAiSettings()
    {
        $this->requireLucky5SuperAdmin();
        $viewParams = [
            'globalEnabled' => Lucky5AiAccessService::isGloballyEnabled(),
            'settings' => Lucky5AiPredictionService::getSettings(),
            'providerSettings' => Lucky5AiPredictionService::publicSettings(),
            'asModal' => Yii::$app->request->get('modal') === '1',
        ];
        Yii::$app->response->headers->set('Cache-Control', 'no-store, private');
        return $viewParams['asModal']
            ? $this->renderPartial('ai-settings', $viewParams)
            : $this->render('ai-settings', $viewParams);
    }

    public function actionSaveAiProvider()
    {
        $this->requireLucky5SuperAdmin();
        $this->validateLucky5AiPost();
        $request = Yii::$app->request;
        if (!$request->getIsSecureConnection()) {
            throw new ForbiddenHttpException('请通过 HTTPS 保存模型配置');
        }
        if ($request->post('test_saved') === '1') {
            $result = Lucky5AiPredictionService::testConnection();
            if ($request->getIsAjax()) {
                Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
                return $result;
            }
            Yii::$app->session->setFlash($result['status'] === 200 ? 'success' : 'error', $result['msg']);
            return $this->redirect(['ai-settings']);
        }
        $post = $request->post('AiProvider', []);
        if (!is_array($post)) {
            throw new \yii\web\BadRequestHttpException('模型配置格式无效');
        }
        $result = Lucky5AiAccessService::saveProviderSettings($post, (int)$this->_user_id);
        if (($result['status'] ?? 500) === 200) {
            AdminAccessLogService::recordLucky5AiAdminEvent(
                'provider_setting_changed', 0,
                ['api_key_changed' => $result['data']['api_key_changed']],
                (int)$this->_user_id, (string)(Yii::$app->user->identity->email ?? '')
            );
        }
        if ($request->getIsAjax()) {
            Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
            return [
                'status' => (int)($result['status'] ?? 500),
                'msg' => $result['msg'] ?? '保存失败，请重试',
                'provider' => ($result['status'] ?? 500) === 200 ? [
                    'api_key_configured' => (bool)$result['data']['api_key_configured'],
                    'provider_configured' => (bool)$result['data']['provider_configured'],
                ] : null,
            ];
        }
        Yii::$app->session->setFlash(($result['status'] ?? 500) === 200 ? 'success' : 'error', $result['msg'] ?? '保存失败，请重试');
        return $this->redirect(['ai-settings']);
    }

    public function actionSaveAiSettings()
    {
        $this->requireLucky5SuperAdmin();
        $this->validateLucky5AiPost();
        $enabled = (string)Yii::$app->request->post('enabled', '0') === '1';
        $ok = Lucky5AiAccessService::setGlobalEnabled($enabled);
        if ($ok) {
            $identity = Yii::$app->user->identity;
            AdminAccessLogService::recordLucky5AiAdminEvent(
                'global_setting_changed', 0, ['enabled' => $enabled],
                (int)$this->_user_id, (string)($identity->email ?? '')
            );
        }
        if (Yii::$app->request->getIsAjax()) {
            Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
            return [
                'status' => $ok ? 200 : 500,
                'msg' => $ok ? 'AI分析服务总开关已保存' : '保存失败，请重试',
                'data' => ['enabled' => $enabled],
            ];
        }
        Yii::$app->session->setFlash($ok ? 'success' : 'error', $ok ? 'AI分析服务总开关已保存' : '保存失败，请重试');
        return $this->redirect(['ai-settings']);
    }

    public function actionAiSimulation()
    {
        $this->requireLucky5SuperAdmin();
        return $this->render('ai-simulation', [
            'overview' => \backend\service\clients\Lucky5AiSimulationService::overview(),
            'targetUid' => (int)Yii::$app->request->get('uid', 0),
        ]);
    }

    public function actionStartAiSimulation()
    {
        $this->requireLucky5SuperAdmin();
        $this->validateLucky5AiPost();
        $uid = filter_var(Yii::$app->request->post('uid'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $reason = '请填写有效的账号 UID。';
        $ok = $uid && \backend\service\clients\Lucky5AiSimulationService::start((int)$uid, $reason);
        if ($ok) {
            AdminAccessLogService::recordLucky5AiAdminEvent(
                'simulation_started', (int)$uid, ['enabled' => 1],
                (int)$this->_user_id, (string)(Yii::$app->user->identity->email ?? '')
            );
        }
        $message = $ok ? '模拟实验已启动，将独立跟进开奖结果' : $reason;
        Yii::$app->session->setFlash($ok ? 'success' : 'error', $message);
        return $this->redirect(['ai-simulation', 'uid' => (int)$uid]);
    }

    private function requireLucky5SuperAdmin(): void
    {
        $identity = Yii::$app->user->identity;
        if (!$identity || (int)$identity->id !== 1 || (int)$identity->status !== AdminModel::STATUS_ACTIVE
            || (int)$identity->user_type !== AdminModel::USER_TYPE_SUPER_ADMIN) {
            throw new ForbiddenHttpException('仅超级管理员可以管理Lucky5 AI分析服务');
        }
    }

    private function validateLucky5AiPost(): void
    {
        $request = Yii::$app->request;
        $previous = $request->enableCsrfValidation;
        $request->enableCsrfValidation = true;
        try {
            if (!$request->getIsPost() || !$request->validateCsrfToken()) {
                throw new \yii\web\BadRequestHttpException('请求验证失败，请刷新页面后重试');
            }
        } finally {
            $request->enableCsrfValidation = $previous;
        }
    }

    public function allowAction()
    {
        $aiActions = [
            'ai-access', 'save-ai-access', 'ai-settings', 'save-ai-settings',
            'save-ai-provider', 'ai-simulation', 'start-ai-simulation', 'toggle-ai-access',
        ];
        if ($this->action && in_array($this->action->id, $aiActions, true)) {
            // AI management has an explicit account guard independent of menu RBAC.
            $this->requireLucky5SuperAdmin();
            return $aiActions;
        }
        // This action reuses the existing personal-information route permission below.
        return $this->action && $this->action->id === 'reveal-tz-credential'
            ? ['reveal-tz-credential'] : [];
    }

    public function actionRevealTzCredential()
    {
        $request = Yii::$app->request;
        $response = Yii::$app->response;
        $response->format = \yii\web\Response::FORMAT_JSON;
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Pragma', 'no-cache');

        $identity = Yii::$app->user->identity;
        $isActive = $identity && (int)$identity->status === AdminModel::STATUS_ACTIVE;
        $isSuperAdmin = $isActive && (int)$identity->id === 1
            && (int)$identity->user_type === AdminModel::USER_TYPE_SUPER_ADMIN;
        if (!$isSuperAdmin) {
            throw new ForbiddenHttpException('仅超级管理员可以查看盘口凭证');
        }

        if (!$request->getIsSecureConnection()) {
            throw new ForbiddenHttpException('请通过 HTTPS 查看盘口凭证');
        }
        // The application disables CSRF globally; enforce it for this action only.
        $csrfEnabled = $request->enableCsrfValidation;
        $request->enableCsrfValidation = true;
        try {
            $validCsrf = $request->getIsPost() && $request->validateCsrfToken();
        } finally {
            $request->enableCsrfValidation = $csrfEnabled;
        }
        if (!$validCsrf) {
            throw new \yii\web\BadRequestHttpException('请求验证失败，请刷新页面后重试');
        }

        $id = filter_var($request->post('id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $allowedFields = ['ssc_domain', 'account', 'password'];
        $field = $request->post('field', '');
        $fields = $request->post('fields', []);
        if (is_string($field) && $field !== '') {
            $fields = [$field];
        }
        if (!is_array($fields)) {
            $fields = [$fields];
        }
        $fields = array_values(array_unique(array_filter($fields, static function ($item) use ($allowedFields) {
            return is_string($item) && in_array($item, $allowedFields, true);
        })));
        if (!$id || $fields === []) {
            throw new \yii\web\BadRequestHttpException('盘口账号或凭证类型无效');
        }

        $account = TzSystemsUsers::findOne($id);
        if (!$account) {
            throw new NotFoundHttpException('盘口账号不存在');
        }
        $values = [];
        foreach ($fields as $item) {
            $values[$item] = (string)$account->$item;
        }
        if (count($values) === 1) {
            return ['status' => 200, 'value' => reset($values)];
        }
        return ['status' => 200, 'values' => $values];
    }

    /**
     * @desc ssc
     * @param $uid
     * @return string|\yii\web\Response
     */
    public function actionOpenSystems($uid){

        if(!$model = TzSystemsAuth::findOne(['uid'=>$uid])){
            $model = new TzSystemsAuth();
        }
        UserService::preOpenData($this->_post, $uid);
        #p($this->_post['TzSystemsAuth']['tz_systems_ids']);

        if ($model->load($this->_post) && $model->save()) {
            UserService::saveTzSystemUsers(explode(',', $this->_post['TzSystemsAuth']['tz_systems_ids']), $uid);
            CommonService::delUserBetRecords($uid);
            $oneTzSystemId = explode(',', $this->_post['TzSystemsAuth']['tz_systems_ids'])[0];
            if(!empty($oneTzSystemId)){
                $TzSystems = TzSystems::findOne($oneTzSystemId);
                if($TzSystems->system_type_id>=15){
                    \common\service\thirdD\Odds3dService::addUserOdds($uid, $TzSystems->system_type_id); # 3d 用户添加赔率
                }
            }
            UserSysPlansService::getMyLotteryTypes($uid, $useCache=0);
            return $this->redirect(['index']);
        }

        $allSystems = CommonService::getAllSystems();
        $allTzTypes = CommonService::getAllTzTypes();
        $systemTzTypes = CommonService::getSystemTzTypes();
        $allLotteryTypes = CommonService::getAllLotteryTypes();

        // New or completely blank authorizations should be useful immediately,
        // while existing account choices must remain untouched.
        $authorizationValues = [
            (string)$model->tz_systems_ids,
            (string)$model->tz_types,
            (string)$model->lottery_types,
        ];
        if ($model->isNewRecord || count(array_filter($authorizationValues, 'strlen')) === 0) {
            $defaultSystemId = array_search('幸运五星B', $allSystems, true);
            $defaultLotteryType = array_search('幸运五', $allLotteryTypes, true);
            if ($defaultSystemId !== false) {
                $model->tz_systems_ids = [(string)$defaultSystemId];
                $model->tz_types = array_map('strval', $systemTzTypes[$defaultSystemId] ?? []);
            }
            if ($defaultLotteryType !== false) {
                $model->lottery_types = [(string)$defaultLotteryType];
            }
        } else {
            $model->tz_systems_ids = array_values(array_filter(array_map('trim', explode(',', (string)$model->tz_systems_ids)), 'strlen'));
            $model->tz_types = array_values(array_filter(array_map('trim', explode(',', (string)$model->tz_types)), 'strlen'));
            $model->lottery_types = array_values(array_filter(array_map('trim', explode(',', (string)$model->lottery_types)), 'strlen'));
        }
        CommonService::delUserTzTypesCache($uid);

        return $this->render('open-systems', [
            'model' => $model,
            'uid' => $uid,
            'allSystems' => $allSystems,
            'allTzTypes' => $allTzTypes,
            'systemTzTypes' => $systemTzTypes,
            'allLotteryTypes' => $allLotteryTypes,
        ]);
    }

    /**
     * Reset one user's selected betting-site account without touching other sites.
     * This is intentionally restricted to the super administrator and POST requests.
     *
     * @param int $id tz_systems_users.id
     * @return \yii\web\Response
     */
    public function actionInitializeAccount($id)
    {
        $identity = Yii::$app->user->identity;
        if (Yii::$app->user->isGuest || (int)Yii::$app->user->id !== 1
            || !$identity || (int)$identity->status !== 10) {
            throw new ForbiddenHttpException('无权执行此操作');
        }

        $account = TzSystemsUsers::findOne((int)$id);
        if (!$account) {
            throw new NotFoundHttpException(Yii::t('app', 'The requested page does not exist.'));
        }

        $uid = (int)$account->uid;
        $tzSystemId = (int)$account->tz_system_id;
        $transaction = Yii::$app->db->beginTransaction();
        $deleted = [];
        try {
            $planRows = UserSysPlans::find()
                ->select(['id', 'tz_sites'])
                ->where(['uid' => $uid, 'is_number_monitor' => 0])
                ->andWhere('FIND_IN_SET(:tz_system_id, tz_sites) > 0', [':tz_system_id' => $tzSystemId])
                ->asArray()
                ->all();

            // A plan can target several betting sites. Resetting one site must
            // not remove the user's copy of that plan for the other sites.
            $exclusivePlanIds = [];
            $sharedPlanIds = [];
            foreach ($planRows as $planRow) {
                $siteIds = array_values(array_unique(array_filter(array_map('intval', explode(',', (string)$planRow['tz_sites'])))));
                if (count($siteIds) <= 1) {
                    $exclusivePlanIds[] = (int)$planRow['id'];
                } else {
                    $sharedPlanIds[] = (int)$planRow['id'];
                }
            }

            $physicalDeleteIfAvailable = static function ($modelClass, array $condition) {
                try {
                    if (Yii::$app->db->schema->getTableSchema($modelClass::tableName(), true) === null) {
                        return 0;
                    }
                    return Yii::$app->db->createCommand()
                        ->delete($modelClass::tableName(), $condition)
                        ->execute();
                } catch (\Throwable $e) {
                    throw $e;
                }
            };

            foreach ($sharedPlanIds as $planId) {
                $siteIds = UserSysPlans::find()
                    ->select('tz_sites')
                    ->where(['uid' => $uid, 'id' => $planId])
                    ->scalar();
                $remainingSiteIds = array_values(array_diff(
                    array_values(array_unique(array_filter(array_map('intval', explode(',', (string)$siteIds))))),
                    [$tzSystemId]
                ));
                if ($remainingSiteIds) {
                    UserSysPlans::updateAll(
                        ['tz_sites' => implode(',', $remainingSiteIds)],
                        ['uid' => $uid, 'id' => $planId]
                    );
                }
            }

            if ($exclusivePlanIds) {
                $deleted['import_plan_codes'] = $physicalDeleteIfAvailable(ImportPlanCodes::class, ['uid' => $uid, 'plan_id' => $exclusivePlanIds]);
                $deleted['plan_static_profits'] = $physicalDeleteIfAvailable(PlanStaticProfits::class, ['uid' => $uid, 'plan_id' => $exclusivePlanIds]);
                $deleted['plan_period_profits'] = $physicalDeleteIfAvailable(PlanPeriodProfits::class, ['uid' => $uid, 'plan_id' => $exclusivePlanIds]);
                $deleted['plan_ab_records'] = $physicalDeleteIfAvailable(PlanAbRecord::class, ['uid' => $uid, 'plan_id' => $exclusivePlanIds]);
                $deleted['plan_profit_stat_group_plans'] = $physicalDeleteIfAvailable(PlanProfitStatGroupPlan::class, ['plan_id' => $exclusivePlanIds]);
                $deleted['static_profits'] = $physicalDeleteIfAvailable(StaticProfits::class, ['uid' => $uid, 'plan_id' => $exclusivePlanIds]);
                $deleted['user_sys_plans'] = $physicalDeleteIfAvailable(UserSysPlans::class, ['uid' => $uid, 'id' => $exclusivePlanIds]);
            } else {
                $deleted['import_plan_codes'] = 0;
                $deleted['plan_static_profits'] = 0;
                $deleted['plan_period_profits'] = 0;
                $deleted['plan_ab_records'] = 0;
                $deleted['plan_profit_stat_group_plans'] = 0;
                $deleted['static_profits'] = 0;
                $deleted['user_sys_plans'] = 0;
            }
            $deleted['shared_plans_detached'] = count($sharedPlanIds);

            $deleted['betting_records'] = $physicalDeleteIfAvailable(BettingRecords::class, [
                'uid' => $uid,
                'tz_system_id' => $tzSystemId,
            ]);
            $deleted['bet_error_plans_task'] = $physicalDeleteIfAvailable(BetErrorPlansTask::class, [
                'uid' => $uid,
                'tz_system_id' => $tzSystemId,
            ]);

            $resetAttributes = [
                'account' => '',
                'password' => '',
                'cookie' => '',
                'cookie_wx_web' => '',
                'ssc_domain' => '',
                'secure_code' => '',
                'user_agent' => '',
                'desc' => '',
                'is_auto_login' => 0,
                'balance' => '0.00',
                'current_profits' => '0.00',
                'take_profits' => '0.00',
                'stop_loss' => '0.00',
                'updated_at' => time(),
            ];
            $account->setAttributes($resetAttributes, false);
            if (!$account->save(false, array_keys($resetAttributes))) {
                throw new \RuntimeException('盘口账号信息清理失败');
            }

            $transaction->commit();
        } catch (\Throwable $e) {
            $transaction->rollBack();
            Yii::error([
                'account_id' => (int)$account->id,
                'uid' => $uid,
                'tz_system_id' => $tzSystemId,
                'error' => $e->getMessage(),
            ], __METHOD__);
            Yii::$app->session->setFlash('error', '初始化账号失败，请稍后重试');
            return $this->redirect(['view']);
        }

        TzSystemUsersService::getAuthAccessTokens(2);
        CommonService::delUserTzTypesCache($uid);
        TzSystemUsersService::delTzSystemUserData();
        if ($account->access_token !== '') {
            Yii::$app->cache->delete(TzSystemUsersService::buildTzSystemUsersKey($account->access_token));
            Yii::$app->cache->delete(TzSystemUsersService::buildUserCookesKey($account->access_token));
        }
        Yii::info([
            'account_id' => (int)$account->id,
            'uid' => $uid,
            'tz_system_id' => $tzSystemId,
            'deleted' => $deleted,
        ], __METHOD__);
        Yii::$app->session->setFlash('success', '盘口账号已初始化，系统余额、盈亏及账号止盈止损已归零');

        return $this->redirect(['view']);
    }

    /**
     * @desc ssc
     * @param $uid
     * @return string|\yii\web\Response
     */
    public function actionOpenTennis($uid){

        if(!$model = TzSystemsAuth::findOne(['uid'=>$uid])){
            $model = new TzSystemsAuth();
        }
        UserService::preOpenData($this->_post, $uid);

        if ($model->load($this->_post) && $model->save()) {
            UserService::saveTzSystemUsers(explode(',', $this->_post['TzSystemsAuth']['tz_systems_ids']), $uid);
            return $this->redirect(['index']);
        }

        $model->tz_systems_ids = explode(',', $model->tz_systems_ids);
        $model->tz_types = explode(',', $model->tz_types);
        $model->lottery_types = explode(',', $model->lottery_types);
        CommonService::delUserTzTypesCache($uid);

        $allSystems = CommonService::getAllSystems();
        $allTzTypes = CommonService::getAllTzTypes();
        $allLotteryTypes = CommonService::getAllLotteryTypes();

        return $this->render('open-systems', [
            'model' => $model,
            'uid' => $uid,
            'allSystems' => $allSystems,
            'allTzTypes' => $allTzTypes,
            'allLotteryTypes' => $allLotteryTypes,
        ]);
    }

    /**
     * Displays a single User model.
     * @param integer $id
     * @return mixed
     * @throws NotFoundHttpException if the model cannot be found
     */
    public function actionView()
    {
        $user = \Yii::$app->user->identity;
        $uid = $user->id;

        $is3dAdmin = UserService::is3dAdmin($user);
        if($uid == 1 OR $is3dAdmin) {
            $searchModel = new TzSystemsUsersSearch();
            $queryParams = Yii::$app->request->queryParams;

            $user_type = UserService::getUserType($user, $queryParams, 'TzSystemsUsers');
            $userTypes = UserService::getAdminUserTypes($user, $act=1);

            $queryParams['TzSystemsUsers']['user_type'] = $user_type;
            $dataProvider = $searchModel->search($queryParams);
            $pageModels = $dataProvider->getModels();
            $pageUids = array_map(static function ($model) {
                return (int)$model->uid;
            }, $pageModels);
            $schemeCapacities = NumberMonitorService::schemeCapacityForUsers($pageUids);
            $canEditSchemeLimits = (int)$user->id === 1 && (int)$user->status === AdminModel::STATUS_ACTIVE
                && (int)$user->user_type === AdminModel::USER_TYPE_SUPER_ADMIN;
            $canRevealCredentials = $canEditSchemeLimits
                || ((int)$user->status === AdminModel::STATUS_ACTIVE && UserService::is3dAdmin($user));
            $recentActiveAdmins = $canEditSchemeLimits
                ? AdminAccessLogService::recentActiveAdminMap((int)$user->id)
                : null;
            $aiEnabledUids = null;
            if ($canEditSchemeLimits && $pageUids) {
                try {
                    $aiEnabledUids = array_fill_keys(Lucky5AiAccess::find()->select('uid')
                        ->where(['uid' => array_unique($pageUids), 'enabled' => 1])->column(), true);
                } catch (\yii\db\Exception $exception) {
                    // An unavailable AI lookup must not block personal information.
                    Yii::warning('Unable to load account AI authorization status.', 'lucky5-ai');
                }
            }

            return $this->render('view_admin', [
                'searchModel' => $searchModel,
                'dataProvider' => $dataProvider,
                'userTypes' => $userTypes,
                'user_type' => $user_type,
                'schemeCapacities' => $schemeCapacities,
                'canEditSchemeLimits' => $canEditSchemeLimits,
                'canRevealCredentials' => $canRevealCredentials,
                'recentActiveAdmins' => $recentActiveAdmins,
                'aiEnabledUids' => $aiEnabledUids,
            ]);

        }else {
            #BetService::synUserAllBalance($uid);

            $model = $this->findAllModel($uid);
            $view = "view";
            return $this->render($view, [
                'models' => $model
            ]);
        }
    }

    public function actionSetNumberMonitorSchemeLimit()
    {
        $identity = Yii::$app->user->identity;
        if (Yii::$app->user->isGuest || (int)Yii::$app->user->id !== 1
            || !$identity || (int)$identity->status !== AdminModel::STATUS_ACTIVE
            || (int)$identity->user_type !== AdminModel::USER_TYPE_SUPER_ADMIN) {
            throw new ForbiddenHttpException('无权修改账号的号码监控方案上限');
        }

        $uid = (int)Yii::$app->request->post('uid', 0);
        $limit = (int)Yii::$app->request->post('max_scheme_count', 0);
        try {
            NumberMonitorService::setAccountSchemeLimit($uid, $limit);
            Yii::$app->session->setFlash('success', '账号号码监控方案上限已保存');
        } catch (\Throwable $exception) {
            Yii::$app->session->setFlash('error', $exception->getMessage());
        }
        return $this->redirect(['view']);
    }

    /**
     * @desc 自动下注
     * @param $id
     * @param $status
     * @return \yii\web\Response
     */
    public function actionDownloadClient($platform = 'windows')
    {
        if (Yii::$app->user->isGuest) {
            throw new \yii\web\ForbiddenHttpException('请先登录');
        }

        if ($platform === 'macos' || $platform === 'macos-arm64' || $platform === 'macos-x86_64') {
            $macEnvironmentKey = [
                'macos-arm64' => 'LUCKY5_CLIENT_MAC_ARM64_ZIP_URL',
                'macos-x86_64' => 'LUCKY5_CLIENT_MAC_X86_64_ZIP_URL',
            ][$platform] ?? 'LUCKY5_CLIENT_MAC_ZIP_URL';
            $remoteUrl = trim((string)getenv($macEnvironmentKey));
            if ($remoteUrl === '') {
                throw new NotFoundHttpException('Lucky5 macOS client is not published');
            }
        } elseif ($platform === 'windows') {
            $remoteUrl = trim((string)getenv('LUCKY5_CLIENT_WINDOWS_ZIP_URL'));
            if ($remoteUrl === '') {
                $remoteUrl = trim((string)getenv('LUCKY5_CLIENT_DOWNLOAD_URL'));
            }
        } else {
            throw new NotFoundHttpException('Unsupported client platform');
        }
        if ($remoteUrl !== '') {
            if (!preg_match('#^https://[^\s]+$#i', $remoteUrl)) {
                throw new \RuntimeException('Lucky5 client download URL must use HTTPS');
            }
            return Yii::$app->response->redirect($remoteUrl);
        }

        $file = Yii::getAlias('@webroot/downloads/Lucky5.exe');
        if (!is_file($file) || !is_readable($file)) {
            throw new NotFoundHttpException('Lucky5 client is not published');
        }

        return Yii::$app->response->sendFile($file, 'Lucky5.exe', [
            'mimeType' => 'application/vnd.microsoft.portable-executable',
            'inline' => false,
        ]);
    }

    public function actionSwitchAutoBetStatus($id, $status) {
        \Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
        $uid = \Yii::$app->user->id;
        if($uid == 1){
            HN0898Service::updateStatus($id, '\backend\models\TzSystemsUsers', $field = 'is_auto_bet');
        }else{
            $TzSystemsUsers = TzSystemsUsers::findOne(['uid'=>$uid]);
            if($TzSystemsUsers->uid != $uid){
                throw new NotFoundHttpException(Yii::t('app', 'The requested page does not exist.'));
            }
            HN0898Service::updateStatus($id, '\backend\models\TzSystemsUsers', $field = 'is_auto_bet');
        }

        return $this->redirect(['view']);
    }

    /**
     * @desc 手动登录
     * @return array|bool
     */
    public function actionLogin(){
        \Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
        $post = \Yii::$app->request->post();
        $id = $post['tz_sys_users_id'];
        $rst = BaseService::login($id);

        return $rst;
    }

    /**
     * Creates a new User model.
     * If creation is successful, the browser will be redirected to the 'view' page.
     * @return mixed
     */
    public function actionCreate()
    {
        $model = new User();

        if ($model->load(Yii::$app->request->post()) && $model->save()) {
            return $this->redirect(['view', 'id' => $model->id]);
        }

        return $this->render('create', [
            'model' => $model,
        ]);
    }

    /**
     * Updates an existing User model.
     * If update is successful, the browser will be redirected to the 'view' page.
     * @param integer $id
     * @return mixed
     * @throws NotFoundHttpException if the model cannot be found
     */
    public function actionUpdate($id)
    {
        $model = $this->findUserModel($id);
        $post = Yii::$app->request->post();

        if ($model->load($post) && $model->save()) {
            //UserService::saveTzSystemUsers(explode(',', $this->_post['TzSystemsAuth']['tz_systems_ids']), $uid);
            UserService::updateTzSystemUsers($post);
            return $this->redirect(['index', 'id' => $model->id]);
        }

        return $this->render('update', [
            'model' => $model,
        ]);
    }

    public function actionActUpdatePasswordPage()
    {
        $model = new AdminModel();

        return $this->renderAjax('update_password', [
            'model' => $model,
        ]);

    }

    public function actionUpdatePassword(): array
    {
        \Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
        $model = AdminModel::findOne(\Yii::$app->user->id);
        $model->setScenario('resetPassword');

        $post = $this->_post;
        if ($model->load($post) && $model->save()) {
            //UserService::setUserLoginInfo(\Yii::$app->user->id);
            $rst = TzSystemsUsers::changePassword($post['AdminModel']['password'], $post['AdminModel']['re_password']);
            if($rst){
                UserService::clearUserLoginInfo(YII::$app->user->id);
            }
            $result = ['status'=>200, 'msg'=>'更新成功'];
        }else{
            $result = ['status'=>300, 'msg'=>current($model->getFirstErrors())];
        }

        return $result;
    }

    public function actionCreateUser($id='')
    {
        $id = $id?:($this->_post['AdminModel']['id']?:'');
        if(empty($id) OR !$model = $this->findModel($id)){
            $model = new $this->userClassName;
            $model->setScenario('create');
        }else{
            $model->setScenario('update');
        }
        $YiiUser = \Yii::$app->user->identity;
        $className = Util::class_basename($this->userClassName);
        //p(['identity'=>\Yii::$app->user->identity, $this->userClassName, UserService::is3dAdmin(\Yii::$app->user->identity), \Yii::$app->request->post(), $className, 'user'=>$YiiUser]);
        if(\Yii::$app->request->isPost){
            $this->_post['AdminModel']['status'] = $this->_post['AdminModel']['status']??AdminModel::STATUS_ACTIVE;
        }
        $userTypes = UserService::getAdminUserTypes(\Yii::$app->user->identity, $act=1);
        list($nextUserType, $nextRole) = UserService::getCreateDefaultRole($YiiUser, current($userTypes)['user_type']);
        $currentUserType = $YiiUser['user_type'];
        $nowTime = time();
        if ($model->load($this->_post)) {
            try {
                $transaction = \Yii::$app->db->beginTransaction();
                if($this->_user_id != 1){
                    $model->parent_id = \Yii::$app->user->id;
                    $model->user_type = $nextUserType;
                }

                if ($model->signup()) {
                    if($this->_post['AdminModel']['password']){
                        TzSystemsUsers::changePassword($this->_post['AdminModel']['password'], $this->_post['AdminModel']['password'], $model->id);
                    }
                    //p(['role'=>UserService::getCreateDefaultRole($YiiUser), 'YiiUser'=>$YiiUser, 'post'=>$this->_post, 'model'=>$model]);
                    # 创建账号之后触发
                    CommonService::opUser($model->id, 'add', $nextRole);
                    $TzSystemUsers = TzSystemsUsers::findOne(['uid'=>$model->id]);
                    $setData = [];
                    if(empty($TzSystemUsers)){
                        $TzSystemUsers = new TzSystemsUsers();
                        $setData = [
                            'uid' => $model->id,
                            'created_at' => $nowTime,
                            'expire_time' => $nowTime + 3600,
                            'balance' => 0.00,
                            'current_profits' => 0.00,
                        ];
                    }
                    $postData = current($this->_post);
                    $isNewSiteAccount = $TzSystemUsers->isNewRecord;
                    $postedSystemId = (int)($postData['tz_system_id'] ?? 0);
                    if(!$isNewSiteAccount && (int)$TzSystemUsers->tz_system_id > 0){
                        $postedSystemId = (int)$TzSystemUsers->tz_system_id;
                    }
                    $TzSystems = TzSystems::findOne($postedSystemId);
                    if(!$TzSystems || ($isNewSiteAccount && (int)$TzSystems->status !== 1)){
                        throw_info('请选择有效的盘口类型');
                    }
                    $siteDomain = rtrim(trim((string)($postData['ssc_domain'] ?? '')), '/');
                    if($siteDomain === ''){
                        $siteDomain = rtrim(trim((string)$TzSystems->ssc_domain), '/');
                    }
                    if($siteDomain !== '' && !preg_match('#^https?://#i', $siteDomain)){
                        $siteDomain = 'https://'.$siteDomain;
                    }
                    if($siteDomain === '' || filter_var($siteDomain, FILTER_VALIDATE_URL) === false){
                        throw_info('请填写有效的站点地址');
                    }
                    if($isNewSiteAccount){
                        $betLocation = (int)($TzSystemUsers->is_local_bet ?? BetsBackend::BET_TYPE_LOCAL_API);
                        $setData['is_auto_login'] = $nextUserType == AdminModel::USER_TYPE_GUI
                            && $betLocation === BetsBackend::BET_TYPE_SERVER_API ? 1 : 0;
                    }
                    $setData = array_merge($setData, [
                        'username' => $postData['username'],
                        'user_type' => $nextUserType,
                        'tz_system_id' => $postedSystemId,
                        'kj_num' => $postData['kj_num'],
                        'sys_name' => $TzSystems->name,
                        'ssc_domain' => $siteDomain,
                        'account' => $postData['site_account']?:'',
                        'password' => $postData['site_password']?:'',
                        'secure_code' => $postData['secure_code']?:'',
                        'desc' => $postData['description']?:'',
                        'user_agent' => 'User-Agent: '.$_SERVER['HTTP_USER_AGENT'],
                        'updated_at' => $nowTime,
                    ]);
                    $TzSystemUsers->setAttributes($setData);
                    if(!$TzSystemUsers->save()){
                        throw_info(Json::encode($TzSystemUsers->getErrors()));
                    }
                    $TzSystemsAuth = TzSystemsAuth::findOne(['uid'=>$model->id]);
                    if($TzSystemsAuth){
                        $authSystemIds = array_values(array_filter(array_map('trim', explode(',', (string)$TzSystemsAuth->tz_systems_ids)), 'strlen'));
                        $postSystemId = (string)$postedSystemId;
                        if($postSystemId !== '' && !in_array($postSystemId, $authSystemIds, true)){
                            $authSystemIds[] = $postSystemId;
                            $TzSystemsAuth->tz_systems_ids = implode(',', $authSystemIds);
                            $TzSystemsAuth->updated_at = $nowTime;
                            $TzSystemsAuth->save(false, ['tz_systems_ids', 'updated_at']);
                        }
                    }
                    $new_access_token = UserService::resetToken($TzSystemUsers->uid);
                    \common\service\thirdD\Odds3dService::addUserOdds($model->id, $TzSystems->system_type_id); # 3d 用户添加赔率
                }else{
                    \Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
                    $errMsg = $model->getErrors()?current(current($model->getErrors())):$model->getErrors();
                    //throw_info($errMsg?:'处理异常'); // $model->getErrors()
                    return ['status'=>301, 'msg'=>$errMsg];
                }
                $transaction->commit();
            }catch (\Exception $e){
                $transaction->rollBack();
                die('<script>alert("'.$e->getMessage().'"); history.back();</script>');
            }
            //p('kkdk');
            return $this->redirect(['/admin/assignment/index.html']);
        }else{
            $get = \Yii::$app->request->get();
            if(!empty($get['id'])){
                #$model = $this->findModel($get['id']);
                $model = AdminModel::find()->alias('u')
                    ->leftJoin(TzSystemsUsers::tableName().' t', 'u.id=t.uid')
                    ->select(['u.*', 't.secure_code', 't.tz_system_id', 't.kj_num', 't.ssc_domain', 't.account as site_account', 't.password as site_password', 't.desc as description'])
                    ->where(['=', 'u.id', $get['id']])
                    ->limit(1)->one();
            }
        }

        $sites = TzSystemUsersService::getSites($currentUserType);
        if(!$model->isNewRecord && (int)$model->tz_system_id > 0){
            $siteIds = array_map('intval', array_column($sites, 'id'));
            if(!in_array((int)$model->tz_system_id, $siteIds, true)){
                $currentSite = TzSystems::find()->where(['id'=>(int)$model->tz_system_id])->asArray()->one();
                if($currentSite){
                    $sites[] = $currentSite;
                }
            }
        }
        return $this->renderAjax('create_user', [
            'model' => $model,
            'sites' => $sites
        ]);

    }

    /**
     * Deletes an existing User model.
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
     * Updates an existing user model.
     * If update is successful, the browser will be redirected to the 'view' page.
     * @return mixed
     * @throws NotFoundHttpException if the model cannot be found
     */
    public function actionSetCookie(){
        $model = $this->findModel();

        if ($model->load(Yii::$app->request->post()) && $model->save()) {
            return $this->redirect(['view']);
        }

        return $this->render('set-cookie', [
            'model' => $model,
        ]);
    }

    /**
     * @description 同步余额
     * @return array
     * @throws NotFoundHttpException
     */
    public function actionSynBalance(){
        $model = $this->findModel();

        $rst = HN0898Service::synBalance($model->id);
        if($rst['status'] == 200){
            return $this->redirect(['view']);

        }
        return $this->redirect(['view']);
    }

    /**
     * @desc 个人信息页单击 - 同步单个系统余额
     * @return array
     */
    public function actionSyncOneBalance(){
        \Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
        $post = \Yii::$app->request->post();
        $tz_system_user_id = $post['tz_system_user_id'];
        $is_auto = $post['is_auto'];

        $system_user_id = TzSystemsUsers::findOne($tz_system_user_id)->tz_system_id;

        //$rst = HN0898Service::synBalance($tz_system_user_id);
        $rst = BetService::synBalance($this->_user_id,$system_user_id, $is_auto);
        return $rst;
    }

    /**
     * @desc 更新用户状态
     * @param $id
     * @param $status
     * @return \yii\web\Response
     */
    public function actionSwitchStatus($id, $status, $field='status'){
        \Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
        if(\Yii::$app->user->id == 1){
            UserService::updateUserStatus($id, $status, $field);
        }

        return $this->redirect(['index']);
    }

    /**
     * @desc 更新用户状态
     * @param $id
     * @param $status
     * @return \yii\web\Response
     */
    public function actionSwitchAutoLogin($id, $status=null){
        \Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
        $is3dUser = false;
        if(\Yii::$app->user->id != 1){
            $is3dUser = UserService::is3dUser($this->_user_id);
            $model = TzSystemsUsers::find()->where(['uid'=>$this->_user_id, 'id'=>$id])->one();
            if(empty($model)){
                return $this->redirect(['/wechat/robot-user/view']);
            }
        }else{
            $model = TzSystemsUsers::findOne((int)$id);
            if(empty($model)){
                throw new NotFoundHttpException(Yii::t('app', 'The requested page does not exist.'));
            }
        }
        $val = $status === null ? ((int)$model->is_auto_login ? 0 : 1) : (int)$status;
        $rst = TzSystemUsersService::switchAutoLogin($model, $val);
        \Yii::$app->session->setFlash(($rst['status'] ?? 500) === 200 ? 'success' : 'error', $rst['msg'] ?? '自动登切换失败');
        if($is3dUser){
            return $this->redirect(['/wechat/robot-user/view']);
        }

        return $this->redirect(['view']);
    }

    /**
     * @desc 更新用户状态
     * @param $id
     * @param $status
     * @return \yii\web\Response
     */
    public function actionSwitchProxy($id){
        \Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
        if(\Yii::$app->user->id == 1){
            $rst = HN0898Service::updateStatus($id, $model = '\backend\models\TzSystemsUsers', 'is_use_proxy');
            PoxyIPService::delProxyUidsKey();
        }

        return $this->redirect(['view']);
    }

    /**
     * @desc 更新用户代理场景开关
     * @param $id
     * @param string $field
     * @return \yii\web\Response
     */
    public function actionSwitchProxyScene($id, $field = 'is_proxy_login'){
        \Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
        $allowFields = ['is_proxy_login', 'is_proxy_bet'];
        if(\Yii::$app->user->id == 1 && in_array($field, $allowFields, true)){
            HN0898Service::updateStatus($id, $model = '\backend\models\TzSystemsUsers', $field);
            PoxyIPService::delProxyUidsKey();
        }

        return $this->redirect(['view']);
    }

    /**
     * @desc 更新用户是否本地下注状态
     * @param $id
     * @param $status
     * @return \yii\web\Response
     */
    public function actionSwitchIsLocalBet($id, $status = 1){
        $uid = (int)\Yii::$app->user->id;
        $list = ['view'];
        foreach (['page', 'per-page', 'sort', 'TzSystemsUsers'] as $key) {
            $value = Yii::$app->request->get($key);
            if ($value !== null) {
                $list[$key] = $value;
            }
        }
        $location = (int)$status;
        if(!in_array($location, [\backend\models\thirdD\BetsBackend::BET_TYPE_SERVER_API, \backend\models\thirdD\BetsBackend::BET_TYPE_LOCAL_API], true)){
            \Yii::$app->session->setFlash('error', '不支持的下注位置');
            return $this->redirect($list);
        }

        $where = $uid === 1 ? ['id'=>(int)$id] : ['id'=>(int)$id, 'uid'=>$uid];
        $account = TzSystemsUsers::findOne($where);
        if(empty($account)){
            throw new NotFoundHttpException(Yii::t('app', 'The requested page does not exist.'));
        }
        $rst = TzSystemUsersService::switchBetLocation($account, $location);
        \Yii::$app->session->setFlash(($rst['status'] ?? 500) === 200 ? 'success' : 'error', $rst['msg'] ?? '下注位置切换失败');

        return $this->redirect($list);
    }

    /**
     * @desc 修改投注系统状态，主要是禁止账号自动登录和获取余额
     * @return \yii\web\Response
     */
    public function actionSetProfits(){
        \Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
        $post = \Yii::$app->request->post();
        $uid = \Yii::$app->user->id;
        UserService::setProfits($uid, $post);

        return $this->redirect(['view']);
    }

    /**
     * @desc 更新记录follow_status 0/1
     * @param $id
     * @return \yii\web\Response
     */
    public function actionSwitchFieldStatus($id, $field='follow_status'){
        \Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
        HN0898Service::updateStatus($id, $model = '\backend\models\TzSystemsUsers', $field);

        return $this->redirect(['view']);
    }

    /**
     * @desc 修改投注系统状态，主要是禁止账号自动登录和获取余额
     * @return \yii\web\Response
     */
    public function actionSetFollowBuy(){
        \Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
        $post = \Yii::$app->request->post();
        $uid = \Yii::$app->user->id;
        UserService::setFollowBuy($uid, $post);

        return $this->redirect(['view']);
    }

    public function actionResetToken(){
        \Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
        $post = \Yii::$app->request->post();
        $user_id = $post['user_id'];
        $uid = \Yii::$app->user->id;
        if($uid != 1){
            return ['status'=>300, 'data'=>[], 'message'=>'操作失败'];
        }
        try {
            $new_access_token = UserService::resetToken($user_id);
        }catch (\Exception $e){
            return ['status'=>301, 'data'=>[], 'message'=>$e->getMessage()];
        }

        return ['status'=>200, 'data'=>['access_token'=>$new_access_token]];
    }

    /**
     * @desc 修改投注系统状态，主要是禁止账号自动登录和获取余额
     * @param $id
     * @param $status
     * @return \yii\web\Response
     */
    public function actionSwitchTzSystemStatus($id,$status){
        \Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
        if(\Yii::$app->user->id == 1){
            UserService::updateUserTzSystemStatus($id, $status);
        }
        TzSystemUsersService::getAuthAccessTokens($isAuto=2);

        return $this->redirect(['view']);
    }

    public function actionMyChild(): string
    {
        $user = \Yii::$app->user->identity;
        $queryParams = Yii::$app->getRequest()->getQueryParams();

        //p(['queryParams'=>$queryParams, 'user'=>$user, 'roles'=>$roles, 'permissions'=>$permissions]);
        $user_type = UserService::getUserType($user, $queryParams);

        $searchModel = new AssignmentSearch;
        $dataProvider = $searchModel->search($queryParams, $this->userClassName, $this->usernameField);
        $dataProvider->query->where(['user_type'=>$user_type]);
        $dataProvider->query->andWhere(['parent_id'=>\Yii::$app->user->id]); # 取自己下级

        $userTypes = UserService::getAdminUserTypes($user);
        return $this->render('index_my_child', [
            'dataProvider' => $dataProvider,
            'searchModel' => $searchModel,
            'idField' => $this->idField,
            'userTypes' => $userTypes,
            'user_type' => $user_type,
            'usernameField' => $this->usernameField,
            'extraColumns' => $this->extraColumns,
        ]);
    }

    /**
     * Creates a new Menu model.
     * If creation is successful, the browser will be redirected to the 'view' page.
     * @return mixed
     */
    public function actionCreateMyChild()
    {
        $model = new $this->userClassName;
        $model->setScenario('create');
        $YiiUser = \Yii::$app->user->identity;
        //p([$this->userClassName, UserService::is3dAdmin(\Yii::$app->user->identity), \Yii::$app->request->post(), $className]);
        if ($model->load(Yii::$app->request->post())) {
            try {
                $flag = false;
                $transaction = \Yii::$app->db->beginTransaction();
                $model->user_type = AdminModel::USER_TYPE_3D_CHILD;
                $model->parent_id = \Yii::$app->user->id;

                if ($user = $model->signup()) {
                    # 创建账号之后触发
                    list($nextUserType, $nextRole) = UserService::getCreateDefaultRole($YiiUser);
                    CommonService::opUser($user->id, 'add', $nextRole);
                    $flag = true;
                }
                if(!$flag){
                    throw_info('处理异常');
                }
                $transaction->commit();
            }catch (\Exception $e){
                $transaction->rollBack();
            }
            return $this->redirect(['my-child']);
        }

        return $this->render('create_my_child', [
            'model' => $model,
        ]);

    }

    /**
     * Updates an existing Menu model.
     * If update is successful, the browser will be redirected to the 'view' page.
     * @param  integer $id
     * @return mixed
     */
    public function actionUpdateMyChild($id)
    {
        $post = Yii::$app->request->post();
        $model = $this->findModel($id);
        $model->setScenario('update');
        if($model->load($post)){
            if($model->password){
                $pwd = $model->password;
                $model->desc = '账号：'.$model->username.' 密码：'.$pwd;
                $model->setPassword($pwd);
                $model->generateAuthKey();

                $now_time = time();
                $TzSystemsUsers = TzSystemsUsers::findOne(['uid'=>$id]);
                if(empty($TzSystemsUsers)){
                    $TzSystemsUsers = new TzSystemsUsers();
                    $TzSystemsUsers->uid = $id;
                    $TzSystemsUsers->created_at = $now_time;
                    $access_token = md5($id.'_'.$pwd);
                    $TzSystemsUsers->access_token = $access_token;
                }
                $TzSystemsUsers->username = $model->username;
                $TzSystemsUsers->updated_at = $now_time;
                if(!$TzSystemsUsers->save()){
                    p($TzSystemsUsers->getErrors());
                }
            }

            if ($model->save()) {
                //MenuHelper::invalidate();
                $user = \Yii::$app->user->identity;
                list($nextUserType, $nextRole) = UserService::getCreateDefaultRole($user);
                $rst = UserService::opUser($id, 'add', $nextRole);
                return $this->redirect(['index']);
            } else {
                return $this->render('update', [
                    'model' => $model,
                ]);
            }
        }else{
            return $this->render('update', [
                'model' => $model,
            ]);
        }


    }

    /**
     * Finds the User model based on its primary key value.
     * If the model is not found, a 404 HTTP exception will be thrown.
     * @param integer $id 新用户表
     * @return User the loaded model
     * @throws NotFoundHttpException if the model cannot be found
     */
    protected function findUserModel($id)
    {
        //$admin_id = \Yii::$app->user->id;
        if (($model = Admin::findOne($id)) !== null) {
            return $model;
        }

        throw new NotFoundHttpException(Yii::t('app', 'The requested page does not exist.'));
    }

    /**
     * Finds the User model based on its primary key value.
     * If the model is not found, a 404 HTTP exception will be thrown.
     * @param integer $id
     * @return User the loaded model
     * @throws NotFoundHttpException if the model cannot be found
     */
    protected function findModel($id)
    {
        $admin_id = \Yii::$app->user->id;
        $where = ['id'=>$id];
        if($admin_id != 1){
            $where = ['parent_id'=>$admin_id, 'id'=>$id];
        }
        if (($model = AdminModel::find()->where($where)->one()) !== null) {
            return $model;
        }

        throw new NotFoundHttpException(Yii::t('app', 'The requested page does not exist.'));
    }

    /**
     * Finds the User model based on its primary key value.
     * If the model is not found, a 404 HTTP exception will be thrown.
     * @param integer $id
     * @return User the loaded model
     * @throws NotFoundHttpException if the model cannot be found
     */
    protected function findAllModel()
    {
        $uid = \Yii::$app->user->id;
        $model = TzSystemsUsers::find()->where(['uid'=>$uid])->orderBy(['balance'=>SORT_DESC])->all();
        if ($model !== null) {
            return $model;
        }

        throw new NotFoundHttpException(Yii::t('app', 'The requested page does not exist.'));
    }
}
