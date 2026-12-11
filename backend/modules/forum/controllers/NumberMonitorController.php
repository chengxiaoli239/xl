<?php

namespace backend\modules\forum\controllers;

use backend\controllers\BaseController;
use backend\components\AdminRequestLogPolicy;
use backend\service\NumberMonitorService;
use common\service\numberMonitor\NumberMonitorBetConfig;
use common\service\numberMonitor\NumberSchemeParser;
use common\models\AdminModel;
use common\service\lottery\CommonLotteryService;
use common\service\numberMonitor\NumberMonitorBatchExportService;
use izyue\admin\models\Log as AdminRequestLog;
use Yii;
use yii\helpers\StringHelper;
use yii\filters\VerbFilter;
use yii\web\ForbiddenHttpException;
use yii\web\Response;
use yii\web\UploadedFile;

class NumberMonitorController extends BaseController
{
    public function afterAction($action, $result)
    {
        $result = parent::afterAction($action, $result);
        $actionId = (string)$action->id;
        if (!AdminRequestLogPolicy::shouldCaptureNumberMonitorAction($actionId) || Yii::$app->user->isGuest) {
            return $result;
        }

        try {
            $sampleKey = AdminRequestLogPolicy::sampleCacheKey((int)$this->_user_id, $actionId);
            if ($sampleKey === null || Yii::$app->cache->add($sampleKey, 1, AdminRequestLogPolicy::ASYNC_SAMPLE_SECONDS)) {
                AdminRequestLog::addLog($action);
            }
        } catch (\Throwable $exception) {
            Yii::warning('号码监控访问日志写入失败：' . $exception->getMessage(), 'admin-log');
        }

        return $result;
    }

    public function allowAction()
    {
        return ['index', 'data', 'heartbeat', 'scheme', 'history', 'bet-settings', 'save-history-retention', 'preview', 'create', 'create-folder-scheme', 'update-bet-settings', 'toggle', 'clear', 'delete-scheme', 'batch-export', 'batch-preview', 'batch-status', 'batch-jobs', 'batch-download'];
    }

    public function behaviors()
    {
        return [
            'verbs' => [
                'class' => VerbFilter::className(),
                'actions' => [
                    'data' => ['GET'],
                    'heartbeat' => ['GET'],
                    'scheme' => ['GET'],
                    'history' => ['GET'],
                    'bet-settings' => ['GET'],
                    'save-history-retention' => ['POST'],
                    'preview' => ['POST'],
                    'create' => ['POST'],
                    'create-folder-scheme' => ['POST'],
                    'update-bet-settings' => ['POST'],
                    'toggle' => ['POST'],
                    'clear' => ['POST'],
                    'delete-scheme' => ['POST'],
                    'batch-preview' => ['POST'],
                    'batch-status' => ['GET'],
                    'batch-jobs' => ['GET'],
                    'batch-download' => ['GET'],
                ],
            ],
        ];
    }

    public function beforeAction($action)
    {
        if (Yii::$app->user->isGuest || !$this->_user_id) {
            if (in_array($action->id, ['data', 'heartbeat'], true)) {
                return true;
            }
            throw new ForbiddenHttpException('请先登录');
        }
        return parent::beforeAction($action);
    }

    public function actionIndex($lottery_type = CommonLotteryService::LOTTERY_TYPE_LUCKY5, $owner_uid = 0)
    {
        $lotteryType = (int)$lottery_type;
        if (!NumberMonitorService::supportedLotteryType($lotteryType)) {
            $lotteryType = CommonLotteryService::LOTTERY_TYPE_LUCKY5;
        }
        $isSuperAdmin = $this->isSuperAdmin();
        $ownerUid = $this->visibleOwnerUid($owner_uid);
        $dashboard = NumberMonitorService::dashboardData($ownerUid, $lotteryType);
        if ($isSuperAdmin) {
            $dashboard['owners'] = NumberMonitorService::monitorOwners($lotteryType);
        }
        return $this->render('index', [
            'lotteryType' => $lotteryType,
            'lotteryTypes' => NumberMonitorService::lotteryTypeOptions(),
            'dashboard' => $dashboard,
            'historyRetentionDays' => NumberMonitorService::historyRetentionDays(),
            'realPeriodCap' => NumberMonitorService::realPeriodCap((int)$this->_user_id),
            'isSuperAdmin' => $isSuperAdmin,
            'ownerUid' => $ownerUid,
            'ownUid' => (int)$this->_user_id,
            'csrfToken' => Yii::$app->request->csrfToken,
        ]);
    }

    public function actionBatchExport($embedded = 0)
    {
        if (!$this->isSuperAdmin()) {
            throw new ForbiddenHttpException('仅超级管理员可使用批量号码过滤与导出');
        }
        $embedded = (string)$embedded === '1';
        if ($embedded) {
            $this->layout = false;
        }
        return $this->render('batch-export', [
            'csrfToken' => Yii::$app->request->csrfToken,
            'previewUrl' => \yii\helpers\Url::to(['/forum/number-monitor/batch-preview']),
            'statusUrl' => \yii\helpers\Url::to(['/forum/number-monitor/batch-status']),
            'jobsUrl' => \yii\helpers\Url::to(['/forum/number-monitor/batch-jobs']),
            'downloadUrl' => \yii\helpers\Url::to(['/forum/number-monitor/batch-download']),
            'initialJobs' => NumberMonitorBatchExportService::listJobs((int)$this->_user_id),
            'embedded' => $embedded,
        ]);
    }

    public function actionBatchPreview()
    {
        if (!$this->isSuperAdmin()) {
            throw new ForbiddenHttpException('仅超级管理员可使用批量号码过滤与导出');
        }
        try {
            $manifest = json_decode((string)Yii::$app->request->post('manifest', ''), true);
            $filterInput = json_decode((string)Yii::$app->request->post('filters', '{}'), true);
            $reverseInput = Yii::$app->request->post('reverse', '1');
            $exportType = (string)Yii::$app->request->post('export_type', 'folder');
            $nameStyle = (string)Yii::$app->request->post('name_style', 'arabic');
            if (!is_array($manifest) || !is_array($filterInput)) {
                throw new \InvalidArgumentException('上传项目清单或号码筛选设置无效');
            }
            if (!in_array((string)$reverseInput, ['0', '1'], true)) {
                throw new \InvalidArgumentException('反码选项无效');
            }
            $job = NumberMonitorBatchExportService::createQueuedJob(
                (int)$this->_user_id,
                \yii\web\UploadedFile::getInstancesByName('files'),
                $manifest,
                $filterInput,
                (string)$reverseInput === '1',
                $exportType,
                $nameStyle
            );
            $queued = function_exists('push_queue_batch_export') && push_queue_batch_export(
                \common\service\jobs\number_monitor\ExportNumberMonitorBatchJob::class,
                ['uid' => (int)$this->_user_id, 'job_id' => $job['job_id'], 'business_id' => NumberMonitorBatchExportService::queueBusinessId($job['job_id'])]
            );
            if (!$queued) {
                NumberMonitorBatchExportService::markEnqueueFailed((int)$this->_user_id, $job['job_id'], '任务已保存，但未能进入后台队列，请稍后重试');
                throw new \RuntimeException('任务进入队列失败，请稍后重试；已保留任务记录和上传文件名');
            }
            return $this->jsonResponse([
                'success' => true,
                'job' => $job,
            ]);
        } catch (\Throwable $exception) {
            return $this->errorResponse($exception);
        }
    }

    public function actionBatchStatus($job_id = '')
    {
        if (!$this->isSuperAdmin()) {
            throw new ForbiddenHttpException('仅超级管理员可使用批量号码过滤与导出');
        }
        $job = NumberMonitorBatchExportService::readJob((int)$this->_user_id, (string)$job_id);
        if (!$job) {
            return $this->jsonResponse(['success' => false, 'message' => '任务不存在'], 404);
        }
        return $this->jsonResponse(['success' => true, 'job' => $job]);
    }

    public function actionBatchJobs()
    {
        if (!$this->isSuperAdmin()) {
            throw new ForbiddenHttpException('仅超级管理员可使用批量号码过滤与导出');
        }
        return $this->jsonResponse([
            'success' => true,
            'jobs' => NumberMonitorBatchExportService::listJobs((int)$this->_user_id),
        ]);
    }

    public function actionBatchDownload($job_id = '')
    {
        if (!$this->isSuperAdmin()) {
            throw new ForbiddenHttpException('仅超级管理员可使用批量号码过滤与导出');
        }
        $uid = (int)$this->_user_id;
        $path = NumberMonitorBatchExportService::downloadPath($uid, (string)$job_id);
        if (!$path) {
            return $this->jsonResponse(['success' => false, 'message' => '任务尚未完成或下载文件不存在'], 404);
        }
        $job = NumberMonitorBatchExportService::markDownloaded($uid, (string)$job_id);
        if (!$job) {
            return $this->jsonResponse(['success' => false, 'message' => '任务记录不可用'], 404);
        }
        return Yii::$app->response->sendFile($path, $job['download_name'], [
            'mimeType' => 'application/zip',
            'inline' => false,
            'deleteAfterSend' => false,
        ]);
    }

    public function actionData($lottery_type = CommonLotteryService::LOTTERY_TYPE_LUCKY5, $owner_uid = 0)
    {
        if (Yii::$app->user->isGuest || !$this->_user_id) {
            return $this->jsonResponse(['success' => false, 'message' => '登录状态已失效，请重新登录'], 401);
        }
        $lotteryType = (int)$lottery_type;
        if (!NumberMonitorService::supportedLotteryType($lotteryType)) {
            return $this->jsonResponse(['success' => false, 'message' => '彩种参数无效'], 400);
        }
        $isSuperAdmin = $this->isSuperAdmin();
        $ownerUid = $this->visibleOwnerUid($owner_uid);
        $dashboard = NumberMonitorService::dashboardData($ownerUid, $lotteryType);
        if ($isSuperAdmin) {
            $dashboard['owners'] = NumberMonitorService::monitorOwners($lotteryType);
        }
        return $this->jsonResponse([
            'success' => true,
            'dashboard' => $dashboard,
        ]);
    }

    public function actionHeartbeat($lottery_type = CommonLotteryService::LOTTERY_TYPE_LUCKY5)
    {
        if (Yii::$app->user->isGuest || !$this->_user_id) {
            return $this->jsonResponse(['success' => false, 'message' => '登录状态已失效，请重新登录'], 401);
        }
        $lotteryType = (int)$lottery_type;
        if (!NumberMonitorService::supportedLotteryType($lotteryType)) {
            return $this->jsonResponse(['success' => false, 'message' => '彩种参数无效'], 400);
        }
        return $this->jsonResponse([
            'success' => true,
            'heartbeat' => NumberMonitorService::heartbeatData($lotteryType),
        ]);
    }

    public function actionScheme($id = 0, $page = 1, $page_size = 400)
    {
        try {
            $ownerUid = $this->readOwnerUid((int)$id);
            return $this->jsonResponse([
                'success' => true,
                'scheme' => NumberMonitorService::schemePatterns($ownerUid, (int)$id, (int)$page, (int)$page_size),
            ]);
        } catch (\Throwable $exception) {
            return $this->errorResponse($exception);
        }
    }

    public function actionHistory($id = 0, $before_id = 0)
    {
        try {
            $ownerUid = $this->readOwnerUid((int)$id);
            return $this->jsonResponse([
                'success' => true,
                'history' => NumberMonitorService::schemeHistory(
                    $ownerUid,
                    (int)$id,
                    (int)$before_id
                ),
            ]);
        } catch (\Throwable $exception) {
            return $this->errorResponse($exception);
        }
    }

    public function actionBetSettings($id = 0)
    {
        try {
            return $this->jsonResponse([
                'success' => true,
                'settings' => NumberMonitorService::betSettingsForScheme((int)$this->_user_id, (int)$id),
            ]);
        } catch (\Throwable $exception) {
            return $this->errorResponse($exception);
        }
    }

    public function actionUpdateBetSettings()
    {
        try {
            $rawSettings = Yii::$app->request->post('bet_settings', '');
            $settings = json_decode((string)$rawSettings, true);
            if (!is_array($settings)) {
                throw new \InvalidArgumentException('监控设置格式无效，请重新打开设置');
            }
            $result = NumberMonitorService::updateBetSettings(
                (int)$this->_user_id,
                (int)Yii::$app->request->post('id', 0),
                $settings,
                (string)Yii::$app->request->post('confirm_real_mode', '') === '1'
            );
            return $this->jsonResponse(['success' => true, 'settings' => $result]);
        } catch (\Throwable $exception) {
            return $this->errorResponse($exception);
        }
    }

    public function actionSaveHistoryRetention()
    {
        if (!$this->isSuperAdmin()) {
            throw new ForbiddenHttpException('仅超级管理员可修改号码监控历史留存设置');
        }
        $value = Yii::$app->request->post('days', '');
        if (!is_scalar($value) || !preg_match('/^[0-9]+$/', (string)$value)) {
            return $this->jsonResponse(['success' => false, 'message' => '请输入有效的留存天数'], 422);
        }
        try {
            $days = NumberMonitorService::setHistoryRetentionDays((int)$value);
            return $this->jsonResponse(['success' => true, 'retention_days' => $days]);
        } catch (\Throwable $exception) {
            return $this->errorResponse($exception);
        }
    }

    public function actionPreview()
    {
        try {
            $content = $this->getUploadedContent();
            $summaryOnly = (string)Yii::$app->request->post('summary_only', '') === '1';
            $schemes = array_map(function ($scheme) use ($summaryOnly) {
                $result = [
                    'title' => $scheme['title'],
                    'pattern_count' => $scheme['pattern_count'],
                    'fixed_count' => $scheme['fixed_count'],
                ];
                if (!$summaryOnly) {
                    $result['patterns'] = $scheme['patterns'];
                }
                return $result;
            }, NumberSchemeParser::parse($content));
            return $this->jsonResponse(['success' => true, 'schemes' => $schemes]);
        } catch (\Throwable $exception) {
            return $this->errorResponse($exception);
        }
    }

    public function actionCreate()
    {
        $lotteryType = (int)Yii::$app->request->post('lottery_type', 0);
        try {
            $content = $this->getUploadedContent();
            $schemes = NumberSchemeParser::parse($content);
            $betSettings = $this->readBetSettings($schemes);
            $file = UploadedFile::getInstanceByName('file');
            $result = NumberMonitorService::createFile(
                (int)$this->_user_id,
                $lotteryType,
                $file ? $file->name : '号码方案.txt',
                $schemes,
                false,
                $betSettings,
                (string)Yii::$app->request->post('batch_token', ''),
                $content . "\0" . (string)Yii::$app->request->post('source_identity', $file ? $file->name : '')
            );
            return $this->jsonResponse(['success' => true, 'file' => $result]);
        } catch (\Throwable $exception) {
            return $this->errorResponse($exception);
        }
    }

    public function actionCreateFolderScheme()
    {
        try {
            $content = $this->getUploadedContent();
            $schemes = NumberSchemeParser::parse($content);
            $betSettings = $this->readBetSettings($schemes);
            $file = UploadedFile::getInstanceByName('file');
            $title = trim(pathinfo($file->name, PATHINFO_FILENAME));
            foreach ($schemes as $index => &$scheme) {
                $suffix = count($schemes) > 1 ? ' · ' . ($index + 1) : '';
                $scheme['title'] = StringHelper::truncate(($title ?: '号码方案') . $suffix . ' · ' . $scheme['fixed_count'] . ' 定', 70);
            }
            unset($scheme);
            $result = NumberMonitorService::createFile(
                (int)$this->_user_id,
                (int)Yii::$app->request->post('lottery_type', 0),
                (string)Yii::$app->request->post('folder_name', '文件夹导入'),
                $schemes,
                true,
                $betSettings,
                (string)Yii::$app->request->post('batch_token', ''),
                $content . "\0" . (string)Yii::$app->request->post('source_identity', $file ? $file->name : '')
            );
            return $this->jsonResponse(['success' => true, 'file' => $result]);
        } catch (\Throwable $exception) {
            return $this->errorResponse($exception);
        }
    }

    public function actionToggle()
    {
        try {
            $fileId = (int)Yii::$app->request->post('id', 0);
            $active = (string)Yii::$app->request->post('active', '') === '1';
            NumberMonitorService::setFileStatus((int)$this->_user_id, $fileId, $active);
            return $this->jsonResponse(['success' => true]);
        } catch (\Throwable $exception) {
            return $this->errorResponse($exception);
        }
    }

    public function actionClear()
    {
        try {
            NumberMonitorService::deleteFile((int)$this->_user_id, (int)Yii::$app->request->post('id', 0));
            return $this->jsonResponse(['success' => true]);
        } catch (\Throwable $exception) {
            return $this->errorResponse($exception);
        }
    }

    public function actionDeleteScheme()
    {
        try {
            NumberMonitorService::deleteScheme((int)$this->_user_id, (int)Yii::$app->request->post('id', 0));
            return $this->jsonResponse(['success' => true]);
        } catch (\Throwable $exception) {
            return $this->errorResponse($exception);
        }
    }

    private function getUploadedContent(): string
    {
        $file = UploadedFile::getInstanceByName('file');
        if (!$file || $file->error !== UPLOAD_ERR_OK || strtolower($file->extension) !== 'txt') {
            throw new \InvalidArgumentException('请选择有效的 TXT 文件');
        }
        if ($file->size > NumberSchemeParser::MAX_FILE_BYTES) {
            throw new \InvalidArgumentException('TXT 文件不能超过 2 MB');
        }
        $content = file_get_contents($file->tempName);
        if (!is_string($content)) {
            throw new \InvalidArgumentException('无法读取 TXT 文件');
        }
        return $content;
    }

    private function readBetSettings(array $schemes): array
    {
        $rawSettings = Yii::$app->request->post('bet_settings', '');
        if ($rawSettings === '') {
            return NumberMonitorBetConfig::normalize([], $schemes);
        }
        $settings = json_decode((string)$rawSettings, true);
        if (!is_array($settings)) {
            throw new \InvalidArgumentException('导入设置格式无效');
        }
        return NumberMonitorBetConfig::normalize($settings, $schemes);
    }

    private function isSuperAdmin(): bool
    {
        $identity = Yii::$app->user->identity;
        return (int)$this->_user_id === 1 && $identity
            && (int)$identity->user_type === AdminModel::USER_TYPE_SUPER_ADMIN
            && (int)$identity->status === AdminModel::STATUS_ACTIVE;
    }

    private function visibleOwnerUid($requestedUid): int
    {
        return $this->isSuperAdmin() ? max(0, (int)$requestedUid) : (int)$this->_user_id;
    }

    private function readOwnerUid(int $schemeId): int
    {
        if (!$this->isSuperAdmin() || $schemeId <= 0) {
            return (int)$this->_user_id;
        }
        return NumberMonitorService::schemeOwnerUid($schemeId) ?: (int)$this->_user_id;
    }

    private function jsonResponse(array $data, int $status = 200): array
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        Yii::$app->response->statusCode = $status;
        return $data;
    }

    private function errorResponse(\Throwable $exception): array
    {
        if ($exception instanceof \InvalidArgumentException) {
            return $this->jsonResponse(['success' => false, 'message' => $exception->getMessage()], 422);
        }
        Yii::error($exception, 'number-monitor');
        return $this->jsonResponse(['success' => false, 'message' => '操作失败，请稍后重试'], 500);
    }
}
