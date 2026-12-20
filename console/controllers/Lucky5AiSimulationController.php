<?php

namespace console\controllers;

use backend\service\clients\Lucky5AiSimulationService;
use yii\console\Controller;
use yii\console\ExitCode;

final class Lucky5AiSimulationController extends Controller
{
    public function actionStart(int $uid): int
    {
        if (!Lucky5AiSimulationService::start($uid)) {
            $this->stderr("实验未启动，请检查模型配置、AI 和模拟开关、账号授权及当前实验状态。\n");
            return ExitCode::UNSPECIFIED_ERROR;
        }
        $this->stdout("24 小时四定模拟实验已创建。\n");
        return ExitCode::OK;
    }

    public function actionTick(): int
    {
        $this->stdout(Lucky5AiSimulationService::tick() . "\n");
        return ExitCode::OK;
    }
}
