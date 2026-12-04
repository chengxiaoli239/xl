<?php

namespace backend\service {
    class SscDataService
    {
        public static function insertDealDataTask($lotteryType, $qihao = ''): array
        {
            return [0, '20990101001', 'synthetic draw accepted'];
        }
    }

    class OpKjService
    {
        public static function opSscKjData(int $lotteryType): array
        {
            $GLOBALS['postDrawSettlementAttemptedFor'] = $lotteryType;
            return ['status' => 500, 'msg' => 'synthetic post-draw settlement failure'];
        }
    }
}

namespace common\service {
    class CommonService
    {
        public static function getLotteryName($lotteryType): string
        {
            return 'synthetic-lottery';
        }
    }
}

namespace common\service\thirdD {
    class CommonBaseService
    {
        const THIRDD_LOTTERY_TYPES = [];
        const LOTTERY_TYPE_AOZHOU5 = -1;
        const LOTTERY_TYPE_LUCKY5 = 8;
    }
}

namespace common\tools {
    class Tool_Common
    {
        public static function log(...$args): void
        {
        }
    }
}

namespace {
    require dirname(__DIR__) . '/vendor/autoload.php';
    require dirname(__DIR__) . '/vendor/yiisoft/yii2/Yii.php';
    require dirname(__DIR__) . '/common/config/bootstrap.php';
    require dirname(__DIR__) . '/common/helpers/LotteryType.php';
    require dirname(__DIR__) . '/common/tools/KjDataGet.php';

    function push_queue($jobClass, array $params, $isRepush = false)
    {
        $GLOBALS['postDrawQueuedJobs'][] = $jobClass;
        return true;
    }

    function push_queue_fast($jobClass, array $params, $isRepush = false)
    {
        $GLOBALS['postDrawQueuedJobs'][] = $jobClass;
        return true;
    }

    $GLOBALS['postDrawQueuedJobs'] = [];
    $GLOBALS['postDrawSettlementAttemptedFor'] = 0;
    $result = \common\tools\KjDataGet::afterKj(8);
    if (($result['status'] ?? null) !== 200 || $GLOBALS['postDrawSettlementAttemptedFor'] !== 8) {
        throw new RuntimeException('Lucky5 post-draw coordinator did not invoke plan result settlement');
    }

    $expectedJobs = [
        \common\service\jobs\kj_data\OperateBetPlans::class,
        \common\service\jobs\kj_data\Update1NumYlJob::class,
        \common\service\jobs\kj_data\PeiShuProfitsJob::class,
        \common\service\jobs\kj_data\CommonDataStaticsJob::class,
        \common\service\jobs\kj_data\StaticHzProfitsJob::class,
        \common\service\jobs\kj_data\StaticSdProfitsJob::class,
        \common\service\jobs\kj_data\UpdateCodeTypeYlJob::class,
        \common\service\jobs\kj_data\UpdateThreeComboYlJob::class,
        \common\service\jobs\kj_data\UpdateFiveComboYlJob::class,
        \common\service\jobs\kj_data\UpdateFiveAllReverseYlJob::class,
        \common\service\jobs\kj_data\UpdateThreeDistinctYlJob::class,
        \common\service\jobs\kj_data\UpdateThreeBrothersYlJob::class,
    ];
    foreach ($expectedJobs as $jobClass) {
        if (!in_array($jobClass, $GLOBALS['postDrawQueuedJobs'], true)) {
            throw new RuntimeException('post-draw did not enqueue required job ' . $jobClass);
        }
    }

    echo "post_draw_dispatch_regression: OK (plan processing failure does not suppress plan, omission, or profit job dispatch)\n";
}
